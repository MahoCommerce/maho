<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

class Mage_Wishlist_Block_Customer_Sharing extends Mage_Core_Block_Template
{
    /**
     * Entered Data cache
     *
     * @var array<int|string, string>|null
     */
    protected ?array $_enteredData = null;

    /**
     * Prepare Global Layout
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $headBlock = $this->getLayout()->getBlock('head');
        if ($headBlock) {
            $headBlock->setTitle($this->__('Wishlist Sharing'));
        }
        return $this;
    }

    /**
     * Retrieve Send Form Action URL
     */
    public function getSendUrl(): string
    {
        return $this->getUrl('*/*/send');
    }

    /**
     * Retrieve Entered Data by key
     *
     * @return array<mixed>|string|null
     */
    public function getEnteredData(string $key): array|string|null
    {
        $this->_enteredData ??= Mage::getSingleton('wishlist/session')
            ->getData('sharing_form', true);

        if (!$this->_enteredData || !isset($this->_enteredData[$key])) {
            return null;
        }
        return $this->escapeHtml($this->_enteredData[$key]);
    }

    /**
     * Retrieve back button url
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('*/*/index');
    }
}
