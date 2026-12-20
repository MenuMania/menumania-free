<?php

declare(strict_types=1);

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Http\Router;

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

$previousServer = $_SERVER;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/cafe/';
$_SERVER['SCRIPT_NAME'] = '/cafe/index.php';
ob_start();
require dirname(__DIR__) . '/index.php';
$page = ob_get_clean();
$_SERVER = $previousServer;
if (strpos($page, 'lang="fa" dir="rtl"') === false) {
    throw new RuntimeException('Front controller should render a Persian RTL page.');
}
if (strpos($page, 'href="/cafe/assets/app.css"') === false) {
    throw new RuntimeException('Asset URL should preserve the installation subdirectory.');
}

echo "All skeleton tests passed.\n";
