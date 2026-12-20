<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\FreeCore\Contract\Clock;
use MenuMania\FreeCore\Infrastructure\Filesystem\SystemClock;
use MenuMania\FreeCore\Updater\Infrastructure\Filesystem\FileMaintenanceGate;
use RuntimeException;

final class MaintenanceRuntime
{
    public static function fromDataDirectory(string $dataDirectory): MaintenanceWriteGuard
    {
        $dataStat = @lstat($dataDirectory);
        $realDataDirectory = realpath($dataDirectory);
        if (
            $dataStat === false
            || (($dataStat['mode'] & 0170000) !== 0040000)
            || is_link($dataDirectory)
            || $realDataDirectory === false
            || (($dataStat['mode'] & 0077) !== 0)
            || (($dataStat['mode'] & 07000) !== 0)
        ) {
            throw new RuntimeException('The private data directory is unsafe.');
        }

        $controlDirectory = $realDataDirectory . DIRECTORY_SEPARATOR . 'updater-control';
        clearstatcache(true, $controlDirectory);
        if (is_link($controlDirectory)) {
            throw new RuntimeException('The maintenance control directory must not be a symbolic link.');
        }
        if (!is_dir($controlDirectory) && !@mkdir($controlDirectory, 0700)) {
            throw new RuntimeException('The maintenance control directory could not be created.');
        }

        $controlStat = @lstat($controlDirectory);
        $realControlDirectory = realpath($controlDirectory);
        if (
            $controlStat === false
            || (($controlStat['mode'] & 0170000) !== 0040000)
            || is_link($controlDirectory)
            || $realControlDirectory === false
            || dirname($realControlDirectory) !== $realDataDirectory
            || (($controlStat['mode'] & 0077) !== 0)
            || (($controlStat['mode'] & 07000) !== 0)
            || !@chmod($realControlDirectory, 0700)
        ) {
            throw new RuntimeException('The maintenance control directory is unsafe.');
        }

        $quiescence = new FileWriteQuiescenceController($realControlDirectory);
        $gate = new FileMaintenanceGate($realControlDirectory, new SystemClock(), $quiescence);

        return new MaintenanceWriteGuard($gate, $quiescence);
    }
}
