<?php

/** Builds dist/appdimens-wordpress.zip, ready for Plugins > Add New > Upload Plugin: `php tools/build-wordpress.php`. */

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/src/Version.php';
$main = (string) file_get_contents("$root/wordpress/appdimens/appdimens.php");
$readme = (string) file_get_contents("$root/wordpress/appdimens/readme.txt");
$version = AppDimens\Version::NUMBER;
if (!str_contains($main, " * Version:           $version\n") || !str_contains($readme, "Stable tag: $version\n")) {
    fwrite(STDERR, "The version of the plugin is not $version, the version of the library.\n");
    exit(1);
}

$files = ['LICENSE' => "$root/LICENSE"];
foreach (['' => "$root/wordpress/appdimens", 'lib/' => "$root/src"] as $to => $from) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = strtr(substr((string) $file, strlen($from) + 1), '\\', '/');
        if (!str_starts_with($name, 'Bridge/')) {
            $files[$to . $name] = (string) $file;
        }
    }
}
ksort($files);

@mkdir("$root/dist");
$zip = new ZipArchive();
if ($zip->open("$root/dist/appdimens-wordpress.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "dist/appdimens-wordpress.zip cannot be written.\n");
    exit(1);
}
foreach ($files as $name => $file) {
    $zip->addFile($file, "appdimens/$name");
}
$zip->close();
printf("dist/appdimens-wordpress.zip: %d files, %d KB\n", count($files), (int) (filesize("$root/dist/appdimens-wordpress.zip") / 1024));
