<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

it('renders the label of the first price range, whose from price is an empty string', function () {
    $filter = Mage::getModel('catalog/layer_filter_price');
    $method = new ReflectionMethod($filter, '_renderRangeLabel');

    $label = $method->invoke($filter, '', 100.0);

    expect($label)->toContain('0.00')->toContain('99.99');
});
