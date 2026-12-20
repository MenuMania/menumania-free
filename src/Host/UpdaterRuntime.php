<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use MenuMania\\FreeCore\\Contract\\Clock;
use MenuMania\\FreeCore\\Updater\\Contract\\MaintenanceGate;
use MenuMania\\FreeCore\\Updater\\Contract\\PackageArchiveReader;
use MenuMania\\FreeCore\\Updater\\Contract\\ReleaseManager;
use MenuMania\\FreeCore\\Updater\\Contract\\UpdaterJournal;
use MenuMania\\FreeCore\\Updater\\Contract\\UpdaterLock;
use MenuMania\\FreeCore\\Updater\\PackageArchiveValidator;
use MenuMania\\FreeCore\\Updater\\SignedPackageManifestVerifier;

/**
 * Readiness-only composition of trusted Core updater primitives.
 *
 * This object deliberately does not expose UpdaterCoordinator, update(), or
 * recover(). Host migration/backup/schema/health adapters are not ready yet.
 */
final class UpdaterRuntime
{
    private SignedPackageManifestVerifier $manifestVerifier;
    private PackageArchiveReader $archiveReader;
    private PackageArchiveValidator $archiveValidator;
    private ReleaseManager $releaseManager;
    private UpdaterLock $lock;
    private MaintenanceGate $maintenanceGate;
    private UpdaterJournal $journal;
    private Clock $clock;

    public function __construct(
        SignedPackageManifestVerifier $manifestVerifier,
        PackageArchiveReader $archiveReader,
        PackageArchiveValidator $archiveValidator,
        ReleaseManager $releaseManager,
        UpdaterLock $lock,
        MaintenanceGate $maintenanceGate,
        UpdaterJournal $journal,
        Clock $clock
    ) {
        $this->manifestVerifier = $manifestVerifier;
        $this->archiveReader = $archiveReader;
        $this->archiveValidator = $archiveValidator;
        $this->releaseManager = $releaseManager;
        $this->lock = $lock;
        $this->maintenanceGate = $maintenanceGate;
        $this->journal = $journal;
        $this->clock = $clock;
    }

    public function manifestVerifier(): SignedPackageManifestVerifier
    {
        return $this->manifestVerifier;
    }

    public function archiveReader(): PackageArchiveReader
    {
        return $this->archiveReader;
    }

    public function archiveValidator(): PackageArchiveValidator
    {
        return $this->archiveValidator;
    }

    public function releaseManager(): ReleaseManager
    {
        return $this->releaseManager;
    }

    public function lock(): UpdaterLock
    {
        return $this->lock;
    }

    public function maintenanceGate(): MaintenanceGate
    {
        return $this->maintenanceGate;
    }

    public function journal(): UpdaterJournal
    {
        return $this->journal;
    }

    public function clock(): Clock
    {
        return $this->clock;
    }
}
