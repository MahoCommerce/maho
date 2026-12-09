<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

class Mage_Log_Model_Adminhtml_System_Config_Source_Loglevel
{
    /**
     * Don't log anything
     */
    public const int LOG_LEVEL_NONE = 0;

    /**
     * All possible logs enabled
     */
    public const int LOG_LEVEL_ALL = 1;

    /**
     * Logs only visitors, needs for working compare products and customer segment's related functionality
     * (eg. shopping cart discount for segments with not logged in customers)
     */
    public const int LOG_LEVEL_VISITORS = 2;

    protected ?Mage_Log_Helper_Data $_helper = null;

    /**
     * @param array{helper?: Mage_Log_Helper_Data} $data
     */
    public function __construct(array $data = [])
    {
        $this->_helper = empty($data['helper']) ? Mage::helper('log') : $data['helper'];
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    public function toOptionArray(): array
    {
        return [
            [
                'label' => $this->_helper->__('Yes'),
                'value' => self::LOG_LEVEL_ALL,
            ],
            [
                'label' => $this->_helper->__('No'),
                'value' => self::LOG_LEVEL_NONE,
            ],
            [
                'label' => $this->_helper->__('Visitors only'),
                'value' => self::LOG_LEVEL_VISITORS,
            ],
        ];
    }
}
