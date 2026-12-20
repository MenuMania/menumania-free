<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\FreeCore\Application\MenuManagement;
use MenuMania\FreeCore\Application\MenuQueries;
use MenuMania\FreeCore\Application\MediaRetentionCleanup;
use MenuMania\FreeCore\Infrastructure\Filesystem\FileMediaStorage;
use MenuMania\FreeCore\Infrastructure\Filesystem\FileMenuBackupManager;
use MenuMania\FreeCore\Contract\MenuConcurrencyException;
use MenuMania\FreeCore\Domain\Menu;
use MenuMania\FreeCore\Infrastructure\Filesystem\FileMenuRepository;
use RuntimeException;

final class MenuServices
{
    private string $menuId;
    private FileMenuRepository $repository;
    private MenuManagement $management;
    private MenuQueries $queries;
    private FileMediaStorage $mediaStorage;
    private FileMenuBackupManager $backupManager;
    private FileMenuBackupCatalog $backupCatalog;

    public function __construct(string $dataDirectory)
    {
        $dataDirectory = rtrim($dataDirectory, DIRECTORY_SEPARATOR);
        if ($dataDirectory === '' || is_link($dataDirectory) || !is_dir($dataDirectory)) {
            throw new RuntimeException('The private installation directory is unavailable.');
        }

        $adminPath = $dataDirectory . DIRECTORY_SEPARATOR . 'admin.json';
        if (is_link($adminPath) || !is_file($adminPath) || !is_readable($adminPath)) {
            throw new RuntimeException('The installation record is unavailable.');
        }
        $size = filesize($adminPath);
        if ($size === false || $size < 2 || $size > 16384) {
            throw new RuntimeException('The installation record is invalid.');
        }
        $contents = file_get_contents($adminPath);
        if (!is_string($contents)) {
            throw new RuntimeException('The installation record cannot be read.');
        }
        try {
            $record = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('The installation record is invalid.');
        }
        $menuId = is_array($record) ? ($record['menu_id'] ?? null) : null;
        if (!is_string($menuId) || preg_match('/^[a-f0-9]{32}$/D', $menuId) !== 1) {
            throw new RuntimeException('The installation has no valid Core menu identifier.');
        }

        $menusDirectory = $dataDirectory . DIRECTORY_SEPARATOR . 'menus';
        if (is_link($menusDirectory)) {
            throw new RuntimeException('The menu storage directory must not be a symbolic link.');
        }
        if (!is_dir($menusDirectory) && !@mkdir($menusDirectory, 0700)) {
            throw new RuntimeException('The menu storage directory could not be created.');
        }
        if (!is_dir($menusDirectory) || !@chmod($menusDirectory, 0700)) {
            throw new RuntimeException('The menu storage directory is not safely writable.');
        }

        $repository = new FileMenuRepository($menusDirectory);
        if ($repository->findById($menuId) === null) {
            try {
                $repository->save(new Menu($menuId, 'منوی کافه'), null);
            } catch (MenuConcurrencyException $exception) {
                // A concurrent first request may have created the same menu.
                if ($repository->findById($menuId) === null) {
                    throw new RuntimeException('The initial Core menu could not be created.');
                }
            }
        }

        $mediaDirectory = $dataDirectory . DIRECTORY_SEPARATOR . 'media';
        if (is_link($mediaDirectory)) {
            throw new RuntimeException('The media storage directory must not be a symbolic link.');
        }
        if (!is_dir($mediaDirectory) && !@mkdir($mediaDirectory, 0700)) {
            throw new RuntimeException('The media storage directory could not be created.');
        }
        if (!is_dir($mediaDirectory) || !@chmod($mediaDirectory, 0700)) {
            throw new RuntimeException('The media storage directory is not safely writable.');
        }

        $backupDirectory = $dataDirectory . DIRECTORY_SEPARATOR . 'backups';
        if (is_link($backupDirectory)) {
            throw new RuntimeException('The backup directory must not be a symbolic link.');
        }
        if (!is_dir($backupDirectory) && !@mkdir($backupDirectory, 0700)) {
            throw new RuntimeException('The backup directory could not be created.');
        }
        $realDataDirectory = realpath($dataDirectory);
        $realBackupDirectory = realpath($backupDirectory);
        if (
            $realDataDirectory === false
            || $realBackupDirectory === false
            || dirname($realBackupDirectory) !== $realDataDirectory
            || !@chmod($realBackupDirectory, 0700)
            || !is_writable($realBackupDirectory)
        ) {
            throw new RuntimeException('The backup directory is not safely provisioned.');
        }

        $ids = new RandomIdGenerator();
        $clock = new SystemClock();
        $mediaStorage = new FileMediaStorage(
            $mediaDirectory,
            $ids,
            5 * 1024 * 1024,
            ['image/jpeg', 'image/png', 'image/webp'],
            $repository,
            $clock
        );
        $this->menuId = $menuId;
        $this->repository = $repository;
        $this->management = new MenuManagement($repository, $ids);
        $this->queries = new MenuQueries($repository);
        $this->mediaStorage = $mediaStorage;
        $this->backupManager = new FileMenuBackupManager($repository, $ids, $realBackupDirectory);
        $this->backupCatalog = new FileMenuBackupCatalog($realBackupDirectory);
    }

    public function menuId(): string
    {
        return $this->menuId;
    }

    public function management(): MenuManagement
    {
        return $this->management;
    }

    public function queries(): MenuQueries
    {
        return $this->queries;
    }

    public function mediaStorage(): FileMediaStorage
    {
        return $this->mediaStorage;
    }

    public function backupManager(): FileMenuBackupManager
    {
        return $this->backupManager;
    }

    public function backupCatalog(): FileMenuBackupCatalog
    {
        return $this->backupCatalog;
    }

    public function cleanupMedia(): int
    {
        return (new MediaRetentionCleanup($this->repository, $this->mediaStorage, new SystemClock()))->run();
    }
}
