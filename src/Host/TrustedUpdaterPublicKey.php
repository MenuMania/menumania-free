<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use RuntimeException;

/**
 * Loads the pinned Ed25519 public key from trusted host environment config.
 *
 * The key is never read from a release package or persisted by this class.
 */
final class TrustedUpdaterPublicKey
{
    public static function fromEnvironment(): string
    {
        if (
            !extension_loaded('sodium')
            || !defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES')
        ) {
            throw new RuntimeException('The sodium extension is required for updater trust configuration.');
        }

        $encoded = getenv('MENUMANIA_UPDATER_PUBLIC_KEY');
        if (!is_string($encoded) || $encoded === '' || trim($encoded) !== $encoded) {
            throw new RuntimeException('A trusted updater public key is not configured.');
        }

        $decoded = base64_decode($encoded, true);
        if (
            !is_string($decoded)
            || base64_encode($decoded) !== $encoded
            || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        ) {
            throw new RuntimeException('The trusted updater public key configuration is invalid.');
        }

        return $decoded;
    }
}
