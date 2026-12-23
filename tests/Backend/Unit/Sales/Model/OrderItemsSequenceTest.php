<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const ITEMS_SEQUENCE_SQL = '/ORDER BY\W+(main_table\W+)?item_id\W+ASC/i';

/** Keep the SQL of the last order item collection that loads. Mage::reset() removes the observer. */
function itemsSequenceSpy(): object
{
    $spy = new class {
        public string $sql = '';

        public function record(\Maho\Event\Observer $observer): void
        {
            $this->sql = (string) $observer->getData('order_item_collection')->getSelect();
        }
    };
    Mage::register('_singleton/items_sequence_spy', $spy);
    (function (): void {
        $this->_events['global']['sales_order_item_collection_load_after'] = ['observers' => [
            'items_sequence_spy' => ['type' => 'singleton', 'model' => 'items_sequence_spy', 'method' => 'record'],
        ]];
    })->call(Mage::app());

    return $spy;
}

function itemsSequenceOrder(): Mage_Sales_Model_Order
{
    $order = Mage::getModel('sales/order');
    $order->setStoreId(1)
        ->setData('state', Mage_Sales_Model_Order::STATE_NEW)
        ->setData('status', 'pending')
        ->setCustomerIsGuest()
        ->setCustomerEmail('items-sequence@example.com')
        ->setBaseCurrencyCode('USD')
        ->setOrderCurrencyCode('USD')
        ->setGlobalCurrencyCode('USD')
        ->setBaseToGlobalRate(1)
        ->setBaseToOrderRate(1)
        ->setGrandTotal(100)
        ->setBaseGrandTotal(100);
    $order->setPayment(Mage::getModel('sales/order_payment')->setMethod('checkmo'));
    $order->addItem(Mage::getModel('sales/order_item')->setStoreId(1)
        ->setProductType('simple')
        ->setSku('ITEMS-SEQUENCE')
        ->setName('Items sequence')
        ->setQtyOrdered(1)
        ->setPrice(100)->setBasePrice(100)
        ->setRowTotal(100)->setBaseRowTotal(100));
    $order->save();

    return $order;
}

it('loads the items of an order by item id', function (): void {
    $items = Mage::getModel('sales/order')->setId(999999999)->getItemsCollection();

    expect((string) $items->load()->getSelect())->toMatch(ITEMS_SEQUENCE_SQL);
});

it('loads the items of the API order list by item id', function (): void {
    $order = itemsSequenceOrder();
    $spy = itemsSequenceSpy();

    try {
        new \Mage\Sales\Api\OrderList()->getRecent(1);

        expect($spy->sql)->toMatch(ITEMS_SEQUENCE_SQL);
    } finally {
        $order->delete();
    }
});

it('loads the order items of the Api2 order resource by item id', function (): void {
    $spy = itemsSequenceSpy();
    $resource = new class extends Mage_Sales_Model_Api2_Order {
        #[\Override]
        protected function _isSubCallAllowed(string $resourceId): bool
        {
            return true;
        }

        #[\Override]
        protected function _getSubModel(string $resourceId, array $requestParams): Mage_Api2_Model_Resource
        {
            $subModel = new class extends Mage_Api2_Model_Resource {};
            $subModel->setFilter(new class ($subModel) extends Mage_Api2_Model_Acl_Filter {
                #[\Override]
                public function getAllowedAttributes(mixed $operationType = null): array
                {
                    return ['item_id'];
                }
            });
            return $subModel;
        }
    };

    (fn() => $this->_getItems([999999999]))->call($resource);

    expect($spy->sql)->toMatch(ITEMS_SEQUENCE_SQL);
});
