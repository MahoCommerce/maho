<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Website
{
    /**
     * @var list<array{value: int, label: ?string}>|null
     */
    protected ?array $_options = null;

    /**
     * @return list<array{value: int, label: ?string}>
     */
    public function toOptionArray(): array
    {
        if (!$this->_options) {
            $this->_options = [];
            foreach (Mage::app()->getWebsites() as $website) {
                $id = $website->getWebsiteId();
                if ($id) {
                    $this->_options[] = ['value' => $id, 'label' => $website->getName()];
                }
            }
        }
        return $this->_options;
    }
}
