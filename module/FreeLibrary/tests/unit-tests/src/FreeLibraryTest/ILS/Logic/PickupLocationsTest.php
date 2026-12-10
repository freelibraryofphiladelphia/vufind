<?php

/**
 * Pickup location logic test.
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

namespace FreeLibraryTest\ILS\Logic;

use FreeLibrary\ILS\Logic\PickupLocations;
use VuFind\Http\CachingDownloader;

/**
 * Pickup location logic test.
 *
 * @category VuFind
 * @package  Tests
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Page
 */
class PickupLocationsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Build a pickup locations service from constructor arguments (the
     * same shape PickupLocationsFactory unpacks from FreeLibrary.ini).
     *
     * @param array              $excluded   Excluded pickup location IDs
     * @param string             $apiUrl     Whitelist API URL ('' = none)
     * @param bool               $failClosed Whether unavailable APIs block
     * @param ?CachingDownloader $downloader HTTP client mock
     *
     * @return PickupLocations
     */
    protected function getService(
        array $excluded = [],
        string $apiUrl = '',
        bool $failClosed = false,
        ?CachingDownloader $downloader = null
    ): PickupLocations {
        return new PickupLocations($excluded, $apiUrl, $failClosed, $downloader);
    }

    /**
     * Build a downloader mock returning an active-branch whitelist.
     *
     * @param mixed $data Value for the "data" property of the response
     *
     * @return CachingDownloader
     */
    protected function getWhitelistDownloader($data): CachingDownloader
    {
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')
            ->willReturn((object)['data' => $data]);
        return $downloader;
    }

    /**
     * Test that an unconfigured service (what a missing FreeLibrary.ini
     * yields through the factory) allows every location.
     *
     * @return void
     */
    public function testAllowsEverythingWhenUnconfigured()
    {
        $service = $this->getService();
        $this->assertTrue($service->isAllowed('MAIN'));
        $this->assertTrue($service->isAllowed('MATERIALS'));
    }

    /**
     * Test that static exclusions match case-insensitively.
     *
     * @return void
     */
    public function testStaticExclusionsAreCaseInsensitive()
    {
        $service = $this->getService(['MATERIALS', 'BlIND']);
        $this->assertFalse($service->isAllowed('materials'));
        $this->assertFalse($service->isAllowed('BLIND'));
        $this->assertTrue($service->isAllowed('MAIN'));
    }

    /**
     * Test that the API whitelist restricts pickup to active branches and
     * is fetched only once per request.
     *
     * @return void
     */
    public function testApiWhitelistRestrictsLocations()
    {
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->expects($this->once())->method('setUpCache')
            ->with('PickupLocations', 'PickupLocations', 'FreeLibrary');
        $downloader->expects($this->once())->method('downloadJson')
            ->with('http://example/api')
            ->willReturn(
                (object)['data' => [['sirsi_id' => 'main'], ['sirsi_id' => 'QUEEN']]]
            );
        $service = $this->getService([], 'http://example/api', false, $downloader);
        $this->assertTrue($service->isAllowed('MAIN'));
        $this->assertTrue($service->isAllowed('queen'));
        $this->assertFalse($service->isAllowed('ANDORRA'));
    }

    /**
     * Test that static exclusions win over the API whitelist.
     *
     * @return void
     */
    public function testStaticExcludeBeatsApiWhitelist()
    {
        $service = $this->getService(
            ['MATERIALS'],
            'http://example/api',
            false,
            $this->getWhitelistDownloader([['sirsi_id' => 'MATERIALS']])
        );
        $this->assertFalse($service->isAllowed('MATERIALS'));
    }

    /**
     * Test that an unreachable API fails open (static rules still apply)
     * when failClosed is not set.
     *
     * @return void
     */
    public function testApiFailureFailsOpenByDefault()
    {
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')
            ->willThrowException(new \Exception('connection refused'));
        $service = $this->getService(
            ['MATERIALS'],
            'http://example/api',
            false,
            $downloader
        );
        $this->assertTrue($service->isAllowed('ANDORRA'));
        $this->assertFalse($service->isAllowed('MATERIALS'));
    }

    /**
     * Test that an unreachable API blocks all pickup when failClosed is on.
     *
     * @return void
     */
    public function testApiFailureFailsClosedWhenConfigured()
    {
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')
            ->willThrowException(new \Exception('connection refused'));
        $service = $this->getService(
            [],
            'http://example/api',
            true,
            $downloader
        );
        $this->assertFalse($service->isAllowed('MAIN'));
    }

    /**
     * Test that a configured API without a downloader honors failClosed.
     *
     * @return void
     */
    public function testConfiguredApiWithoutDownloaderFailsClosed()
    {
        $service = $this->getService([], 'http://example/api', true);
        $this->assertFalse($service->isAllowed('MAIN'));
    }

    /**
     * Test that a configured API without a downloader still fails open to
     * the static list when failClosed is unset.
     *
     * @return void
     */
    public function testConfiguredApiWithoutDownloaderFailsOpenByDefault()
    {
        $service = $this->getService(['MATERIALS'], 'http://example/api');
        $this->assertTrue($service->isAllowed('MAIN'));
        $this->assertFalse($service->isAllowed('MATERIALS'));
    }

    /**
     * Test that a malformed API response is treated as an API failure.
     *
     * @return void
     */
    public function testInvalidApiResponseTreatedAsFailure()
    {
        // Missing data:
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')->willReturn((object)['oops' => true]);
        $service = $this->getService([], 'http://example/api', false, $downloader);
        $this->assertTrue($service->isAllowed('MAIN'));

        // Entry without a sirsi_id:
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')
            ->willReturn((object)['data' => [['name' => 'No ID']]]);
        $service = $this->getService([], 'http://example/api', true, $downloader);
        $this->assertFalse($service->isAllowed('MAIN'));
    }

    /**
     * Test that no API call is made when no apiUrl is configured.
     *
     * @return void
     */
    public function testNoApiCallWithoutApiUrl()
    {
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->expects($this->never())->method('downloadJson');
        $service = $this->getService([], '', false, $downloader);
        $this->assertTrue($service->isAllowed('MAIN'));
    }
}
