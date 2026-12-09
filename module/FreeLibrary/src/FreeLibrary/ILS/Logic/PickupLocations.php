<?php

/**
 * Free Library pickup location rules.
 *
 * Determines which library branches may be offered as hold pickup
 * locations, combining a static exclusion list from FreeLibrary.ini with
 * an optional whitelist of active pickup branches fetched from the
 * Staff Web API.
 *
 * Configuration sources:
 * - FreeLibrary.ini: [PickupLocations] exclude[], apiUrl, failClosed,
 *   and [Cache_PickupLocations] cache options.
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
 * @package  ILS_Logic
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Site
 */

namespace FreeLibrary\ILS\Logic;

use VuFind\Config\Config;
use VuFind\Config\ConfigManagerInterface;
use VuFind\Http\CachingDownloader;

use function array_column;
use function array_map;
use function array_values;
use function filter_var;
use function in_array;
use function is_array;
use function is_string;
use function strtoupper;

/**
 * Free Library pickup location rules.
 *
 * @category VuFind
 * @package  ILS_Logic
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Site
 */
class PickupLocations
{
    /**
     * Name of the custom configuration file holding pickup location policy.
     */
    protected const CONFIG_FILE = 'FreeLibrary.ini';

    /**
     * Cached pickup location exclusions.
     *
     * @var ?array
     */
    protected ?array $excludedLocations = null;

    /**
     * Cached contents of FreeLibrary.ini.
     *
     * @var ?Config
     */
    protected ?Config $config = null;

    /**
     * Cached API whitelist of active hold pickup locations (null when
     * unavailable; a separate flag tracks whether a fetch was attempted).
     *
     * @var ?array
     */
    protected ?array $apiPickupWhitelist = null;

    /**
     * Has the API whitelist been fetched (successfully or not)?
     *
     * @var bool
     */
    protected bool $apiPickupWhitelistLoaded = false;

    /**
     * Constructor.
     *
     * @param ConfigManagerInterface $configLoader Config file loader
     * @param ?CachingDownloader     $downloader   HTTP client for the
     * pickup location whitelist API (null = whitelist cannot be fetched;
     * when apiUrl is set, failClosed decides whether locations block)
     */
    public function __construct(
        protected ConfigManagerInterface $configLoader,
        protected ?CachingDownloader $downloader = null
    ) {
    }

    /**
     * Is the given location allowed as a hold pickup location?
     *
     * Combines the static exclusion list with the dynamic API whitelist
     * of active hold pickup branches (when configured); static exclusions
      * always win. When the configured API is unavailable or unreachable,
      * filtering fails open to the static list unless FreeLibrary.ini sets
      * failClosed = true. Matching is case-insensitive (SymWS policy IDs
      * are uppercase, but configuration entries and API payloads may not
      * be).
     *
     * @param string $locationID Symphony library policy ID
     *
     * @return bool
     */
    public function isAllowed(string $locationID): bool
    {
        $id = strtoupper($locationID);
        if (in_array($id, $this->getExcludedLocations(), true)) {
            return false;
        }
        $whitelist = $this->getApiWhitelist();
        return null === $whitelist || in_array($id, $whitelist, true);
    }

    /**
     * Get FreeLibrary.ini contents (loaded lazily; a missing or unreadable
     * file degrades to an empty configuration).
     *
     * @return Config
     */
    protected function getConfig(): Config
    {
        if (null === $this->config) {
            try {
                $this->config = $this->configLoader->getConfigObject(self::CONFIG_FILE);
            } catch (\Throwable $e) {
                $this->config = new Config([]);
            }
        }
        return $this->config;
    }

    /**
     * Get the [PickupLocations] configuration section.
     *
     * @return ?Config
     */
    protected function getPickupSection(): ?Config
    {
        $section = $this->getConfig()->get('PickupLocations');
        return $section instanceof Config ? $section : null;
    }

    /**
     * Get pickup location exclusions.
     *
     * @return array
     */
    protected function getExcludedLocations(): array
    {
        return $this->excludedLocations ??= array_map(
            'strtoupper',
            $this->extractList($this->getPickupSection(), 'exclude')
        );
    }

    /**
     * Get the API whitelist of active hold pickup locations.
     *
     * The whitelist is fetched from the URL configured in FreeLibrary.ini
     * ([PickupLocations] apiUrl) and cached through the caching downloader
     * (see [Cache_PickupLocations] for options). Returns null when the
     * whitelist is not configured, or when it cannot be consulted (no
     * downloader available or API unreachable) while the failClosed option
     * is unset (fail open); returns an empty array (blocking all pickup
     * locations) when it cannot be consulted and FreeLibrary.ini sets
     * failClosed = true.
     *
     * @return ?array Array of uppercase Symphony library policy IDs
     */
    protected function getApiWhitelist(): ?array
    {
        if (!$this->apiPickupWhitelistLoaded) {
            $this->apiPickupWhitelistLoaded = true;
            $this->apiPickupWhitelist = null;
            try {
                $apiUrl = (string)$this->getPickupSection()?->get('apiUrl');
                if ('' !== $apiUrl) {
                    if (null === $this->downloader) {
                        // A whitelist that cannot be consulted counts as an
                        // API failure for failClosed purposes:
                        throw new \RuntimeException(
                            'Pickup whitelist API configured without downloader'
                        );
                    }
                    $this->downloader->setUpCache(
                        'PickupLocations',
                        'PickupLocations',
                        self::CONFIG_FILE
                    );
                    $json = $this->downloader->downloadJson($apiUrl);
                    if (!is_array($json->data ?? null)) {
                        throw new \UnexpectedValueException(
                            'Invalid pickup location response'
                        );
                    }
                    foreach ($json->data as $branch) {
                        if (!is_array($branch) || empty($branch['sirsi_id'])) {
                            throw new \UnexpectedValueException(
                                'Invalid pickup location entry'
                            );
                        }
                    }
                    $this->apiPickupWhitelist = array_map(
                        'strtoupper',
                        array_column($json->data, 'sirsi_id')
                    );
                }
            } catch (\Throwable $e) {
                // On API failure, fail open to the static list unless
                // FreeLibrary.ini configures failClosed behavior:
                $this->apiPickupWhitelist = $this->apiFailureFailsClosed() ? [] : null;
            }
        }
        return $this->apiPickupWhitelist;
    }

    /**
     * Should an unreachable API block all pickup locations?
     *
     * Reads the [PickupLocations] failClosed setting from FreeLibrary.ini
     * (default: false = fail open).
     *
     * @return bool
     */
    protected function apiFailureFailsClosed(): bool
    {
        $setting = $this->getPickupSection()?->get('failClosed');
        return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Extract a list of values from a (possibly absent) configuration
     * section. A scalar value is treated as a single-item list so that an
     * entry written without the array suffix is not silently ignored.
     *
     * @param ?Config $config Configuration section (null if missing)
     * @param string  $key    Key holding the list
     *
     * @return array
     */
    protected function extractList(?Config $config, string $key): array
    {
        $value = $config?->get($key);
        if ($value instanceof Config) {
            return array_values($value->toArray());
        }
        if (is_string($value) && '' !== $value) {
            return [$value];
        }
        return is_array($value) ? array_values($value) : [];
    }
}
