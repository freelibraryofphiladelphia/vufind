<?php

namespace FreeLibrary\View\Helper;

use Laminas\View\Helper\AbstractHelper;
use VuFind\RecordDriver\AbstractBase;

class HoldHelper extends AbstractHelper
{
    /**
     * Return this helper instance so its methods can be called.
     *
     * @return self
     */
    public function __invoke(): self
    {
        return $this;
    }

    /**
     * Determine whether a record has at least one holdable item.
     *
     * @param AbstractBase $driver VuFind record driver
     *
     * @return bool
     */
    public function isHoldable(AbstractBase $driver): bool
    {
        $holdings = $driver->getRealTimeHoldings();

        foreach ($holdings['holdings'] ?? [] as $location) {
            foreach ($location['items'] ?? [] as $item) {
                if (!empty($item['is_holdable'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determine whether a record is one of several OverDrive formats.
     *
     * @param AbstractBase $driver VuFind record driver
     *
     * @return bool
     */
    public function isOverDrive(AbstractBase $driver): bool
    {
        $isOverDrive = false;

        foreach ($driver->getFormats() as $format) {
            if (stripos($format, 'OverDrive') !== false) {
                $isOverDrive = true;
                break;
            }
        }

        return $isOverDrive;
    }
}
