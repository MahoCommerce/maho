<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('the header of the admin product page', function () {
    it('escapes the product name and the attribute set name', function (?int $productId, string $productName, string $setName, string $expected): void {
        $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['getId', 'getName']);
        $product->method('getId')->willReturn($productId);
        $product->method('getName')->willReturn($productName);

        $block = $this->createPartialMock(Mage_Adminhtml_Block_Catalog_Product_Edit::class, ['getProduct', 'getAttributeSetName']);
        $block->method('getProduct')->willReturn($product);
        $block->method('getAttributeSetName')->willReturn($setName);

        expect($block->getHeader())->toBe($expected);
    })->with([
        'existing product' => [5, 'Shoe <b>', 'Footwear & More', 'Shoe &lt;b&gt; (Footwear &amp; More)'],
        'set name with markup' => [5, 'Shoe', '<img src=x onerror=alert(1)>', 'Shoe (&lt;img src=x onerror=alert(1)&gt;)'],
        'new product' => [null, '', '<svg onload=alert(1)>', 'New Product (&lt;svg onload=alert(1)&gt;)'],
        'no set' => [5, 'Shoe', '', 'Shoe'],
    ]);
});
