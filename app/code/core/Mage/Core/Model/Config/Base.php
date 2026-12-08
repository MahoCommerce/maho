<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * Abstract configuration class
 *
 * Used to retrieve core configuration values
 */
class Mage_Core_Model_Config_Base extends \Maho\Simplexml\Config
{
    /**
     * @param Maho\Simplexml\Element|array<mixed>|string|null $sourceData
     */
    public function __construct(Maho\Simplexml\Element|array|string|null $sourceData = null)
    {
        $this->_elementClass = 'Mage_Core_Model_Config_Element';
        parent::__construct($sourceData);
    }
}
