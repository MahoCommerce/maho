<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The admin stores each package of a shipment as its params and its items. The packing slip PDF shows the params.
 */
it('shows the type, the weight and the dimensions of a stored package', function (): void {
    $block = Mage::app()->getLayout()->createBlock('sales/order_pdf_shipment_packaging');
    $html = $block->getPackageHtml([
        'params' => ['container' => 'BOX', 'weight' => '2.5', 'length' => '10', 'width' => '20', 'height' => '30'],
        'items' => [],
    ]);

    expect($html)->toContain('BOX')
        ->and($html)->toContain('2.5')
        ->and($html)->toContain('10 x 20 x 30');
});
