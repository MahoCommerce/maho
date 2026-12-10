<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The cart shows an Edit link for a child of a grouped product when the child is visible alone. The link opens the
 * page of the child, so its form posts the child and no grouped product.
 *
 * @return array{Mage_Catalog_Model_Product, Mage_Catalog_Model_Product}|null
 */
function quoteUpdateGroupedPair(): ?array
{
    $groupedIds = Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', Mage_Catalog_Model_Product_Type::TYPE_GROUPED)
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->getAllIds();
    foreach ($groupedIds as $groupedId) {
        $grouped = Mage::getModel('catalog/product')->setStoreId(1)->load($groupedId);
        foreach ($grouped->getTypeInstance(true)->getAssociatedProducts($grouped) as $child) {
            $child = Mage::getModel('catalog/product')->setStoreId(1)->load($child->getId());
            if ($child->isVisibleInSiteVisibility() && $child->isSalable()) {
                return [$grouped, $child];
            }
        }
    }
    return null;
}

/** @return list<string> */
function quoteUpdateGroupedLines(Mage_Sales_Model_Quote $quote): array
{
    return array_map(
        fn(Mage_Sales_Model_Quote_Item $item): string => sprintf(
            '%s qty=%s grouped=%s',
            $item->getSku(),
            (float) $item->getQty(),
            $item->getOptionByCode('product_type')?->getProductId() ?? '-',
        ),
        $quote->getAllVisibleItems(),
    );
}

it('keeps the grouped product of an item when the customer edits the item on the page of the child', function (): void {
    $pair = quoteUpdateGroupedPair();
    if ($pair === null) {
        $this->markTestSkipped('The catalog has no grouped product with a salable child that is visible alone.');
    }
    [$grouped, $child] = $pair;
    $groupedRequest = fn(): \Maho\DataObject => new \Maho\DataObject([
        'product' => (string) $grouped->getId(),
        'super_group' => [(string) $child->getId() => '1'],
    ]);

    $quote = Mage::getModel('sales/quote')->setStoreId(1)->setIsActive(true);
    try {
        $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($grouped->getId()), $groupedRequest());
        $quote->collectTotals()->save();
        $itemId = (int) $quote->getAllVisibleItems()[0]->getId();

        $item = $quote->updateItem($itemId, new \Maho\DataObject([
            'product' => (string) $child->getId(),
            'id' => (string) $itemId,
            'qty' => '3',
        ]));
        $quote->collectTotals()->save();

        expect($item->getBuyRequest()->getData('super_product_config'))->toBe([
            'product_type' => Mage_Catalog_Model_Product_Type::TYPE_GROUPED,
            'product_id' => (int) $grouped->getId(),
        ])->and(quoteUpdateGroupedLines($quote))->toBe([$child->getSku() . ' qty=3 grouped=' . $grouped->getId()]);

        $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($grouped->getId()), $groupedRequest());
        $quote->collectTotals()->save();

        expect(quoteUpdateGroupedLines($quote))->toBe([$child->getSku() . ' qty=4 grouped=' . $grouped->getId()]);
    } finally {
        if ($quote->getId()) {
            $quote->delete();
        }
    }
});
