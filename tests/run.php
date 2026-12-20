<?php

declare(strict_types=1);

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Http\Router;
use MenuMania\Free\Install\Installer;

require dirname(__DIR__) . '/bootstrap.php';

function assertSameValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertThrows(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return;
    }
    throw new RuntimeException($message);
}

function assertThrowsRuntime(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (RuntimeException $exception) {
        return;
    }
    throw new RuntimeException($message);
}

$request = Request::fromUri('get', '/cafe/health?probe=1', '/cafe/index.php');
assertSameValue('GET', $request->method(), 'HTTP method should be normalized.');
assertSameValue('/health', $request->path(), 'Subdirectory prefix should be removed.');
assertSameValue('/cafe', $request->basePath(), 'Application base path should be detected.');

$rootRequest = Request::fromUri('GET', '/', '/index.php');
assertSameValue('/', $rootRequest->path(), 'Root installation should keep root path.');

$rewrittenRequest = Request::fromUri('GET', '/cafe/health', '/cafe/index.php');
assertSameValue('/cafe', $rewrittenRequest->basePath(), 'Root front controller should detect the subdirectory URL.');
assertSameValue('/health', $rewrittenRequest->path(), 'Root rewrite should preserve the application route.');

assertThrows(static function (): void {
    Request::fromUri('GET', '/cafe/%2e%2e/private', '/cafe/index.php');
}, 'Encoded path traversal must be rejected.');

assertThrows(static function (): void {
    Request::fromUri('GET', '/elsewhere/health', '/cafe/index.php');
}, 'Requests outside the application base path must be rejected.');

assertThrows(static function (): void {
    Request::fromUri('GET', '/cafe/a%5cb', '/cafe/index.php');
}, 'Backslashes must be rejected.');

