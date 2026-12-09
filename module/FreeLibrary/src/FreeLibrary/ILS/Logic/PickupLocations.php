<?php

/**
 * Free Library pickup location rules.
 *
 * Determines which library branches may be offered as hold pickup
 * locations, combining a static exclusion list with an optional
 * whitelist of active pickup branches fetched from the Staff Web API.
 *
 * Configuration values come from the [PickupLocations] section of
 * FreeLibrary.ini; loading and unpacking are performed by
 * PickupLocationsFactory, following VuFind's factory-side config
 * pattern. Whitelist cache options are read from that file's
 * [Cache_PickupLocations] section by the caching downloader.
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

use VuFind\Http\CachingDownloader;

use function array_column;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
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
     * Name of the configuration file providing whitelist cache options
     * (passed to the caching downloader).
     */
    protected const CONFIG_FILE = 'FreeLibrary';

    /**
     * Pickup location IDs that must never be offered, normalized to
     * uppercase.
     *
     * @var array
     */
    protected array $excludedLocations;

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
     * @param array              $excludedLocations Pickup location IDs never
     * offered for pickup (matching is case-insensitive)
     * @param string             $apiUrl            Whitelist API URL, or an
     * empty string to disable whitelist filtering
     * @param bool               $failClosed        Whether an unavailable or
     * unreachable whitelist API should block all pickup locations (false =
     * fail open to the static exclusion list)
     * @param ?CachingDownloader $downloader        HTTP client for the
     * pickup location whitelist API (null = whitelist cannot be fetched;
     * when apiUrl is set, failClosed decides whether locations block)
     */
    public function __construct(
        array $excludedLocations = [],
        protected string $apiUrl = '',
        protected bool $failClosed = false,
        protected ?CachingDownloader $downloader = null
    ) {
        $this->excludedLocations = array_map(
            'strtoupper',
            array_values($excludedLocations)
        );
    }

    /**
     * Is the given location allowed as a hold pickup location?
     *
     * Combines the static exclusion list with the dynamic API whitelist of
     * active hold pickup branches (when an apiUrl is configured); static
     * exclusions always win. When the whitelist is unavailable or
     * unreachable, filtering fails open to the static list unless
     * failClosed is set. Matching is case-insensitive (SymWS policy IDs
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
        if (in_array($id, $this->excludedLocations, true)) {
            return false;
        }
        $whitelist = $this->getApiWhitelist();
        return null === $whitelist || in_array($id, $whitelist, true);
    }

    /**
     * Get the API whitelist of active hold pickup locations.
     *
     * The whitelist is fetched from the configured URL and cached through
     * the caching downloader (see the [Cache_PickupLocations] section of
     * FreeLibrary.ini for options). Returns null when the whitelist is not
     * configured, or when it cannot be consulted (no downloader available
     * or API unreachable) while failClosed is unset (fail open); returns
     * an empty array (blocking all pickup locations) when it cannot be
     * consulted and failClosed is set.
     *
     * @return ?array Array of uppercase Symphony library policy IDs
     */
    protected function getApiWhitelist(): ?array
    {
        if (!$this->apiPickupWhitelistLoaded) {
            $this->apiPickupWhitelistLoaded = true;
            $this->apiPickupWhitelist = null;
            if ('' !== $this->apiUrl) {
                try {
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
                    $json = $this->downloader->downloadJson($this->apiUrl);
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
                } catch (\Throwable $e) {
                    // When the whitelist cannot be consulted, fail open to
                    // the static exclusions unless failClosed is set:
                    $this->apiPickupWhitelist = $this->failClosed ? [] : null;
                }
            }
        }
        return $this->apiPickupWhitelist;
    }
}
