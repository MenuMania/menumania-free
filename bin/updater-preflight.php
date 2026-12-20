<?php

declare(strict_types=1);

use MenuMania\\Free\\Host\\UpdaterLayout;
use MenuMania\\Free\\Install\\Installer;

require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

try {
    $projectRoot = dirname(__DIR__);
    $publicDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'public';
    $installer = Installer::fromEnvironment($projectRoot, $publicDirectory);
    $dataDirectory = $installer->ensureDirectory();
    $layout = UpdaterLayout::provision($dataDirectory, $publicDirectory);
    $layout->assertAtomicPointerSupport();
    $layout->releaseManager()->activeRelease();

    $publicKey = getenv('MENUMANIA_UPDATER_PUBLIC_KEY');
    $publicKeyConfigured = false;
    if (is_string($publicKey) && $publicKey !== '') {
        $decoded = base64_decode($publicKey, true);
        $publicKeyConfigured = is_string($decoded)
            && extension_loaded('sodium')
            && defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES')
            && strlen($decoded) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
    }

    $result = [
        'layout' => 'ready',
        'atomic_symlink_pointer' => 'supported',
        'sodium' => extension_loaded('sodium') ? 'available' : 'missing',
        'trusted_public_key' => $publicKeyConfigured ? 'configured' : 'missing_or_invalid',
        'update_execution' => 'disabled_in_this_stage',
    ];
    fwrite(STDOUT, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Updater preflight blocked: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
