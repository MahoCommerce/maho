<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Customer Magic Link Registration Mode Source Model
 *
 * @package Mage_Customer
 */
class Mage_Customer_Model_Config_Registrationmode
{
    public const string MODE_REQUIRE_PASSWORD = 'require_password';
    public const string MODE_NO_PASSWORD = 'no_password';

    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        return [
            [
                'value' => self::MODE_REQUIRE_PASSWORD,
                'label' => Mage::helper('customer')->__('Require Password (Default)'),
            ],
            [
                'value' => self::MODE_NO_PASSWORD,
                'label' => Mage::helper('customer')->__('No Password (Full Passwordless)'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            self::MODE_REQUIRE_PASSWORD => Mage::helper('customer')->__('Require Password (Default)'),
            self::MODE_NO_PASSWORD      => Mage::helper('customer')->__('No Password (Full Passwordless)'),
        ];
    }
}
