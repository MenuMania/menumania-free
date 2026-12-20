<?php

declare(strict_types=1);

use MenuMania\Free\Host\FileMenuBackupCatalog;
use MenuMania\Free\Host\MenuBackupController;
use MenuMania\Free\Host\MenuServices;
use MenuMania\Free\Http\Request;
use MenuMania\Free\Security\AdminSession;

require dirname(__DIR__) . '/bootstrap.php';

function backupFlowAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function backupFlowRemoveTree(string $directory): void
{
    if (!is_dir($directory) || is_link($directory)) {
        if (file_exists($directory) || is_link($directory)) {
            unlink($directory);
        }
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

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-backup-flow-' . bin2hex(random_bytes(6));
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
    $backupDirectory = $data . DIRECTORY_SEPARATOR . 'backups';
    backupFlowAssertSame(true, is_dir($backupDirectory), 'The host should provision a dedicated backup directory.');
    backupFlowAssertSame(0700, fileperms($backupDirectory) & 0777, 'The backup directory must be private.');

    $controller = new MenuBackupController($services);
    $get = Request::fromUri('GET', '/cafe/api/merchant/backups', '/cafe/index.php');
    $post = Request::fromUri('POST', '/cafe/api/merchant/backups/create', '/cafe/index.php');
    $restoreRequest = Request::fromUri('POST', '/cafe/api/merchant/backups/restore', '/cafe/index.php');

    backupFlowAssertSame(401, $controller->list($get)->status(), 'Backup metadata must require authentication.');
    backupFlowAssertSame(401, $controller->create($post)->status(), 'Backup creation must require authentication.');

    AdminSession::start('/cafe', true);
    AdminSession::login('cafe_admin');
    backupFlowAssertSame(200, $controller->list($get)->status(), 'An authenticated admin should be able to list backups.');
    $empty = json_decode($controller->list($get)->body(), true, 16, JSON_THROW_ON_ERROR);
    backupFlowAssertSame([], $empty['backups'], 'A fresh installation should have no backups.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'invalid';
    backupFlowAssertSame(403, $controller->create($post)->status(), 'Backup creation must reject invalid CSRF tokens.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    $category = $services->management()->addCategory($menuId, 'نوشیدنی');
    $mediaReference = bin2hex(random_bytes(16));
    $services->management()->addMenuItem($menuId, $category->id(), 'چای', 45000, null, true, $mediaReference);

    $created = $controller->create($post);
    backupFlowAssertSame(201, $created->status(), 'A valid backup should be created.');
    $createdData = json_decode($created->body(), true, 16, JSON_THROW_ON_ERROR);
    $backupId = $createdData['backup']['backupId'];
    backupFlowAssertSame(true, preg_match('/^[a-f0-9]{32}$/D', $backupId) === 1, 'The public backup identifier must be opaque and path-safe.');

    $backupPath = $backupDirectory . DIRECTORY_SEPARATOR . hash('sha256', $backupId) . '.json';
    backupFlowAssertSame(true, is_file($backupPath), 'Core should create the backup file using its opaque hashed filename.');
    backupFlowAssertSame(0600, fileperms($backupPath) & 0777, 'Core backup files must have mode 0600.');
    $backupDocument = json_decode((string) file_get_contents($backupPath), true, 64, JSON_THROW_ON_ERROR);
    backupFlowAssertSame($mediaReference, $backupDocument['menu']['items'][0]['media_reference'], 'Backup should preserve media references.');
    backupFlowAssertSame(false, file_exists($data . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . $mediaReference), 'Backup must not copy media bytes.');

    $listed = json_decode($controller->list($get)->body(), true, 16, JSON_THROW_ON_ERROR);
    backupFlowAssertSame(1, count($listed['backups']), 'The host catalog should make the Core backup discoverable.');
    backupFlowAssertSame('valid', $listed['backups'][0]['status'], 'A healthy Core backup should be marked valid.');

    $services->management()->addCategory($menuId, 'غذا');
    backupFlowAssertSame(2, count($services->queries()->getMenu($menuId)->categories()), 'A later menu edit should be present before restore.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'invalid';
    backupFlowAssertSame(403, $controller->restore($restoreRequest, ['backupId' => $backupId])->status(), 'Restore must reject invalid CSRF tokens.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    backupFlowAssertSame(422, $controller->restore($restoreRequest, ['backupId' => '../admin.json'])->status(), 'Restore must reject path-like backup identifiers.');
    backupFlowAssertSame(404, $controller->restore($restoreRequest, ['backupId' => str_repeat('a', 32)])->status(), 'Restore must reject identifiers absent from the host catalog.');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    backupFlowAssertSame(200, $controller->restore($restoreRequest, ['backupId' => $backupId])->status(), 'A valid backup should restore through the authenticated controller.');
    $restored = $services->queries()->getMenu($menuId);
    backupFlowAssertSame(1, count($restored->categories()), 'Restore should replace the live aggregate with the backed-up aggregate.');
    backupFlowAssertSame('نوشیدنی', $restored->categories()[0]->title(), 'Restore should recover the original category.');
    backupFlowAssertSame($mediaReference, $restored->categories()[0]->items()[0]->mediaReference(), 'Restore should preserve missing media references.');

    $services->management()->addCategory($menuId, 'تغییر زنده');
    $currentTitle = $services->queries()->getMenu($menuId)->title();
    $tampered = $backupDocument;
    $tampered['menu']['title'] = 'دستکاری‌شده';
    file_put_contents($backupPath, json_encode($tampered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    chmod($backupPath, 0600);

    $invalidList = json_decode($controller->list($get)->body(), true, 16, JSON_THROW_ON_ERROR);
    backupFlowAssertSame('invalid', $invalidList['backups'][0]['status'], 'A checksum-invalid backup must not be offered for restore.');
    $_SERVER['HTTP_X_CSRF_TOKEN'] = AdminSession::csrfToken();
    backupFlowAssertSame(422, $controller->restore($restoreRequest, ['backupId' => $backupId])->status(), 'A checksum-invalid backup must be rejected.');
    backupFlowAssertSame($currentTitle, $services->queries()->getMenu($menuId)->title(), 'A corrupt backup must not change live menu data.');
    backupFlowAssertSame(2, count($services->queries()->getMenu($menuId)->categories()), 'A corrupt backup must not replace the live aggregate.');

    $catalog = new FileMenuBackupCatalog($backupDirectory);
    $catalogIds = $catalog->backupIds();
    backupFlowAssertSame([$backupId], $catalogIds, 'The host catalog should store only the opaque backup identifier.');
    backupFlowAssertSame(0600, fileperms($backupDirectory . DIRECTORY_SEPARATOR . 'catalog.json') & 0777, 'The backup catalog must have mode 0600.');
    backupFlowAssertSame(0600, fileperms($backupDirectory . DIRECTORY_SEPARATOR . 'catalog.lock') & 0777, 'The backup catalog lock must have mode 0600.');

    AdminSession::logout();
    backupFlowAssertSame(401, $controller->list($get)->status(), 'Backup metadata must be inaccessible after logout.');
    session_write_close();

    $unsafe = $root . DIRECTORY_SEPARATOR . 'unsafe';
    mkdir($unsafe, 0700);
    $outside = $root . DIRECTORY_SEPARATOR . 'outside.json';
    file_put_contents($outside, '{}');
    if (@symlink($outside, $unsafe . DIRECTORY_SEPARATOR . 'catalog.json')) {
        $unsafeCatalog = new FileMenuBackupCatalog($unsafe);
        $rejected = false;
        try {
            $unsafeCatalog->register(str_repeat('b', 32));
        } catch (RuntimeException $exception) {
            $rejected = true;
        }
        backupFlowAssertSame(true, $rejected, 'The host catalog must reject a symbolic-link index.');
    }

    $symlinkData = $root . DIRECTORY_SEPARATOR . 'symlink-data';
    $externalBackups = $root . DIRECTORY_SEPARATOR . 'external-backups';
    mkdir($symlinkData, 0700);
    mkdir($externalBackups, 0700);
    file_put_contents($symlinkData . DIRECTORY_SEPARATOR . 'admin.json', json_encode([
        'schema_version' => 1,
        'username' => 'cafe_admin',
        'password_hash' => password_hash('long-test-password-123', PASSWORD_DEFAULT),
        'menu_id' => bin2hex(random_bytes(16)),
    ], JSON_THROW_ON_ERROR));
    chmod($symlinkData . DIRECTORY_SEPARATOR . 'admin.json', 0600);
    if (@symlink($externalBackups, $symlinkData . DIRECTORY_SEPARATOR . 'backups')) {
        $rejected = false;
        try {
            new MenuServices($symlinkData);
        } catch (RuntimeException $exception) {
            $rejected = true;
        }
        backupFlowAssertSame(true, $rejected, 'The host must reject a symbolic-link backup directory.');
    }
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    session_save_path($oldSavePath);
    backupFlowRemoveTree($root);
}

echo "Backup flow tests passed.\n";
