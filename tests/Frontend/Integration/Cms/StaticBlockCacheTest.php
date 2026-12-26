<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * A block with the block cache on, whatever the cache settings of the store are. It counts its
 * renders and shows the HTML of its children.
 */
function cachedContainerBlock(string $cacheKey, Mage_Core_Block_Abstract ...$children): Mage_Core_Block_Abstract
{
    $block = new class extends Mage_Core_Block_Abstract {
        public ?string $saved = null;

        #[\Override]
        protected function _toHtml(): string
        {
            return 'container:' . $this->getChildHtml('', false);
        }

        #[\Override]
        protected function _loadCache(): string|false
        {
            return false;
        }

        #[\Override]
        protected function _saveCache(string $data): static
        {
            $this->saved = $data;
            return $this;
        }
    };
    $block->setLayout(Mage::app()->getLayout());
    $block->setNameInLayout($cacheKey);
    foreach ($children as $index => $child) {
        $block->setChild($cacheKey . '_' . $index, $child);
    }
    return $block;
}

dataset('blocks that can hold product prices', [
    'static block' => ['cms/block', ['block_id' => 'any-block']],
    'static block widget' => ['cms/widget_block', ['block_id' => '1', 'template' => 'cms/widget/static_block/default.phtml']],
    'footer' => ['page/html_footer', []],
]);

describe('cache key', function () {
    beforeEach(function () {
        $this->cacheKey = fn(string $type, array $data): ?string => Mage::app()->getLayout()
            ->createBlock($type)
            ->addData($data)
            ->getCacheKey();
    });

    it('is different for each customer group', function (string $type, array $data) {
        Mage::helper('customer')->setCurrentGroupId(0);
        $guest = ($this->cacheKey)($type, $data);
        Mage::helper('customer')->setCurrentGroupId(2);
        $wholesale = ($this->cacheKey)($type, $data);
        Mage::helper('customer')->setCurrentGroupId(0);

        expect($wholesale)->not->toBe($guest)
            ->and(($this->cacheKey)($type, $data))->toBe($guest);
    })->with('blocks that can hold product prices');

    it('has the current currency', function (string $type, array $data) {
        $block = Mage::app()->getLayout()->createBlock($type)->addData($data);

        expect($block->getCacheKeyInfo())->toContain(Mage::app()->getStore()->getCurrentCurrencyCode());
    })->with('blocks that can hold product prices');
});

describe('content of one visitor', function () {
    beforeEach(function () {
        Mage::app()->getStore()->setConfig('catalog/recently_products/enabled_product_compare', '1');
        Mage::app()->getStore()->setConfig('catalog/recently_products/enabled_recently_viewed', '1');
    });

    it('keeps every block that contains it out of the cache, also when it is empty', function (string $type) {
        $widget = Mage::app()->getLayout()->createBlock($type);
        $inner = cachedContainerBlock('inner', $widget);
        $outer = cachedContainerBlock('outer', $inner);

        expect($outer->toHtml())->toStartWith('container:container:')
            ->and($inner->saved)->toBeNull()
            ->and($outer->saved)->toBeNull();
    })->with(['reports/product_widget_viewed', 'reports/product_widget_compared']);

    it('does not stop the cache of a block that renders after it', function () {
        cachedContainerBlock('first', Mage::app()->getLayout()->createBlock('reports/product_widget_viewed'))->toHtml();
        $next = cachedContainerBlock('next');
        $next->toHtml();

        expect($next->saved)->toBe('container:');
    });
});
