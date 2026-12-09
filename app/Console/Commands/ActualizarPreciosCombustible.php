<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Process\Process;

class ActualizarPreciosCombustible extends Command
{
    protected $signature = 'combustible:actualizar {--fuentes= : Fuentes separadas por coma} {--reprocesar : Vuelve a procesar imágenes ya vistas}';

    protected $description = 'Actualiza los precios vigentes usando el scraper oficial de combustibles';

    public function handle(): int
    {
        $python = config('combustible.scraper_python')
            ?: base_path(PHP_OS_FAMILY === 'Windows'
                ? 'scraper-combustibles/.venv/Scripts/python.exe'
                : 'scraper-combustibles/.venv/bin/python');
        $script = base_path('scraper-combustibles/scraper.py');

        if (! is_file($python)) {
            $this->error("No se encontró Python en {$python}. Crea el entorno virtual del scraper o configura SCRAPER_PYTHON.");

            return self::FAILURE;
        }

        if (! is_file($script)) {
            $this->error("No se encontró el scraper: {$script}");

            return self::FAILURE;
        }

        try {
            $environment = $this->scraperDatabaseEnvironment();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $arguments = [$python, $script, 'run'];
        if ($this->option('fuentes')) {
            $arguments[] = '--fuentes='.$this->option('fuentes');
        }
        if ($this->option('reprocesar')) {
            $arguments[] = '--reprocesar';
        }

        $process = new Process($arguments, base_path(), $environment);
        $process->setTimeout(null);
        $process->run(fn (string $type, string $buffer) => $this->output->write($buffer));

        if (! $process->isSuccessful()) {
            $this->error('El scraper terminó con error.');

            return $process->getExitCode() ?? self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function scraperDatabaseEnvironment(): array
    {
        $connectionName = config('database.default');
        $connection = config("database.connections.{$connectionName}");
        $driver = $connection['driver'] ?? $connectionName;
        $url = $connection['url'] ?? null;

        if ($url) {
            $parts = parse_url($url);
            if ($parts === false) {
                throw new RuntimeException('DB_URL no tiene un formato válido para el scraper.');
            }

            $driver = strtolower($parts['scheme'] ?? $driver);
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                return [
                    'DB_CONNECTION' => $driver,
                    'DB_HOST' => $parts['host'] ?? '127.0.0.1',
                    'DB_PORT' => (string) ($parts['port'] ?? 3306),
                    'DB_DATABASE' => ltrim($parts['path'] ?? '', '/'),
                    'DB_USERNAME' => rawurldecode($parts['user'] ?? ''),
                    'DB_PASSWORD' => rawurldecode($parts['pass'] ?? ''),
                ];
            }

            if ($driver === 'sqlite') {
                $database = rawurldecode($parts['path'] ?? '');
                if (PHP_OS_FAMILY === 'Windows' && preg_match('#^/[A-Za-z]:[\\\\/]#', $database)) {
                    $database = substr($database, 1);
                }

                return $this->sqliteEnvironment($database);
            }

            throw new RuntimeException("El esquema de DB_URL {$driver} no está soportado por el scraper.");
        }

        if ($driver === 'sqlite') {
            return $this->sqliteEnvironment($connection['database'] ?? '');
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (! empty($connection['unix_socket'])) {
                throw new RuntimeException('El scraper no admite conexiones MySQL por socket; configura DB_HOST y DB_PORT.');
            }

            return [
                'DB_CONNECTION' => $driver,
                'DB_HOST' => (string) ($connection['host'] ?? '127.0.0.1'),
                'DB_PORT' => (string) ($connection['port'] ?? 3306),
                'DB_DATABASE' => (string) ($connection['database'] ?? ''),
                'DB_USERNAME' => (string) ($connection['username'] ?? ''),
                'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
            ];
        }

        throw new RuntimeException("La conexión {$driver} no está soportada por el scraper; usa SQLite o MySQL/MariaDB.");
    }

    private function sqliteEnvironment(string $database): array
    {
        if ($database === '' || $database === ':memory:') {
            throw new RuntimeException('El scraper necesita una base SQLite en archivo; configura una ruta válida en DB_DATABASE.');
        }

        if (! preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/])/', $database)) {
            $database = base_path($database);
        }

        return [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $database,
        ];
    }
}
