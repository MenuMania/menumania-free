<?php

declare(strict_types=1);

use MenuMania\\Free\\Host\\MenuServices;
use MenuMania\\Free\\Install\\Installer;

require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This command is available only through CLI.\\n");
    exit(2);
}

try {
    $projectRoot = dirname(__DIR__);
    $installer = Installer::fromEnvironment($projectRoot, $projectRoot . DIRECTORY_SEPARATOR . 'public');
    $dataDirectory = $installer->ensureDirectory();
    if (!$installer->isInstalled()) {
        fwrite(STDERR, "MenuMania is not installed.\\n");
        exit(2);
    }

    $deleted = (new MenuServices($dataDirectory))->cleanupMedia();
    fwrite(STDOUT, (string) $deleted . PHP_EOL);
    exit(0);
} catch (Throwable $exception) {
    // Keep cron output useful without exposing filesystem paths or internals.
    fwrite(STDERR, "Media cleanup failed. Check the installation and private data directory.\\n");
    exit(1);
}
