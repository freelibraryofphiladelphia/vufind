<?php

namespace FreeLibrary\AjaxHandler;

class GetItemStatuses extends \VuFind\AjaxHandler\GetItemStatuses
{
  /**
   * Add record-level hold eligibility to AJAX status results.
   *
   * @param array  $record            Individual item records
   * @param string $locationSetting   Location display setting
   * @param string $callnumberSetting Call number display setting
   *
   * @return array
   */
  protected function getItemStatus( $record, $locationSetting, $callnumberSetting) {

    $result = parent::getItemStatus( $record, $locationSetting, $callnumberSetting);

    $result['is_holdable'] = false;

    foreach ($record as $item) {
      if (!empty($item['is_holdable'])) {
        $result['is_holdable'] = true;
        break;
      }
    }

    return $result;
  }
}
