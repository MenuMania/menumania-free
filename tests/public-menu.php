<?php

declare(strict_types=1);

use MenuMania\Free\Host\MenuServices;
use MenuMania\Free\Host\PublicMenuController;
use MenuMania\Free\Http\Request;

require dirname(__DIR__) . '/bootstrap.php';

function publicMenuAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-public-menu-' . bin2hex(random_bytes(6));
mkdir($directory, 0700, true);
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
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jg8sAAAAASUVORK5CYII=', true);
    if (!is_string($png)) {
        throw new RuntimeException('The PNG test fixture is invalid.');
    }
    $mediaReference = $services->mediaStorage()->store($png, 'image/png');
    $activeCategory = $services->management()->addCategory($menuId, 'نوشیدنی');
    $activeItem = $services->management()->addMenuItem($menuId, $activeCategory->id(), 'چای', 45000, null, false, $mediaReference);
    $inactiveItem = $services->management()->addMenuItem($menuId, $activeCategory->id(), 'آیتم پنهان', 1000, null, true, null);
    $services->management()->deactivateMenuItem($menuId, $inactiveItem->id());

    $inactiveCategory = $services->management()->addCategory($menuId, 'داخلی');
    $services->management()->addMenuItem($menuId, $inactiveCategory->id(), 'مخفی', 1000, null, true, null);
    $services->management()->deactivateCategory($menuId, $inactiveCategory->id());

    $controller = new PublicMenuController($services);
    $response = $controller->document(Request::fromUri('GET', '/cafe/menu.json', '/cafe/index.php'));
    publicMenuAssertSame(200, $response->status(), 'Public menu should be readable without an admin session.');

    $document = json_decode($response->body(), true, 32, JSON_THROW_ON_ERROR);
    publicMenuAssertSame(1, $document['schemaVersion'], 'Public menu should use the Core guest schema version.');
    publicMenuAssertSame(1, count($document['menu']['categories']), 'Inactive categories must not be exposed.');
    publicMenuAssertSame(1, count($document['menu']['categories'][0]['items']), 'Inactive menu items must not be exposed.');
    publicMenuAssertSame($activeItem->id(), $document['menu']['categories'][0]['items'][0]['id'], 'The active item should be exposed.');
    publicMenuAssertSame(false, $document['menu']['categories'][0]['items'][0]['available'], 'Unavailable active items should remain visible as unavailable.');
    publicMenuAssertSame('/cafe/media?ref=' . $mediaReference, $document['menu']['categories'][0]['items'][0]['imageUrl'], 'Public media URL should preserve the installation base path.');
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

echo "Public menu tests passed.\n";
