<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use MenuMania\\FreeCore\\Updater\\Infrastructure\\Filesystem\\FileReleaseManager;
use RuntimeException;

/**
 * Provisions the private, versioned-release filesystem layout for the host.
 *
 * This class deliberately does not run updates or create the active pointer.
 */
final class UpdaterLayout
{
    private string $dataDirectory;
    private string $updaterDirectory;
    private string $releaseDirectory;
    private string $stagingDirectory;
    private string $controlDirectory;
    private string $activePointer;

    private function __construct(
        string $dataDirectory,
        string $updaterDirectory,
        string $releaseDirectory,
        string $stagingDirectory,
        string $controlDirectory,
        string $activePointer
    ) {
        $this->dataDirectory = $dataDirectory;
        $this->updaterDirectory = $updaterDirectory;
        $this->releaseDirectory = $releaseDirectory;
        $this->stagingDirectory = $stagingDirectory;
        $this->controlDirectory = $controlDirectory;
        $this->activePointer = $activePointer;
    }

    public static function provision(string $dataDirectory, string $publicDirectory): self
    {
        $data = self::assertPrivateDirectory($dataDirectory, false);
        $public = realpath($publicDirectory);
        if ($public === false || !is_dir($public) || is_link($publicDirectory)) {
            throw new RuntimeException('The public directory cannot be resolved safely.');
        }
        if (self::isWithin($data, $public) || self::isWithin($public, $data)) {
            throw new RuntimeException('Updater state and releases must be separate from the public web root.');
        }

        $updater = self::ensurePrivateChild($data, 'updater');
        $releases = self::ensurePrivateChild($updater, 'releases');
        $staging = self::ensurePrivateChild($updater, 'staging');
        $control = self::ensurePrivateChild($data, 'updater-control');
        $releaseStat = @stat($releases);
        $stagingStat = @stat($staging);
        if ($releaseStat === false || $stagingStat === false || $releaseStat['dev'] !== $stagingStat['dev']) {
            throw new RuntimeException('Release and staging directories must share one filesystem.');
        }

        $pointer = $updater . DIRECTORY_SEPARATOR . 'active';
        clearstatcache(true, $pointer);
        if (file_exists($pointer) || is_link($pointer)) {
            if (!is_link($pointer)) {
                throw new RuntimeException('The active release pointer must be a symbolic link.');
            }
            $target = realpath($pointer);
            if ($target === false || dirname($target) !== $releases || !is_dir($target)) {
                throw new RuntimeException('The active release pointer target is invalid.');
            }
        }

        return new self($data, $updater, $releases, $staging, $control, $pointer);
    }

    public function assertAtomicPointerSupport(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $firstRelease = $this->releaseDirectory . DIRECTORY_SEPARATOR . '.pointer-probe-a-' . $suffix;
        $secondRelease = $this->releaseDirectory . DIRECTORY_SEPARATOR . '.pointer-probe-b-' . $suffix;
        $temporaryPointer = $this->updaterDirectory . DIRECTORY_SEPARATOR . '.active-probe-' . $suffix;
        $probePointer = $this->updaterDirectory . DIRECTORY_SEPARATOR . '.active-probe-target-' . $suffix;

        try {
            if (!@mkdir($firstRelease, 0700) || !@mkdir($secondRelease, 0700)) {
                throw new RuntimeException('Temporary release capability probes could not be created.');
            }
            if (!@symlink($firstRelease, $temporaryPointer) || !@rename($temporaryPointer, $probePointer)) {
                throw new RuntimeException('The host does not support the required symbolic-link and rename operations.');
            }
            if (realpath($probePointer) !== realpath($firstRelease)) {
                throw new RuntimeException('The first atomic pointer probe did not resolve to its target.');
            }

            if (!@symlink($secondRelease, $temporaryPointer) || !@rename($temporaryPointer, $probePointer)) {
                throw new RuntimeException('The host cannot atomically replace the active release pointer.');
            }
            if (realpath($probePointer) !== realpath($secondRelease)) {
                throw new RuntimeException('The replacement pointer did not resolve to the expected release.');
            }
        } finally {
            if (is_link($temporaryPointer)) {
                @unlink($temporaryPointer);
            }
            if (is_link($probePointer)) {
                @unlink($probePointer);
            }
            if (is_dir($firstRelease) && !is_link($firstRelease)) {
                @rmdir($firstRelease);
            }
            if (is_dir($secondRelease) && !is_link($secondRelease)) {
                @rmdir($secondRelease);
            }
        }
    }

    public function releaseManager(): FileReleaseManager
    {
        return new FileReleaseManager($this->releaseDirectory, $this->stagingDirectory, $this->activePointer);
    }

    public function dataDirectory(): string
    {
        return $this->dataDirectory;
    }

    public function releaseDirectory(): string
    {
        return $this->releaseDirectory;
    }

    public function stagingDirectory(): string
    {
        return $this->stagingDirectory;
    }

    public function controlDirectory(): string
    {
        return $this->controlDirectory;
    }

    public function activePointer(): string
    {
        return $this->activePointer;
    }

    private static function assertPrivateDirectory(string $path, bool $directChild): string
    {
        $stat = @lstat($path);
        $real = realpath($path);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0040000)
            || is_link($path)
            || $real === false
            || (($stat['mode'] & 0077) !== 0)
            || (($stat['mode'] & 07000) !== 0)
        ) {
            throw new RuntimeException('A private updater directory is missing or unsafe.');
        }
        if ($directChild && dirname($real) === $real) {
            throw new RuntimeException('The updater directory layout is invalid.');
        }
        return $real;
    }

    private static function ensurePrivateChild(string $parent, string $name): string
    {
        $path = $parent . DIRECTORY_SEPARATOR . $name;
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw new RuntimeException('A private updater path must not be a symbolic link.');
        }
        if (!is_dir($path) && !@mkdir($path, 0700)) {
            throw new RuntimeException('A private updater directory could not be created.');
        }
        if (!@chmod($path, 0700)) {
            throw new RuntimeException('A private updater directory could not be secured.');
        }
        $real = self::assertPrivateDirectory($path, true);
        if (dirname($real) !== $parent) {
            throw new RuntimeException('A private updater directory has an unsafe location or permissions.');
        }
        clearstatcache(true, $real);
        $stat = @lstat($real);
        if ($stat === false || (($stat['mode'] & 0077) !== 0) || (($stat['mode'] & 0700) !== 0700)) {
            throw new RuntimeException('A private updater directory could not be secured.');
        }
        return $real;
    }

    private static function isWithin(string $path, string $directory): bool
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        return $path === $directory || strpos($path, $directory . DIRECTORY_SEPARATOR) === 0;
    }
}
