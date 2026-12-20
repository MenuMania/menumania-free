<?php

declare(strict_types=1);

use MenuMania\Free\Security\AdminSession;

require dirname(__DIR__) . '/bootstrap.php';

function sessionAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$sessionDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-session-' . bin2hex(random_bytes(6));
if (!mkdir($sessionDirectory, 0700, true)) {
    throw new RuntimeException('Unable to create the temporary session directory.');
}

try {
    session_save_path($sessionDirectory);
    AdminSession::start('/cafe', true);

    $cookie = session_get_cookie_params();
    sessionAssertSame('/cafe', $cookie['path'], 'Session cookie must be scoped to the installation subdirectory.');
    sessionAssertSame(true, $cookie['secure'], 'Session cookie must be Secure on HTTPS.');
    sessionAssertSame(true, $cookie['httponly'], 'Session cookie must be HttpOnly.');
    sessionAssertSame('Lax', $cookie['samesite'], 'Session cookie must use SameSite=Lax.');
    sessionAssertSame('', $cookie['domain'], 'Session cookie must remain host-only.');
    sessionAssertSame(false, AdminSession::isAuthenticated(), 'A fresh session must not be authenticated.');

    $initialToken = AdminSession::csrfToken();
    sessionAssertSame(true, (bool) preg_match('/^[a-f0-9]{64}$/D', $initialToken), 'CSRF token must contain 32 random bytes in hex form.');
    sessionAssertSame(true, AdminSession::verifyCsrf($initialToken), 'The current CSRF token should verify.');
    sessionAssertSame(false, AdminSession::verifyCsrf('invalid-token'), 'An invalid CSRF token must be rejected.');

    $oldSessionId = session_id();
    AdminSession::login('cafe_admin');
    sessionAssertSame(false, $oldSessionId === session_id(), 'Login must rotate the session identifier.');
    sessionAssertSame(true, AdminSession::isAuthenticated(), 'Login must authenticate the session.');
    sessionAssertSame('cafe_admin', $_SESSION['username'], 'The authenticated username must be stored.');
    sessionAssertSame(false, $initialToken === AdminSession::csrfToken(), 'Login must rotate the CSRF token.');

    $authenticatedSessionId = session_id();
    AdminSession::logout();
    sessionAssertSame(false, $authenticatedSessionId === session_id(), 'Logout must rotate the session identifier.');
    sessionAssertSame(false, AdminSession::isAuthenticated(), 'Logout must clear authentication.');
    sessionAssertSame(true, AdminSession::verifyCsrf(AdminSession::csrfToken()), 'Logout must leave a fresh CSRF token.');

    session_write_close();
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    $files = glob($sessionDirectory . DIRECTORY_SEPARATOR . '*');
    if (is_array($files)) {
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    rmdir($sessionDirectory);
}

echo "Admin session tests passed.\n";
