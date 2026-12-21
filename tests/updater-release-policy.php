<?php

declare(strict_types=1);

use MenuMania\Free\Host\SelfHostReleaseHealthChecker;
use MenuMania\Free\Host\UpdaterPackagePathPolicy;
use MenuMania\FreeCore\Updater\PackageArchiveEntry;
use MenuMania\FreeCore\Updater\PackageArchiveValidator;
use MenuMania\FreeCore\Updater\PackageManifest;
use MenuMania\FreeCore\Updater\UpdaterException;

require dirname(__DIR__) . '/bootstrap.php';

function updaterReleasePolicyAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function updaterReleasePolicyRejects(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (RuntimeException $exception) {
        return;
    }
    throw new RuntimeException($message);
}

function updaterReleasePolicyRemoveTree(string $directory): void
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

$prefixes = UpdaterPackagePathPolicy::allowedPathPrefixes();
updaterReleasePolicyAssert(
    $prefixes === ['public/', 'src/', 'vendor/'],
    'The release package allowlist must remain a fixed, narrow directory list.'
);

$sampleFiles = [
    'public/index.php' => '<?php',
    'src/bootstrap.php' => '<?php',
    'vendor/autoload.php' => '<?php',
];
$manifestFiles = [];
$archiveEntries = [];
foreach ($sampleFiles as $path => $contents) {
    $manifestFiles[] = [
        'path' => $path,
        'size' => strlen($contents),
        'sha256' => hash('sha256', $contents),
    ];
    $archiveEntries[] = new PackageArchiveEntry(
        $path,
        'file',
        strlen($contents),
        hash('sha256', $contents)
    );
}

$manifestJson = json_encode([
    'schema_version' => 1,
    'package_id' => 'self-host-release-policy-test',
    'source_version' => '0.0.2',
    'target_version' => '0.0.3',
    'min_php_version' => '8.0',
    'files' => $manifestFiles,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$manifest = PackageManifest::fromJson($manifestJson);
(new PackageArchiveValidator())->validate($manifest, $archiveEntries, $prefixes);

$forbiddenJson = json_encode([
    'schema_version' => 1,
    'package_id' => 'self-host-forbidden-path-test',
    'source_version' => '0.0.2',
    'target_version' => '0.0.3',
    'min_php_version' => '8.0',
    'files' => [[
        'path' => 'var/config.json',
        'size' => 1,
        'sha256' => hash('sha256', 'x'),
    ]],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$forbiddenManifest = PackageManifest::fromJson($forbiddenJson);
updaterReleasePolicyRejects(
    static function () use ($forbiddenManifest, $prefixes): void {
        (new PackageArchiveValidator())->validate(
            $forbiddenManifest,
            [new PackageArchiveEntry('var/config.json', 'file', 1, hash('sha256', 'x'))],
            $prefixes
        );
    },
    'Persistent host data must be rejected by the fixed release package allowlist.'
);

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-release-health-' . bin2hex(random_bytes(6));
$release = $root . DIRECTORY_SEPARATOR . 'releases' . DIRECTORY_SEPARATOR . '0.0.2';
foreach (['public', 'src/Host', 'src/Http', 'src/Install', 'src/Security', 'vendor'] as $directory) {
    mkdir($release . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $directory), 0700, true);
}
$requiredFiles = [
    'public/index.php',
    'src/bootstrap.php',
    'src/Host/MaintenanceRuntime.php',
    'src/Host/MenuServices.php',
    'src/Http/Request.php',
    'src/Http/Response.php',
    'src/Http/Router.php',
    'src/Install/Installer.php',
    'src/Security/AdminSession.php',
    'src/Security/LoginController.php',
    'vendor/autoload.php',
];
foreach ($requiredFiles as $path) {
    $file = $release . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    file_put_contents($file, '<?php');
    chmod($file, 0444);
}
chmod($release, 0555);
chmod(dirname($release), 0555);
chmod(dirname(dirname($release)), 0555);

$checker = new SelfHostReleaseHealthChecker();
try {
    $checker->verify($release, '0.0.2');

    updaterReleasePolicyRejects(
        static function () use ($checker, $release): void {
            $checker->verify($release, '0.0.3');
        },
        'A release directory must match the exact expected version.'
    );

    $missingFile = $release . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    chmod($release, 0755);
    chmod(dirname($release), 0755);
    chmod(dirname(dirname($release)), 0755);
    unlink($missingFile);
    updaterReleasePolicyRejects(
        static function () use ($checker, $release): void {
            $checker->verify($release, '0.0.2');
        },
        'A release missing its Composer autoloader must fail health verification.'
    );
} finally {
    chmod(dirname(dirname($release)), 0700);
    chmod(dirname($release), 0700);
    chmod($release, 0700);
    updaterReleasePolicyRemoveTree($root);
}

echo "Updater release policy tests passed.\n";
