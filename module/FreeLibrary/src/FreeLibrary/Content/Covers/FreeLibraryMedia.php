<?php

namespace FreeLibrary\Content\Covers;

use VuFind\Content\AbstractCover;

class FreeLibraryMedia extends AbstractCover
{
    protected $supportsRecordid = true;

    protected $cacheAllowed = true;

    protected $directUrls = false;

    /**
     * Get cover image URL from the Free Library Media server.
     */
    public function getUrl($key, $size, $ids)
    {
        if (empty($ids['recordid'])) {
            return false;
        }

        $recordId = (string)$ids['recordid'];

        // Validate record ID.
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $recordId)) {
            return false;
        }

        // Validate requested image size.
        if (!in_array($size, ['small', 'medium', 'large'], true)) {
            $size = 'medium';
        }

        $url = sprintf(
            'https://media.freelibrary.org/assets/catalog/items/%s/images/%s.jpg',
            rawurlencode($recordId),
            $size
        );

        // Check whether the image exists.
        $headers = @get_headers($url);

        if ($headers && preg_match('/^HTTP\/\S+\s+200\b/', $headers[0])) {
            return $url;
        }

        return false;
    }
}
