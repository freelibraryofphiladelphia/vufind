<?php

namespace FreeLibrary\Content\Covers;

use Laminas\Cache\Storage\StorageInterface;
use VuFind\Content\AbstractCover;

class FreeLibraryMedia extends AbstractCover
{
    protected $supportsRecordid = true;
    protected $cacheAllowed = true;
    protected $directUrls = false;

    public function __construct(
        protected StorageInterface $cache,
        protected \VuFindHttp\HttpService $httpService,
        protected string $mediaBaseUrl,
        protected string $catalogImagesPath
    ) {
    }

    public function getUrl($key, $size, $ids)
    {
        if (empty($ids['recordid'])) {
            return false;
        }

        $recordId = (string)$ids['recordid'];

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $recordId)) {
            return false;
        }

        if (!in_array($size, ['small', 'medium', 'large'], true)) {
            $size = 'medium';
        }

        $url = sprintf(
            '%s/%s/%s/images/%s.jpg',
            $this->mediaBaseUrl,
            $this->catalogImagesPath,
            rawurlencode($recordId),
            $size
        );

        $cacheKey = md5($url);

        // Check cached availability first.
        if ($this->cache->hasItem($cacheKey)) {
            return $this->cache->getItem($cacheKey) ? $url : false;
        }

        // Check the remote server using VuFind's HTTP service.
        try {
            $client = $this->httpService->createClient($url);

            $client->setMethod('HEAD');

            $client->setOptions([
                'timeout' => 2,
                'maxredirects' => 0,
            ]);

            $response = $client->send();
            $status = $response->getStatusCode();

            if ($status === 200) {
                $this->cache->setItem($cacheKey, true);
                return $url;
            }

            if ($status === 404) {
                $this->cache->setItem($cacheKey, false);
            }
        } catch (\Exception $e) {
            // Allow Syndetics fallback without caching transient failures.
        }

        return false;
    }
}
