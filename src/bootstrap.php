<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
$composerAutoload = $projectRoot . '/vendor/autoload.php';
if (is_file($composerAutoload) && !is_link($composerAutoload)) {
    require $composerAutoload;
}

spl_autoload_register(static function (string $class) use ($projectRoot): void {
    $prefix = 'MenuMania\\Free\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = $projectRoot . '/src/' . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    if (is_file($file) && !is_link($file)) {
        require $file;
    }
});
