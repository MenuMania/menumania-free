<?php

declare(strict_types=1);

use MenuMania\Free\Host\UpdaterLayout;
use MenuMania\Free\Host\UpdaterRuntimeFactory;
use MenuMania\FreeCore\Updater\Contract\MaintenanceGate;
use MenuMania\FreeCore\Updater\Contract\PackageArchiveReader;
use MenuMania\FreeCore\Updater\Contract\ReleaseManager;
use MenuMania\FreeCore\Updater\Contract\UpdaterJournal;
use MenuMania\FreeCore\Updater\Contract\UpdaterLock;
use MenuMania\FreeCore\Updater\Infrastructure\Filesystem\FileMaintenanceGate;
use MenuMania\FreeCore\Updater\Infrastructure\Filesystem\FileUpdaterJournal;
use MenuMania\FreeCore\Updater\Infrastructure\Filesystem\FileUpdaterLock;
use MenuMania\FreeCore\Updater\Infrastructure\ZipPackageArchiveReader;
use MenuMania\FreeCore\Updater\PackageArchiveValidator;
use MenuMania\FreeCore\Updater\SignedPackageManifestVerifier;

require dirname(__DIR__) . '/bootstrap.php';

function updaterRuntimeAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function updaterRuntimeRemoveTree(string $directory): void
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

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-updater-runtime-' . bin2hex(random_bytes(6));
$public = $root . DIRECTORY_SEPARATOR . 'public';
$data = $root . DIRECTORY_SEPARATOR . 'private-data';
mkdir($public, 0700, true);
mkdir($data, 0700, true);

$previousKey = getenv('MENUMANIA_UPDATER_PUBLIC_KEY');
$keyPair = sodium_crypto_sign_keypair();
$publicKey = sodium_crypto_sign_publickey($keyPair);

try {
    $layout = UpdaterLayout::provision($data, $public);
    putenv('MENUMANIA_UPDATER_PUBLIC_KEY=' . base64_encode($publicKey));

    $runtime = UpdaterRuntimeFactory::fromEnvironment($layout);
    updaterRuntimeAssert($runtime->isReady(), 'The readiness-only runtime must report a completed dependency composition.');
    $publicMethods = array_values(array_diff(get_class_methods($runtime), ['__construct']));
    updaterRuntimeAssert($publicMethods === ['isReady'], 'The runtime must expose only its readiness signal, not mutation-capable dependencies.');

    $reflection = new ReflectionClass($runtime);
    $dependency = static function (string $name) use ($reflection, $runtime) {
        $property = $reflection->getProperty($name);
        $property->setAccessible(true);
        return $property->getValue($runtime);
    };
    updaterRuntimeAssert($dependency('manifestVerifier') instanceof SignedPackageManifestVerifier, 'The signed manifest verifier must be wired privately.');
    updaterRuntimeAssert($dependency('archiveReader') instanceof PackageArchiveReader && $dependency('archiveReader') instanceof ZipPackageArchiveReader, 'The bounded Core ZIP reader must be wired privately.');
    updaterRuntimeAssert($dependency('archiveValidator') instanceof PackageArchiveValidator, 'The Core archive validator must be wired privately.');
    updaterRuntimeAssert($dependency('releaseManager') instanceof ReleaseManager, 'The Core release manager must be wired privately.');
    updaterRuntimeAssert($dependency('lock') instanceof UpdaterLock && $dependency('lock') instanceof FileUpdaterLock, 'The Core file updater lock must be wired privately.');
    updaterRuntimeAssert($dependency('maintenanceGate') instanceof MaintenanceGate && $dependency('maintenanceGate') instanceof FileMaintenanceGate, 'The Core maintenance gate must be wired privately.');
    updaterRuntimeAssert($dependency('journal') instanceof UpdaterJournal && $dependency('journal') instanceof FileUpdaterJournal, 'The Core updater journal must be wired privately.');

    updaterRuntimeAssert(!method_exists($runtime, 'coordinator'), 'The readiness runtime must not expose the updater coordinator.');
    foreach (['lock', 'journal', 'maintenanceGate', 'releaseManager', 'archiveReader', 'archiveValidator', 'manifestVerifier', 'update', 'recover'] as $forbiddenMethod) {
        updaterRuntimeAssert(!method_exists($runtime, $forbiddenMethod), 'The runtime must not expose ' . $forbiddenMethod . '().');
    }

    $control = $layout->controlDirectory();
    updaterRuntimeAssert(!file_exists($control . DIRECTORY_SEPARATOR . 'updater.lock'), 'Runtime construction must not create a lock file.');
    updaterRuntimeAssert(!file_exists($control . DIRECTORY_SEPARATOR . 'updater-journal.json'), 'Runtime construction must not create a journal file.');
    updaterRuntimeAssert(!file_exists($control . DIRECTORY_SEPARATOR . 'maintenance.json'), 'Runtime construction must not create a maintenance marker.');
    $controlEntries = array_values(array_diff(scandir($control) ?: [], ['.', '..']));
    updaterRuntimeAssert($controlEntries === [], 'Runtime construction must not create updater-control files or package snapshots.');

    putenv('MENUMANIA_UPDATER_PUBLIC_KEY=invalid-base64!');
    $rejected = false;
    try {
        UpdaterRuntimeFactory::fromEnvironment($layout);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    updaterRuntimeAssert($rejected, 'An invalid trusted public key must fail closed.');

    putenv('MENUMANIA_UPDATER_PUBLIC_KEY=' . base64_encode('not-an-ed25519-key'));
    $rejected = false;
    try {
        UpdaterRuntimeFactory::fromEnvironment($layout);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    updaterRuntimeAssert($rejected, 'A Base64 value with the wrong key length must fail closed.');

    putenv('MENUMANIA_UPDATER_PUBLIC_KEY');
    $rejected = false;
    try {
        UpdaterRuntimeFactory::fromEnvironment($layout);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    updaterRuntimeAssert($rejected, 'A missing trusted public key must fail closed.');
} finally {
    if ($previousKey === false) {
        putenv('MENUMANIA_UPDATER_PUBLIC_KEY');
    } else {
        putenv('MENUMANIA_UPDATER_PUBLIC_KEY=' . $previousKey);
    }
    updaterRuntimeRemoveTree($root);
}

echo "Updater runtime tests passed.\n";
