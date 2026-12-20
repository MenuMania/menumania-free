<?php

declare(strict_types=1);

use MenuMania\Free\Install\Installer;
use MenuMania\Free\Security\AdminAuthenticator;

require dirname(__DIR__) . '/bootstrap.php';

function authAssertSame(bool $expected, bool $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

$temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-auth-' . bin2hex(random_bytes(6));
$publicDirectory = $temporaryRoot . DIRECTORY_SEPARATOR . 'public';
$dataDirectory = $temporaryRoot . DIRECTORY_SEPARATOR . 'private-data';
if (!mkdir($publicDirectory, 0700, true)) {
    throw new RuntimeException('Unable to create the temporary public directory.');
}

try {
    $installer = new Installer($dataDirectory, $publicDirectory);
    $installer->install('cafe_admin', 'a-long-test-password-123');

    $authenticator = new AdminAuthenticator($dataDirectory);
    authAssertSame(true, $authenticator->authenticate('cafe_admin', 'a-long-test-password-123'), 'Valid admin credentials should authenticate.');
    authAssertSame(false, $authenticator->authenticate('other_admin', 'a-long-test-password-123'), 'A different username must be rejected.');
    authAssertSame(false, $authenticator->authenticate('cafe_admin', 'wrong-password-123'), 'An incorrect password must be rejected.');
    authAssertSame(false, $authenticator->authenticate('invalid username', 'a-long-test-password-123'), 'Malformed usernames must be rejected.');
    authAssertSame(false, $authenticator->authenticate('cafe_admin', str_repeat('x', 4097)), 'Oversized passwords must be rejected.');

    $malformedDirectory = $temporaryRoot . DIRECTORY_SEPARATOR . 'malformed';
    if (!mkdir($malformedDirectory, 0700)) {
        throw new RuntimeException('Unable to create malformed-record fixture.');
    }
    file_put_contents($malformedDirectory . DIRECTORY_SEPARATOR . 'admin.json', '{invalid');
    $malformedAuthenticator = new AdminAuthenticator($malformedDirectory);
    authAssertSame(false, $malformedAuthenticator->authenticate('cafe_admin', 'a-long-test-password-123'), 'Malformed admin records must fail closed.');

    $missingAuthenticator = new AdminAuthenticator($temporaryRoot . DIRECTORY_SEPARATOR . 'missing');
    authAssertSame(false, $missingAuthenticator->authenticate('cafe_admin', 'a-long-test-password-123'), 'Missing admin records must fail closed.');
} finally {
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
}

echo "Admin authenticator tests passed.\n";
