<?php

declare(strict_types=1);

use MenuMania\Free\Host\MenuServices;
use MenuMania\Free\Host\MerchantApiController;
use MenuMania\Free\Http\Request;
use MenuMania\Free\Security\AdminSession;

require dirname(__DIR__) . '/bootstrap.php';

function merchantApiAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-api-' . bin2hex(random_bytes(6));
$data = $root . DIRECTORY_SEPARATOR . 'private';
$sessions = $root . DIRECTORY_SEPARATOR . 'sessions';
mkdir($data, 0700, true);
mkdir($sessions, 0700, true);
$oldSavePath = session_save_path();
session_save_path($sessions);

try {
    $menuId = bin2hex(random_bytes(16));
    file_put_contents($data . DIRECTORY_SEPARATOR . 'admin.json', json_encode([
        'schema_version' => 1,
        'username' => 'cafe_admin',
        'password_hash' => password_hash('long-test-password-123', PASSWORD_DEFAULT),
        'menu_id' => $menuId,
    ], JSON_THROW_ON_ERROR));
    chmod($data . DIRECTORY_SEPARATOR . 'admin.json', 0600);

    $controller = new MerchantApiController(new MenuServices($data));
    $get = Request::fromUri('GET', '/cafe/api/merchant/menu', '/cafe/index.php');
    merchantApiAssertSame(401, $controller->getMenu($get)->status(), 'Merchant menu must reject unauthenticated access.');

    AdminSession::start('/cafe', true);
    AdminSession::login('cafe_admin');
    $snapshotResponse = $controller->getMenu($get);
    merchantApiAssertSame(200, $snapshotResponse->status(), 'Authenticated merchant menu should be readable.');
    $initial = json_decode($snapshotResponse->body(), true, 32, JSON_THROW_ON_ERROR);
    merchantApiAssertSame($menuId, $initial['id'], 'Merchant API should return the installation menu.');

    $post = Request::fromUri('POST', '/cafe/api/merchant/action', '/cafe/index.php');
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'invalid';
    merchantApiAssertSame(403, $controller->mutate($post, ['action' => 'create_category', 'title' => 'نوشیدنی'])->status(), 'Mutations must reject invalid CSRF tokens.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    $createdCategory = $controller->mutate($post, ['action' => 'create_category', 'title' => 'نوشیدنی']);
    merchantApiAssertSame(200, $createdCategory->status(), 'Valid category creation should succeed.');
    $categorySnapshot = json_decode($createdCategory->body(), true, 32, JSON_THROW_ON_ERROR);
    $categoryId = $categorySnapshot['menu']['categories'][0]['id'];

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    $createdItem = $controller->mutate($post, [
        'action' => 'create_menu_item',
        'categoryId' => $categoryId,
        'title' => 'چای',
        'priceToman' => 45000,
        'description' => null,
        'available' => true,
        'mediaReference' => null,
    ]);
    merchantApiAssertSame(200, $createdItem->status(), 'Valid menu item creation should succeed.');
    $itemSnapshot = json_decode($createdItem->body(), true, 32, JSON_THROW_ON_ERROR);
    merchantApiAssertSame(45000, $itemSnapshot['menu']['categories'][0]['items'][0]['priceToman'], 'The merchant API should preserve integer Toman prices.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    $invalidPrice = $controller->mutate($post, [
        'action' => 'create_menu_item',
        'categoryId' => $categoryId,
        'title' => 'قهوه',
        'priceToman' => -1,
        'description' => null,
        'available' => true,
        'mediaReference' => null,
    ]);
    merchantApiAssertSame(422, $invalidPrice->status(), 'Negative prices must be rejected.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    $unknown = $controller->mutate($post, ['action' => 'not-an-action']);
    merchantApiAssertSame(400, $unknown->status(), 'Unknown actions must be rejected.');

    AdminSession::logout();
    merchantApiAssertSame(401, $controller->getMenu($get)->status(), 'Merchant API must reject access after logout.');
    session_write_close();
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    session_save_path($oldSavePath);
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}

echo "Merchant API tests passed.\n";
