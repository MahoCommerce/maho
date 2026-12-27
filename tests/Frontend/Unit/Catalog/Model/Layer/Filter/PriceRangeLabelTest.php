<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

it('renders the first manual price range, whose lower bound is an empty string, from zero', function (): void {
    $filter = Mage::getModel('catalog/layer_filter_price');
    $store = Mage::app()->getStore();

    $label = (fn() => $this->_renderRangeLabel('', 100.0))->call($filter);

    expect($label)->toBe(sprintf('%s - %s', $store->formatPrice(0.0), $store->formatPrice(99.99)));
});
