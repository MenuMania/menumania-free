<?php

declare(strict_types=1);

use MenuMania\\Free\\Http\\Request;
use MenuMania\\Free\\Security\\AdminSession;\nuse MenuMania\\Free\\Security\\LoginController;

require dirname(__DIR__) . '/bootstrap.php';

function loginAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-login-' . bin2hex(random_bytes(6));
$data = $root . DIRECTORY_SEPARATOR . 'private';
$public = $root . DIRECTORY_SEPARATOR . 'public';
if (!mkdir($data, 0700, true) || !mkdir($public, 0700, true)) {
    throw new RuntimeException('Unable to create login test directories.');
}

$oldSavePath = session_save_path();
$sessionDirectory = $root . DIRECTORY_SEPARATOR . 'sessions';
mkdir($sessionDirectory, 0700, true);
session_save_path($sessionDirectory);

try {
    file_put_contents($data . DIRECTORY_SEPARATOR . 'admin.json', json_encode([
        'schema_version' => 1,
        'username' => 'cafe_admin',
        'password_hash' => password_hash('correct-horse-battery', PASSWORD_DEFAULT),
    ], JSON_THROW_ON_ERROR));
    chmod($data . DIRECTORY_SEPARATOR . 'admin.json', 0600);

    $_SERVER['HTTPS'] = 'on';
    $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
    $_POST = [];
    $controller = new LoginController($data);
    $get = Request::fromUri('GET', '/cafe/login', '/cafe/index.php');
    $form = $controller->login($get);
    loginAssertSame(200, $form->status(), 'Login page should render.');
    loginAssertSame(true, strpos($form->body(), 'action="/cafe/login"') !== false, 'Login form action must preserve subdirectory.');

    preg_match('/name="csrf_token" value="([a-f0-9]{64})"/', $form->body(), $matches);
    $token = $matches[1] ?? '';
    loginAssertSame(true, $token !== '', 'Login form must expose a CSRF token.');

    $_POST = ['csrf_token' => 'wrong', 'username' => 'cafe_admin', 'password' => 'correct-horse-battery'];
    $badCsrf = $controller->login(Request::fromUri('POST', '/cafe/login', '/cafe/index.php'));
    loginAssertSame(403, $badCsrf->status(), 'Invalid login CSRF must be rejected.');

    $_POST = ['csrf_token' => $token, 'username' => 'cafe_admin', 'password' => 'correct-horse-battery'];
    $success = $controller->login(Request::fromUri('POST', '/cafe/login', '/cafe/index.php'));
    loginAssertSame(303, $success->status(), 'Valid credentials should redirect after login.');
    loginAssertSame('/cafe/', $success->headers()['Location'], 'Login redirect must preserve the installation base path.');

    $_POST = ['csrf_token' => AdminSession::csrfToken()];
    $logout = $controller->logout(Request::fromUri('POST', '/cafe/logout', '/cafe/index.php'));
    loginAssertSame(303, $logout->status(), 'CSRF-protected logout should redirect.');
    loginAssertSame('/cafe/login', $logout->headers()['Location'], 'Logout should return to the subdirectory login page.');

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
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}

echo "Login controller tests passed.\n";
