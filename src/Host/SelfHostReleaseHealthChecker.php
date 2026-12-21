<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\FreeCore\Updater\Contract\ReleaseHealthChecker;
use RuntimeException;

/**
 * Read-only structural health check for an immutable Self-host release.
 *
 * This does not execute release code or access persistent cafe data.
 */
final class SelfHostReleaseHealthChecker implements ReleaseHealthChecker
{
    /** @var string[] */
    private const REQUIRED_FILES = [
        'public/index.php',
        'src/bootstrap.php',
        'src/Host/MaintenanceRuntime.php',
        'src/Host/MenuServices.php',
        'src/Http/Request.php',
        'src/Http/Response.php',
        'src/Http/Router.php',
        'src/Install/Installer.php',
        'src/Security/AdminSession.php',
        'src/Security/LoginController.php',
        'vendor/autoload.php',
    ];

    public function verify(string $releasePath, string $expectedVersion): void
    {
        if (
            preg_match(
                '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?$/D',
                $expectedVersion
            ) !== 1
        ) {
            throw new RuntimeException('The expected release version is invalid.');
        }

        clearstatcache(true, $releasePath);
        $releaseStat = @lstat($releasePath);
        $canonicalRelease = realpath($releasePath);
        if (
            $releaseStat === false
            || (($releaseStat['mode'] & 0170000) !== 0040000)
            || is_link($releasePath)
            || $canonicalRelease === false
            || $canonicalRelease !== $releasePath
            || basename($canonicalRelease) !== $expectedVersion
            || (($releaseStat['mode'] & 0022) !== 0)
        ) {
            throw new RuntimeException('The release directory is missing, writable or does not match the expected version.');
        }

        $releaseParent = dirname($canonicalRelease);
        clearstatcache(true, $releaseParent);
        $parentStat = @lstat($releaseParent);
        $canonicalParent = realpath($releaseParent);
        if (
            $parentStat === false
            || (($parentStat['mode'] & 0170000) !== 0040000)
            || is_link($releaseParent)
            || $canonicalParent === false
            || $canonicalParent !== $releaseParent
            || basename($canonicalParent) !== 'releases'
            || (($parentStat['mode'] & 0022) !== 0)
        ) {
            throw new RuntimeException('The release directory is outside the private versioned release area.');
        }

        foreach (['public', 'src', 'vendor'] as $directory) {
            $this->assertDirectory($canonicalRelease . DIRECTORY_SEPARATOR . $directory);
        }

        foreach (self::REQUIRED_FILES as $relativePath) {
            $this->assertRegularFile(
                $canonicalRelease . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath)
            );
        }
    }

    private function assertDirectory(string $path): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        $real = realpath($path);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0040000)
            || is_link($path)
            || $real === false
            || $real !== $path
            || (($stat['mode'] & 0022) !== 0)
        ) {
            throw new RuntimeException('A required release directory is missing or unsafe.');
        }
    }

    private function assertRegularFile(string $path): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        $real = realpath($path);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0100000)
            || is_link($path)
            || $real === false
            || $real !== $path
            || $stat['nlink'] !== 1
            || (($stat['mode'] & 0022) !== 0)
            || $stat['size'] < 1
        ) {
            throw new RuntimeException('A required release file is missing or unsafe.');
        }
    }
}