$router = new Router();
$router->add('GET', '/health', static function (): Response {
    return new Response('ok', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});
$response = $router->dispatch($request);
assertSameValue(200, $response->status(), 'Registered route should return success.');
assertSameValue('ok', $response->body(), 'Registered route should return its body.');
assertSameValue('nosniff', $response->headers()['X-Content-Type-Options'], 'Security headers should be present.');

$unsafeHeaders = new Response('x', 200, ['X-Frame-Options' => 'SAMEORIGIN']);
assertSameValue('DENY', $unsafeHeaders->headers()['X-Frame-Options'], 'Security defaults must not be overridden by route handlers.');

$missing = $router->dispatch(Request::fromUri('GET', '/cafe/missing', '/cafe/index.php'));
assertSameValue(404, $missing->status(), 'Unknown route should return 404.');

assertThrows(static function () use ($router): void {
    $router->add('GET', '/health', static function (): Response { return new Response('duplicate'); });
}, 'Duplicate routes must be rejected.');

$temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-free-' . bin2hex(random_bytes(6));
$publicDirectory = $temporaryRoot . DIRECTORY_SEPARATOR . 'public';
$dataDirectory = $temporaryRoot . DIRECTORY_SEPARATOR . 'private-data';
if (!mkdir($publicDirectory, 0700, true)) {
    throw new RuntimeException('Unable to create the temporary public directory.');
}
$installer = new Installer($dataDirectory, $publicDirectory);
assertSameValue(false, $installer->isInstalled(), 'A fresh data directory should not be installed.');
if (strpos((string) file_get_contents($dataDirectory . DIRECTORY_SEPARATOR . '.htaccess'), 'Require all denied') === false) {
    throw new RuntimeException('The private data directory must have direct web access denied.');
}
assertSameValue(true, $installer->install('cafe_admin', 'a-long-test-password-123'), 'The first admin should be created.');
assertSameValue(true, $installer->isInstalled(), 'The installer should detect the admin record.');
$adminRecord = json_decode((string) file_get_contents($dataDirectory . DIRECTORY_SEPARATOR . 'admin.json'), true, 512, JSON_THROW_ON_ERROR);
assertSameValue('cafe_admin', $adminRecord['username'], 'The admin username should be stored.');
if (!password_verify('a-long-test-password-123', $adminRecord['password_hash'])) {
    throw new RuntimeException('The stored password hash should verify.');
}
assertSameValue(false, $installer->install('another_admin', 'another-long-test-password'), 'The installer must not overwrite an existing admin.');
assertThrows(static function () use ($installer): void {
    $installer->install('invalid username', 'a-long-test-password-123');
}, 'Invalid usernames must be rejected.');
assertThrows(static function () use ($installer): void {
    $installer->install('valid_admin', 'short');
}, 'Short passwords must be rejected.');
if ((fileperms($dataDirectory) & 0077) !== 0 || (fileperms($dataDirectory . DIRECTORY_SEPARATOR . 'admin.json') & 0077) !== 0) {
    throw new RuntimeException('Private data directory and admin file permissions must exclude group/other access.');
}

assertThrows(static function (): void {
    new Installer('relative/private-data', __DIR__ . '/../public');
}, 'Relative data paths must be rejected.');

$unsafeInstaller = new Installer($publicDirectory . DIRECTORY_SEPARATOR . 'private-data', $publicDirectory);
assertThrowsRuntime(static function () use ($unsafeInstaller): void {
    $unsafeInstaller->ensureDirectory();
}, 'Data directories inside the public directory must be rejected.');
if (is_dir($publicDirectory . DIRECTORY_SEPARATOR . 'private-data')) {
    throw new RuntimeException('Unsafe public data directory must not be created.');
}

$previousServer = $_SERVER;
$previousPost = $_POST;
$previousDataDirectory = getenv('MENUMANIA_DATA_DIR');
putenv('MENUMANIA_DATA_DIR=' . $temporaryRoot . DIRECTORY_SEPARATOR . 'front-data');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/cafe/';
$_SERVER['SCRIPT_NAME'] = '/cafe/index.php';
ob_start();
require dirname(__DIR__) . '/index.php';
$page = ob_get_clean();
if (strpos($page, 'lang="fa" dir="rtl"') === false) {
    throw new RuntimeException('Front controller should render a Persian RTL page.');
}
if (strpos($page, 'href="/cafe/assets/app.css"') === false) {
    throw new RuntimeException('Asset URL should preserve the installation subdirectory.');
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/cafe/install';
$_SERVER['SCRIPT_NAME'] = '/cafe/index.php';
$_SERVER['HTTPS'] = 'on';
$_POST = ['username' => 'forged_admin', 'password' => 'a-strong-forged-password'];
ob_start();
require dirname(__DIR__) . '/index.php';
$csrfRejected = ob_get_clean();
assertSameValue(403, http_response_code(), 'Installer must reject a POST without a valid CSRF token.');
assertSameValue('Invalid CSRF token', $csrfRejected, 'CSRF rejection should not reveal installation details.');

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/cafe/install';
$_SERVER['SCRIPT_NAME'] = '/cafe/index.php';
$_POST = [];
ob_start();
require dirname(__DIR__) . '/index.php';
$installForm = ob_get_clean();
if (strpos($installForm, 'ساخت مدیر اولیه') === false || preg_match('/name="csrf_token" value="([a-f0-9]{64})"/', $installForm, $tokenMatch) !== 1) {
    throw new RuntimeException('The installer should render a CSRF-protected setup form.');
}
$cookieParams = session_get_cookie_params();
assertSameValue('/cafe', $cookieParams['path'], 'Installer session cookie must be scoped to the installation subdirectory.');
assertSameValue(true, $cookieParams['httponly'], 'Installer session cookie must be HttpOnly.');
assertSameValue(true, $cookieParams['secure'], 'Installer session cookie must be Secure on HTTPS.');
assertSameValue('Lax', $cookieParams['samesite'], 'Installer session cookie must use SameSite=Lax.');
assertSameValue('', $cookieParams['domain'], 'Installer session cookie must remain host-only.');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/cafe/install';
$_POST = [
    'csrf_token' => $tokenMatch[1],
    'username' => 'web_admin',
    'password' => 'a-strong-web-password-456',
];
ob_start();
require dirname(__DIR__) . '/index.php';
$installResult = ob_get_clean();
assertSameValue(201, http_response_code(), 'Successful installer submission should return 201.');
if (strpos($installResult, 'مدیر اولیه ساخته شد') === false) {
    throw new RuntimeException('The installer should confirm successful initial setup.');
}
$webAdmin = json_decode((string) file_get_contents($temporaryRoot . DIRECTORY_SEPARATOR . 'front-data' . DIRECTORY_SEPARATOR . 'admin.json'), true, 512, JSON_THROW_ON_ERROR);
assertSameValue('web_admin', $webAdmin['username'], 'Installer endpoint should persist the first admin.');

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/cafe/install';
$_POST = [];
ob_start();
require dirname(__DIR__) . '/index.php';
$repeatedInstall = ob_get_clean();
assertSameValue(410, http_response_code(), 'Installer must close after the first admin is created.');
assertSameValue('Already installed', $repeatedInstall, 'Repeated installer access should not expose the setup form.');
$_SERVER = $previousServer;
$_POST = $previousPost;
if ($previousDataDirectory === false) {
    putenv('MENUMANIA_DATA_DIR');
} else {
    putenv('MENUMANIA_DATA_DIR=' . $previousDataDirectory);
}
http_response_code(200);

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($temporaryRoot, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($iterator as $entry) {
    if ($entry->isDir()) {
        rmdir($entry->getPathname());
    } else {
        unlink($entry->getPathname());
    }
}
rmdir($temporaryRoot);

echo "All skeleton tests passed.\n";
