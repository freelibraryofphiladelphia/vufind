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
use VuFind\Config\Config;
use VuFind\Config\ConfigManagerInterface;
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
     * Build a service with a mocked config loader.
     *
     * @param ?Config            $pickupConfig FreeLibrary.ini contents
     *                                         (null = file missing)
     * @param ?CachingDownloader $downloader   HTTP client mock
     *
     * @return PickupLocations
     */
    protected function getService(
        ?Config $pickupConfig = null,
        ?CachingDownloader $downloader = null
    ): PickupLocations {
        $loader = $this->createMock(ConfigManagerInterface::class);
        if (null === $pickupConfig) {
            $loader->method('getConfigObject')
                ->willThrowException(new \VuFind\Exception\ConfigException('not found'));
        } else {
            $loader->method('getConfigObject')
                ->with('FreeLibrary.ini')
                ->willReturn($pickupConfig);
        }
        return new PickupLocations($loader, $downloader);
    }

    /**
     * Build a [PickupLocations]-style configuration.
     *
     * @param array $pickup Contents of the [PickupLocations] section
     *
     * @return Config
     */
    protected function getConfig(array $pickup = []): Config
    {
        return new Config(['PickupLocations' => $pickup]);
    }

    /**
     * Build a downloader mock returning an active-branch whitelist.
     *
     * @param mixed $data Value for the "data" property (or throws when
     * an \Exception is passed through $throw)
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
     * Test that a missing configuration file allows every location.
     *
     * @return void
     */
    public function testAllowsEverythingWhenConfigMissing()
    {
        $service = $this->getService();
        $this->assertTrue($service->isAllowed('MAIN'));
        $this->assertTrue($service->isAllowed('MATERIALS'));
    }

    /**
     * Test that an empty configuration allows every location.
     *
     * @return void
     */
    public function testAllowsEverythingWithEmptyConfig()
    {
        $service = $this->getService($this->getConfig());
        $this->assertTrue($service->isAllowed('MAIN'));
    }

    /**
     * Test that static exclusions match case-insensitively.
     *
     * @return void
     */
    public function testStaticExclusionsAreCaseInsensitive()
    {
        $service = $this->getService(
            $this->getConfig(['exclude' => ['MATERIALS', 'BlIND']])
        );
        $this->assertFalse($service->isAllowed('materials'));
        $this->assertFalse($service->isAllowed('BLIND'));
        $this->assertTrue($service->isAllowed('MAIN'));
    }

    /**
     * Test that a scalar exclude entry is treated as a single-item list.
     *
     * @return void
     */
    public function testScalarExcludeIsTreatedAsList()
    {
        $service = $this->getService($this->getConfig(['exclude' => 'MATERIALS']));
        $this->assertFalse($service->isAllowed('MATERIALS'));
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
            ->with('PickupLocations', 'PickupLocations', 'FreeLibrary.ini');
        $downloader->expects($this->once())->method('downloadJson')
            ->with('http://example/api')
            ->willReturn(
                (object)['data' => [['sirsi_id' => 'main'], ['sirsi_id' => 'QUEEN']]]
            );
        $service = $this->getService(
            $this->getConfig(['apiUrl' => 'http://example/api']),
            $downloader
        );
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
            $this->getConfig([
                'exclude' => ['MATERIALS'],
                'apiUrl' => 'http://example/api',
            ]),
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
            $this->getConfig([
                'exclude' => ['MATERIALS'],
                'apiUrl' => 'http://example/api',
            ]),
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
            $this->getConfig([
                'apiUrl' => 'http://example/api',
                'failClosed' => 'true',
            ]),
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
        $service = $this->getService(
            $this->getConfig([
                'apiUrl' => 'http://example/api',
                'failClosed' => 'true',
            ])
        );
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
        $service = $this->getService(
            $this->getConfig([
                'apiUrl' => 'http://example/api',
                'exclude' => ['MATERIALS'],
            ])
        );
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
        $service = $this->getService(
            $this->getConfig(['apiUrl' => 'http://example/api']),
            $downloader
        );
        $this->assertTrue($service->isAllowed('MAIN'));

        // Entry without a sirsi_id:
        $downloader = $this->createMock(CachingDownloader::class);
        $downloader->method('downloadJson')
            ->willReturn((object)['data' => [['name' => 'No ID']]]);
        $service = $this->getService(
            $this->getConfig([
                'apiUrl' => 'http://example/api',
                'failClosed' => 'true',
            ]),
            $downloader
        );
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
        $service = $this->getService($this->getConfig(), $downloader);
        $this->assertTrue($service->isAllowed('MAIN'));
    }
}
