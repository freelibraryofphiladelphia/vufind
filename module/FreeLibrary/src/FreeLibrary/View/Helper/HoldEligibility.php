<?php

namespace FreeLibrary\View\Helper;

use Laminas\View\Helper\AbstractHelper;
use VuFind\RecordDriver\AbstractBase;

class HoldEligibility extends AbstractHelper
{
  /**
   * Determine whether a record has at least one holdable item.
   *
   * @param AbstractBase $driver VuFind record driver
   *
   * @return bool
   */
  public function __invoke(AbstractBase $driver): bool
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
}
