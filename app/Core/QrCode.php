<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Código QR (modo byte, corrección M) generado en el servidor, para la nota de cobro: en el correo y en el papel no
 * hay JavaScript, así que no sirve el generador del navegador. Es una adaptación directa del mismo algoritmo de
 * qrcode-generator 1.4.4 (Kazuhiko Arase, licencia MIT, public/assets/vendor/qrcode-generator@1.4.4) que usa el
 * resto del sitio, de modo que ambos producen exactamente la misma matriz. Admite las versiones 1 a 15 (hasta unos
 * 400 bytes), de sobra para una dirección web.
 */
final class QrCode
{
    /** Bloques Reed-Solomon de la corrección M por versión: [bloques, total, datos, (bloques, total, datos)]. */
    private const RS_BLOCKS_M = [
        1 => [1, 26, 16], 2 => [1, 44, 28], 3 => [1, 70, 44], 4 => [2, 50, 32], 5 => [2, 67, 43],
        6 => [4, 43, 27], 7 => [4, 49, 31], 8 => [2, 60, 38, 2, 61, 39], 9 => [3, 58, 36, 2, 59, 37],
        10 => [4, 69, 43, 1, 70, 44], 11 => [1, 80, 50, 4, 81, 51], 12 => [6, 58, 36, 2, 59, 37],
        13 => [8, 59, 37, 1, 60, 38], 14 => [4, 64, 40, 5, 65, 41], 15 => [5, 65, 41, 5, 66, 42],
    ];
    private const PATTERN_POSITIONS = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38],
        8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50], 11 => [6, 30, 54], 12 => [6, 32, 58],
        13 => [6, 34, 62], 14 => [6, 26, 46, 66], 15 => [6, 26, 48, 70],
    ];
    private const LEVEL_M = 0;
    private const G15 = 0b10100110111;
    private const G18 = 0b1111100100101;
    private const G15_MASK = 0b101010000010010;

    /** @var list<int> */
    private static array $exp = [];
    /** @var array<int, int> */
    private static array $log = [];

    /** @var list<list<?bool>> */
    private array $modules = [];
    private int $size = 0;

    private function __construct(private readonly int $version, private readonly array $codewords)
    {
    }

    /**
     * Matriz del código: true = módulo oscuro. Fila por fila, sin margen.
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = self::versionFor(count($bytes));
        $qr = new self($version, self::codewords($version, $bytes));
        $best = 0;
        $bestLoss = 0.0;
        for ($mask = 0; $mask < 8; $mask++) {
            $qr->build(true, $mask);
            $loss = $qr->lostPoint();
            if ($mask === 0 || $bestLoss > $loss) {
                $bestLoss = $loss;
                $best = $mask;
            }
        }
        $qr->build(false, $best);

        return array_map(static fn (array $row): array => array_map(static fn (?bool $dark): bool => $dark === true, $row), $qr->modules);
    }

    /** Imagen PNG en blanco y negro (escala en píxeles por módulo y margen en módulos), sin depender de GD. */
    public static function png(string $text, int $scale = 4, int $margin = 4): string
    {
        $matrix = self::matrix($text);
        $count = count($matrix);
        $side = ($count + 2 * $margin) * $scale;
        $raw = '';
        for ($y = 0; $y < $side; $y++) {
            $row = intdiv($y, $scale) - $margin;
            $line = "\0"; // filtro «ninguno»
            for ($x = 0; $x < $side; $x++) {
                $col = intdiv($x, $scale) - $margin;
                $dark = $row >= 0 && $row < $count && $col >= 0 && $col < $count && $matrix[$row][$col];
                $line .= $dark ? "\x00" : "\xFF";
            }
            $raw .= $line;
        }
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1A\n"
            . $chunk('IHDR', pack('NNCCCCC', $side, $side, 8, 0, 0, 0, 0)) // escala de grises de 8 bits
            . $chunk('IDAT', (string) gzcompress($raw, 9))
            . $chunk('IEND', '');
    }

    private static function versionFor(int $length): int
    {
        foreach (self::RS_BLOCKS_M as $version => $_) {
            $bits = 4 + ($version < 10 ? 8 : 16) + 8 * $length;
            if ($bits <= self::dataCapacity($version) * 8) {
                return $version;
            }
        }
        throw new RuntimeException('El texto es demasiado largo para el código QR.');
    }

    /** @return list<array{total: int, data: int}> */
    private static function blocks(int $version): array
    {
        $table = self::RS_BLOCKS_M[$version];
        $blocks = [];
        for ($i = 0; $i < count($table); $i += 3) {
            for ($n = 0; $n < $table[$i]; $n++) {
                $blocks[] = ['total' => $table[$i + 1], 'data' => $table[$i + 2]];
            }
        }

        return $blocks;
    }

    private static function dataCapacity(int $version): int
    {
        return array_sum(array_column(self::blocks($version), 'data'));
    }

    /**
     * Datos más corrección de errores, intercalados por bloque.
     *
     * @param list<int> $bytes
     * @return list<int>
     */
    private static function codewords(int $version, array $bytes): array
    {
        $bits = [];
        $put = static function (int $value, int $length) use (&$bits): void {
            for ($i = $length - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $put(0b0100, 4); // modo byte
        $put(count($bytes), $version < 10 ? 8 : 16);
        foreach ($bytes as $byte) {
            $put($byte, 8);
        }
        $capacity = self::dataCapacity($version) * 8;
        if (count($bits) + 4 <= $capacity) {
            $put(0, 4);
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        for ($pad = 0; count($bits) < $capacity; $pad ^= 1) {
            $put($pad === 0 ? 0xEC : 0x11, 8);
        }
        $data = [];
        foreach (array_chunk($bits, 8) as $byteBits) {
            $data[] = (int) bindec(implode('', $byteBits));
        }

        $offset = 0;
        $dataBlocks = [];
        $eccBlocks = [];
        foreach (self::blocks($version) as $block) {
            $chunk = array_slice($data, $offset, $block['data']);
            $offset += $block['data'];
            $dataBlocks[] = $chunk;
            $eccBlocks[] = self::errorCorrection($chunk, $block['total'] - $block['data']);
        }
        $result = [];
        foreach ([$dataBlocks, $eccBlocks] as $groups) {
            $longest = max(array_map('count', $groups));
            for ($i = 0; $i < $longest; $i++) {
                foreach ($groups as $group) {
                    if ($i < count($group)) {
                        $result[] = $group[$i];
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param list<int> $data
     * @return list<int>
     */
    private static function errorCorrection(array $data, int $eccCount): array
    {
        self::tables();
        $generator = [1];
        for ($i = 0; $i < $eccCount; $i++) {
            $next = array_fill(0, count($generator) + 1, 0);
            foreach ($generator as $j => $coefficient) {
                $next[$j] ^= $coefficient;
                $next[$j + 1] ^= self::multiply($coefficient, self::$exp[$i % 255]);
            }
            $generator = $next;
        }
        $remainder = [...$data, ...array_fill(0, $eccCount, 0)];
        for ($i = 0; $i < count($data); $i++) {
            $factor = $remainder[$i];
            if ($factor === 0) {
                continue;
            }
            foreach ($generator as $j => $coefficient) {
                $remainder[$i + $j] ^= self::multiply($coefficient, $factor);
            }
        }

        return array_slice($remainder, count($data));
    }

    private static function multiply(int $a, int $b): int
    {
        return $a === 0 || $b === 0 ? 0 : self::$exp[(self::$log[$a] + self::$log[$b]) % 255];
    }

    private static function tables(): void
    {
        if (self::$exp !== []) {
            return;
        }
        for ($i = 0; $i < 8; $i++) {
            self::$exp[$i] = 1 << $i;
        }
        for ($i = 8; $i < 256; $i++) {
            self::$exp[$i] = self::$exp[$i - 4] ^ self::$exp[$i - 5] ^ self::$exp[$i - 6] ^ self::$exp[$i - 8];
        }
        for ($i = 0; $i < 255; $i++) {
            self::$log[self::$exp[$i]] = $i;
        }
    }

    private function build(bool $test, int $mask): void
    {
        $this->size = $this->version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, null));
        $this->finder(0, 0);
        $this->finder($this->size - 7, 0);
        $this->finder(0, $this->size - 7);
        $this->alignment();
        $this->timing();
        $this->typeInfo($test, $mask);
        if ($this->version >= 7) {
            $this->versionInfo($test);
        }
        $this->placeData($mask);
    }

    private function finder(int $row, int $col): void
    {
        for ($r = -1; $r <= 7; $r++) {
            if ($row + $r <= -1 || $this->size <= $row + $r) {
                continue;
            }
            for ($c = -1; $c <= 7; $c++) {
                if ($col + $c <= -1 || $this->size <= $col + $c) {
                    continue;
                }
                $this->modules[$row + $r][$col + $c] = (0 <= $r && $r <= 6 && ($c === 0 || $c === 6))
                    || (0 <= $c && $c <= 6 && ($r === 0 || $r === 6))
                    || (2 <= $r && $r <= 4 && 2 <= $c && $c <= 4);
            }
        }
    }

    private function alignment(): void
    {
        $positions = self::PATTERN_POSITIONS[$this->version];
        foreach ($positions as $row) {
            foreach ($positions as $col) {
                if ($this->modules[$row][$col] !== null) {
                    continue;
                }
                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $this->modules[$row + $r][$col + $c] = $r === -2 || $r === 2 || $c === -2 || $c === 2 || ($r === 0 && $c === 0);
                    }
                }
            }
        }
    }

    private function timing(): void
    {
        for ($i = 8; $i < $this->size - 8; $i++) {
            $this->modules[$i][6] ??= $i % 2 === 0;
            $this->modules[6][$i] ??= $i % 2 === 0;
        }
    }

    private function typeInfo(bool $test, int $mask): void
    {
        $bits = self::bch((self::LEVEL_M << 3) | $mask, self::G15, 10) ^ self::G15_MASK;
        for ($i = 0; $i < 15; $i++) {
            $dark = !$test && (($bits >> $i) & 1) === 1;
            if ($i < 6) {
                $this->modules[$i][8] = $dark;
            } elseif ($i < 8) {
                $this->modules[$i + 1][8] = $dark;
            } else {
                $this->modules[$this->size - 15 + $i][8] = $dark;
            }
            if ($i < 8) {
                $this->modules[8][$this->size - $i - 1] = $dark;
            } elseif ($i < 9) {
                $this->modules[8][15 - $i] = $dark;
            } else {
                $this->modules[8][15 - $i - 1] = $dark;
            }
        }
        $this->modules[$this->size - 8][8] = !$test;
    }

    private function versionInfo(bool $test): void
    {
        $bits = self::bch($this->version, self::G18, 12);
        for ($i = 0; $i < 18; $i++) {
            $dark = !$test && (($bits >> $i) & 1) === 1;
            $this->modules[intdiv($i, 3)][$i % 3 + $this->size - 11] = $dark;
            $this->modules[$i % 3 + $this->size - 11][intdiv($i, 3)] = $dark;
        }
    }

    /** Código BCH: el dato seguido del resto de dividirlo por el polinomio generador. */
    private static function bch(int $data, int $generator, int $shift): int
    {
        $digits = static function (int $value): int {
            $count = 0;
            for (; $value !== 0; $value >>= 1) {
                $count++;
            }

            return $count;
        };
        $d = $data << $shift;
        while ($digits($d) - $digits($generator) >= 0) {
            $d ^= $generator << ($digits($d) - $digits($generator));
        }

        return ($data << $shift) | $d;
    }

    private function placeData(int $mask): void
    {
        $direction = -1;
        $row = $this->size - 1;
        $bitIndex = 7;
        $byteIndex = 0;
        for ($col = $this->size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            while (true) {
                for ($c = 0; $c < 2; $c++) {
                    if ($this->modules[$row][$col - $c] !== null) {
                        continue;
                    }
                    $dark = $byteIndex < count($this->codewords) && (($this->codewords[$byteIndex] >> $bitIndex) & 1) === 1;
                    if (self::masked($mask, $row, $col - $c)) {
                        $dark = !$dark;
                    }
                    $this->modules[$row][$col - $c] = $dark;
                    if (--$bitIndex === -1) {
                        $byteIndex++;
                        $bitIndex = 7;
                    }
                }
                $row += $direction;
                if ($row < 0 || $this->size <= $row) {
                    $row -= $direction;
                    $direction = -$direction;
                    break;
                }
            }
        }
    }

    private static function masked(int $mask, int $i, int $j): bool
    {
        return match ($mask) {
            0 => ($i + $j) % 2 === 0,
            1 => $i % 2 === 0,
            2 => $j % 3 === 0,
            3 => ($i + $j) % 3 === 0,
            4 => (intdiv($i, 2) + intdiv($j, 3)) % 2 === 0,
            5 => ($i * $j) % 2 + ($i * $j) % 3 === 0,
            6 => (($i * $j) % 2 + ($i * $j) % 3) % 2 === 0,
            default => (($i * $j) % 3 + ($i + $j) % 2) % 2 === 0,
        };
    }

    /** Penalización de la máscara, igual que la de la librería de JavaScript (no la de la norma ISO). */
    private function lostPoint(): float
    {
        $n = $this->size;
        $m = $this->modules;
        $loss = 0.0;
        for ($row = 0; $row < $n; $row++) {
            for ($col = 0; $col < $n; $col++) {
                $same = 0;
                for ($r = -1; $r <= 1; $r++) {
                    if ($row + $r < 0 || $n <= $row + $r) {
                        continue;
                    }
                    for ($c = -1; $c <= 1; $c++) {
                        if ($col + $c < 0 || $n <= $col + $c || ($r === 0 && $c === 0)) {
                            continue;
                        }
                        if ($m[$row][$col] === $m[$row + $r][$col + $c]) {
                            $same++;
                        }
                    }
                }
                if ($same > 5) {
                    $loss += 3 + $same - 5;
                }
            }
        }
        for ($row = 0; $row < $n - 1; $row++) {
            for ($col = 0; $col < $n - 1; $col++) {
                $count = (int) $m[$row][$col] + (int) $m[$row + 1][$col] + (int) $m[$row][$col + 1] + (int) $m[$row + 1][$col + 1];
                if ($count === 0 || $count === 4) {
                    $loss += 3;
                }
            }
        }
        $pattern = [true, false, true, true, true, false, true];
        for ($a = 0; $a < $n; $a++) {
            for ($b = 0; $b < $n - 6; $b++) {
                $horizontal = true;
                $vertical = true;
                for ($k = 0; $k < 7; $k++) {
                    $horizontal = $horizontal && $m[$a][$b + $k] === $pattern[$k];
                    $vertical = $vertical && $m[$b + $k][$a] === $pattern[$k];
                }
                $loss += ($horizontal ? 40 : 0) + ($vertical ? 40 : 0);
            }
        }
        $dark = 0;
        foreach ($m as $line) {
            foreach ($line as $cell) {
                $dark += $cell ? 1 : 0;
            }
        }
        $loss += abs(100 * $dark / $n / $n - 50) / 5 * 10;

        return $loss;
    }
}
