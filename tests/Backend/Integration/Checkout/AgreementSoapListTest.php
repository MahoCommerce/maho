<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('SOAP list of agreements', function (): void {
    beforeEach(function (): void {
        $default = Mage::app()->getDefaultStoreView();
        $this->second = Mage::getModel('core/store')
            ->setCode('agreement_' . substr(uniqid(), -8))
            ->setWebsiteId((int) $default->getWebsiteId())
            ->setGroupId((int) $default->getGroupId())
            ->setName('Agreement second store')
            ->setIsActive()
            ->setSortOrder(99)
            ->save();
        Mage::app()->reinitStores();
        $this->secondId = (int) $this->second->getId();
        $secondStore = Mage::app()->getStore($this->secondId);
        $secondStore->setConfig('web/unsecure/base_media_url', 'https://second.example.test/media/');
        $secondStore->setConfig('checkout/options/enable_agreements', '1');
        $secondStore->setConfig('currency/options/base', 'USD');
        $secondStore->setConfig('currency/options/default', 'USD');
        $secondStore->setConfig('currency/options/allow', 'USD');
        Mage::app()->reinitStores();
    });

    afterEach(function (): void {
        $this->second->delete();
        Mage::app()->reinitStores();
    });

    it('resolves the directives for the store view of the quote', function (): void {
        $agreement = Mage::getModel('checkout/agreement')
            ->setName('Directive probe SOAP')
            ->setIsActive(true)
            ->setIsHtml(true)
            ->setPosition(1)
            ->setShowOnCheckout(true)
            ->setStores([$this->secondId])
            ->setContent('<img src="{{media url="logo.png"}}">')
            ->setCheckboxText('Accept')
            ->save();
        $quote = Mage::getModel('sales/quote')->setStoreId($this->secondId)->save();

        $rows = Mage::getModel('checkout/cart_api')->licenseAgreement((int) $quote->getId());

        $quote->delete();
        $agreement->delete();

        expect(implode('', array_column($rows, 'content')))->toContain('src="https://second.example.test/media/logo.png"');
    });
});
