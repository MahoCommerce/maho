<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2023-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GoogleAnalytics
 */

declare(strict_types=1);

class Mage_GoogleAnalytics_Block_Gtm extends Mage_Core_Block_Template
{
    protected function _isAvailable(): bool
    {
        return Mage::helper('googleanalytics')->isGoogleTagManagerAvailable();
    }

    #[\Override]
    protected function _toHtml(): string
    {
        if (!$this->_isAvailable()) {
            return '';
        }
        return parent::_toHtml();
    }
}
