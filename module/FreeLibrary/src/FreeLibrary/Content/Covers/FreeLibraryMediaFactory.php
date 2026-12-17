<?php

namespace FreeLibrary\Content\Covers;

use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use VuFind\Cache\Manager as CacheManager;

class FreeLibraryMediaFactory implements FactoryInterface
{
    public function __invoke(
        ContainerInterface $container,
        $requestedName,
        ?array $options = null
    ) {
        $cacheManager = $container->get(CacheManager::class);

        $cacheName = $cacheManager->addDownloaderCache(
            'freelibrarymedia',
            ['ttl' => 86400]
        );

        $cache = $cacheManager->getCache($cacheName);

        $httpService = $container->get(
            \VuFindHttp\HttpService::class
        );

        return new FreeLibraryMedia($cache, $httpService);
    }
}
