<?php

namespace App\Support;

use RuntimeException;

class OrdenAuditoriaJson
{
    public function __construct(private ?string $path = null)
    {
    }

    public function all(): array
    {
        $path = $this->path ?? storage_path('app/auditoria_ordenes.json');
        if (! is_file($path)) {
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir el archivo de auditoría de órdenes.');
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                throw new RuntimeException('No se pudo bloquear el archivo de auditoría de órdenes.');
            }

            $contents = stream_get_contents($handle);
            if ($contents === false) {
                throw new RuntimeException('No se pudo leer el archivo de auditoría de órdenes.');
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $records = json_decode($contents === '' ? '[]' : $contents, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($records) || ! array_is_list($records)) {
            throw new RuntimeException('El archivo de auditoría de órdenes tiene un formato inválido.');
        }

        foreach ($records as $record) {
            if (! is_array($record)) {
                throw new RuntimeException('El archivo de auditoría contiene un registro inválido.');
            }
        }

        return $records;
    }

    public function forOrder(string|int $orderId): array
    {
        $orderId = (string) $orderId;

        return array_values(array_filter($this->all(), fn (array $record) =>
            in_array($orderId, [
                (string) ($record['orden_original_id'] ?? $record['orden_id'] ?? ''),
                (string) ($record['orden_nueva_id'] ?? ''),
            ], true)
        ));
    }

    public function append(array $record): void
    {
        $path = $this->path ?? storage_path('app/auditoria_ordenes.json');
        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el directorio de auditoría de órdenes.');
        }

        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir el archivo de auditoría de órdenes.');
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('No se pudo bloquear el archivo de auditoría de órdenes.');
            }

            $contents = stream_get_contents($handle);
            if ($contents === false) {
                throw new RuntimeException('No se pudo leer el archivo de auditoría de órdenes.');
            }
            $records = json_decode($contents === '' ? '[]' : $contents, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($records) || ! array_is_list($records)) {
                throw new RuntimeException('El archivo de auditoría de órdenes tiene un formato inválido.');
            }

            $records[] = $record;
            $json = json_encode(
                $records,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );

            rewind($handle);
            if (! ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || ! fflush($handle)) {
                throw new RuntimeException('No se pudo guardar el registro de auditoría de órdenes.');
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
