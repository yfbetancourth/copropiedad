<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Archivos subidos por los usuarios (fotos de clasificados, soportes de pago, galería), identificados por conjunto,
 * área y nombre. Dos formas de guardarlos:
 *   - disk:     en la carpeta del conjunto (storage/{área}, o public/uploads/... para la galería). Servidor propio.
 *   - database: en la tabla stored_files (migración 052). Para Vercel, cuyo disco es de solo lectura y no se comparte.
 * Se elige con STORAGE_DRIVER; si no está definida, en Vercel se usa database y en los demás servidores, disk.
 * Cada módulo sigue guardando el nombre, el tipo y el tamaño en su propia tabla; aquí solo va el contenido.
 */
final class FileStore
{
    public const AREAS = ['classifieds', 'payment-proofs', 'deposit-proofs', 'deposit-claims', 'property-gallery'];

    public static function driver(): string
    {
        $driver = strtolower(Env::get('STORAGE_DRIVER'));
        if ($driver === '') {
            return Env::get('VERCEL') !== '' ? 'database' : 'disk';
        }
        if (!in_array($driver, ['disk', 'database'], true)) {
            throw new RuntimeException('STORAGE_DRIVER debe ser disk o database.');
        }

        return $driver;
    }

    /** Guarda un archivo recién subido ($_FILES[...]['tmp_name']). Dentro de una transacción, se deshace con ella. */
    public static function putUploaded(string $area, string $name, string $temporaryName, string $mimeType, ?int $tenantId = null): void
    {
        self::assertKey($area, $name);
        if (!is_uploaded_file($temporaryName)) {
            throw new RuntimeException('El archivo no llegó correctamente. Intenta cargarlo de nuevo.');
        }
        $tenantId ??= Tenant::id();

        if (self::driver() === 'disk') {
            if (!move_uploaded_file($temporaryName, self::diskPath($area, $name, $tenantId, true))) {
                throw new RuntimeException('No se pudo guardar el archivo. Intenta nuevamente.');
            }
            return;
        }

        $content = file_get_contents($temporaryName);
        if ($content === false || $content === '') {
            throw new RuntimeException('No se pudo leer el archivo cargado. Intenta nuevamente.');
        }
        $statement = Database::connection()->prepare(
            'INSERT INTO stored_files (tenant_id, area, name, mime_type, byte_size, content) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->bindValue(1, $tenantId, \PDO::PARAM_INT);
        $statement->bindValue(2, $area);
        $statement->bindValue(3, $name);
        $statement->bindValue(4, $mimeType);
        $statement->bindValue(5, strlen($content), \PDO::PARAM_INT);
        $statement->bindValue(6, $content, \PDO::PARAM_LOB);
        $statement->execute();
    }

    public static function exists(string $area, string $name, ?int $tenantId = null): bool
    {
        if (!self::validKey($area, $name)) {
            return false;
        }
        $tenantId ??= Tenant::id();
        if (self::driver() === 'disk') {
            return is_file(self::diskPath($area, $name, $tenantId));
        }
        $statement = Database::connection()->prepare('SELECT 1 FROM stored_files WHERE tenant_id = ? AND area = ? AND name = ?');
        $statement->execute([$tenantId, $area, $name]);

        return $statement->fetchColumn() !== false;
    }

    /** Envía el contenido al navegador (los encabezados los pone quien llama). false si el archivo no existe. */
    public static function output(string $area, string $name, ?int $tenantId = null): bool
    {
        if (!self::validKey($area, $name)) {
            return false;
        }
        $tenantId ??= Tenant::id();
        if (self::driver() === 'disk') {
            $path = self::diskPath($area, $name, $tenantId);

            return is_file($path) && is_readable($path) && readfile($path) !== false;
        }
        $statement = Database::connection()->prepare('SELECT content FROM stored_files WHERE tenant_id = ? AND area = ? AND name = ?');
        $statement->execute([$tenantId, $area, $name]);
        $content = $statement->fetchColumn();
        if (!is_string($content)) {
            return false;
        }
        echo $content;

        return true;
    }

    public static function delete(string $area, string $name, ?int $tenantId = null): bool
    {
        if (!self::validKey($area, $name)) {
            return false;
        }
        $tenantId ??= Tenant::id();
        if (self::driver() === 'disk') {
            $path = self::diskPath($area, $name, $tenantId);

            return is_file($path) && unlink($path);
        }
        $statement = Database::connection()->prepare('DELETE FROM stored_files WHERE tenant_id = ? AND area = ? AND name = ?');
        $statement->execute([$tenantId, $area, $name]);

        return $statement->rowCount() > 0;
    }

    /** @return list<string> Nombres guardados en el área, en orden alfabético. */
    public static function names(string $area, ?int $tenantId = null): array
    {
        if (!in_array($area, self::AREAS, true)) {
            return [];
        }
        $tenantId ??= Tenant::id();
        if (self::driver() === 'disk') {
            $directory = self::diskDirectory($area, $tenantId, false);
            $names = is_dir($directory)
                ? array_values(array_filter(scandir($directory) ?: [], static fn (string $name): bool => self::validKey($area, $name) && is_file($directory . DIRECTORY_SEPARATOR . $name)))
                : [];
            sort($names, SORT_STRING);

            return $names;
        }
        $statement = Database::connection()->prepare('SELECT name FROM stored_files WHERE tenant_id = ? AND area = ? ORDER BY name');
        $statement->execute([$tenantId, $area]);

        return array_map('strval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Solo al guardar ($create) se crea la carpeta; leer, consultar o borrar no deben crear carpetas vacías. */
    private static function diskPath(string $area, string $name, int $tenantId, bool $create = false): string
    {
        return self::diskDirectory($area, $tenantId, $create) . DIRECTORY_SEPARATOR . $name;
    }

    private static function diskDirectory(string $area, int $tenantId, bool $create): string
    {
        if ($area !== 'property-gallery') {
            return $create ? Storage::directory($area, $tenantId) : Tenant::homeDirectory($tenantId) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . $area;
        }
        // La galería ya vivía en public/uploads: se conserva esa ubicación para no mover los archivos existentes.
        $directory = Tenant::homeDirectory($tenantId) . '/public/uploads/property-gallery/' . $tenantId;
        if ($create && !is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el almacenamiento de archivos.');
        }

        return $directory;
    }

    private static function validKey(string $area, string $name): bool
    {
        return in_array($area, self::AREAS, true)
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,70}\.[a-z0-9]{2,5}$/D', $name) === 1;
    }

    private static function assertKey(string $area, string $name): void
    {
        if (!self::validKey($area, $name)) {
            throw new RuntimeException('El nombre interno del archivo no es válido.');
        }
    }
}
