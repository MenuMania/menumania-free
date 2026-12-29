<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\FreeCore\Updater\Infrastructure\Filesystem\FileReleaseManager;
use RuntimeException;

/**
 * Stable front-controller helpers for resolving immutable active releases.
 *
 * The resolver is read-only: it never provisions directories or changes the
 * active pointer. Update execution remains a separate, disabled capability.
 */
final class ActiveReleaseBootstrap
{
    private const ASSET_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];

    public static function dataDirectoryFromEnvironment(string $projectRoot): string
    {
        $configured = getenv('MENUMANIA_DATA_DIR');
        $path = is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'var';

        if (!self::isAbsolutePath($path)) {
            throw new RuntimeException('The configured data directory must be an absolute path.');
        }

        return rtrim($path, DIRECTORY_SEPARATOR) === ''
            ? DIRECTORY_SEPARATOR
            : rtrim($path, DIRECTORY_SEPARATOR);
    }

    /**
     * Return the active release path, or null while the installation is still
     * running from its original flat layout.
     */
    public static function resolve(string $dataDirectory, string $publicDirectory): ?string
    {
        $public = self::assertDirectory($publicDirectory, null, false);
        clearstatcache(true, $dataDirectory);
        $dataStat = @lstat($dataDirectory);
        if ($dataStat === false) {
            return null;
        }

        $real = realpath($dataDirectory);
        if ($real !== false && (self::isWithin($real, $public) || self::isWithin($public, $real))) {
            throw new RuntimeException('Updater state must remain separate from the public web root.');
        }

        // A fresh clone has no updater state, and Git cannot store the 0700 mode.
        // Nothing is resolved from the data directory then; the installer tightens it.
        clearstatcache(true, $dataDirectory . DIRECTORY_SEPARATOR . 'updater');
        if (@lstat($dataDirectory . DIRECTORY_SEPARATOR . 'updater') === false) {
            return null;
        }

        $data = self::assertDirectory($dataDirectory, null, true);
        if (self::isWithin($data, $public) || self::isWithin($public, $data)) {
            throw new RuntimeException('Updater state must remain separate from the public web root.');
        }

        $updaterPath = $data . DIRECTORY_SEPARATOR . 'updater';
        $updater = self::assertDirectory($updaterPath, $data, true);
        $releases = self::assertDirectory($updater . DIRECTORY_SEPARATOR . 'releases', $updater, true);
        $staging = self::assertDirectory($updater . DIRECTORY_SEPARATOR . 'staging', $updater, true);

        $manager = new FileReleaseManager(
            $releases,
            $staging,
            $updater . DIRECTORY_SEPARATOR . 'active'
        );

        return $manager->activeRelease();
    }

    public static function entryPoint(string $releaseDirectory): string
    {
        $release = realpath($releaseDirectory);
        if ($release === false || $release !== $releaseDirectory) {
            throw new RuntimeException('The active release path is not canonical.');
        }

        $public = self::assertDirectory(
            $release . DIRECTORY_SEPARATOR . 'public',
            $release,
            false
        );
        $entry = $public . DIRECTORY_SEPARATOR . 'index.php';
        clearstatcache(true, $entry);
        $stat = @lstat($entry);
        $real = realpath($entry);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0100000)
            || is_link($entry)
            || $real === false
            || $real !== $entry
        ) {
            throw new RuntimeException('The active release front controller is missing or unsafe.');
        }

        return $real;
    }

    /**
     * Resolve only a regular file beneath the active release's public assets,
     * or beneath the legacy public/assets directory before activation.
     */
    public static function assetFile(
        ?string $activeRelease,
        string $publicDirectory,
        string $relativePath
    ): ?string {
        if (
            $relativePath === ''
            || strpos($relativePath, "\0") !== false
            || strpos($relativePath, '\\') !== false
            || preg_match('#^[A-Za-z0-9._/-]+$#D', $relativePath) !== 1
        ) {
            return null;
        }

        $segments = explode('/', $relativePath);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        $extension = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));
        if (!isset(self::ASSET_TYPES[$extension])) {
            return null;
        }

        $assetDirectory = $activeRelease === null
            ? rtrim($publicDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'assets'
            : rtrim($activeRelease, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets';
        $base = self::assertDirectory($assetDirectory, null, false);
        $candidate = $base;
        foreach ($segments as $index => $segment) {
            $candidate .= DIRECTORY_SEPARATOR . $segment;
            clearstatcache(true, $candidate);
            $stat = @lstat($candidate);
            if ($stat === false || is_link($candidate)) {
                return null;
            }

            $isLast = $index === count($segments) - 1;
            $expectedType = $isLast ? 0100000 : 0040000;
            if (($stat['mode'] & 0170000) !== $expectedType) {
                return null;
            }
            $real = realpath($candidate);
            if ($real === false || $real !== $candidate) {
                return null;
            }
        }

        return $candidate;
    }

    public static function assetContentType(string $path): ?string
    {
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        return self::ASSET_TYPES[$extension] ?? null;
    }

    private static function assertDirectory(string $path, ?string $expectedParent, bool $private): string
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        $real = realpath($path);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0040000)
            || is_link($path)
            || $real === false
            || (($stat['mode'] & 07000) !== 0)
            || ($private && (($stat['mode'] & 0700) !== 0700))
            || ($private && (($stat['mode'] & 0077) !== 0))
            || (!$private && (($stat['mode'] & 0500) !== 0500))
            || (!$private && (($stat['mode'] & 0022) !== 0))
            || ($expectedParent !== null && dirname($real) !== $expectedParent)
        ) {
            throw new RuntimeException('A configured release bootstrap directory is unsafe.');
        }

        return $real;
    }

    private static function isWithin(string $path, string $directory): bool
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        if ($directory === '') {
            $directory = DIRECTORY_SEPARATOR;
        }
        $prefix = $directory === DIRECTORY_SEPARATOR
            ? DIRECTORY_SEPARATOR
            : $directory . DIRECTORY_SEPARATOR;

        return $path === $directory || strpos($path, $prefix) === 0;
    }

    private static function isAbsolutePath(string $path): bool
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return isset($path[0]) && $path[0] === '/';
        }

        $drivePath = strlen($path) >= 3
            && ctype_alpha($path[0])
            && $path[1] === ':'
            && ($path[2] === '\\' || $path[2] === '/');
        $uncPath = strlen($path) >= 2 && $path[0] === '\\' && $path[1] === '\\';

        return $drivePath || $uncPath;
    }
}
