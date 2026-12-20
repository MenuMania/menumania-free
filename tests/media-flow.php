<?php

declare(strict_types=1);

use MenuMania\Free\Host\MenuServices;
use MenuMania\Free\Host\MediaUploadController;
use MenuMania\Free\Host\PublicMediaController;
use MenuMania\Free\Host\PublicMenuController;
use MenuMania\Free\Http\Request;
use MenuMania\Free\Security\AdminSession;

require dirname(__DIR__) . '/bootstrap.php';

function mediaFlowAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-media-flow-' . bin2hex(random_bytes(6));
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

    $services = new MenuServices($data);
    $controller = new MediaUploadController($services);
    $post = Request::fromUri('POST', '/cafe/api/merchant/media', '/cafe/index.php');
    AdminSession::start('/cafe', true);
    AdminSession::login('cafe_admin');

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jg8sAAAAASUVORK5CYII=', true);
    if (!is_string($png)) {
        throw new RuntimeException('The PNG test fixture is invalid.');
    }

    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'invalid';
    mediaFlowAssertSame(403, $controller->store($post, $png, 'image/png')->status(), 'Media upload must reject invalid CSRF.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    $upload = $controller->store($post, $png, 'image/png');
    mediaFlowAssertSame(201, $upload->status(), 'Valid image upload should succeed.');
    $uploaded = json_decode($upload->body(), true, 16, JSON_THROW_ON_ERROR);
    $reference = $uploaded['reference'];
    mediaFlowAssertSame(true, preg_match('/^[a-f0-9]{32}$/D', $reference) === 1, 'Media reference must be opaque and path-safe.');
    mediaFlowAssertSame('/cafe/media?ref=' . $reference, $uploaded['imageUrl'], 'Upload response must preserve installation base path.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    mediaFlowAssertSame(422, $controller->store($post, $png, 'image/svg+xml')->status(), 'Unsupported media types must be rejected.');

    $category = $services->management()->addCategory($menuId, 'نوشیدنی');
    $item = $services->management()->addMenuItem($menuId, $category->id(), 'چای', 45000, null, true, $reference);
    $publicMenu = (new PublicMenuController($services))->document(
        Request::fromUri('GET', '/cafe/menu.json', '/cafe/index.php')
    );
    mediaFlowAssertSame(200, $publicMenu->status(), 'Public menu should include the uploaded image URL.');
    $document = json_decode($publicMenu->body(), true, 32, JSON_THROW_ON_ERROR);
    mediaFlowAssertSame('/cafe/media?ref=' . $reference, $document['menu']['categories'][0]['items'][0]['imageUrl'], 'Guest image URL should preserve the installation base path.');

    $mediaController = new PublicMediaController($services);
    $mediaResponse = $mediaController->serve(
        Request::fromUri('GET', '/cafe/media?ref=' . $reference, '/cafe/index.php'),
        $reference
    );
    mediaFlowAssertSame(200, $mediaResponse->status(), 'An active menu image should be publicly served.');
    mediaFlowAssertSame('image/png', $mediaResponse->headers()['Content-Type'], 'Media response should use detected MIME type.');
    mediaFlowAssertSame($png, $mediaResponse->body(), 'Media response should return the original image bytes.');

    $unreferenced = $services->mediaStorage()->store($png, 'image/png');
    mediaFlowAssertSame(404, $mediaController->serve(
        Request::fromUri('GET', '/cafe/media?ref=' . $unreferenced, '/cafe/index.php'),
        $unreferenced
    )->status(), 'Unreferenced media must not be publicly accessible.');
    mediaFlowAssertSame(0, $services->cleanupMedia(), 'Newly uploaded or referenced media must remain within the retention window.');
    mediaFlowAssertSame(true, $services->mediaStorage()->retrieve($unreferenced) !== null, 'Unreferenced media should remain stored during the seven-day retention window.');

    $services->management()->deactivateMenuItem($menuId, $item->id());
    mediaFlowAssertSame(404, $mediaController->serve(
        Request::fromUri('GET', '/cafe/media?ref=' . $reference, '/cafe/index.php'),
        $reference
    )->status(), 'Images of inactive menu items must no longer be publicly served.');

    AdminSession::logout();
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

echo "Media flow tests passed.\n";
