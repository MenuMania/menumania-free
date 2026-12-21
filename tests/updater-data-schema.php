<?php

declare(strict_types=1);

use MenuMania\\Free\\Host\\SelfHostDataSchemaVersionProvider;
use MenuMania\\FreeCore\\Domain\\Menu;
use MenuMania\\FreeCore\\Infrastructure\\Filesystem\\FileMenuRepository;

require dirname(__DIR__) . '/bootstrap.php';

function updaterSchemaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function updaterSchemaRejects(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (RuntimeException $exception) {
        return;
    }
    throw new RuntimeException($message);
}

function updaterSchemaRemoveTree(string $directory): void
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

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-data-schema-' . bin2hex(random_bytes(6));
$data = $root . DIRECTORY_SEPARATOR . 'private-data';
$menus = $data . DIRECTORY_SEPARATOR . 'menus';
mkdir($menus, 0700, true);
chmod($data, 0700);
chmod($menus, 0700);

$menuId = bin2hex(random_bytes(16));
$adminPath = $data . DIRECTORY_SEPARATOR . 'admin.json';
file_put_contents($adminPath, json_encode(['menu_id' => $menuId], JSON_THROW_ON_ERROR));
chmod($adminPath, 0600);

$repository = new FileMenuRepository($menus);
$repository->save(new Menu($menuId, 'Test menu'), null);
$provider = new SelfHostDataSchemaVersionProvider($data);

try {
    updaterSchemaAssert(
        $provider->currentVersions() === ['menu' => 2],
        'The provider must report the current Core menu envelope schema.'
    );
    $provider->verifyVersions(['menu' => 2]);

    updaterSchemaRejects(
        static function () use ($provider): void {
            $provider->verifyVersions(['menu' => 1]);
        },
        'A mismatched schema version must be rejected.'
    );

    updaterSchemaRejects(
        static function () use ($provider): void {
            $provider->verifyVersions(['menu' => 2, 'media' => 1]);
        },
        'An undeclared resource must be rejected.'
    );

    $identity = hash('sha256', $menuId);
    $lockPath = $menus . DIRECTORY_SEPARATOR . $identity . '.lock';
    $hardLinkPath = $menus . DIRECTORY_SEPARATOR . 'unsafe-lock-link';
    updaterSchemaAssert(link($lockPath, $hardLinkPath), 'The hard-link test fixture could not be created.');
    try {
        updaterSchemaRejects(
            static function () use ($provider): void {
                $provider->currentVersions();
            },
            'A hard-linked Core menu lock must fail closed.'
        );
    } finally {
        unlink($hardLinkPath);
    }

    $menuPath = $menus . DIRECTORY_SEPARATOR . $identity . '.json';
    $invalid = json_encode([
        'schema_version' => 99,
        'revision' => 1,
        'menu' => ['id' => $menuId],
    ], JSON_THROW_ON_ERROR);
    file_put_contents($menuPath, $invalid);
    chmod($menuPath, 0600);
    updaterSchemaRejects(
        static function () use ($provider): void {
            $provider->currentVersions();
        },
        'An unsupported menu schema version must fail closed.'
    );
} finally {
    updaterSchemaRemoveTree($root);
}

echo "Updater data schema tests passed.\n";
