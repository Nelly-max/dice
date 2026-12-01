<?php
/*
|--------------------------------------------------------------------------
| Rebuild database/migrations for a fresh install (smartmarket-claude)
|--------------------------------------------------------------------------
|
| Every migration now:
|   - creates exactly ONE table (Laravel's users/cache/jobs files were split too),
|   - is the final shape of that table: the "add column / change / upgrade" migrations
|     were folded into the create files and removed,
|   - belongs to a folder that maps to one database (App\Support\MigrationFolders),
|     numbered in run order per folder.
| Data seeds (default categories, roles, quantity units) stay as their own files.
|
|   php database/rebuild-migrations.php           list what would change (nothing is written)
|   php database/rebuild-migrations.php --apply   write the new files and delete every other migration file
|
| Then: php artisan migrate:all --fresh --force   (rebuilds the databases; ALL DATA IS LOST)
|
*/

$base  = __DIR__ . '/migrations';
$apply = in_array('--apply', $argv, true);

$files = json_decode(gzdecode(base64_decode(<<<'BLOB'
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
BLOB)), true);

if (!is_array($files)) {
    fwrite(STDERR, "Could not read the packed migrations.\n");
    exit(1);
}

$written = $deleted = 0;

// 1. delete every migration file that is not part of the new set
if (is_dir($base)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
        if ($file->isDir()) {
            if ($apply && count(scandir($file->getPathname())) === 2) {
                rmdir($file->getPathname());
                echo "removed empty folder  $rel\n";
            }
            continue;
        }
        if (isset($files[$rel])) {
            continue;
        }
        echo ($apply ? 'deleted       ' : 'would delete  ') . $rel . "\n";
        if ($apply) {
            unlink($file->getPathname());
        }
        $deleted++;
    }
}

// 2. write the new files (same name = replaced)
foreach ($files as $rel => $code) {
    $path = $base . '/' . $rel;
    $same = is_file($path) && file_get_contents($path) === $code;
    if ($same) {
        continue;
    }
    echo ($apply ? 'wrote         ' : 'would write   ') . $rel . "\n";
    if ($apply) {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $code);
    }
    $written++;
}

echo "\n" . ($apply ? "Done: $written written, $deleted deleted." : "$written to write, $deleted to delete. Run again with --apply.") . "\n";
echo count($files) . " migration files in the new set.\n";
