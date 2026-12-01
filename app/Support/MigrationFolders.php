<?php

namespace App\Support;

/**
 * Which database each migrations folder belongs to.
 *
 * Every database keeps its OWN `migrations` table: the files in a folder are run with
 * --database=<connection> (php artisan migrate:all), so Laravel records them in that
 * database's `migrations` table instead of the default (hub) database.
 * A guard in AppServiceProvider stops a folder from being run without its connection.
 */
class MigrationFolders
{
    /** folder under database/migrations => connection ('' = the top folder, default connection). Run in this order. */
    public const MAP = [
        '' => null,                          // default database
        'Customer' => 'customer',
    ];

    /** stray / leftover folders that are never run */
    public const SKIP = ['A'];

    /** the connection a migration file must run on, from its folder; null = top folder or unknown */
    public static function connectionForFile(?string $file): ?string
    {
        if (!$file) {
            return null;
        }

        $file = str_replace('\\', '/', realpath($file) ?: $file);
        $base = str_replace('\\', '/', realpath(database_path('migrations')) ?: database_path('migrations'));

        // Windows paths are not case sensitive
        if (stripos($file, rtrim($base, '/') . '/') !== 0) {
            return null;
        }

        $rel = substr($file, strlen(rtrim($base, '/')) + 1);
        if (!str_contains($rel, '/')) {
            return null;
        }

        $folder = strstr($rel, '/', true);
        foreach (self::MAP as $name => $connection) {
            if ($name !== '' && strcasecmp($name, $folder) === 0) {
                return $connection;
            }
        }

        return null;
    }

    /** name of the migrations table (config database.migrations is an array since Laravel 11) */
    public static function table(): string
    {
        $cfg = config('database.migrations');

        return is_array($cfg) ? ($cfg['table'] ?? 'migrations') : ($cfg ?: 'migrations');
    }

    /** two connections that point at the same physical database */
    public static function sameDatabase(string $a, string $b): bool
    {
        $x = config("database.connections.$a", []);
        $y = config("database.connections.$b", []);

        return ($x['driver'] ?? null) === ($y['driver'] ?? null)
            && ($x['host'] ?? null) === ($y['host'] ?? null)
            && (string) ($x['port'] ?? '') === (string) ($y['port'] ?? '')
            && ($x['database'] ?? null) === ($y['database'] ?? null);
    }
}
