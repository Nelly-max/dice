<?php

namespace App\Console\Commands;

use App\Support\MigrationFolders;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-off: moves the records of folder migrations from the default database's `migrations`
 * table to the `migrations` table of the database each folder belongs to
 * (App\Support\MigrationFolders::MAP), so every database tracks its own migrations.
 *
 *   php artisan migrate:move-records           show what would move (nothing is changed)
 *   php artisan migrate:move-records --apply   move them
 *
 * Run it in every project (business, hub, smartmarket): each one knows its own folders.
 * Records of files that are no longer in any folder stay where they are.
 */
class MigrateMoveRecords extends Command
{
    protected $signature = 'migrate:move-records {--apply : Really move the records (default: only show them)}';

    protected $description = 'Move folder migration records from the default database to each database\'s own migrations table';

    public function handle(): int
    {
        $default = config('database.default');
        $table = MigrationFolders::table();
        $apply = (bool) $this->option('apply');

        if (! Schema::connection($default)->hasTable($table)) {
            $this->info("The default database ($default) has no $table table: nothing to move.");

            return self::SUCCESS;
        }

        $moved = 0;

        foreach (MigrationFolders::MAP as $folder => $connection) {
            if ($folder === '' || ! $connection || $connection === $default) {
                continue;
            }
            if (! config("database.connections.$connection")) {
                $this->warn("$folder: no '$connection' connection, skipped.");
                continue;
            }
            if (MigrationFolders::sameDatabase($default, $connection)) {
                $this->line("$folder: '$connection' is the same database as '$default', nothing to move.");
                continue;
            }

            $names = collect(glob(database_path('migrations/' . $folder . '/*.php')) ?: [])
                ->map(fn ($f) => basename($f, '.php'))->values();
            if ($names->isEmpty()) {
                continue;
            }

            $rows = DB::connection($default)->table($table)->whereIn('migration', $names)->orderBy('id')->get();
            if ($rows->isEmpty()) {
                continue;
            }

            /** @var \Illuminate\Database\Migrations\DatabaseMigrationRepository $repo */
            $repo = app('migration.repository');
            $repo->setSource($connection);
            $exists = $repo->repositoryExists();

            $have = $exists ? DB::connection($connection)->table($table)->pluck('migration')->flip() : collect();
            $new = $rows->reject(fn ($r) => $have->has($r->migration));

            $this->info("$folder -> $connection: {$rows->count()} record(s), {$new->count()} to add" . ($exists ? '' : " ($table table will be created)"));
            foreach ($new as $r) {
                $this->line("   {$r->migration}  (batch {$r->batch})");
            }

            if (! $apply) {
                continue;
            }

            if (! $exists) {
                $repo->createRepository();
            }

            DB::connection($connection)->transaction(function () use ($connection, $table, $new) {
                foreach ($new->chunk(200) as $chunk) {
                    DB::connection($connection)->table($table)->insert(
                        $chunk->map(fn ($r) => ['migration' => $r->migration, 'batch' => $r->batch])->values()->all()
                    );
                }
            });

            DB::connection($default)->table($table)->whereIn('id', $rows->pluck('id'))->delete();
            $moved += $rows->count();
        }

        $this->newLine();
        if ($apply) {
            $this->info("Done: $moved record(s) moved out of $default.$table.");
        } else {
            $this->comment('Nothing was changed. Run again with --apply to move them.');
        }

        return self::SUCCESS;
    }
}
