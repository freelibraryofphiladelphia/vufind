<?php

/**
 * Symphony driver fixture.
 *
 * PHP version 8
 *
 * Copyright (C) Free Library of Philadelphia 2026.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License version 2,
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, see
 * <https://www.gnu.org/licenses/>.
 *
 * @category VuFind
 * @package  Tests
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Page
 */

namespace FreeLibraryTest\ILS\Driver;

use FreeLibrary\ILS\Driver\Symphony as FreeLibrarySymphony;

/**
 * Fixture subclass providing canned policy lists so the pickup location
 * customizations can be exercised without SymWS access.
 *
 * @category VuFind
 * @package  Tests
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Page
 */
class SymphonyFixture extends FreeLibrarySymphony
{
    /**
     * Canned policy lists, keyed by policy type.
     *
     * @var array
     */
    public array $policyLists = [];

    /**
     * Get a canned policy list.
     *
     * @param string $policyType Policy type
     *
     * @return array
     */
    protected function getPolicyList($policyType)
    {
        return $this->policyLists[$policyType] ?? [];
    }
}
