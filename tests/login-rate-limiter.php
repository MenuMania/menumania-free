<?php

declare(strict_types=1);

use MenuMania\Free\Security\LoginRateLimiter;

require dirname(__DIR__) . '/bootstrap.php';

function limiterAssertSame(bool $expected, bool $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-limiter-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('Unable to create rate-limit test directory.');
}

try {
    $limiter = new LoginRateLimiter($directory, 3, 300);
    limiterAssertSame(true, $limiter->isAllowed('cafe_admin|test-client', 1000), 'A new identity should be allowed.');

    limiterAssertSame(true, $limiter->recordFailure('cafe_admin|test-client', 1000), 'The first failed attempt should remain below the limit.');
    limiterAssertSame(true, $limiter->recordFailure('cafe_admin|test-client', 1010), 'The second failed attempt should remain below the limit.');
    limiterAssertSame(false, $limiter->recordFailure('cafe_admin|test-client', 1020), 'The maximum failed attempt should reach the limit.');
    limiterAssertSame(false, $limiter->isAllowed('cafe_admin|test-client', 1021), 'An identity at the limit must be blocked.');

    limiterAssertSame(true, $limiter->isAllowed('different-user|test-client', 1021), 'Rate limits must be isolated by identity.');
    limiterAssertSame(true, $limiter->isAllowed('cafe_admin|test-client', 1301), 'Attempts outside the time window must expire.');

    $limiter->reset('cafe_admin|test-client');
    limiterAssertSame(true, $limiter->isAllowed('cafe_admin|test-client', 1302), 'A successful login reset should clear failed attempts.');

    $files = glob($directory . DIRECTORY_SEPARATOR . 'login-limit-*.json');
    limiterAssertSame(true, is_array($files) && count($files) >= 1, 'Rate-limit state should be persisted.');
    foreach ($files as $file) {
        limiterAssertSame(true, (fileperms($file) & 0777) === 0600, 'Rate-limit records must have private permissions.');
    }

    $invalidDirectory = $directory . DIRECTORY_SEPARATOR . 'missing';
    $unavailable = false;
    try {
        (new LoginRateLimiter($invalidDirectory))->isAllowed('identity', 1000);
    } catch (RuntimeException $exception) {
        $unavailable = true;
    }
    limiterAssertSame(true, $unavailable, 'Missing rate-limit storage must fail closed.');
} finally {
    $files = glob($directory . DIRECTORY_SEPARATOR . '*');
    if (is_array($files)) {
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    rmdir($directory);
}

echo "Login rate limiter tests passed.\n";
