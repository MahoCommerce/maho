<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

describe('processItemsAddedOrRemovedFromCart', function (): void {
    beforeEach(function (): void {
        $this->session = Mage::getSingleton('core/session');
        $this->session->unsAddedProductsForAnalytics();

        $store = Mage::app()->getStore();
        $store->setConfig('google/analytics/account', 'G-TEST');
        $store->setConfig('google/analytics/type', Mage_GoogleAnalytics_Helper_Data::TYPE_ANALYTICS4);
        $store->setConfig('google/meta_pixel/account', '123');

        $product = Mage::getModel('catalog/product')->setId(1)->setSku('analytics-sku');
        $item = Mage::getModel('sales/quote_item')->setId(1)->setData('product', $product)->setData('qty', 1);
        $item->isObjectNew(true);
        $this->observer = new \Maho\Event\Observer();
        $this->observer->setEvent(new \Maho\Event(['item' => $item]));
    });

    afterEach(function (): void {
        $this->session->unsAddedProductsForAnalytics();
    });

    it('stores cart changes only when a service is enabled and the visitor accepts cookies', function (): void {
        $store = Mage::app()->getStore();
        $countAfterAdd = function (): int {
            Mage::getModel('googleanalytics/observer')->processItemsAddedOrRemovedFromCart($this->observer);
            return count($this->session->getAddedProductsForAnalytics() ?: []);
        };

        $store->setConfig('google/analytics/active', '0');
        $store->setConfig('google/meta_pixel/active', '0');
        $store->setConfig('web/cookie/cookie_restriction', '0');
        expect($countAfterAdd())->toBe(0);

        $store->setConfig('google/analytics/active', '1');
        $store->setConfig('web/cookie/cookie_restriction', '1');
        expect($countAfterAdd())->toBe(0);

        Mage::app()->getRequest()->getSymfonyRequest()->cookies->set(
            Mage_Core_Helper_Cookie::IS_USER_ALLOWED_SAVE_COOKIE,
            json_encode([Mage::app()->getWebsite()->getId() => 1]),
        );
        expect($countAfterAdd())->toBe(1);
    });

    it('sends an added product to Google Analytics and to Meta Pixel when both are enabled', function (): void {
        $store = Mage::app()->getStore();
        $store->setConfig('google/analytics/active', '1');
        $store->setConfig('google/meta_pixel/active', '1');
        $store->setConfig('web/cookie/cookie_restriction', '0');
        Mage::getModel('googleanalytics/observer')->processItemsAddedOrRemovedFromCart($this->observer);

        $layout = Mage::app()->getLayout();
        $analytics = $layout->createBlock('googleanalytics/ga')->setTemplate('googleanalytics/ga.phtml')->toHtml();
        $metaPixel = $layout->createBlock('googleanalytics/metapixel')->setTemplate('googleanalytics/metapixel.phtml')->toHtml();

        expect($analytics)->toContain('add_to_cart');
        expect($metaPixel)->toContain('AddToCart');
        expect($this->session->getAddedProductsForAnalytics())->toBeNull();
    });
});
