<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * A block that contains $content and records whether it goes to the cache, whatever the cache
 * settings of the store are
 */
function cacheRecorderBlock(?Mage_Core_Block_Abstract $content = null): Mage_Core_Block_Abstract
{
    return new class (['content' => $content]) extends Mage_Core_Block_Abstract {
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
}

it('never caches a block around products that depend on the visitor, and still caches the next block', function (string $type): void {
    $inner = cacheRecorderBlock(Mage::app()->getLayout()->createBlock($type));
    $outer = cacheRecorderBlock($inner);
    $next = cacheRecorderBlock();
    $outer->toHtml();
    $next->toHtml();

    expect([$inner->isCached, $outer->isCached, $next->isCached])->toBe([false, false, true]);
})->with([
    'catalog/product_widget_new',
    'catalog/product_widget_list',
    'catalog/product_list',
    'reports/product_widget_viewed',
]);

it('never caches a block around a product widget that comes from its own cache entry', function (): void {
    $widget = new class extends Mage_Catalog_Block_Product_Widget_List {
        #[\Override]
        protected function _loadCache(): string
        {
            return 'cached widget';
        }
    };
    $outer = cacheRecorderBlock($widget);

    expect($outer->toHtml())->toBe('cached widget')
        ->and($outer->isCached)->toBeFalse();
});
