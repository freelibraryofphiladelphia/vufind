<?php

/**
 * Free Library Symphony driver pickup-location test.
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

use FreeLibrary\ILS\Logic\PickupLocations;
use VuFind\Http\CachingDownloader;

/**
 * Free Library Symphony driver pickup-location test.
 *
 * @category VuFind
 * @package  Tests
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Page
 */
class SymphonyTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Branch IDs closed to pickup in the fixture configuration.
     */
    private const EXCLUDED_LIBRARIES = ['MATERIALS', 'BLIND'];

    /**
     * Canned LIBR policy list (branch ID => display name) standing in for
     * what SymWS would return.
     */
    private const POLICY_LIBRARIES = [
        'QUEEN' => 'Queen Memorial',
        'ANDORRA' => 'Andorra Branch',
        'CENTRAL' => 'Central Library',
        'COBBS' => 'Blanche A. Nixon/Cobbs Creek',
        'MATERIALS' => 'Materials Management',
        'BLIND' => 'Library for the Blind',
    ];

    /**
     * Fixture driver under test.
     *
     * @var SymphonyFixture
     */
    protected $driver;

    /**
     * Standard setup method.
     *
     * @return void
     */
    public function setUp(): void
    {
        $this->driver = $this->getDriver(
            $this->getService(['exclude' => self::EXCLUDED_LIBRARIES])
        );
    }

    /**
     * Build a pickup locations service from a [PickupLocations] config.
     *
     * @param array              $pickup     [PickupLocations] section contents
     * @param ?CachingDownloader $downloader HTTP client mock
     *
     * @return PickupLocations
     */
    protected function getService(
        array $pickup,
        ?CachingDownloader $downloader = null
    ): PickupLocations {
        // Unpack the way PickupLocationsFactory does from FreeLibrary.ini:
        return new PickupLocations(
            array_values((array)($pickup['exclude'] ?? [])),
            (string)($pickup['apiUrl'] ?? ''),
            filter_var($pickup['failClosed'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $downloader
        );
    }

    /**
     * Build a fixture driver with canned LIBR policies.
     *
     * @param PickupLocations $service Pickup locations service
     *
     * @return SymphonyFixture
     */
    protected function getDriver(PickupLocations $service): SymphonyFixture
    {
        $recordLoader = $this->createMock(\VuFind\Record\Loader::class);
        $driver = new SymphonyFixture($recordLoader, null, $service);
        $driver->setConfig([]);
        $driver->init();
        $driver->policyLists = ['LIBR' => self::POLICY_LIBRARIES];
        return $driver;
    }

    /**
     * Test that getPickUpLocations() excludes closed locations and sorts
     * the rest alphabetically by display name.
     *
     * @return void
     */
    public function testGetPickUpLocationsFiltersAndSortsAlphabetically()
    {
        $locations = $this->driver->getPickUpLocations();
        $this->assertSame(
            [
                ['locationID' => 'ANDORRA', 'locationDisplay' => 'Andorra Branch'],
                [
                    'locationID' => 'COBBS',
                    'locationDisplay' => 'Blanche A. Nixon/Cobbs Creek',
                ],
                ['locationID' => 'CENTRAL', 'locationDisplay' => 'Central Library'],
                ['locationID' => 'QUEEN', 'locationDisplay' => 'Queen Memorial'],
            ],
            $locations
        );
    }

    /**
     * Test that the alphabetical sort ignores letter case.
     *
     * @return void
     */
    public function testGetPickUpLocationsSortIsCaseInsensitive()
    {
        $this->driver->policyLists = [
            'LIBR' => [
                'ZEL' => 'Zeeland Avenue',
                'ABC' => 'avalon Branch',
            ],
        ];
        $ids = array_column($this->driver->getPickUpLocations(), 'locationID');
        $this->assertSame(['ABC', 'ZEL'], $ids);
    }

    /**
     * Test that locations stay sorted even when no rules are configured.
     *
     * @return void
     */
    public function testGetPickUpLocationsWithoutRulesStillSorts()
    {
        $driver = $this->getDriver($this->getService([]));
        $locations = $driver->getPickUpLocations();
        $ids = array_column($locations, 'locationID');
        $this->assertSame(['ANDORRA', 'COBBS', 'CENTRAL', 'BLIND', 'MATERIALS', 'QUEEN'], $ids);
    }

    /**
     * Test that the API whitelist further restricts pickup locations.
     *
     * @return void
     */
    public function testGetPickUpLocationsAppliesApiWhitelist()
    {
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')
            ->willReturn(
                (object)['data' => [['sirsi_id' => 'QUEEN'], ['sirsi_id' => 'ANDORRA']]]
            );
        $driver = $this->getDriver(
            $this->getService(
                [
                    'exclude' => self::EXCLUDED_LIBRARIES,
                    'apiUrl' => 'http://example/api',
                ],
                $downloader
            )
        );
        $ids = array_column($driver->getPickUpLocations(), 'locationID');
        $this->assertSame(['ANDORRA', 'QUEEN'], $ids);
    }

    /**
     * Test that an allowed patron home library remains the default.
     *
     * @return void
     */
    public function testGetDefaultPickUpLocationKeepsAllowedHomeLibrary()
    {
        $this->assertSame(
            'CENTRAL',
            $this->driver->getDefaultPickUpLocation(['library' => 'CENTRAL'])
        );
    }

    /**
     * Test that an excluded patron home library falls back to the first
     * alphabetically sorted allowed location.
     *
     * @return void
     */
    public function testGetDefaultPickUpLocationFallsBackWhenHomeLibraryExcluded()
    {
        $this->assertSame(
            'ANDORRA',
            $this->driver->getDefaultPickUpLocation(['library' => 'MATERIALS'])
        );
    }

    /**
     * Test that an excluded configured default also falls back.
     *
     * @return void
     */
    public function testGetDefaultPickUpLocationFallsBackForConfiguredDefault()
    {
        $this->driver->setConfig(
            ['Holds' => ['defaultPickUpLocation' => 'BLIND']]
        );
        $this->assertSame('ANDORRA', $this->driver->getDefaultPickUpLocation());
    }

    /**
     * Test that an allowed patron library missing from the available pickup
     * list falls back to a selectable location rather than preselecting a
     * branch the dropdown cannot show.
     *
     * @return void
     */
    public function testGetDefaultPickUpLocationFallsBackWhenNotAvailable()
    {
        $this->assertSame(
            'ANDORRA',
            $this->driver->getDefaultPickUpLocation(['library' => 'WELSHROAD'])
        );
    }

    /**
     * Test that no pickup location being allowed yields false rather than a
     * location that violates the pickup rules.
     *
     * @return void
     */
    public function testGetDefaultPickUpLocationReturnsFalseWhenNothingAllowed()
    {
        $driver = $this->getDriver(
            $this->getService([
                'exclude' => array_keys(self::POLICY_LIBRARIES),
            ])
        );
        $this->assertFalse(
            $driver->getDefaultPickUpLocation(['library' => 'MATERIALS'])
        );
    }
}
