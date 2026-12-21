<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use RuntimeException;
use MenuMania\\FreeCore\\Updater\\Infrastructure\\Filesystem\\FileMaintenanceGate;
use MenuMania\\FreeCore\\Updater\\Infrastructure\\Filesystem\\FileUpdaterJournal;
use MenuMania\\FreeCore\\Updater\\Infrastructure\\Filesystem\\FileUpdaterLock;
use MenuMania\\FreeCore\\Updater\\PackageArchiveValidator;
use MenuMania\\FreeCore\\Updater\\SignedPackageManifestVerifier;
use MenuMania\\FreeCore\\Updater\\SodiumEd25519SignatureVerifier;
use MenuMania\\FreeCore\\Updater\\Infrastructure\\ZipPackageArchiveReader;

/**
 * Builds the non-executable updater runtime from the existing private layout.
 *
 * No package is opened, no lock is acquired, no journal or maintenance marker
 * is written, and no active release pointer is created or changed.
 */
final class UpdaterRuntimeFactory
{
    public static function fromEnvironment(UpdaterLayout $layout): UpdaterRuntime
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP ZIP extension is required for updater package validation.');
        }

        $publicKey = TrustedUpdaterPublicKey::fromEnvironment();
        $clock = new SystemClock();
        $controlDirectory = $layout->controlDirectory();
        $quiescence = new FileWriteQuiescenceController($controlDirectory);

        $manifestVerifier = new SignedPackageManifestVerifier(
            new SodiumEd25519SignatureVerifier($publicKey)
        );

        return new UpdaterRuntime(
            $manifestVerifier,
            new ZipPackageArchiveReader($controlDirectory),
            new PackageArchiveValidator(),
            $layout->releaseManager(),
            new FileUpdaterLock($controlDirectory),
            new FileMaintenanceGate($controlDirectory, $clock, $quiescence),
            new FileUpdaterJournal($controlDirectory),
            new SelfHostReleaseHealthChecker(),
            new SelfHostDataSchemaVersionProvider($layout->dataDirectory()),
            UpdaterPackagePathPolicy::allowedPathPrefixes(),
            $clock
        );
    }
}
