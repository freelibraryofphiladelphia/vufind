<?php

/**
 * Unit tests for the FreeLibrary feedback controller override.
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
 * @link     https://vufind.org/wiki/development:testing:unit_tests Wiki
 */

namespace FreeLibraryTest\Controller;

use FreeLibrary\Controller\FeedbackController;
use Laminas\Http\Response as HttpResponse;
use Laminas\Mvc\MvcEvent;
use VuFind\Config\ConfigManagerInterface;
use VuFindTest\Container\MockContainer;

/**
 * Unit tests for the FreeLibrary feedback controller override.
 *
 * @category VuFind
 * @package  Tests
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org/wiki/development:testing:unit_tests Wiki
 */
class FeedbackControllerTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Build a container serving the given FreeLibrary.ini configuration.
     *
     * The mock is argument-aware: only getConfigArray('FreeLibrary') returns
     * $freeLibrary, so a regression to another ini name will not satisfy the
     * redirect assertion.
     *
     * @param array $freeLibrary Parsed FreeLibrary.ini sections
     *
     * @return MockContainer
     */
    protected function createContainer(array $freeLibrary): MockContainer
    {
        $container = new MockContainer($this);
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('getConfigArray')
            ->willReturnCallback(
                fn (string $name = 'config') => $name === 'FreeLibrary' ? $freeLibrary : []
            );
        $container->set(ConfigManagerInterface::class, $configManager);
        return $container;
    }

    /**
     * Build a controller wired to a FreeLibrary.ini configuration array.
     *
     * @param array $freeLibrary Parsed FreeLibrary.ini sections
     *
     * @return FeedbackController
     */
    protected function getController(array $freeLibrary): FeedbackController
    {
        $controller = new FeedbackController($this->createContainer($freeLibrary));
        $event = new MvcEvent();
        $event->setResponse(new HttpResponse());
        $controller->setEvent($event);

        return $controller;
    }

    /**
     * A contact_url in FreeLibrary.ini makes the main page redirect there (302).
     *
     * @return void
     */
    public function testHomeActionRedirectsToConfiguredContactUrl(): void
    {
        $controller = $this->getController(
            ['Feedback' => ['contact_url' => 'https://libwww.freelibrary.org/contact']]
        );

        $response = $controller->homeAction();

        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            'https://libwww.freelibrary.org/contact',
            $response->getHeaders()->get('Location')->getFieldValue()
        );
    }

    /**
     * With no contact_url in FreeLibrary.ini, homeAction falls through to the
     * core controller's normal feedback-form rendering.
     *
     * @return void
     */
    public function testHomeActionFallsBackWhenContactUrlMissing(): void
    {
        $controller = $this->getMockBuilder(FeedbackController::class)
            ->setConstructorArgs([$this->createContainer([])])
            ->onlyMethods(['forwardTo'])
            ->getMock();
        $controller->expects($this->once())
            ->method('forwardTo')
            ->with('Feedback', 'Form')
            ->willReturn('core-feedback-form');

        $this->assertSame('core-feedback-form', $controller->homeAction());
    }
}
