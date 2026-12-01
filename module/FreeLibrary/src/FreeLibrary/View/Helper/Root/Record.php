<?php

namespace FreeLibrary\View\Helper\Root;

class Record extends \VuFind\View\Helper\Root\Record
{
    /**
     * Get HTML to render a title.
     *
     * @param int $maxLength Maximum length of non-highlighted title.
     *
     * @return string
     */
    public function getTitleHtml($maxLength = 180)
    {
        $highlightedTitle = $this->driver->tryMethod('getHighlightedTitle');

        // Retrieve full title from Solr
        $rawData = $this->driver->getRawData();
        $title = !empty($rawData['title_full'])
            ? $rawData['title_full']
            : $this->driver->tryMethod('getTitle');

        if ('' !== $highlightedTitle) {
            $highlight = $this->getView()->plugin('highlight');
            $addEllipsis = $this->getView()->plugin('addEllipsis');
            return $highlight($addEllipsis($highlightedTitle, $title));
        }
        if ('' !== trim($title)) {
            $escape = $this->getView()->plugin('escapeOrCleanHtml');
            $truncate = $this->getView()->plugin('truncate');
            return $escape($truncate($title, $maxLength), dataContext: 'title', renderingContext: 'link');
        }
        $transEsc = $this->getView()->plugin('transEsc');
        return $transEsc('Title not available');
    }
}
