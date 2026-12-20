<?php

declare(strict_types=1);

use MenuMania\Free\Host\FileWriteQuiescenceController;
use MenuMania\Free\Host\MaintenanceRuntime;
use MenuMania\Free\Host\MaintenanceWriteGuard;
use MenuMania\Free\Host\SystemClock;
use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\FreeCore\Updater\Infrastructure\Filesystem\FileMaintenanceGate;

require dirname(__DIR__) . '/bootstrap.php';

function maintenanceAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function maintenanceRequest(string $method): Request
{
    return Request::fromUri($method, '/cafe/write', '/cafe/index.php');
}

function maintenanceRemoveTree(string $directory): void
{
    if (!is_dir($directory) || is_link($directory)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-maintenance-' . bin2hex(random_bytes(6));
$dataDirectory = $root . DIRECTORY_SEPARATOR . 'private-data';
mkdir($dataDirectory, 0700, true);

try {
    $guard = MaintenanceRuntime::fromDataDirectory($dataDirectory);
    $controlDirectory = $dataDirectory . DIRECTORY_SEPARATOR . 'updater-control';
    $lockPath = $controlDirectory . DIRECTORY_SEPARATOR . 'write-quiescence.lock';

    $called = 0;
    $response = $guard->dispatch(maintenanceRequest('POST'), static function () use (&$called): Response {
        $called++;
        return new Response('written', 200);
    });
    maintenanceAssertSame(200, $response->status(), 'An inactive maintenance gate must allow writes.');
    maintenanceAssertSame(1, $called, 'An allowed write handler must execute once.');

    foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'PROPFIND'] as $method) {
        $called = 0;
        $response = $guard->dispatch(maintenanceRequest($method), static function () use (&$called): Response {
            $called++;
            return new Response('ok', 200);
        });
        maintenanceAssertSame(200, $response->status(), $method . ' must be treated as a write method.');
        maintenanceAssertSame(1, $called, $method . ' handler must execute when maintenance is inactive.');
    }

    $requestController = new FileWriteQuiescenceController($controlDirectory);
    $gate = new FileMaintenanceGate($controlDirectory, new SystemClock(), $requestController);
    $gate->enter('test-maintenance-01');
    $requestController->resume();

    $readCalled = 0;
    $readResponse = $guard->dispatch(maintenanceRequest('GET'), static function () use (&$readCalled): Response {
        $readCalled++;
        return new Response('readable', 200);
    });
    maintenanceAssertSame(200, $readResponse->status(), 'GET must remain available during maintenance.');
    maintenanceAssertSame(1, $readCalled, 'Read-only handler should execute during maintenance.');

    $writeCalled = 0;
    $blocked = $guard->dispatch(maintenanceRequest('POST'), static function () use (&$writeCalled): Response {
        $writeCalled++;
        return new Response('must not run', 200);
    });
    maintenanceAssertSame(503, $blocked->status(), 'An active Core marker must reject writes.');
    maintenanceAssertSame('60', $blocked->headers()['Retry-After'], 'Maintenance response should include Retry-After.');
    maintenanceAssertSame(0, $writeCalled, 'A blocked write handler must not execute.');
    $gate->leave('test-maintenance-01');

    $called = 0;
    $response = $guard->dispatch(maintenanceRequest('POST'), static function () use (&$called): Response {
        $called++;
        return new Response('resumed', 200);
    });
    maintenanceAssertSame(200, $response->status(), 'Writes should resume after the Core marker is removed.');
    maintenanceAssertSame(1, $called, 'Write handler should run after maintenance.');

    $response = $guard->dispatch(maintenanceRequest('POST'), static function () use ($lockPath): Response {
        $probe = fopen($lockPath, 'c+b');
        if ($probe === false) {
            throw new RuntimeException('Unable to inspect the quiescence lock.');
        }
        $exclusive = flock($probe, LOCK_EX | LOCK_NB);
        if ($exclusive) {
            flock($probe, LOCK_UN);
        }
        fclose($probe);
        maintenanceAssertSame(false, $exclusive, 'The request must hold a shared lock throughout its handler.');
        return new Response('lock held', 200);
    });
    maintenanceAssertSame(200, $response->status(), 'The shared request lock should allow its own write.');

    $thrown = false;
    try {
        $guard->dispatch(maintenanceRequest('POST'), static function (): Response {
            throw new RuntimeException('simulated handler failure');
        });
    } catch (RuntimeException $exception) {
        $thrown = true;
    }
    maintenanceAssertSame(true, $thrown, 'Application exceptions must not be disguised as maintenance responses.');
    $probeController = new FileWriteQuiescenceController($controlDirectory);
    maintenanceAssertSame(true, $probeController->acquireRequestLock(), 'The request lock must be released after handler exceptions.');
    $probeController->releaseRequestLock();

    $blocker = new FileWriteQuiescenceController($controlDirectory);
    $blocker->blockAndDrain();
    $busyResponse = $guard->dispatch(maintenanceRequest('POST'), static function (): Response {
        return new Response('must not run', 200);
    });
    maintenanceAssertSame(503, $busyResponse->status(), 'A busy exclusive quiescence lock must fail closed.');
    $blocker->resume();

    file_put_contents($controlDirectory . DIRECTORY_SEPARATOR . 'maintenance.json', '{invalid');
    $corruptResponse = $guard->dispatch(maintenanceRequest('POST'), static function (): Response {
        return new Response('must not run', 200);
    });
    maintenanceAssertSame(503, $corruptResponse->status(), 'A corrupt Core marker must fail closed.');
    unlink($controlDirectory . DIRECTORY_SEPARATOR . 'maintenance.json');

    $subdirectoryRequest = Request::fromUri('POST', '/cafe/api/write', '/cafe/index.php');
    maintenanceAssertSame('/api/write', $subdirectoryRequest->path(), 'Subdirectory routing must remain intact.');

    $symlinkPath = $root . DIRECTORY_SEPARATOR . 'unsafe-control';
    if (function_exists('symlink') && @symlink($controlDirectory, $symlinkPath)) {
        $rejected = false;
        try {
            new FileWriteQuiescenceController($symlinkPath);
        } catch (RuntimeException $exception) {
            $rejected = true;
        }
        maintenanceAssertSame(true, $rejected, 'A symlink control directory must be rejected.');
    }
} finally {
    maintenanceRemoveTree($root);
}

echo "Maintenance gate tests passed.\n";
