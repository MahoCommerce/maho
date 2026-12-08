<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Source_Email_Variables
{
    /**
     * Assoc array of configuration variables
     *
     * @var list<array{value: string, label: string}>
     */
    protected array $_configVariables = [];

    public function __construct()
    {
        $this->_configVariables = [
            [
                'value' => Mage_Core_Model_Store::XML_PATH_UNSECURE_BASE_URL,
                'label' => Mage::helper('core')->__('Base Unsecure URL'),
            ],
            [
                'value' => Mage_Core_Model_Store::XML_PATH_SECURE_BASE_URL,
                'label' => Mage::helper('core')->__('Base Secure URL'),
            ],
            [
                'value' => 'trans_email/ident_general/name',
                'label' => Mage::helper('core')->__('General Contact Name'),
            ],
            [
                'value' => 'trans_email/ident_general/email',
                'label' => Mage::helper('core')->__('General Contact Email'),
            ],
            [
                'value' => 'trans_email/ident_sales/name',
                'label' => Mage::helper('core')->__('Sales Representative Contact Name'),
            ],
            [
                'value' => 'trans_email/ident_sales/email',
                'label' => Mage::helper('core')->__('Sales Representative Contact Email'),
            ],
            [
                'value' => 'trans_email/ident_custom1/name',
                'label' => Mage::helper('core')->__('Custom1 Contact Name'),
            ],
            [
                'value' => 'trans_email/ident_custom1/email',
                'label' => Mage::helper('core')->__('Custom1 Contact Email'),
            ],
            [
                'value' => 'trans_email/ident_custom2/name',
                'label' => Mage::helper('core')->__('Custom2 Contact Name'),
            ],
            [
                'value' => 'trans_email/ident_custom2/email',
                'label' => Mage::helper('core')->__('Custom2 Contact Email'),
            ],
            [
                'value' => Mage_Core_Model_Store::XML_PATH_STORE_STORE_NAME,
                'label' => Mage::helper('core')->__('Store Name'),
            ],
            [
                'value' => Mage_Core_Model_Store::XML_PATH_STORE_STORE_PHONE,
                'label' => Mage::helper('core')->__('Store Contact Telephone'),
            ],
            [
                'value' => 'general/store_information/address',
                'label' => Mage::helper('core')->__('Store Contact Address'),
            ],
        ];
    }

    /**
     * Retrieve option array of store contact variables
     *
     * @return list<array{value: string, label: string}>|array{label: string, value: list<array{value: string, label: string}>}
     */
    public function toOptionArray(bool $withGroup = false): array
    {
        $optionArray = [];
        foreach ($this->_configVariables as $variable) {
            $optionArray[] = [
                'value' => '{{config path="' . $variable['value'] . '"}}',
                'label' => $variable['label'],
            ];
        }
        if ($withGroup && $optionArray) {
            $optionArray = [
                'label' => Mage::helper('core')->__('Store Contact Information'),
                'value' => $optionArray,
            ];
        }
        return $optionArray;
    }
}
