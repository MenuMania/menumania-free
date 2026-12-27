<?php

declare(strict_types=1);

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Http\Router;
use MenuMania\Free\Install\Installer;
use MenuMania\Free\Security\LoginController;
use MenuMania\Free\Security\AdminSession;
use MenuMania\Free\Host\MenuServices;
use MenuMania\Free\Host\MerchantApiController;
use MenuMania\Free\Host\PublicMenuController;
use MenuMania\Free\Host\MediaUploadController;
use MenuMania\Free\Host\ImageCompressor;
use MenuMania\Free\Host\PublicMediaController;
use MenuMania\Free\Host\MenuBackupController;
use MenuMania\Free\Host\MaintenanceRuntime;

if (!defined('MENUMANIA_ACTIVE_RELEASE_DISPATCH')) {
    $projectRoot = dirname(__DIR__);
    $coreAutoloadLoader = null;
    try {
        $coreAutoload = $projectRoot . '/vendor/autoload.php';
        if (is_file($coreAutoload) && !is_link($coreAutoload)) {
            $coreAutoloadLoader = require $coreAutoload;
            if (!is_object($coreAutoloadLoader) || !method_exists($coreAutoloadLoader, 'setPsr4')) {
                throw new RuntimeException('The Composer autoloader cannot isolate active release code.');
            }
            // Do not let the stable root's host classes override the selected release.
            $coreAutoloadLoader->setPsr4('MenuMania\\Free\\', []);
        }

        $releaseBootstrap = $projectRoot . '/src/Host/ActiveReleaseBootstrap.php';
        if (!is_file($releaseBootstrap) || is_link($releaseBootstrap)) {
            throw new RuntimeException('The stable release bootstrap is unavailable.');
        }
        require_once $releaseBootstrap;

        $dataDirectory = \MenuMania\Free\Host\ActiveReleaseBootstrap::dataDirectoryFromEnvironment($projectRoot);
        $activeRelease = \MenuMania\Free\Host\ActiveReleaseBootstrap::resolve($dataDirectory, __DIR__);

        if (array_key_exists('__menumania_asset', $_GET)) {
            $assetMethod = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
                ? strtoupper($_SERVER['REQUEST_METHOD'])
                : 'GET';
            if (!in_array($assetMethod, ['GET', 'HEAD'], true)) {
                http_response_code(405);
                header('Allow: GET, HEAD');
                header('Content-Type: text/plain; charset=UTF-8');
                exit('Method Not Allowed');
            }

            $assetRequest = is_string($_GET['__menumania_asset']) ? $_GET['__menumania_asset'] : '';
            $assetFile = \MenuMania\Free\Host\ActiveReleaseBootstrap::assetFile(
                $activeRelease,
                __DIR__,
                $assetRequest
            );
            $contentType = is_string($assetFile)
                ? \MenuMania\Free\Host\ActiveReleaseBootstrap::assetContentType($assetFile)
                : null;
            $assetHandle = is_string($assetFile) && is_string($contentType)
                ? @fopen($assetFile, 'rb')
                : false;
            $openedStat = is_resource($assetHandle) ? fstat($assetHandle) : false;
            clearstatcache(true, is_string($assetFile) ? $assetFile : '');
            $pathStat = is_string($assetFile) ? @lstat($assetFile) : false;

            if (
                !is_resource($assetHandle)
                || $openedStat === false
                || $pathStat === false
                || (($openedStat['mode'] & 0170000) !== 0100000)
                || (($pathStat['mode'] & 0170000) !== 0100000)
                || is_link((string) $assetFile)
                || $openedStat['dev'] !== $pathStat['dev']
                || $openedStat['ino'] !== $pathStat['ino']
                || $openedStat['nlink'] !== 1
                || $pathStat['nlink'] !== 1
                || (($openedStat['mode'] & 0022) !== 0)
                || !is_string($contentType)
            ) {
                if (is_resource($assetHandle)) {
                    fclose($assetHandle);
                }
                http_response_code(404);
                header('Content-Type: text/plain; charset=UTF-8');
                exit('Not Found');
            }

            http_response_code(200);
            header('Content-Type: ' . $contentType);
            header('Content-Length: ' . $openedStat['size']);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-cache');
            if ($assetMethod !== 'HEAD') {
                fpassthru($assetHandle);
            }
            fclose($assetHandle);
            exit;
        }

        if ($activeRelease !== null) {
            $activeEntryPoint = \MenuMania\Free\Host\ActiveReleaseBootstrap::entryPoint($activeRelease);
            define('MENUMANIA_ACTIVE_RELEASE_DISPATCH', true);
            require $activeEntryPoint;
            exit;
        }

        if (is_object($coreAutoloadLoader) && method_exists($coreAutoloadLoader, 'setPsr4')) {
            $coreAutoloadLoader->setPsr4('MenuMania\\Free\\', $projectRoot . '/src');
        }
    } catch (Throwable $exception) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Service temporarily unavailable.');
    }
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

