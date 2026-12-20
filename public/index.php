<?php

declare(strict_types=1);

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Http\Router;

require dirname(__DIR__) . '/bootstrap.php';

try {
    $request = Request::fromGlobals();
    $router = new Router();

    $router->add('GET', '/', static function (Request $request): Response {
        $basePath = htmlspecialchars($request->basePath(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $assetPath = $basePath . '/assets/app.css';
        $html = '<!doctype html>'
            . '<html lang="fa" dir="rtl">'
            . '<head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="color-scheme" content="light">'
            . '<title>منومانیا | منوی آنلاین کافه</title>'
            . '<link rel="stylesheet" href="' . $assetPath . '">'
            . '</head><body><main class="page">'
            . '<section class="welcome" aria-labelledby="page-title">'
            . '<p class="eyebrow">MENU MANIA</p>'
            . '<h1 id="page-title">منوی آنلاین کافه شما</h1>'
            . '<p class="description">زیرساخت اولیه نصب آماده است. در گام‌های بعد، ذخیره‌سازی فایل‌محور و پنل مدیریت به این برنامه اضافه می‌شوند.</p>'
            . '<span class="status">نسخهٔ پایه · در حال توسعه</span>'
            . '</section></main></body></html>';

        return new Response($html);
    });

    $router->add('GET', '/health', static function (): Response {
        return new Response('ok', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    });

    $router->dispatch($request)->send();
} catch (InvalidArgumentException $exception) {
    (new Response('Bad Request', 400, ['Content-Type' => 'text/plain; charset=UTF-8']))->send();
} catch (Throwable $exception) {
    (new Response('Internal Server Error', 500, ['Content-Type' => 'text/plain; charset=UTF-8']))->send();
}
