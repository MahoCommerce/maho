<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

declare(strict_types=1);

class Mage_Page_Block_Html_Footer extends Mage_Core_Block_Template
{
    protected ?string $_copyright = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->addData(['cache_lifetime' => false]);
        $this->addCacheTag([
            Mage_Core_Model_Store::CACHE_TAG,
            Mage_Cms_Model_Block::CACHE_TAG,
        ]);
    }

    /**
     * Get cache key informative items
     *
     * @return list<scalar|null>
     */
    #[\Override]
    public function getCacheKeyInfo(): array
    {
        return [
            $this->getIsMinimal() ? 'PAGE_FOOTER_MINIMAL' : 'PAGE_FOOTER',
            Mage::app()->getStore()->getId(),
            (int) Mage::app()->isCurrentlySecure(),
            Mage::getDesign()->getPackageName(),
            Mage::getDesign()->getTheme('template'),
            Mage::getSingleton('customer/session')->isLoggedIn(),
            Mage::helper('customer')->getCurrentGroupId(),
            Mage::app()->getStore()->getCurrentCurrencyCode(),
        ];
    }

    public function setCopyright(string $copyright): static
    {
        $this->_copyright = $copyright;
        return $this;
    }

    public function getCopyright(): ?string
    {
        if (!$this->_copyright) {
            $this->_copyright = Mage::getStoreConfig('design/footer/copyright');
        }

        return $this->_copyright;
    }

    /**
     * Retrieve child block HTML, sorted by default
     */
    #[\Override]
    public function getChildHtml(?string $name = '', bool $useCache = true, bool $sorted = true): string
    {
        return parent::getChildHtml($name, $useCache, $sorted);
    }
}
