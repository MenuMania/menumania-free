<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\FreeCore\Updater\Contract\WriteQuiescenceController;
use RuntimeException;

final class FileWriteQuiescenceController implements WriteQuiescenceController
{
    private string $lockPath;
    /** @var resource|null */
    private $exclusiveHandle = null;
    /** @var resource|null */
    private $requestHandle = null;

    public function __construct(string $privateControlDirectory)
    {
        $stat = @lstat($privateControlDirectory);
        $real = realpath($privateControlDirectory);
        if (
            $stat === false
            || (($stat['mode'] & 0170000) !== 0040000)
            || is_link($privateControlDirectory)
            || $real === false
            || (($stat['mode'] & 0700) !== 0700)
            || (($stat['mode'] & 0077) !== 0)
            || (($stat['mode'] & 07000) !== 0)
        ) {
            throw new RuntimeException('The private maintenance directory is unsafe.');
        }

        $this->lockPath = $real . DIRECTORY_SEPARATOR . 'write-quiescence.lock';
    }

    public function blockAndDrain(): void
    {
        if (is_resource($this->exclusiveHandle)) {
            return;
        }
        if (is_resource($this->requestHandle)) {
            throw new RuntimeException('A request lock cannot be upgraded to maintenance lock.');
        }

        $handle = $this->openLockFile();
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Unable to acquire the maintenance lock.');
        }
        $this->exclusiveHandle = $handle;
    }

    public function resume(): void
    {
        if (!is_resource($this->exclusiveHandle)) {
            return;
        }

        $handle = $this->exclusiveHandle;
        $this->exclusiveHandle = null;
        if (!flock($handle, LOCK_UN)) {
            fclose($handle);
            throw new RuntimeException('Unable to release the maintenance lock.');
        }
        fclose($handle);
    }

    public function acquireRequestLock(): bool
    {
        if (is_resource($this->requestHandle) || is_resource($this->exclusiveHandle)) {
            return false;
        }

        $handle = $this->openLockFile();
        if (!flock($handle, LOCK_SH | LOCK_NB)) {
            fclose($handle);
            return false;
        }
        $this->requestHandle = $handle;
        return true;
    }

    public function releaseRequestLock(): void
    {
        if (!is_resource($this->requestHandle)) {
            return;
        }

        $handle = $this->requestHandle;
        $this->requestHandle = null;
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** @return resource */
    private function openLockFile()
    {
        clearstatcache(true, $this->lockPath);
        if (is_link($this->lockPath)) {
            throw new RuntimeException('The maintenance lock path is unsafe.');
        }

        $handle = @fopen($this->lockPath, 'c+b');
        if ($handle === false) {
            throw new RuntimeException('Unable to open the maintenance lock.');
        }

        $opened = fstat($handle);
        clearstatcache(true, $this->lockPath);
        $path = @lstat($this->lockPath);
        if (
            $opened === false
            || $path === false
            || (($opened['mode'] & 0170000) !== 0100000)
            || (($path['mode'] & 0170000) !== 0100000)
            || $opened['dev'] !== $path['dev']
            || $opened['ino'] !== $path['ino']
            || $opened['nlink'] !== 1
            || $path['nlink'] !== 1
            || is_link($this->lockPath)
            || !@chmod($this->lockPath, 0600)
        ) {
            fclose($handle);
            throw new RuntimeException('The maintenance lock file is unsafe.');
        }

        return $handle;
    }
}
