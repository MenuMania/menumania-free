<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use JsonException;
use MenuMania\\FreeCore\\Infrastructure\\Filesystem\\FileMenuRepository;
use MenuMania\\FreeCore\\Updater\\Contract\\DataSchemaVersionProvider;
use RuntimeException;
use Throwable;

/**
 * Read-only schema inventory for the single menu owned by this installation.
 *
 * The Core repository remains the authority for decoding and validating the
 * aggregate. This adapter only reads its persisted envelope version while
 * holding the same per-menu shared lock used by Core writers.
 */
final class SelfHostDataSchemaVersionProvider implements DataSchemaVersionProvider
{
    private string $dataDirectory;

    public function __construct(string $dataDirectory)
    {
        $stat = @lstat($dataDirectory);
        $real = realpath($dataDirectory);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0040000)
            || is_link($dataDirectory)
            || $real === false
            || (($stat['mode'] & 0077) !== 0)
        ) {
            throw new RuntimeException('The private installation directory is unsafe.');
        }
        $this->dataDirectory = rtrim($real, DIRECTORY_SEPARATOR);
    }

    public function currentVersions(): array
    {
        $menuId = $this->readInstalledMenuId();
        $menusDirectory = $this->dataDirectory . DIRECTORY_SEPARATOR . 'menus';
        $this->assertPrivateDirectory($menusDirectory);

        $identity = hash('sha256', $menuId);
        $lockPath = $menusDirectory . DIRECTORY_SEPARATOR . $identity . '.lock';
        $menuPath = $menusDirectory . DIRECTORY_SEPARATOR . $identity . '.json';

        $lock = $this->openPrivateFile($lockPath, 0600);
        try {
            if (!flock($lock, LOCK_SH)) {
                throw new RuntimeException('The menu schema lock could not be acquired.');
            }

            $menu = $this->openPrivateFile($menuPath, 0600);
            try {
                $stat = fstat($menu);
                if ($stat === false || $stat['size'] < 2 || $stat['size'] > 16777216) {
                    throw new RuntimeException('The stored menu envelope has an invalid size.');
                }
                $contents = stream_get_contents($menu);
                if (!is_string($contents)) {
                    throw new RuntimeException('The stored menu envelope could not be read.');
                }
            } finally {
                fclose($menu);
            }

            try {
                $document = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new RuntimeException('The stored menu envelope is invalid.', 0, $exception);
            }

            if (!is_array($document) || !isset($document['schema_version'], $document['menu'])) {
                throw new RuntimeException('The stored menu envelope schema is unsupported.');
            }
            $version = $document['schema_version'];
            if (!is_int($version) || !in_array($version, [1, 2], true)) {
                throw new RuntimeException('The stored menu schema version is unsupported.');
            }
            $expectedKeys = $version === 1
                ? ['schema_version', 'menu']
                : ['schema_version', 'revision', 'menu'];
            $actualKeys = array_keys($document);
            sort($expectedKeys);
            sort($actualKeys);
            if ($actualKeys !== $expectedKeys) {
                throw new RuntimeException('The stored menu envelope fields are invalid.');
            }
            if (
                $version === 2
                && (!is_int($document['revision']) || $document['revision'] < 1)
            ) {
                throw new RuntimeException('The stored menu revision is invalid.');
            }
            if (
                !is_array($document['menu'])
                || !isset($document['menu']['id'])
                || $document['menu']['id'] !== $menuId
            ) {
                throw new RuntimeException('The stored menu identity does not match the installation.');
            }

            // Delegate full aggregate validation to the pinned Core implementation.
            $repository = new FileMenuRepository($menusDirectory);
            if ($repository->findById($menuId) === null) {
                throw new RuntimeException('The installed menu aggregate is missing.');
            }

            return ['menu' => $version];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function verifyVersions(array $expectedVersions): void
    {
        if (
            array_keys($expectedVersions) !== ['menu']
            || !is_int($expectedVersions['menu'])
            || $expectedVersions['menu'] < 1
        ) {
            throw new RuntimeException('The requested data-schema resource inventory is unsupported.');
        }

        if ($this->currentVersions() !== $expectedVersions) {
            throw new RuntimeException('The installed menu schema does not match the expected version.');
        }
    }

    private function readInstalledMenuId(): string
    {
        $path = $this->dataDirectory . DIRECTORY_SEPARATOR . 'admin.json';
        $stream = $this->openPrivateFile($path, 0600);
        try {
            $stat = fstat($stream);
            if ($stat === false || $stat['size'] < 2 || $stat['size'] > 16384) {
                throw new RuntimeException('The installation record has an invalid size.');
            }
            $contents = stream_get_contents($stream);
            if (!is_string($contents)) {
                throw new RuntimeException('The installation record could not be read.');
            }
        } finally {
            fclose($stream);
        }

        try {
            $record = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The installation record is invalid.', 0, $exception);
        }

        $menuId = is_array($record) ? ($record['menu_id'] ?? null) : null;
        if (!is_string($menuId) || preg_match('/^[a-f0-9]{32}$/D', $menuId) !== 1) {
            throw new RuntimeException('The installation record has no valid menu identifier.');
        }

        return $menuId;
    }

    /** @return resource */
    private function openPrivateFile(string $path, int $permissions)
    {
        clearstatcache(true, $path);
        $before = @lstat($path);
        if (
            $before === false
            || is_link($path)
            || (($before['mode'] & 0170000) !== 0100000)
            || (($before['mode'] & 0777) !== $permissions)
            || $before['nlink'] !== 1
        ) {
            throw new RuntimeException('A private schema inventory file is missing or unsafe.');
        }

        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('A private schema inventory file could not be opened.');
        }
        $opened = fstat($stream);
        $after = @lstat($path);
        if (
            $opened === false
            || $after === false
            || (($opened['mode'] & 0170000) !== 0100000)
            || (($opened['mode'] & 0777) !== $permissions)
            || $opened['nlink'] !== 1
            || $after['nlink'] !== 1
            || $opened['ino'] !== $before['ino']
            || $opened['dev'] !== $before['dev']
            || $opened['ino'] !== $after['ino']
            || $opened['dev'] !== $after['dev']
        ) {
            fclose($stream);
            throw new RuntimeException('A private schema inventory file changed while opening.');
        }

        return $stream;
    }

    private function assertPrivateDirectory(string $path): void
    {
        $stat = @lstat($path);
        $real = realpath($path);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0040000)
            || is_link($path)
            || $real === false
            || dirname($real) !== $this->dataDirectory
            || (($stat['mode'] & 0077) !== 0)
        ) {
            throw new RuntimeException('The menu data directory is unsafe.');
        }
    }
}
