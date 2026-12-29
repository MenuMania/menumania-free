<?php

declare(strict_types=1);

use MenuMania\Free\Http\Request;
use MenuMania\Free\Host\ActiveReleaseBootstrap;
use MenuMania\Free\Host\UpdaterLayout;

require dirname(__DIR__) . '/bootstrap.php';

function activeReleaseAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function activeReleaseRemoveTree(string $directory): void
{
    if (is_link($directory)) {
        unlink($directory);
        return;
    }
    if (!is_dir($directory)) {
        if (file_exists($directory)) {
            @chmod($directory, 0600);
            unlink($directory);
        }
        return;
    }

    @chmod($directory, 0700);
    $entries = scandir($directory);
    if (!is_array($entries)) {
        throw new RuntimeException('Unable to inspect test directory during cleanup.');
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        activeReleaseRemoveTree($directory . DIRECTORY_SEPARATOR . $entry);
    }
    if (!rmdir($directory)) {
        throw new RuntimeException('Unable to remove test directory.');
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menumania-active-bootstrap-' . bin2hex(random_bytes(6));
$public = $root . DIRECTORY_SEPARATOR . 'public';
$data = $root . DIRECTORY_SEPARATOR . 'private-data';
mkdir($public . DIRECTORY_SEPARATOR . 'assets', 0700, true);
mkdir($data, 0700, true);
file_put_contents($public . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'legacy.css', 'legacy');
chmod($public . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'legacy.css', 0600);

try {
    $composerLoader = null;
    $rootHostPaths = [];
    foreach (\Composer\Autoload\ClassLoader::getRegisteredLoaders() as $candidateLoader) {
        $prefixes = $candidateLoader->getPrefixesPsr4();
        if (isset($prefixes['MenuMania\\Free\\'])) {
            $composerLoader = $candidateLoader;
            $rootHostPaths = $prefixes['MenuMania\\Free\\'];
            break;
        }
    }
    activeReleaseAssert($composerLoader instanceof \Composer\Autoload\ClassLoader, 'The root Composer loader must be available.');

    $stableSource = $root . DIRECTORY_SEPARATOR . 'stable-src';
    $releaseSource = $root . DIRECTORY_SEPARATOR . 'release-src';
    mkdir($stableSource . DIRECTORY_SEPARATOR . 'Host', 0700, true);
    mkdir($releaseSource . DIRECTORY_SEPARATOR . 'Host', 0700, true);
    file_put_contents(
        $stableSource . DIRECTORY_SEPARATOR . 'Host' . DIRECTORY_SEPARATOR . 'ActiveReleaseAutoloadProbe.php',
        "<?php\nnamespace MenuMania\\Free\\Host;\nfinal class ActiveReleaseAutoloadProbe { public const ORIGIN = 'stable'; }\n"
    );
    file_put_contents(
        $releaseSource . DIRECTORY_SEPARATOR . 'Host' . DIRECTORY_SEPARATOR . 'ActiveReleaseAutoloadProbe.php',
        "<?php\nnamespace MenuMania\\Free\\Host;\nfinal class ActiveReleaseAutoloadProbe { public const ORIGIN = 'release'; }\n"
    );

    $composerLoader->setPsr4('MenuMania\\Free\\', []);
    $releaseLoader = new \Composer\Autoload\ClassLoader();
    $releaseLoader->addPsr4('MenuMania\\Free\\', $releaseSource);
    $releaseLoader->register();
    activeReleaseAssert(
        class_exists('MenuMania\\Free\\Host\\ActiveReleaseAutoloadProbe'),
        'The selected release autoloader must resolve host classes.'
    );
    activeReleaseAssert(
        \MenuMania\Free\Host\ActiveReleaseAutoloadProbe::ORIGIN === 'release',
        'The stable root autoloader must not shadow the selected release code.'
    );
    $releaseLoader->unregister();
    $composerLoader->setPsr4('MenuMania\\Free\\', $rootHostPaths);

    mkdir($root . '/fresh-var', 0755);
    chmod($root . '/fresh-var', 0755);
    activeReleaseAssert(
        ActiveReleaseBootstrap::resolve($root . '/fresh-var', $public) === null,
        'A freshly cloned data directory must not block the installation.'
    );
    activeReleaseAssert(
        ActiveReleaseBootstrap::resolve($data, $public) === null,
        'A legacy installation without updater directories must keep its flat entrypoint.'
    );

    $outsideAsset = $root . DIRECTORY_SEPARATOR . 'outside.css';
    file_put_contents($outsideAsset, 'outside');
    symlink($outsideAsset, $public . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'linked.css');
    $legacyAsset = ActiveReleaseBootstrap::assetFile(null, $public, 'legacy.css');
    activeReleaseAssert(is_string($legacyAsset) && file_get_contents($legacyAsset) === 'legacy', 'Legacy assets must remain available through the stable asset route.');
    activeReleaseAssert(ActiveReleaseBootstrap::assetFile(null, $public, '../private.txt') === null, 'Asset traversal must be rejected.');
    activeReleaseAssert(ActiveReleaseBootstrap::assetFile(null, $public, 'linked.css') === null, 'Symbolic-link assets must be rejected.');
    activeReleaseAssert(ActiveReleaseBootstrap::assetContentType('app.css') === 'text/css; charset=UTF-8', 'CSS content type must be stable.');
    activeReleaseAssert(ActiveReleaseBootstrap::assetContentType('payload.php') === null, 'Executable assets must not be served.');

    $layout = UpdaterLayout::provision($data, $public);
    activeReleaseAssert(ActiveReleaseBootstrap::resolve($data, $public) === null, 'A provisioned layout without an active pointer must remain on the flat installation.');

    $manager = $layout->releaseManager();
    $staging = $manager->createStagingDirectory('1.0.0');
    mkdir($staging . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'build', 0700, true);
    $releaseIndex = $staging . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php';
    $releaseCss = $staging . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'app.css';
    $releaseJs = $staging . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'app.js';
    file_put_contents($releaseIndex, '<?php echo "release";');
    file_put_contents($releaseCss, 'release-css');
    file_put_contents($releaseJs, 'release-js');
    chmod($releaseIndex, 0600);
    chmod($releaseCss, 0600);
    chmod($releaseJs, 0600);
    $release = $manager->promoteStagingDirectory($staging, '1.0.0');
    $manager->activate($release);

    $active = ActiveReleaseBootstrap::resolve($data, $public);
    activeReleaseAssert($active === $release, 'The stable resolver must return the canonical active release.');
    activeReleaseAssert(
        ActiveReleaseBootstrap::entryPoint($active) === $release . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php',
        'The active front controller must resolve inside the immutable release.'
    );

    $releaseAsset = ActiveReleaseBootstrap::assetFile($active, $public, 'build/app.js');
    activeReleaseAssert(is_string($releaseAsset) && file_get_contents($releaseAsset) === 'release-js', 'Nested active-release assets must resolve from the selected release.');
    activeReleaseAssert(ActiveReleaseBootstrap::assetFile($active, $public, 'missing.js') === null, 'Missing active-release assets must not fall back to stale legacy assets.');
    activeReleaseAssert(ActiveReleaseBootstrap::assetFile($active, $public, '../legacy.css') === null, 'Active-release asset traversal must be rejected.');

    $subdirectoryRequest = Request::fromUri('GET', '/cafe/menu', '/cafe/index.php');
    activeReleaseAssert($subdirectoryRequest->basePath() === '/cafe', 'The stable front controller must preserve subdirectory request context.');

    $badStaging = $manager->createStagingDirectory('2.0.0');
    mkdir($badStaging . DIRECTORY_SEPARATOR . 'public', 0700, true);
    $badReadme = $badStaging . DIRECTORY_SEPARATOR . 'README.txt';
    file_put_contents($badReadme, 'no front controller');
    chmod($badReadme, 0600);
    $badRelease = $manager->promoteStagingDirectory($badStaging, '2.0.0');
    $manager->activate($badRelease);
    $badActive = ActiveReleaseBootstrap::resolve($data, $public);
    $rejected = false;
    try {
        ActiveReleaseBootstrap::entryPoint((string) $badActive);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    activeReleaseAssert($rejected, 'An active release without a safe public front controller must fail closed.');

    unlink($layout->activePointer());
    file_put_contents($layout->activePointer(), 'not-a-symlink');
    $rejected = false;
    try {
        ActiveReleaseBootstrap::resolve($data, $public);
    } catch (Throwable $exception) {
        $rejected = true;
    }
    activeReleaseAssert($rejected, 'A corrupt active pointer must fail closed instead of falling back to the flat app.');

    $insidePublic = $public . DIRECTORY_SEPARATOR . 'private-data';
    mkdir($insidePublic, 0700);
    $rejected = false;
    try {
        ActiveReleaseBootstrap::resolve($insidePublic, $public);
    } catch (RuntimeException $exception) {
        $rejected = true;
    }
    activeReleaseAssert($rejected, 'Updater data nested inside the public web root must be rejected.');
} finally {
    activeReleaseRemoveTree($root);
}

echo "Active release bootstrap tests passed.\n";
