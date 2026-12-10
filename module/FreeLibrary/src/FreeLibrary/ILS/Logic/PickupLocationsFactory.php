<?php

/**
 * Factory for the Free Library pickup locations service.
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

use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;

use function array_values;
use function filter_var;

/**
 * Factory for the Free Library pickup locations service.
 *
 * @category VuFind
 * @package  ILS_Logic
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Site
 */
class PickupLocationsFactory implements FactoryInterface
{
    /**
     * Create an object.
     *
     * @param ContainerInterface $container     Service manager
     * @param string             $requestedName Service being created
     * @param ?array             $options       Extra options (optional)
     *
     * @return object
     *
     * @throws \Exception on unexpected options
     * @throws \Throwable on service creation errors
     */
    public function __invoke(
        ContainerInterface $container,
        $requestedName,
        ?array $options = null
    ) {
        if (!empty($options)) {
            throw new \Exception('Unexpected options passed to factory.');
        }
        $config = $container->get(\VuFind\Config\ConfigManagerInterface::class)
            ->getConfigArray('FreeLibrary');
        $pickup = $config['PickupLocations'] ?? [];
        return new $requestedName(
            array_values((array)($pickup['exclude'] ?? [])),
            (string)($pickup['apiUrl'] ?? ''),
            filter_var($pickup['failClosed'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $container->get(\VuFind\Http\CachingDownloader::class)
        );
    }
}
