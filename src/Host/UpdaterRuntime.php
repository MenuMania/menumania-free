<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use MenuMania\\FreeCore\\Contract\\Clock;
use MenuMania\\FreeCore\\Updater\\Contract\\DataSchemaVersionProvider;
use MenuMania\\FreeCore\\Updater\\Contract\\MaintenanceGate;
use MenuMania\\FreeCore\\Updater\\Contract\\PackageArchiveReader;
use MenuMania\\FreeCore\\Updater\\Contract\\ReleaseManager;
use MenuMania\\FreeCore\\Updater\\Contract\\ReleaseHealthChecker;
use MenuMania\\FreeCore\\Updater\\Contract\\UpdaterJournal;
use MenuMania\\FreeCore\\Updater\\Contract\\UpdaterLock;
use MenuMania\\FreeCore\\Updater\\PackageArchiveValidator;
use MenuMania\\FreeCore\\Updater\\SignedPackageManifestVerifier;

/**
 * Readiness-only composition of trusted Core updater primitives.
 *
 * The dependencies stay private: this class intentionally exposes no lock,
 * journal, maintenance, release, archive, coordinator, update or recovery API.
 * The data-schema adapter is read-only and migration/backup adapters remain
 * unavailable, so no update or recovery operation can be constructed here.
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
    private ReleaseHealthChecker $healthChecker;
    private DataSchemaVersionProvider $dataSchemaVersions;
    private DataSchemaVersionProvider $dataSchemaVersions;
    /** @var string[] */
    private array $allowedPathPrefixes;
    private Clock $clock;

    public function __construct(
        SignedPackageManifestVerifier $manifestVerifier,
        PackageArchiveReader $archiveReader,
        PackageArchiveValidator $archiveValidator,
        ReleaseManager $releaseManager,
        UpdaterLock $lock,
        MaintenanceGate $maintenanceGate,
        UpdaterJournal $journal,
        ReleaseHealthChecker $healthChecker,
        DataSchemaVersionProvider $dataSchemaVersions,
        array $allowedPathPrefixes,
        Clock $clock
    ) {
        $this->manifestVerifier = $manifestVerifier;
        $this->archiveReader = $archiveReader;
        $this->archiveValidator = $archiveValidator;
        $this->releaseManager = $releaseManager;
        $this->lock = $lock;
        $this->maintenanceGate = $maintenanceGate;
        $this->journal = $journal;
        $this->healthChecker = $healthChecker;
        $this->dataSchemaVersions = $dataSchemaVersions;
        $this->allowedPathPrefixes = $allowedPathPrefixes;
        $this->clock = $clock;
    }

    /**
     * True only when the trusted, non-executable dependency graph was built.
     */
    public function isCompositionBuilt(): bool
    {
        return true;
    }
}
