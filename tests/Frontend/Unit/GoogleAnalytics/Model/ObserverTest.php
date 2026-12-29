<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

const CART_ANALYTICS_CONFIG = [
    'google/analytics/active' => '0',
    'google/analytics/account' => '',
    'google/gtm/active' => '0',
    'google/gtm/container_id' => '',
    'google/meta_pixel/active' => '0',
    'web/cookie/cookie_restriction' => '0',
];

/**
 * @param array<string, string> $config
 * @return array{added: int, removed: int}
 */
function cartAnalyticsEntries(array $config): array
{
    foreach ([...CART_ANALYTICS_CONFIG, ...$config] as $path => $value) {
        Mage::app()->getStore()->setConfig($path, $value);
    }

    $product = Mage::getModel('catalog/product')
        ->setId(1)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setSku('analytics-sku')
        ->setPrice(10.0)
        ->setFinalPrice(10.0);
    $added = Mage::getModel('sales/quote_item')->setId(1)->setData('product', $product)->setData('qty', 1);
    $added->isObjectNew(true);
    $removed = Mage::getModel('sales/quote_item')->setId(2)->setData('product', $product)->setData('qty', 1);
    $removed->isObjectNew(false);
    $removed->isDeleted(true);

    foreach ([$added, $removed] as $item) {
        $observer = new \Maho\Event\Observer();
        $observer->setEvent(new \Maho\Event(['item' => $item]));
        Mage::getModel('googleanalytics/observer')->processItemsAddedOrRemovedFromCart($observer);
    }

    $session = Mage::getSingleton('core/session');
    return [
        'added' => count($session->getAddedProductsForAnalytics() ?: []),
        'removed' => count($session->getRemovedProductsForAnalytics() ?: []),
    ];
}

describe('processItemsAddedOrRemovedFromCart', function (): void {
    beforeEach(function (): void {
        $this->originalConfig = [];
        foreach (array_keys(CART_ANALYTICS_CONFIG) as $path) {
            $this->originalConfig[$path] = Mage::app()->getStore()->getConfig($path);
        }
        Mage::getSingleton('core/session')->unsAddedProductsForAnalytics();
        Mage::getSingleton('core/session')->unsRemovedProductsForAnalytics();
    });

    afterEach(function (): void {
        foreach ($this->originalConfig as $path => $value) {
            Mage::app()->getStore()->setConfig($path, $value);
        }
        Mage::getSingleton('core/session')->unsAddedProductsForAnalytics();
        Mage::getSingleton('core/session')->unsRemovedProductsForAnalytics();
        Mage::app()->getRequest()->getSymfonyRequest()->cookies->remove(Mage_Core_Helper_Cookie::IS_USER_ALLOWED_SAVE_COOKIE);
    });

    it('stores nothing when no service reads the data', function (array $config): void {
        expect(cartAnalyticsEntries($config))->toBe(['added' => 0, 'removed' => 0]);
    })->with([
        'all services disabled' => [[]],
        'only Google Tag Manager' => [['google/gtm/active' => '1', 'google/gtm/container_id' => 'GTM-TEST']],
    ]);

    it('stores the items for an enabled service', function (array $config): void {
        expect(cartAnalyticsEntries($config))->toBe(['added' => 1, 'removed' => 1]);
    })->with([
        'Google Analytics' => [['google/analytics/active' => '1', 'google/analytics/account' => 'G-TEST']],
        'Meta Pixel' => [['google/meta_pixel/active' => '1']],
    ]);

    it('stores the items only after the visitor accepts cookies', function (): void {
        $config = ['google/meta_pixel/active' => '1', 'web/cookie/cookie_restriction' => '1'];
        expect(cartAnalyticsEntries($config))->toBe(['added' => 0, 'removed' => 0]);

        $websiteId = Mage::app()->getWebsite()->getId();
        Mage::app()->getRequest()->getSymfonyRequest()->cookies
            ->set(Mage_Core_Helper_Cookie::IS_USER_ALLOWED_SAVE_COOKIE, json_encode([$websiteId => 1]));
        expect(cartAnalyticsEntries($config))->toBe(['added' => 1, 'removed' => 1]);
    });
});
