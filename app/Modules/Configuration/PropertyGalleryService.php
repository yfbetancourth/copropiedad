<?php

declare(strict_types=1);

namespace App\Modules\Configuration;

use App\Core\FileStore;
use App\Core\Tenant;
use RuntimeException;

/**
 * Galería pública del conjunto (hasta ocho fotos). Los archivos van en FileStore, área property-gallery: en disco
 * siguen en public/uploads/property-gallery/{conjunto} y se sirven como archivos estáticos; en la base (Vercel) se
 * sirven por /galeria/imagen. El orden lo da el prefijo de dos dígitos del nombre.
 */
final class PropertyGalleryService
{
    private const AREA = 'property-gallery';
    private const MAX_IMAGES = 8;
    private const MAX_BYTES = 3 * 1024 * 1024;
    private const MAX_PIXELS = 24_000_000;
    private const NAME_PATTERN = '/^\d{2}-[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)$/D';

    /** @return list<array{name: string, url: string}> */
    public function images(): array
    {
        $images = [];
        foreach (FileStore::names(self::AREA) as $name) {
            if (self::validName($name)) {
                $images[] = ['name' => $name, 'url' => self::urlFor($name)];
            }
        }
        usort($images, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $images;
    }

    public static function validName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    public static function mimeFor(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    /** Dirección relativa (se antepone basePath al mostrarla). */
    private static function urlFor(string $name): string
    {
        return FileStore::driver() === 'disk'
            ? '/uploads/property-gallery/' . Tenant::id() . '/' . rawurlencode($name)
            : '/galeria/imagen?n=' . rawurlencode($name);
    }

    public function upload(array $files): int
    {
        $names = $files['name'] ?? [];
        $temporaryNames = $files['tmp_name'] ?? [];
        $errors = $files['error'] ?? [];
        $sizes = $files['size'] ?? [];
        if (!is_array($names) || !is_array($temporaryNames) || !is_array($errors) || !is_array($sizes)) {
            throw new RuntimeException('Selecciona imágenes válidas para la galería.');
        }

        $uploads = [];
        foreach ($names as $index => $originalName) {
            if (!is_string($originalName) || $originalName === '') {
                continue;
            }
            $error = $errors[$index] ?? UPLOAD_ERR_NO_FILE;
            if ($error !== UPLOAD_ERR_OK || !is_string($temporaryNames[$index] ?? null)) {
                throw new RuntimeException('Una imagen no se pudo cargar. Verifica el tamaño máximo de 3 MB por foto.');
            }
            $temporaryName = $temporaryNames[$index];
            $size = $sizes[$index] ?? 0;
            if (!is_int($size) || $size < 1 || $size > self::MAX_BYTES || !is_uploaded_file($temporaryName)) {
                throw new RuntimeException('Cada imagen debe pesar máximo 3 MB.');
            }

            $info = @getimagesize($temporaryName);
            $mime = is_array($info) ? ($info['mime'] ?? '') : '';
            $extension = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => '',
            };
            $width = is_array($info) ? (int) ($info[0] ?? 0) : 0;
            $height = is_array($info) ? (int) ($info[1] ?? 0) : 0;
            if ($extension === '' || $width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
                throw new RuntimeException('Usa imágenes JPG, PNG o WebP válidas, de hasta 24 megapíxeles.');
            }

            $uploads[] = ['temporary_name' => $temporaryName, 'extension' => $extension, 'mime_type' => $mime];
        }

        if ($uploads === []) {
            throw new RuntimeException('Selecciona al menos una imagen.');
        }
        $current = count($this->images());
        if ($current + count($uploads) > self::MAX_IMAGES) {
            throw new RuntimeException('La galería admite hasta ocho imágenes. Elimina alguna antes de agregar más.');
        }

        // Posición de cada foto nueva: después de la mayor en uso (contar fallaba tras borrar una, repitiendo
        // posiciones). Si se agotan las dos cifras, se usan las posiciones libres más bajas.
        $used = array_map(static fn (array $image): int => (int) substr($image['name'], 0, 2), $this->images());
        $positions = [];
        for ($position = max([0, ...$used]) + 1; count($positions) < count($uploads) && $position <= 99; $position++) {
            $positions[] = $position;
        }
        for ($position = 1; count($positions) < count($uploads) && $position <= 99; $position++) {
            if (!in_array($position, $used, true) && !in_array($position, $positions, true)) {
                $positions[] = $position;
            }
        }

        $saved = [];
        try {
            foreach ($uploads as $offset => $upload) {
                $name = sprintf('%02d-', $positions[$offset]) . bin2hex(random_bytes(16)) . '.' . $upload['extension'];
                try {
                    FileStore::putUploaded(self::AREA, $name, $upload['temporary_name'], $upload['mime_type']);
                } catch (RuntimeException $exception) {
                    error_log('No se pudo guardar una imagen de la galería: ' . $exception->getMessage());
                    throw new RuntimeException('No se pudo guardar una imagen. Intenta nuevamente.');
                }
                $saved[] = $name;
            }
        } catch (RuntimeException $exception) {
            foreach ($saved as $name) {
                FileStore::delete(self::AREA, $name);
            }
            throw $exception;
        }

        return count($saved);
    }

    public function delete(string $name): bool
    {
        return self::validName($name) && FileStore::delete(self::AREA, $name);
    }

    /** Carpeta pública de la galería de un conjunto en disco (la usa el reinicio del Superadmin). */
    public static function directoryFor(int $tenantId): string
    {
        return Tenant::homeDirectory($tenantId) . '/public/uploads/property-gallery/' . $tenantId;
    }
}
