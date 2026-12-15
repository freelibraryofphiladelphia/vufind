<?php

namespace FreeLibrary\RecordDriver;

class SolrOverdrive extends \VuFind\RecordDriver\SolrOverdrive
{
    /**
     * Get OverDrive ID from MARC 037$a, falling back to 856$u.
     *
     * @return string
     */
    public function getOverdriveID()
    {

        $this->logWarning(
            'FreeLibrary CUSTOM SolrOverdrive ACTIVE: ' .
            $this->getUniqueID()
        );

        // First, use VuFind's existing extraction.
        $id = parent::getOverdriveID();

        // Only accept a valid UUID from 037$a.
        if (
            is_string($id) &&
            preg_match(
                '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i',
                $id
            )
        ) {
            return strtolower($id);
        }

        // Fallback for MARC records containing OverDrive URLs.
        if ($this->getIsMarc()) {
            $urls = $this->getFieldArray('856', ['u']);

            $this->logWarning(
                'FreeLibrary 856 URLs for record ' .
                $this->getUniqueID() . ': ' .
                json_encode($urls)
            );

            foreach ($urls as $url) {
                $parts = parse_url($url);

                if (
                    !isset($parts['path'], $parts['query']) ||
                    !preg_match(
                        '~(?:^|/)ContentDetails\.htm$~i',
                        $parts['path']
                    )
                ) {
                    continue;
                }

                parse_str($parts['query'], $params);

                $candidate = $params['ID'] ?? $params['id'] ?? null;

                if (
                    is_string($candidate) &&
                    preg_match(
                        '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i',
                        $candidate
                    )
                ) {

                    $this->logWarning(
                        'FreeLibrary OverDrive fallback: record ' .
                        $this->getUniqueID() .
                        ' extracted ID ' . strtolower($candidate)
                    );

                    return strtolower($candidate);
                }
            }
        }

        return '';
    }
}
