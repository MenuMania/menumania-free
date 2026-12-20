<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$coreClasses = [
    MenuManiaFreeCoreApplicationMenuManagement::class,
    MenuManiaFreeCoreApplicationMenuQueries::class,
    MenuManiaFreeCoreInfrastructureFilesystemFileMenuRepository::class,
    MenuManiaFreeCoreInfrastructureFilesystemFileMediaStorage::class,
    MenuManiaFreeCoreInfrastructureFilesystemFileMenuBackupManager::class,
];

foreach ($coreClasses as $class) {
    if (!class_exists($class)) {
        throw new RuntimeException('Pinned Core class failed to autoload: ' . $class);
    }
}

echo "Pinned MenuMania Core package autoload integration passed.\n";
