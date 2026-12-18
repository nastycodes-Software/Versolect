<?php

/**
 * Packs a folder into a ZIP that WordPress can install. Used by bin/build.sh.
 *
 *   php bin/create-zip.php <folder> <file.zip>
 *
 * The folder itself is the first level of the archive. The files are sorted
 * and have forward slashes on every system.
 */

declare(strict_types=1);

if ($argc !== 3 || !is_dir($argv[1])) {
    fwrite(STDERR, "Usage: php create-zip.php <folder> <file.zip>\n");
    exit(1);
}

$folder = rtrim($argv[1], '/\\');
$files = [];

foreach (
    new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file
) {
    $name = basename($folder) . substr($file->getPathname(), strlen($folder));
    $files[str_replace('\\', '/', $name)] = $file->getPathname();
}

ksort($files, SORT_STRING);
$zip = new ZipArchive();
$isComplete = $zip->open($argv[2], ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;

foreach ($files as $name => $path) {
    $isComplete = $isComplete && $zip->addFile($path, $name);
}

if (!$isComplete || !$zip->close()) {
    fwrite(STDERR, "Could not write {$argv[2]}\n");
    exit(1);
}

echo count($files), " files\n";
