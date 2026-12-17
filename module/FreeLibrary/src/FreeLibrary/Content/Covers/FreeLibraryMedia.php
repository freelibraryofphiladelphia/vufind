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
        protected StorageInterface $cache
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
            'https://media.freelibrary.org/assets/catalog/items/%s/images/%s.jpg',
            rawurlencode($recordId),
            $size
        );

        $cacheKey = md5($url);

        // Check cached availability first.
        if ($this->cache->hasItem($cacheKey)) {
            return $this->cache->getItem($cacheKey) ? $url : false;
        }

        // Check the remote server.
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $result = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($result !== false && $status === 200) {
            $this->cache->setItem($cacheKey, true);
            return $url;
        }

        if ($result !== false && $status === 404) {
            $this->cache->setItem($cacheKey, false);
        }

        // Do not cache temporary network or server failures.
        return false;
    }
}
