<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use RuntimeException;
use Throwable;

/**
 * Stores opaque Core backup IDs so the host can discover backups without
 * interpreting or duplicating the Core backup format.
 */
final class FileMenuBackupCatalog
{
    private string $directory;

    public function __construct(string $directory)
    {
        if ($directory === '' || is_link($directory)) {
            throw new RuntimeException('The backup catalog directory is invalid.');
        }
        $resolved = realpath($directory);
        if ($resolved === false || !is_dir($resolved) || !is_writable($resolved)) {
            throw new RuntimeException('The backup catalog directory is unavailable.');
        }
        $this->directory = rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    public function register(string $backupId): void
    {
        $this->assertBackupId($backupId);
        $lock = $this->openLock();
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('The backup catalog could not be locked.');
            }
            $ids = $this->readIds();
            if (!in_array($backupId, $ids, true)) {
                $ids[] = $backupId;
                sort($ids, SORT_STRING);
                $this->writeIds($ids);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return string[] */
    public function backupIds(): array
    {
        $lock = $this->openLock();
        try {
            if (!flock($lock, LOCK_SH)) {
                throw new RuntimeException('The backup catalog could not be locked.');
            }
            return $this->readIds();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function assertBackupId(string $backupId): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $backupId) !== 1) {
            throw new RuntimeException('The backup identifier is invalid.');
        }
    }

    /** @return string[] */
    private function readIds(): array
    {
        $path = $this->path('catalog.json');
        clearstatcache(true, $path);
        if (!file_exists($path) && !is_link($path)) {
            return [];
        }
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('The backup catalog file is unsafe.');
        }

        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The backup catalog file is unavailable.');
        }
        try {
            $opened = fstat($stream);
            $named = @lstat($path);
            if (
                $opened === false || $named === false
                || (($opened['mode'] & 0170000) !== 0100000)
                || (($opened['mode'] & 0777) !== 0600)
                || (($named['mode'] & 0777) !== 0600)
                || $opened['nlink'] !== 1 || $named['nlink'] !== 1
                || $opened['ino'] !== $named['ino'] || $opened['dev'] !== $named['dev']
                || $opened['size'] > 1048576
            ) {
                throw new RuntimeException('The backup catalog file is unsafe.');
            }
            $contents = stream_get_contents($stream);
            if (!is_string($contents)) {
                throw new RuntimeException('The backup catalog file could not be read.');
            }
        } finally {
            fclose($stream);
        }

        try {
            $document = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($document) || array_keys($document) !== ['version', 'backup_ids']
                || $document['version'] !== 1 || !is_array($document['backup_ids'])
            ) {
                throw new RuntimeException('The backup catalog structure is invalid.');
            }
            $ids = [];
            foreach ($document['backup_ids'] as $id) {
                if (!is_string($id)) {
                    throw new RuntimeException('The backup catalog contains an invalid identifier.');
                }
                $this->assertBackupId($id);
                if (in_array($id, $ids, true)) {
                    throw new RuntimeException('The backup catalog contains duplicate identifiers.');
                }
                $ids[] = $id;
            }
            if ($ids !== array_values($ids)) {
                throw new RuntimeException('The backup catalog collection is invalid.');
            }
            return $ids;
        } catch (Throwable $exception) {
            if ($exception instanceof RuntimeException) {
                throw $exception;
            }
            throw new RuntimeException('The backup catalog is invalid.', 0, $exception);
        }
    }

    /** @param string[] $ids */
    private function writeIds(array $ids): void
    {
        $path = $this->path('catalog.json');
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('The backup catalog target is unsafe.');
        }

        $contents = json_encode(
            ['version' => 1, 'backup_ids' => $ids],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ) . "\n";
        $temporary = $this->path('.catalog-' . bin2hex(random_bytes(16)) . '.tmp');
        $stream = @fopen($temporary, 'xb');
        if ($stream === false) {
            throw new RuntimeException('A temporary backup catalog could not be created.');
        }

        try {
            if (!@chmod($temporary, 0600)) {
                throw new RuntimeException('The temporary backup catalog permissions could not be secured.');
            }
            $offset = 0;
            $length = strlen($contents);
            while ($offset < $length) {
                $written = fwrite($stream, substr($contents, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('The backup catalog could not be fully written.');
                }
                $offset += $written;
            }
            if (!fflush($stream)) {
                throw new RuntimeException('The backup catalog could not be flushed.');
            }
        } catch (Throwable $exception) {
            fclose($stream);
            @unlink($temporary);
            throw $exception;
        }
        fclose($stream);

        try {
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && !is_file($path))) {
                throw new RuntimeException('The backup catalog target became unsafe.');
            }
            if (!@rename($temporary, $path)) {
                throw new RuntimeException('The backup catalog could not be committed.');
            }
        } finally {
            if (file_exists($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /** @return resource */
    private function openLock()
    {
        $path = $this->path('catalog.lock');
        clearstatcache(true, $path);
        $existing = @lstat($path);
        if (is_link($path) || ($existing !== false && (
            (($existing['mode'] & 0170000) !== 0100000) || $existing['nlink'] !== 1
        ))) {
            throw new RuntimeException('The backup catalog lock is unsafe.');
        }

        $stream = @fopen($path, 'c+b');
        if ($stream === false) {
            throw new RuntimeException('The backup catalog lock is unavailable.');
        }
        $opened = fstat($stream);
        $named = @lstat($path);
        if (
            $opened === false || $named === false
            || (($opened['mode'] & 0170000) !== 0100000)
            || (($named['mode'] & 0170000) !== 0100000)
            || $opened['ino'] !== $named['ino'] || $opened['dev'] !== $named['dev']
            || $opened['nlink'] !== 1 || $named['nlink'] !== 1
        ) {
            fclose($stream);
            throw new RuntimeException('The backup catalog lock is unsafe.');
        }
        if (!@chmod($path, 0600)) {
            fclose($stream);
            throw new RuntimeException('The backup catalog lock permissions could not be secured.');
        }
        clearstatcache(true, $path);
        $secured = fstat($stream);
        $securedNamed = @lstat($path);
        if (
            $secured === false || $securedNamed === false
            || $secured['ino'] !== $opened['ino'] || $secured['dev'] !== $opened['dev']
            || $securedNamed['ino'] !== $opened['ino'] || $securedNamed['dev'] !== $opened['dev']
            || $secured['nlink'] !== 1 || $securedNamed['nlink'] !== 1
            || (($securedNamed['mode'] & 0777) !== 0600)
        ) {
            fclose($stream);
            throw new RuntimeException('The backup catalog lock changed unexpectedly.');
        }
        return $stream;
    }

    private function path(string $name): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . $name;
    }
}
