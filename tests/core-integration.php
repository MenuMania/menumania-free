<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$coreClasses = [
    'MenuMania\\FreeCore\\Application\\MenuManagement',
    'MenuMania\\FreeCore\\Application\\MenuQueries',
    'MenuMania\\FreeCore\\Infrastructure\\Filesystem\\FileMenuRepository',
    'MenuMania\\FreeCore\\Infrastructure\\Filesystem\\FileMediaStorage',
    'MenuMania\\FreeCore\\Infrastructure\\Filesystem\\FileMenuBackupManager',
];

foreach ($coreClasses as $class) {
    if (!class_exists($class)) {
        throw new RuntimeException('Pinned Core class failed to autoload: ' . $class);
    }
}

echo "Pinned MenuMania Core package autoload integration passed.\n";
