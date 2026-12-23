<?php

/**
 * Clear Free Library cover caches for one Solr record.
 *
 * Usage:
 *   php clear-cover-cache.php RECORD_ID --dry-run
 *   php clear-cover-cache.php RECORD_ID
 */

declare(strict_types=1);

// Parse and validate command-line arguments.
$args = array_slice($argv, 1);

$dryRun = false;

if (in_array('--dry-run', $args, true)) {
    $dryRun = true;
    $args = array_values(array_diff($args, ['--dry-run']));
}

if (
    count($args) !== 1
    || !preg_match('/^[a-zA-Z0-9_-]+$/', $args[0])
) {
    fwrite(STDERR, "Usage: php clear-cover-cache.php RECORD_ID [--dry-run]\n");
    exit(1);
}

$recordId = $args[0];

// Determine the VuFind cache directory.
$localDir = getenv('VUFIND_LOCAL_DIR');
$cacheDir = getenv('VUFIND_CACHE_DIR')
    ?: ($localDir ? rtrim($localDir, '/') . '/cache' : null);

// Preserve the web cache directory before VuFind CLI initialization.
if (!$cacheDir || !is_dir($cacheDir)) {
    fwrite(STDERR, "Unable to locate VuFind cache directory.\n");
    exit(1);
}

$webCacheDir = realpath($cacheDir);

if ($webCacheDir === false) {
    fwrite(STDERR, "Unable to resolve VuFind cache directory.\n");
    exit(1);
}

// Initialize VuFind.
$app = require dirname(__DIR__, 3) . '/config/application.php';
$serviceManager = $app->getServiceManager();

// Load Free Library configuration.
$configManager = $serviceManager->get(
    \VuFind\Config\ConfigManagerInterface::class
);

$config = $configManager->getConfigObject('FreeLibrary');

$mediaBaseUrl = rtrim($config->Media->base_url, '/');
$catalogImagesPath = trim($config->Media->catalog_images_path, '/');

// Access the same availability cache used by Apache.
// Avoid VuFind's separate CLI cache directory.
$cacheFactory = $serviceManager->get(
    \Laminas\Cache\Service\StorageAdapterFactory::class
);

$availabilityCache = $cacheFactory->createFromArrayConfiguration([
    'adapter' => \Laminas\Cache\Storage\Adapter\Filesystem::class,
    'options' => [
        'cache_dir' => $webCacheDir,
        'namespace' => 'downloader-freelibrarymedia',
        'ttl' => 86400,
    ],
    'plugins' => [
        ['name' => 'serializer'],
    ],
]);

$hash = md5('Solr|' . $recordId);

foreach (['small', 'medium', 'large'] as $size) {
    $coverFile = sprintf(
        '%s/covers/%s/ID%s.jpg',
        $webCacheDir,
        $size,
        $hash
    );

    $url = sprintf(
        '%s/%s/%s/images/%s.jpg',
        $mediaBaseUrl,
        $catalogImagesPath,
        rawurlencode($recordId),
        $size
    );

    $cacheKey = md5($url);

    if ($dryRun) {
        $availabilityExists = $availabilityCache->hasItem($cacheKey);

        echo "  Availability cache entry exists: "
            . ($availabilityExists ? 'YES' : 'NO') . "\n";
    }

    echo "Size: $size\n";
    echo "  Cover: $coverFile\n";
    echo "  Availability key: $cacheKey\n";

    if ($dryRun) {
        echo "  DRY RUN: No changes made.\n";
        continue;
    }

    if (is_file($coverFile)) {
        if (!unlink($coverFile)) {
            throw new RuntimeException("Unable to remove $coverFile");
        }
        echo "  Cover removed.\n";
    }

    if ($availabilityCache->hasItem($cacheKey)) {
        if (!$availabilityCache->removeItem($cacheKey)) {
            throw new RuntimeException(
                "Unable to invalidate availability cache for $url"
            );
        }

        echo "  Availability entry invalidated.\n";
    } else {
        echo "  No availability entry to invalidate.\n";
    }
}

echo "Done.\n";
