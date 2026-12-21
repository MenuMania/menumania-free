<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

/**
 * Fixed Self-host release package paths.
 *
 * The Core archive validator accepts directory prefixes, not root-level files.
 * All executable release bootstrap code therefore lives under src/, while
 * public assets/front controller and Composer runtime live under public/ and
 * vendor/. Persistent state and host configuration are never package paths.
 */
final class UpdaterPackagePathPolicy
{
    /** @var string[] */
    private const ALLOWED_PATH_PREFIXES = [
        'public/',
        'src/',
        'vendor/',
    ];

    /** @return string[] */
    public static function allowedPathPrefixes(): array
    {
        return self::ALLOWED_PATH_PREFIXES;
    }
}
