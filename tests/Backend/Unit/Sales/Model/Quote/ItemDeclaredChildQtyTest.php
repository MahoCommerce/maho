<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The parent of a bundle or a configurable product declares the qty of each child item when the product is added.
 * A fixed-price bundle gets its price from the declared qty, but the order item and the shipment take the qty of
 * the child item. So the child item never holds another qty.
 */
beforeEach(function (): void {
    // Super mode skips the stock check observer, which loads the product
    $this->item = fn(int $productId): Mage_Sales_Model_Quote_Item => Mage::getModel('sales/quote_item')
        ->setQuote(Mage::getModel('sales/quote')->setIsSuperMode(true))
        ->setProductId($productId);

    $this->child = function (Mage_Sales_Model_Quote_Item $parent, int $productId, array $options = []): Mage_Sales_Model_Quote_Item {
        $child = ($this->item)($productId);
        foreach ($options as $code => $value) {
            $child->addOption(['code' => $code, 'value' => $value, 'product_id' => $productId]);
        }
        $child->setParentItem($parent);
        return $child;
    };
});

describe('Mage_Sales_Model_Quote_Item::setQty()', function () {
    it('gives a bundle child item the qty of its selection', function (): void {
        $parent = ($this->item)(10);
        $parent->addOption(['code' => 'selection_qty_7', 'value' => '1', 'product_id' => 20]);
        $parent->addOption(['code' => 'selection_qty_8', 'value' => '3', 'product_id' => 20]);
        $parent->addOption(['code' => 'product_qty_20', 'value' => '3', 'product_id' => 20]);

        // The same product in two bundle options: each child item follows its own selection
        $firstChild = ($this->child)($parent, 20, ['selection_id' => '7']);
        $secondChild = ($this->child)($parent, 20, ['selection_id' => '8']);
        $firstChild->setQty(50);
        $secondChild->setQty(50);

        expect($firstChild->getQty())->toBe(1.0)
            ->and($secondChild->getQty())->toBe(3.0)
            ->and($firstChild->getDeclaredChildQty())->toBe(1.0);
    });

    it('gives a configurable child item the qty of its product', function (): void {
        $parent = ($this->item)(10);
        $parent->addOption(['code' => 'product_qty_20', 'value' => '1', 'product_id' => 20]);
        $child = ($this->child)($parent, 20);
        $child->setQty(50);

        expect($child->getQty())->toBe(1.0);
    });

    it('resets a raised qty that a saved cart holds when the item is checked', function (): void {
        $parent = ($this->item)(10);
        $parent->addOption(['code' => 'selection_qty_7', 'value' => '2', 'product_id' => 20]);
        $child = ($this->child)($parent, 20, ['selection_id' => '7']);
        $child->setData('qty', 50);

        // checkData() does this for each item when the quote loads its items
        $child->setQty($child->getData('qty'));

        expect($child->getQty())->toBe(2.0);
    });

    it('gives any qty to a top-level item and to a child item without a declared qty', function (): void {
        $parent = ($this->item)(10);
        $parent->setQty(5);
        $child = ($this->child)($parent, 30);
        $child->setQty(4);

        expect($parent->getQty())->toBe(5.0)
            ->and($parent->getDeclaredChildQty())->toBeNull()
            ->and($child->getQty())->toBe(4.0)
            ->and($child->getDeclaredChildQty())->toBeNull();
    });
});
