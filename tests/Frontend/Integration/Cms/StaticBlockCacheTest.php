<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

it('caches a block that can hold product prices for each customer group and currency', function () {
    $blocks = [
        'cms/block' => ['block_id' => 'any-block'],
        'cms/widget_block' => ['block_id' => '1', 'template' => 'cms/widget/static_block/default.phtml'],
        'page/html_footer' => [],
    ];
    foreach ($blocks as $type => $data) {
        $block = Mage::app()->getLayout()->createBlock($type)->addData($data);
        Mage::helper('customer')->setCurrentGroupId(0);
        $guestKey = $block->getCacheKey();
        Mage::helper('customer')->setCurrentGroupId(2);

        expect($block->getCacheKey())->not->toBe($guestKey, $type)
            ->and($block->getCacheKeyInfo())->toContain(Mage::app()->getStore()->getCurrentCurrencyCode());
    }
});

it('never caches a block that contains the products of one visitor, and still caches the next block', function () {
    Mage::app()->getStore()->setConfig('catalog/recently_products/enabled_recently_viewed', '1');
    Mage::app()->getStore()->setConfig('catalog/recently_products/enabled_product_compare', '1');

    // Records what goes to the cache, whatever the cache settings of the store are
    $container = fn(?Mage_Core_Block_Abstract $content = null) => new class (['content' => $content]) extends Mage_Core_Block_Abstract {
        public bool $isCached = false;

        #[\Override]
        protected function _toHtml(): string
        {
            return (string) $this->getData('content')?->toHtml();
        }

        #[\Override]
        protected function _saveCache(string $data): static
        {
            $this->isCached = true;
            return $this;
        }
    };

    foreach (['reports/product_widget_viewed', 'reports/product_widget_compared'] as $type) {
        $inner = $container(Mage::app()->getLayout()->createBlock($type));
        $outer = $container($inner);
        $next = $container();
        $outer->toHtml();
        $next->toHtml();

        expect([$inner->isCached, $outer->isCached, $next->isCached])->toBe([false, false, true], $type);
    }
});
