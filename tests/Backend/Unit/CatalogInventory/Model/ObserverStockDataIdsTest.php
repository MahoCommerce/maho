<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A product save copies the stock_data of the product into its stock item: the legacy API, the REST API and the
 * admin all end there. An item_id in stock_data made the save update the stock row of another product.
 */
describe('stock_data keys that identify the stock item row', function () {
    beforeEach(function (): void {
        $this->item = new class extends Mage_CatalogInventory_Model_Stock_Item {
            /** @var list<array<string, mixed>> */
            public array $added = [];

            public int $saved = 0;

            #[\Override]
            public function addData(array $arr)
            {
                $this->added[] = $arr;
                return parent::addData($arr);
            }

            #[\Override]
            public function save()
            {
                ++$this->saved;
                return $this;
            }
        };

        $this->saveProduct = function (array $stockData): void {
            $product = Mage::getModel('catalog/product');
            $product->setData(['entity_id' => 14, 'store_id' => 0, 'type_id' => 'simple', 'stock_data' => $stockData]);
            $product->setStockItem($this->item);

            $observer = new \Maho\Event\Observer();
            $observer->setEvent(new \Maho\Event(['product' => $product]));
            Mage::getModel('cataloginventory/observer')->saveInventoryData($observer);
        };
    });

    $settings = ['qty' => 0, 'is_in_stock' => 0, 'manage_stock' => 1, 'use_config_manage_stock' => 0];
    $stockData = [
        'item_id of another product' => [['item_id' => 12] + $settings],
        'product_id of another product' => [['product_id' => 13] + $settings],
        'stock_id of another stock' => [['stock_id' => 2] + $settings],
        'all three as strings' => [['item_id' => '12', 'product_id' => '13', 'stock_id' => '2'] + $settings],
    ];

    it('saves a new item for a new product', function (array $stockData): void {
        ($this->saveProduct)($stockData);

        expect($this->item->saved)->toBe(1)
            ->and(array_merge(...$this->item->added))->not->toHaveKeys(['item_id', 'product_id', 'stock_id'])
            ->and($this->item->getId())->toBeNull()
            ->and($this->item->getProductId())->toBe(14)
            ->and($this->item->getStockId())->toBe(1)
            ->and($this->item->getQty())->toBe(0.0);
    })->with($stockData);

    it('saves the own item of an existing product', function (array $stockData): void {
        $this->item->setData(['item_id' => 5, 'product_id' => 14, 'stock_id' => 1, 'qty' => 50]);
        ($this->saveProduct)($stockData);

        expect($this->item->saved)->toBe(1)
            ->and($this->item->getId())->toBe(5)
            ->and($this->item->getProductId())->toBe(14)
            ->and($this->item->getData('stock_id'))->toBe(1)
            ->and($this->item->getQty())->toBe(0.0);
    })->with($stockData);

    it('ignores the row keys in a stock change of the service', function (): void {
        $item = Mage::getModel('cataloginventory/stock_item')->setData(['item_id' => 5, 'product_id' => 14, 'stock_id' => 1]);
        /** @var Mage_CatalogInventory_Service_Stock $service */
        $service = Mage::getService('cataloginventory/stock');
        $service->applyTo($item, ['item_id' => 12, 'product_id' => 13, 'stock_id' => 2, 'qty' => 3]);

        expect($item->getData())->toMatchArray(['item_id' => 5, 'product_id' => 14, 'stock_id' => 1, 'qty' => 3]);
    });
});
