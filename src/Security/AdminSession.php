<?php

declare(strict_types=1);

namespace MenuMania\Free\Security;

use RuntimeException;

final class AdminSession
{
    public static function start(string $basePath, bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if ($basePath !== '' && (preg_match('#^/[A-Za-z0-9._/-]*$#D', $basePath) !== 1 || strpos($basePath, '..') !== false)) {
            throw new RuntimeException('Invalid session base path.');
        }

        session_name('menumania_admin');
        if (ini_set('session.use_strict_mode', '1') === false
            || ini_set('session.use_only_cookies', '1') === false
            || ini_set('session.use_trans_sid', '0') === false) {
            throw new RuntimeException('Unable to apply secure session settings.');
        }

        session_cache_limiter('nocache');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $basePath === '' ? '/' : $basePath,
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Unable to start the admin session.');
        }

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function isAuthenticated(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE
            && isset($_SESSION['authenticated'], $_SESSION['username'])
            && $_SESSION['authenticated'] === true
            && is_string($_SESSION['username'])
            && $_SESSION['username'] !== '';
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('The admin session is not active.');
        }

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(string $provided): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || $provided === '') {
            return false;
        }

        $expected = self::csrfToken();
        return hash_equals($expected, $provided);
    }

    public static function login(string $username): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || preg_match('/^[A-Za-z0-9_-]{3,64}$/D', $username) !== 1) {
            throw new RuntimeException('Cannot establish the admin session.');
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to rotate the admin session identifier.');
        }

        $_SESSION = [
            'authenticated' => true,
            'username' => $username,
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
    }

    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to rotate the admin session identifier.');
        }

        $_SESSION = [
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
    }
}
