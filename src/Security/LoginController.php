<?php

declare(strict_types=1);

namespace MenuMania\Free\Security;

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use RuntimeException;

final class LoginController
{
    private string $dataDirectory;

    public function __construct(string $dataDirectory)
    {
        $this->dataDirectory = rtrim($dataDirectory, DIRECTORY_SEPARATOR);
    }

    public function login(Request $request): Response
    {
        AdminSession::start($request->basePath(), $this->isHttps());
        if (AdminSession::isAuthenticated()) {
            return $this->redirect($request->basePath() . '/admin');
        }

        if ($request->method() === 'GET') {
            return $this->loginForm($request->basePath());
        }

        if ($request->method() !== 'POST' || !AdminSession::verifyCsrf($this->postString('csrf_token'))) {
            return new Response('درخواست نامعتبر است.', 403);
        }

        $username = trim($this->postString('username'));
        $password = $this->postString('password');
        if (preg_match('/^[A-Za-z0-9_-]{3,64}$/D', $username) !== 1 || strlen($password) > 4096) {
            return $this->loginForm($request->basePath(), 'نام کاربری یا گذرواژه نادرست است.');
        }
        $clientIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? $_SERVER['REMOTE_ADDR']
            : '';
        if (filter_var($clientIp, FILTER_VALIDATE_IP) === false) {
            return new Response('امکان بررسی درخواست ورود وجود ندارد.', 400);
        }

        $identity = $username . '|' . $clientIp;
        $limiter = new LoginRateLimiter($this->dataDirectory);
        try {
            if (!$limiter->isAllowed($identity)) {
                return $this->loginForm($request->basePath(), 'تعداد تلاش‌ها بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.', 429);
            }

            $authenticator = new AdminAuthenticator($this->dataDirectory);
            if (!$authenticator->authenticate($username, $password)) {
                $limiter->recordFailure($identity);
                return $this->loginForm($request->basePath(), 'نام کاربری یا گذرواژه نادرست است.');
            }

            $limiter->reset($identity);
            AdminSession::login($username);
            return $this->redirect($request->basePath() . '/admin');
        } catch (RuntimeException $exception) {
            return new Response('ورود در حال حاضر امکان‌پذیر نیست.', 503);
        }
    }

    public function logout(Request $request): Response
    {
        AdminSession::start($request->basePath(), $this->isHttps());
        if ($request->method() !== 'POST' || !AdminSession::verifyCsrf($this->postString('csrf_token'))) {
            return new Response('درخواست نامعتبر است.', 403);
        }

        AdminSession::logout();
        return $this->redirect($request->basePath() . '/login');
    }

    private function loginForm(string $basePath, string $error = '', int $status = 200): Response
    {
        $action = htmlspecialchars($basePath . '/login', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $token = htmlspecialchars(AdminSession::csrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $errorHtml = $error === ''
            ? ''
            : '<p class="error" role="alert">' . htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>ورود مدیر</title>'
            . '<link rel="stylesheet" href="' . htmlspecialchars($basePath . '/assets/app.css', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . '</head><body><main class="page"><section class="welcome"><p class="eyebrow">MENU MANIA</p>'
            . '<h1>ورود مدیر</h1>' . $errorHtml
            . '<form method="post" action="' . $action . '" autocomplete="off">'
            . '<input type="hidden" name="csrf_token" value="' . $token . '">'
            . '<label for="username">نام کاربری</label><input id="username" name="username" minlength="3" maxlength="64" required autocomplete="username">'
            . '<label for="password">گذرواژه</label><input id="password" name="password" type="password" maxlength="4096" required autocomplete="current-password">'
            . '<button type="submit">ورود</button></form></section></main></body></html>';

        return new Response($html, $status);
    }

    private function redirect(string $location): Response
    {
        return new Response('', 303, ['Location' => $location]);
    }

    private function postString(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
    }

    private function isHttps(): bool
    {
        $value = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS'])
            ? strtolower($_SERVER['HTTPS'])
            : '';
        return $value !== '' && $value !== 'off' && $value !== '0';
    }
}
