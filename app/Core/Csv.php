<?php

declare(strict_types=1);

namespace App\Core;

/** Exportaciones CSV: UTF-8 con BOM y punto y coma, para que Excel en español (Colombia) las abra sin asistente. */
final class Csv
{
    /**
     * Envía el archivo al navegador fila por fila.
     *
     * @param iterable<list<mixed>> $rows la primera fila es el encabezado
     */
    public static function send(string $filename, iterable $rows): never
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $filename) . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        $output = fopen('php://output', 'wb');
        self::write($output, $rows);
        fclose($output);
        exit;
    }

    /**
     * @param resource $output
     * @param iterable<list<mixed>> $rows
     */
    public static function write($output, iterable $rows): void
    {
        fwrite($output, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($output, array_map(self::safeCell(...), $row), ';', '"', '');
        }
    }

    /** Evita que una hoja de cálculo interprete como fórmula un texto escrito por los usuarios. */
    private static function safeCell(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 && !is_numeric(str_replace(',', '.', $text))
            ? "'" . $text
            : $text;
    }
}
