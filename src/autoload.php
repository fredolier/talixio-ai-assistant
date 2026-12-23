<?php
declare(strict_types=1);
// Classes sit in one folder per subject (src/README.md) and share the namespace Talixio: the folder is for the reader, a
// class can change folder without a line of code changing. So a class name is unique in the whole of src/ (tested).
spl_autoload_register(function (string $class): void {
    static $files = null;
    if (!str_starts_with($class, 'Talixio\\')) return;
    if ($files === null) {
        $files = [];
        foreach (glob(__DIR__ . '/*/*.php') ?: [] as $f) $files[basename($f, '.php')] = $f;
    }
    if (isset($files[$name = substr($class, 8)])) require $files[$name];
});
