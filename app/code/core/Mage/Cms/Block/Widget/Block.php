<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

class Mage_Cms_Block_Widget_Block extends Mage_Core_Block_Template implements Mage_Widget_Block_Interface
{
    /**
     * Initialize cache
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        /*
        * setting cache to save the cms block
        */
        $this->setCacheTags([Mage_Cms_Model_Block::CACHE_TAG]);
        $this->setCacheLifetime(false);
    }

    /**
     * Storage for used widgets
     *
     * @var array<string, true>
     */
    protected static array $_widgetUsageMap = [];

    /**
     * Prepare block text and determine whether block output enabled or not
     * Prevent blocks recursion if needed
     */
    #[\Override]
    protected function _beforeToHtml(): static
    {
        parent::_beforeToHtml();
        $blockId = $this->getData('block_id');
        $blockHash = static::class . $blockId;

        if (isset(self::$_widgetUsageMap[$blockHash])) {
            return $this;
        }
        self::$_widgetUsageMap[$blockHash] = true;

        if ($blockId) {
            $block = Mage::getModel('cms/block')
                ->setStoreId(Mage::app()->getStore()->getId())
                ->load($blockId);
            if ($block->getIsActive()) {
                $helper = Mage::helper('cms');
                $processor = $helper->getBlockTemplateProcessor();
                // The stored content is already sanitized (Mage_Cms_Model_Resource_Block::_beforeSave),
                // so there is nothing to filter here. The admin area used to run the malicious-code
                // filter over the raw content, which mangled any directive it contained.
                $this->setText($processor->filter($block->getContent()));
                $this->addModelTags($block);
            }
        }

        unset(self::$_widgetUsageMap[$blockHash]);
        return $this;
    }

    /**
     * Retrieve values of properties that unambiguously identify unique content
     *
     * @return array<int|string, int|string|null>
     */
    #[\Override]
    public function getCacheKeyInfo(): array
    {
        $result = parent::getCacheKeyInfo();
        $blockId = $this->getBlockId();
        if ($blockId) {
            $result[] = $blockId;
            $result[] = Mage::helper('customer')->getCurrentGroupId();
            $result[] = Mage::app()->getStore()->getCurrentCurrencyCode();
        }
        return $result;
    }

    public function getBlockId(): int|string|null
    {
        return $this->getData('block_id');
    }

    public function setText(?string $value): static
    {
        return $this->setData('text', $value);
    }
}
