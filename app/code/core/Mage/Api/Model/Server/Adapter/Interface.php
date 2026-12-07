<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Api
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
interface Mage_Api_Model_Server_Adapter_Interface
{
    /**
     * Set handler class name for webservice
     */
    public function setHandler(string $handler): Mage_Api_Model_Server_Adapter_Interface;

    /**
     * Retrieve handler class name for webservice
     *
     * @return string
     */
    public function getHandler(): mixed;

    /**
     * Set webservice api controller
     */
    public function setController(Mage_Api_Controller_Action $controller): Mage_Api_Model_Server_Adapter_Interface;

    /**
     * Retrieve webservice api controller
     *
     * @return Mage_Api_Controller_Action
     */
    public function getController(): mixed;

    /**
     * Run webservice
     */
    public function run(): Mage_Api_Model_Server_Adapter_Interface;

    /**
     * Dispatch webservice fault
     *
     * @param int $code
     * @param string $message
     */
    public function fault(mixed $code, mixed $message): void;
}
