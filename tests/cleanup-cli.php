<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

function cleanupCliAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

/** @return array{0:int,1:string,2:string} */
function runCleanupCli(string $dataDirectory): array
{
    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment['MENUMANIA_DATA_DIR'] = $dataDirectory;

    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'cleanup-media.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        $environment
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the cleanup CLI process.');
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);

    return [$status, is_string($stdout) ? $stdout : '', is_string($stderr) ? $stderr : ''];
}

function cleanupCliRemoveTree(string $directory): void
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

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-cleanup-cli-' . bin2hex(random_bytes(6));
$uninstalled = $root . DIRECTORY_SEPARATOR . 'uninstalled';
$installed = $root . DIRECTORY_SEPARATOR . 'installed';
$insidePublic = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . '.cleanup-cli-test-' . bin2hex(random_bytes(6));

mkdir($root, 0700, true);

try {
    [$status, $stdout, $stderr] = runCleanupCli($uninstalled);
    cleanupCliAssertSame(2, $status, 'An uninstalled instance must return exit code 2.');
    cleanupCliAssertSame("MenuMania is not installed.\n", $stderr, 'An uninstalled instance should return a safe diagnostic.');
    cleanupCliAssertSame('', $stdout, 'An uninstalled instance must not report a cleanup count.');

    mkdir($installed, 0700, true);
    file_put_contents($installed . DIRECTORY_SEPARATOR . 'admin.json', json_encode([
        'schema_version' => 1,
        'username' => 'cleanup_test',
        'password_hash' => password_hash('cleanup-test-password-123', PASSWORD_DEFAULT),
        'menu_id' => bin2hex(random_bytes(16)),
    ], JSON_THROW_ON_ERROR));
    chmod($installed . DIRECTORY_SEPARATOR . 'admin.json', 0600);

    [$status, $stdout, $stderr] = runCleanupCli($installed);
    cleanupCliAssertSame(0, $status, 'A valid installation should complete cleanup successfully.');
    cleanupCliAssertSame("0\n", $stdout, 'A successful cleanup should report only the deleted count.');
    cleanupCliAssertSame('', $stderr, 'A successful cleanup should not emit errors.');

    [$status, $stdout, $stderr] = runCleanupCli($installed);
    cleanupCliAssertSame(0, $status, 'Repeated cleanup should remain safe and successful.');
    cleanupCliAssertSame("0\n", $stdout, 'Repeated cleanup should report the current deleted count.');
    cleanupCliAssertSame('', $stderr, 'Repeated cleanup should not emit errors.');

    [$status, $stdout, $stderr] = runCleanupCli($insidePublic);
    cleanupCliAssertSame(1, $status, 'A data directory inside public must fail safely.');
    cleanupCliAssertSame('', $stdout, 'A failed cleanup must not report a count.');
    cleanupCliAssertSame("Media cleanup failed. Check the installation and private data directory.\n", $stderr, 'A failure should expose only a generic diagnostic.');
} finally {
    cleanupCliRemoveTree($root);
    cleanupCliRemoveTree($insidePublic);
}

echo "Media cleanup CLI tests passed.\n";
