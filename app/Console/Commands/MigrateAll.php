<?php

namespace App\Console\Commands;

use App\Support\MigrationFolders;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs every migrations folder against its own database, in order (App\Support\MigrationFolders::MAP).
 * Each folder is run with --database=<connection>, so every database keeps its OWN `migrations`
 * table (the records no longer all go to the default / hub database).
 *
 *   php artisan migrate:all                    run everything that is pending
 *   php artisan migrate:all --only=homemarket  only some connections / folders (root = the top folder)
 *   php artisan migrate:all --status           what has / has not run, per database
 *   php artisan migrate:all --fresh --force    DROP all tables in each folder's database and rebuild
 *                                          (never the default database of the top folder)
 *
 * Records written to the default database before this change: php artisan migrate:move-records
 */
class MigrateAll extends Command
{
    protected $signature = 'migrate:all
                            {--only= : Comma separated connections or folders (e.g. homemarket,water or root)}
                            {--status : Only show migration status}
                            {--fresh : Drop all tables in each folder database first (needs --force)}
                            {--force : Run without the production confirmation}
                            {--keep-going : Carry on with the next folder when one fails}';

    protected $aliases = [];

    protected $description = 'Run every migrations folder on its own database, each with its own migrations table';

    public function handle(): int
    {
        $only = collect(explode(',', (string) $this->option('only')))
            ->map(fn ($v) => strtolower(trim($v)))->filter()->all();

        $fresh = (bool) $this->option('fresh');

        if ($fresh && ! $this->option('force')) {
            $this->error('--fresh deletes every table in those databases. Add --force if you really mean it.');

            return self::FAILURE;
        }

        if (! $this->option('status') && ! $fresh && app()->environment('production') && ! $this->option('force')
            && ! $this->confirm('Run the migrations in PRODUCTION?')) {
            return self::FAILURE;
        }

        $default = config('database.default');
        $failed = [];

        foreach (MigrationFolders::MAP as $folder => $connection) {
            $isRoot = $folder === '';
            if (in_array($folder, MigrationFolders::SKIP, true)) {
                continue;
            }
            $connection = $connection ?: $default;
            $name = $isRoot ? 'root' : strtolower($folder);

            if ($only && ! in_array(strtolower($connection), $only, true) && ! in_array($name, $only, true)) {
                continue;
            }

            $path = $isRoot ? database_path('migrations') : database_path('migrations/' . $folder);
            if (! is_dir($path)) {
                continue;
            }

            if (! config("database.connections.$connection")) {
                $this->warn("Skipping " . ($isRoot ? 'the top folder' : $folder) . ": no '$connection' connection in config/database.php");
                continue;
            }

            // never wipe the default database from here
            if ($fresh && $isRoot) {
                $this->warn('Skipping the top folder for --fresh (it is the default database). Use php artisan migrate for it.');
                continue;
            }

            $this->newLine();
            $this->info('== ' . ($isRoot ? 'top folder' : $folder) . "  ($connection) ==");

            $relative = $isRoot ? 'database/migrations' : 'database/migrations/' . $folder;
            $args = ['--database' => $connection, '--path' => $relative];

            try {
                if ($this->option('status')) {
                    $code = Artisan::call('migrate:status', $args, $this->getOutput());
                } elseif ($fresh) {
                    $code = Artisan::call('migrate:fresh', $args + ['--force' => true], $this->getOutput());
                } else {
                    $code = Artisan::call('migrate', $args + ['--force' => true], $this->getOutput());
                }
            } catch (\Throwable $e) {
                $this->error(($isRoot ? 'Top folder' : $folder) . ' failed: ' . $e->getMessage());
                $failed[] = $isRoot ? 'top folder' : $folder;

                if (! $this->option('keep-going')) {
                    $this->line('Fix the error above and run the command again; finished migrations are not repeated.');

                    return self::FAILURE;
                }

                continue;
            }

            if ($code !== 0) {
                $failed[] = $isRoot ? 'top folder' : $folder;

                if (! $this->option('keep-going')) {
                    return self::FAILURE;
                }
            }
        }

        $this->newLine();

        if ($failed) {
            $this->error('Failed: ' . implode(', ', $failed));

            return self::FAILURE;
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
