<?php

/**
 * Pickup locations service factory test.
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
use FreeLibrary\ILS\Logic\PickupLocationsFactory;
use Laminas\ServiceManager\ServiceManager;
use VuFind\Config\ConfigManagerInterface;
use VuFind\Exception\ConfigException;
use VuFind\Http\CachingDownloader;

/**
 * Pickup locations service factory test.
 *
 * @category VuFind
 * @package  Tests
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Page
 */
class PickupLocationsFactoryTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Caching downloader mock shared by the container.
     *
     * @var CachingDownloader
     */
    protected $downloader;

    /**
     * Standard setup method.
     *
     * @return void
     */
    public function setUp(): void
    {
        $this->downloader = $this->createMock(CachingDownloader::class);
    }

    /**
     * Build the service through the factory with a canned FreeLibrary.ini
     * array.
     *
     * @param array $ini Decoded FreeLibrary.ini contents
     *
     * @return PickupLocations
     */
    protected function getServiceFromIni(array $ini): PickupLocations
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('getConfigArray')
            ->with('FreeLibrary')
            ->willReturn($ini);
        $container = new ServiceManager([
            'services' => [
                ConfigManagerInterface::class => $configManager,
                CachingDownloader::class => $this->downloader,
            ],
        ]);
        $factory = new PickupLocationsFactory();
        return $factory($container, PickupLocations::class);
    }

    /**
     * Test that the [PickupLocations] section is unpacked into the service.
     *
     * @return void
     */
    public function testUnpacksIniSectionIntoConstructorArgs()
    {
        $service = $this->getServiceFromIni([
            'PickupLocations' => [
                'exclude' => ['materials'],
                'apiUrl' => 'http://example/api',
                'failClosed' => 'true',
            ],
        ]);
        $this->downloader->expects($this->once())->method('downloadJson')
            ->with('http://example/api');
        $this->assertFalse($service->isAllowed('MATERIALS'));
        $this->assertFalse($service->isAllowed('MAIN'));
    }

    /**
     * Test that a scalar exclude entry is treated as a single-item list so
     * an ini line written without the array suffix is not silently ignored.
     *
     * @return void
     */
    public function testScalarExcludeIsTreatedAsList()
    {
        $service = $this->getServiceFromIni(
            ['PickupLocations' => ['exclude' => 'MATERIALS']]
        );
        $this->assertFalse($service->isAllowed('materials'));
        $this->assertTrue($service->isAllowed('MAIN'));
    }

    /**
     * Test that a missing configuration file (which core reports as an
     * empty array, not an exception) yields an allow-everything service.
     *
     * @return void
     */
    public function testMissingFileYieldsDefaults()
    {
        $service = $this->getServiceFromIni([]);
        $this->assertTrue($service->isAllowed('MAIN'));
    }

    /**
     * Test that unreadable or unparsable configuration surfaces rather than
     * silently allowing excluded locations.
     *
     * @return void
     */
    public function testConfigParseErrorsSurface()
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('getConfigArray')
            ->willThrowException(new ConfigException('syntax error'));
        $container = new ServiceManager([
            'services' => [
                ConfigManagerInterface::class => $configManager,
                CachingDownloader::class => $this->createMock(
                    CachingDownloader::class
                ),
            ],
        ]);
        $factory = new PickupLocationsFactory();
        $this->expectException(ConfigException::class);
        $factory($container, PickupLocations::class);
    }
}
