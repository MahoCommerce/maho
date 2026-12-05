<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

declare(strict_types=1);

class Mage_Page_Model_Source_Demonotice
{
    public const string MODE_DISABLED = '0';
    public const string MODE_TEXT = '1'; // Use '1' for backward compatibility with old boolean config
    public const string MODE_CMS_BLOCK = '2';

    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::MODE_DISABLED, 'label' => Mage::helper('page')->__('Disabled')],
            ['value' => self::MODE_TEXT, 'label' => Mage::helper('page')->__('Custom Text')],
            ['value' => self::MODE_CMS_BLOCK, 'label' => Mage::helper('page')->__('CMS Block')],
        ];
    }
}
