<?php

declare(strict_types=1);

use MenuMania\Free\Host\MenuServices;

require dirname(__DIR__) . '/bootstrap.php';

function menuServicesAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-services-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('Unable to create the service test directory.');
}
$menuId = bin2hex(random_bytes(16));

try {
    file_put_contents($directory . DIRECTORY_SEPARATOR . 'admin.json', json_encode([
        'schema_version' => 1,
        'username' => 'cafe_admin',
        'password_hash' => password_hash('long-test-password-123', PASSWORD_DEFAULT),
        'menu_id' => $menuId,
    ], JSON_THROW_ON_ERROR));
    chmod($directory . DIRECTORY_SEPARATOR . 'admin.json', 0600);

    $services = new MenuServices($directory);
    $menu = $services->queries()->getMenu($menuId);
    menuServicesAssertSame($menuId, $menu->id(), 'The service should initialize the menu from the installation identifier.');
    menuServicesAssertSame('منوی کافه', $menu->title(), 'The initial menu should have a safe default title.');
    menuServicesAssertSame([], $menu->categories(), 'The initial menu should be empty.');

    $category = $services->management()->addCategory($menuId, 'نوشیدنی');
    $item = $services->management()->addMenuItem($menuId, $category->id(), 'چای', 45000, null, true, null);
    $snapshot = $services->queries()->getMenu($menuId);
    menuServicesAssertSame(1, count($snapshot->categories()), 'Core category changes should persist through the shared repository.');
    menuServicesAssertSame($category->id(), $snapshot->categories()[0]->id(), 'The created category should be returned by Core queries.');
    menuServicesAssertSame($item->id(), $snapshot->categories()[0]->items()[0]->id(), 'The created item should be returned by Core queries.');
    menuServicesAssertSame(45000, $snapshot->categories()[0]->items()[0]->priceToman(), 'The integer Toman price should be preserved.');

    $reopened = new MenuServices($directory);
    menuServicesAssertSame(1, count($reopened->queries()->getMenu($menuId)->categories()), 'Menu data should survive service reconstruction.');

    $invalidDirectory = $directory . DIRECTORY_SEPARATOR . 'invalid';
    mkdir($invalidDirectory, 0700);
    file_put_contents($invalidDirectory . DIRECTORY_SEPARATOR . 'admin.json', '{"schema_version":1,"username":"cafe_admin"}');
    $failedClosed = false;
    try {
        new MenuServices($invalidDirectory);
    } catch (RuntimeException $exception) {
        $failedClosed = true;
    }
    menuServicesAssertSame(true, $failedClosed, 'An installation without a menu identifier must fail closed.');
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

echo "Menu services tests passed.\n";
