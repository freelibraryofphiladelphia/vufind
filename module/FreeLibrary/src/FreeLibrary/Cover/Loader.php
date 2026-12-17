<?php

namespace FreeLibrary\Cover;

use VuFind\Cover\Loader as VuFindLoader;

class Loader extends VuFindLoader
{
    protected function determineLocalFile($ids)
    {
        if (
            ($ids['source'] ?? null) === 'Solr'
            && !empty($ids['recordid'])
        ) {
            return $this->getCachePath(
                $this->size,
                'ID' . md5($ids['source'] . '|' . $ids['recordid'])
            );
        }

        return parent::determineLocalFile($ids);
    }
}
