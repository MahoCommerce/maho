<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->connection->beginTransaction();
});

afterEach(function (): void {
    $this->connection->rollBack();
});

it('shows the text that a guest typed in the payment failed email as text, not as markup', function (): void {
    $observer = new class {
        public string $html = '';

        public function record(Maho\Event\Observer $observer): never
        {
            $event = $observer->getEvent();
            $this->html = $event->getData('template')->getProcessedTemplate($event->getData('variables'));
            throw new RuntimeException('Stop before the send');
        }
    };
    Mage::register('_singleton/payment_failed_email_test/observer', $observer);
    $node = 'global/events/email_template_dispatch_before/observers/payment_failed_email_test/';
    Mage::getConfig()->setNode($node . 'type', 'singleton');
    Mage::getConfig()->setNode($node . 'class', 'payment_failed_email_test/observer');
    Mage::getConfig()->setNode($node . 'method', 'record');

    $product = Mage::getModel('catalog/product')->setStoreId(0);
    $product->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL)
        ->setSku('payment-failed-' . uniqid())
        ->setName('Payment failed test item')
        ->setPrice(10.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)
        ->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->save();
    $product = Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId())
        ->setName('<img src="https://attacker.example/item.png">');

    $markup = '<a href="https://attacker.example/login">Log in</a>';
    $quote = Mage::getModel('sales/quote')->setStoreId(1)
        ->setCustomerFirstname($markup)
        ->setCustomerLastname('Guest')
        ->setCustomerEmail('guest@example.com');
    $quote->addProduct($product, 1);

    try {
        Mage::helper('checkout')->sendPaymentFailedEmail($quote, $markup);
    } catch (RuntimeException) {
    }

    expect($observer->html)->toContain(htmlspecialchars($markup))
        ->and($observer->html)->toContain(htmlspecialchars('<img src="https://attacker.example/item.png">'))
        ->and($observer->html)->not->toContain('<a href="https://attacker.example')
        ->and($observer->html)->not->toContain('<img src="https://attacker.example');
});
