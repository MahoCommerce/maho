<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function refundStockQty(Mage_Catalog_Model_Product $product): float
{
    return (float) Mage::getModel('cataloginventory/stock_item')->loadByProduct((int) $product->getId())->getQty();
}

/** Orders and invoices the quote, then saves a credit memo that returns all items to stock. */
function refundWithBackToStock(Mage_Sales_Model_Quote $quote, Mage_Catalog_Model_Product $product): Mage_Sales_Model_Order_Creditmemo
{
    $order = new Mage_Sales_Model_Service_Quote($quote)->submitOrder();
    $invoice = $order->prepareInvoice();
    $invoice->register();
    Mage::getModel('core/resource_transaction')->addObject($invoice)->addObject($order)->save();
    expect(refundStockQty($product))->toBe(8.0);

    $order = Mage::getModel('sales/order')->load($order->getId());
    $creditmemo = Mage::getModel('sales/service_order', $order)->prepareCreditmemo();
    foreach ($creditmemo->getAllItems() as $item) {
        $item->setBackToStock(true);
    }
    $creditmemo->register();
    Mage::getModel('core/resource_transaction')->addObject($creditmemo)->addObject($order)->save();
    return $creditmemo;
}

class RefundStockSecondSaveObserver
{
    public function saveCreditmemoAgain(\Maho\Event\Observer $observer): void
    {
        $creditmemo = $observer->getEvent()->getDataObject()->getCreditmemo();
        if (!$creditmemo->getData('saved_again')) {
            $creditmemo->setData('saved_again', true)->save();
        }
    }
}

beforeEach(function (): void {
    $this->product = Mage::getModel('catalog/product')->setStoreId(0)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('pest-refund-stock-' . uniqid())->setName('Pest refund stock product')->setPrice(10.0)->setWeight(1)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 1, 'use_config_backorders' => 0, 'backorders' => 0, 'is_in_stock' => 1, 'qty' => 10]);
    $this->product->save();
    $this->quote = createPlaceableQuote(Mage::getModel('catalog/product')->setStoreId(1)->load($this->product->getId()), 2);
});

afterEach(function (): void {
    Mage::register('isSecureArea', true, true);
    $order = Mage::getModel('sales/order')->load($this->quote->getId(), 'quote_id');
    if ($order->getId()) {
        $order->delete();
    }
    $this->quote->delete();
    Mage::getModel('catalog/product')->load($this->product->getId())->delete();
    Mage::unregister('isSecureArea');
});

// The test saves a real credit memo, because the resource model changes the state of the object during the save.
it('returns the items to stock once, when the credit memo is created', function (): void {
    $creditmemo = refundWithBackToStock($this->quote, $this->product);
    expect(refundStockQty($this->product))->toBe(10.0);

    $creditmemo->setDataChanges(true)->save();
    expect(refundStockQty($this->product))->toBe(10.0);
});

it('returns the items to stock once when an observer saves the credit memo again during the first save', function (): void {
    $node = 'global/events/sales_creditmemo_item_save_after/observers/pest_second_save';
    Mage::getConfig()->setNode("$node/class", RefundStockSecondSaveObserver::class);
    Mage::getConfig()->setNode("$node/method", 'saveCreditmemoAgain');

    $creditmemo = refundWithBackToStock($this->quote, $this->product);

    expect($creditmemo->getData('saved_again'))->toBeTrue();
    expect(refundStockQty($this->product))->toBe(10.0);
});