$startInstallerSession = static function (string $basePath): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('menumania_install');
    if (ini_set('session.use_strict_mode', '1') === false
        || ini_set('session.use_only_cookies', '1') === false
        || ini_set('session.use_trans_sid', '0') === false) {
        throw new RuntimeException('Unable to apply secure session settings.');
    }

    $httpsValue = isset($_SERVER['HTTPS']) ? strtolower((string) $_SERVER['HTTPS']) : '';
    $secure = $httpsValue !== '' && $httpsValue !== 'off' && $httpsValue !== '0';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $basePath === '' ? '/' : $basePath,
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Unable to start the installer session.');
    }
};

$installerForm = static function (string $basePath, string $token, string $error = ''): Response {
    $action = htmlspecialchars($basePath . '/install', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeToken = htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $errorHtml = $error === '' ? '' : '<p class="error" role="alert">' . htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
    $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>راه‌اندازی منومانیا</title><link rel="stylesheet" href="' . htmlspecialchars($basePath . '/assets/app.css', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
        . '</head><body><main class="page"><section class="welcome">'
        . '<p class="eyebrow">MENU MANIA · SETUP</p><h1>ساخت مدیر اولیه</h1>'
        . '<p class="description">این مرحله فقط یک بار انجام می‌شود. نام کاربری و گذرواژهٔ مدیر در مسیر خصوصی برنامه ذخیره می‌شوند.</p>'
        . $errorHtml
        . '<form method="post" action="' . $action . '" autocomplete="off">'
        . '<input type="hidden" name="csrf_token" value="' . $safeToken . '">'
        . '<label for="username">نام کاربری</label><input id="username" name="username" minlength="3" maxlength="64" pattern="[A-Za-z0-9_\\-]+" required autocomplete="username">'
        . '<label for="password">گذرواژه</label><input id="password" name="password" type="password" minlength="12" maxlength="4096" required autocomplete="new-password">'
        . '<p class="hint">حداقل ۱۲ بایت؛ از گذرواژهٔ یکتا و قوی استفاده کنید.</p>'
        . '<button type="submit">ایجاد مدیر</button></form></section></main></body></html>';

    return new Response($html);
};

try {
    $request = Request::fromGlobals();
    $installer = Installer::fromEnvironment(dirname(__DIR__), __DIR__);
    $router = new Router();
    $dataDirectory = $installer->ensureDirectory();
    $maintenanceGuard = MaintenanceRuntime::fromDataDirectory($dataDirectory);
    $loginController = new LoginController($dataDirectory);
    $menuServices = null;
    $getMenuServices = static function () use (&$menuServices, $installer): MenuServices {
        if (!$installer->isInstalled()) {
            throw new RuntimeException('The installation is not complete.');
        }
        if (!$menuServices instanceof MenuServices) {
            $menuServices = new MenuServices($installer->ensureDirectory());
        }
        return $menuServices;
    };

    $router->add('GET', '/', static function (Request $request) use ($installer): Response {
        $basePath = htmlspecialchars($request->basePath(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $assetPath = $basePath . '/assets/app.css';
        $installed = $installer->isInstalled();
        $message = $installed
            ? 'مدیر اولیه ساخته شده است. برای مدیریت وارد شوید.'
            : 'برای آغاز نصب، مدیر اولیه را بسازید.';
        $link = $installed
            ? '<a class="setup-link" href="' . $basePath . '/menu">مشاهده منوی عمومی</a> <a class="setup-link" href="' . $basePath . '/login">ورود مدیر</a>'
            : '<a class="setup-link" href="' . $basePath . '/install">شروع راه‌اندازی</a>';
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light">'
            . '<title>منومانیا | منوی آنلاین کافه</title><link rel="stylesheet" href="' . $assetPath . '">'
            . '</head><body><main class="page"><section class="welcome" aria-labelledby="page-title">'
            . '<p class="eyebrow">MENU MANIA</p><h1 id="page-title">منوی آنلاین کافه شما</h1>'
            . '<p class="description">' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            . $link . '<span class="status">نسخهٔ پایه · در حال توسعه</span>'
            . '</section></main></body></html>';

        return new Response($html);
    });

    $router->add('GET', '/install', static function (Request $request) use ($installer, $startInstallerSession, $installerForm): Response {
        if ($installer->isInstalled()) {
            return new Response('Already installed', 410, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $startInstallerSession($request->basePath());
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $installerForm($request->basePath(), $_SESSION['csrf_token']);
    });

    $router->add('POST', '/install', static function (Request $request) use ($installer, $startInstallerSession, $installerForm): Response {
        if ($installer->isInstalled()) {
            return new Response('Already installed', 410, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $startInstallerSession($request->basePath());
        $expectedToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';
        $providedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            return new Response('Invalid CSRF token', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        try {
            $created = $installer->install($username, $password);
        } catch (InvalidArgumentException $exception) {
            return $installerForm($request->basePath(), $expectedToken, 'نام کاربری یا گذرواژه با شرایط تعیین‌شده سازگار نیست.');
        }

        if (!$created) {
            return new Response('Already installed', 410, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $_SESSION = [];
        session_destroy();
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>راه‌اندازی کامل شد</title>'
            . '<link rel="stylesheet" href="' . htmlspecialchars($request->basePath() . '/assets/app.css', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . '</head><body><main class="page"><section class="welcome"><h1>مدیر اولیه ساخته شد</h1>'
            . '<p class="description">راه‌اندازی اولیه با موفقیت انجام شد. اکنون می‌توانید وارد پنل مدیریت شوید.</p>'
            . '<a class="setup-link" href="' . htmlspecialchars($request->basePath() . '/login', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">ورود مدیر</a>'
            . '</section></main></body></html>';

        return new Response($html, 201);
    });

    $renderFrontend = static function (string $basePath, string $csrfToken = ''): Response {
        $buildDirectory = __DIR__ . '/assets/build';
        $manifestPaths = [
            $buildDirectory . DIRECTORY_SEPARATOR . '.vite' . DIRECTORY_SEPARATOR . 'manifest.json',
            $buildDirectory . DIRECTORY_SEPARATOR . 'manifest.json',
        ];
        $manifestPath = null;
        foreach ($manifestPaths as $candidate) {
            if (is_file($candidate) && !is_link($candidate)) {
                $manifestPath = $candidate;
                break;
            }
        }
        if ($manifestPath === null) {
            return new Response('Frontend build is not available.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        try {
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            return new Response('Frontend build manifest is invalid.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $entry = is_array($manifest) ? ($manifest['index.html'] ?? null) : null;
        if (!is_array($entry) || !isset($entry['file']) || !is_string($entry['file'])) {
            return new Response('Frontend build entry is missing.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $safeAsset = static function (string $path): ?string {
            if ($path === '' || strpos($path, '..') !== false || preg_match('#^[A-Za-z0-9._/-]+$#D', $path) !== 1) {
                return null;
            }
            return $path;
        };
        $script = $safeAsset($entry['file']);
        if ($script === null) {
            return new Response('Frontend build entry is invalid.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $assetBase = rtrim($basePath, '/') . '/assets/build/';
        $styles = '';
        if (isset($entry['css']) && is_array($entry['css'])) {
            foreach ($entry['css'] as $cssFile) {
                if (!is_string($cssFile) || ($safeCss = $safeAsset($cssFile)) === null) {
                    return new Response('Frontend stylesheet entry is invalid.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
                }
                $styles .= '<link rel="stylesheet" href="' . htmlspecialchars($assetBase . $safeCss, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
            }
        }

        $safeBasePath = htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeToken = htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeScript = htmlspecialchars($assetBase . $script, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="menumania-base-path" content="' . $safeBasePath . '">'
            . '<meta name="menumania-csrf-token" content="' . $safeToken . '">'
            . '<title>MenuMania</title>' . $styles
            . '</head><body><div id="root"></div><script type="module" crossorigin src="' . $safeScript . '"></script></body></html>';

        return new Response($html);
    };

    $isHttps = static function (): bool {
        $value = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS']) ? strtolower($_SERVER['HTTPS']) : '';
        return $value !== '' && $value !== 'off' && $value !== '0';
    };

    $router->add('GET', '/menu', static function (Request $request) use ($renderFrontend): Response {
        return $renderFrontend($request->basePath());
    });

    $router->add('GET', '/admin', static function (Request $request) use ($renderFrontend, $isHttps): Response {
        AdminSession::start($request->basePath(), $isHttps());
        if (!AdminSession::isAuthenticated()) {
            return new Response('', 303, ['Location' => $request->basePath() . '/login']);
        }
        return $renderFrontend($request->basePath(), AdminSession::csrfToken());
    });

    $router->add('GET', '/login', static function (Request $request) use ($installer, $loginController): Response {
        if (!$installer->isInstalled()) {
            return new Response('ابتدا نصب را کامل کنید.', 404);
        }
        return $loginController->login($request);
    });

    $router->add('POST', '/login', static function (Request $request) use ($installer, $loginController): Response {
        if (!$installer->isInstalled()) {
            return new Response('ابتدا نصب را کامل کنید.', 404);
        }
        return $loginController->login($request);
    });

    $router->add('POST', '/logout', static function (Request $request) use ($loginController): Response {
        return $loginController->logout($request);
    });

    $router->add('POST', '/api/merchant/media', static function (Request $request) use ($getMenuServices): Response {
        $upload = $_FILES['media'] ?? null;
        if (
            !is_array($upload)
            || !isset($upload['error'], $upload['tmp_name'], $upload['size'])
            || !is_int($upload['error'])
            || $upload['error'] !== UPLOAD_ERR_OK
            || !is_string($upload['tmp_name'])
            || !is_uploaded_file($upload['tmp_name'])
            || !is_int($upload['size'])
            || $upload['size'] < 1
            || $upload['size'] > 5 * 1024 * 1024
        ) {
            return new Response('Invalid Upload', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $actualSize = filesize($upload['tmp_name']);
        if ($actualSize === false || $actualSize !== $upload['size'] || $actualSize > 5 * 1024 * 1024) {
            return new Response('Invalid Upload Size', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $contents = file_get_contents($upload['tmp_name']);
        if (!is_string($contents) || strlen($contents) !== $actualSize) {
            return new Response('Invalid Upload Content', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $imageInfo = @getimagesize($upload['tmp_name']);
        if (
            !is_array($imageInfo)
            || !isset($imageInfo[0], $imageInfo[1], $imageInfo['mime'])
            || !is_int($imageInfo[0])
            || !is_int($imageInfo[1])
            || $imageInfo[0] < 1
            || $imageInfo[1] < 1
            || $imageInfo[0] > 8000
            || $imageInfo[1] > 8000
            || ($imageInfo[0] * $imageInfo[1]) > 25000000
        ) {
            return new Response('Invalid Image Dimensions', 415, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $detector = new finfo(FILEINFO_MIME_TYPE);
        $mediaType = $detector->file($upload['tmp_name']);
        if (!is_string($mediaType) || $mediaType !== $imageInfo['mime'] || !in_array($mediaType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return new Response('Unsupported Media Type', 415, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        try {
            $compressed = ImageCompressor::compress($contents, $mediaType);
        } catch (Throwable $exception) {
            return new Response('Image Could Not Be Processed', 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        try {
            return (new MediaUploadController($getMenuServices()))->store($request, $compressed[0], $compressed[1]);
        } catch (Throwable $exception) {
            return new Response('Service Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('GET', '/media', static function (Request $request) use ($getMenuServices): Response {
        $reference = isset($_GET['ref']) && is_string($_GET['ref']) ? $_GET['ref'] : '';
        try {
            return (new PublicMediaController($getMenuServices()))->serve($request, $reference);
        } catch (Throwable $exception) {
            return new Response('Not Found', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('GET', '/menu.json', static function (Request $request) use ($getMenuServices): Response {
        try {
            return (new PublicMenuController($getMenuServices()))->document($request);
        } catch (Throwable $exception) {
            return new Response('Menu Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('GET', '/api/merchant/menu', static function (Request $request) use ($getMenuServices): Response {
        try {
            return (new MerchantApiController($getMenuServices()))->getMenu($request);
        } catch (Throwable $exception) {
            return new Response('Service Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('POST', '/api/merchant/action', static function (Request $request) use ($getMenuServices): Response {
        $rawBody = file_get_contents('php://input');
        if (!is_string($rawBody) || strlen($rawBody) > 65536) {
            return new Response('Invalid Request', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        try {
            $payload = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return new Response('Invalid JSON', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!is_array($payload)) {
            return new Response('Invalid JSON', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        try {
            return (new MerchantApiController($getMenuServices()))->mutate($request, $payload);
        } catch (Throwable $exception) {
            return new Response('Service Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });


    $router->add('GET', '/api/merchant/backups', static function (Request $request) use ($getMenuServices): Response {
        try {
            return (new MenuBackupController($getMenuServices()))->list($request);
        } catch (Throwable $exception) {
            return new Response('Service Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('POST', '/api/merchant/backups/create', static function (Request $request) use ($getMenuServices): Response {
        try {
            return (new MenuBackupController($getMenuServices()))->create($request);
        } catch (Throwable $exception) {
            return new Response('Service Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('POST', '/api/merchant/backups/restore', static function (Request $request) use ($getMenuServices): Response {
        $rawBody = file_get_contents('php://input');
        if (!is_string($rawBody) || strlen($rawBody) > 8192) {
            return new Response('Invalid Request', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        try {
            $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return new Response('Invalid JSON', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (!is_array($payload)) {
            return new Response('Invalid JSON', 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        try {
            return (new MenuBackupController($getMenuServices()))->restore($request, $payload);
        } catch (Throwable $exception) {
            return new Response('Service Unavailable', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    });

    $router->add('GET', '/health', static function (): Response {
        return new Response('ok', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    });

    $maintenanceGuard->dispatch($request, static function () use ($router, $request): Response {
        return $router->dispatch($request);
    })->send();
} catch (InvalidArgumentException $exception) {
    (new Response('Bad Request', 400, ['Content-Type' => 'text/plain; charset=UTF-8']))->send();
} catch (Throwable $exception) {
    (new Response('Internal Server Error', 500, ['Content-Type' => 'text/plain; charset=UTF-8']))->send();
}
