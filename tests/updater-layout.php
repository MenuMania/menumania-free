<?php

declare(strict_types=1);

use MenuMania\\Free\\Host\\UpdaterLayout;

require dirname(__DIR__) . '/bootstrap.php';

function updaterLayoutAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function updaterLayoutRemoveTree(string $directory): void
{
    if (!is_dir($directory) || is_link($directory)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() && !$entry->isLink()
            ? rmdir($entry->getPathname())
            : unlink($entry->getPathname());
    }
    rmdir($directory);
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-updater-layout-' . bin2hex(random_bytes(6));
$public = $root . DIRECTORY_SEPARATOR . 'public';
$data = $root . DIRECTORY_SEPARATOR . 'private-data';
mkdir($public, 0700, true);
mkdir($data, 0700, true);

try {
    $layout = UpdaterLayout::provision($data, $public);
    updaterLayoutAssert(is_dir($layout->releaseDirectory()), 'Release directory must be provisioned.');
    updaterLayoutAssert(is_dir($layout->stagingDirectory()), 'Staging directory must be provisioned.');
    updaterLayoutAssert(is_dir($layout->controlDirectory()), 'Control directory must be provisioned.');
    updaterLayoutAssert(!file_exists($layout->activePointer()) && !is_link($layout->activePointer()), 'Provisioning must not create an active release pointer.');
    $layout->assertAtomicPointerSupport();
    updaterLayoutAssert(!file_exists($layout->activePointer()) && !is_link($layout->activePointer()), 'Capability probing must not alter the active release pointer.');
    updaterLayoutAssert($layout->releaseManager()->activeRelease() === null, 'An uninstalled release layout must report no active release.');

    $invalidPointer = $layout->activePointer();
    file_put_contents($invalidPointer, 'not-a-link');
    $rejected = false;
    try {
        UpdaterLayout::provision($data, $public);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    updaterLayoutAssert($rejected, 'A regular file at the active pointer path must be rejected.');
    unlink($invalidPointer);

    $unsafeRoot = $root . DIRECTORY_SEPARATOR . 'unsafe';
    mkdir($unsafeRoot, 0700);
    $insidePublic = $public . DIRECTORY_SEPARATOR . 'private';
    mkdir($insidePublic, 0700);
    $rejected = false;
    try {
        UpdaterLayout::provision($insidePublic, $public);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    updaterLayoutAssert($rejected, 'A data directory inside the public web root must be rejected.');

    $linkData = $root . DIRECTORY_SEPARATOR . 'linked-data';
    symlink($data, $linkData);
    $rejected = false;
    try {
        UpdaterLayout::provision($linkData, $public);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    updaterLayoutAssert($rejected, 'A symbolic-link data directory must be rejected.');

} finally {
    updaterLayoutRemoveTree($root);
}

echo "Updater layout tests passed.\n";
