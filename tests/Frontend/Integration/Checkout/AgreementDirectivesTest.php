<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * An agreement of the current store, not saved yet.
 */
function agreementProbeAgreement(bool $isHtml, string $content, string $checkboxText): Mage_Checkout_Model_Agreement
{
    return Mage::getModel('checkout/agreement')
        ->setName('Directive probe')
        ->setIsActive(true)
        ->setIsHtml($isHtml)
        ->setPosition(1)
        ->setShowOnCheckout(true)
        ->setStores([(int) Mage::app()->getStore()->getId()])
        ->setContent($content)
        ->setCheckboxText($checkboxText);
}

beforeEach(function () {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
});

it('keeps the directives an HTML agreement resolves and resolves them per store', function () {
    $agreement = agreementProbeAgreement(
        true,
        '<p>Read the <a href="{{store url="privacy-policy"}}">privacy policy</a>.</p>',
        'I accept the {{store url="terms-and-conditions"}}',
    );
    $agreement->save();

    // The save keeps a directive the renderer can resolve instead of dropping it
    expect((string) $agreement->getContent())->toContain('{{store')
        ->and((string) $agreement->getCheckboxText())->toContain('{{store');

    $block = Mage::app()->getLayout()->createBlock('checkout/agreements');
    $html = $block->setTemplate('checkout/agreements/form.phtml')->setAgreements([$agreement])->toHtml();

    expect($html)
        ->toContain('/privacy-policy/')
        ->toContain('/terms-and-conditions/')
        ->not->toContain('{{store');

    $agreement->delete();
});

it('sends no directive to an API client', function () {
    $agreement = agreementProbeAgreement(
        true,
        '<p>Read the <a href="{{store url="privacy-policy"}}">privacy policy</a>.</p>',
        'I accept the {{store url="terms-and-conditions"}}',
    );

    $resolved = Mage\Checkout\Api\CheckoutAgreementProvider::resolveDirectives($agreement);

    expect($resolved->getContent())->toContain('/privacy-policy/')->not->toContain('{{store')
        ->and($resolved->getCheckboxText())->toContain('/terms-and-conditions/')->not->toContain('{{store');
});

it('leaves the text of a text agreement literal', function () {
    $agreement = agreementProbeAgreement(false, '{{store url="privacy-policy"}}', 'Accept');
    $agreement->save();

    $block = Mage::app()->getLayout()->createBlock('checkout/agreements');

    expect($block->getProcessedContent($agreement))->toBe('{{store url="privacy-policy"}}');

    $agreement->delete();
});

it('shows the agreements in the registration tab of the login page', function () {
    $layout = Mage::app()->getLayout();
    $layout->getUpdate()->addHandle(['default', 'customer_account_login'])->load();
    $layout->generateXml()->generateBlocks();

    $child = $layout->getBlock('customer_form_register_embedded')->getChild('agreements');

    expect($child)->toBeInstanceOf(Mage_Checkout_Block_Agreements::class)
        ->and($child->getLocation())->toBe('registration');
});

describe('agreement of another store view', function () {
    beforeEach(function () {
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
        Mage::app()->getStore($this->secondId)->setConfig('web/unsecure/base_media_url', 'https://second.example.test/media/');
        $this->agreement = agreementProbeAgreement(true, '<img src="{{media url="logo.png"}}">', 'Accept');
    });

    afterEach(function () {
        $this->second->delete();
        Mage::app()->reinitStores();
    });

    it('resolves the text of the SOAP list for the store view of the quote', function () {
        Mage::app()->getStore($this->secondId)->setConfig('checkout/options/enable_agreements', '1');
        $this->agreement->setStores([$this->secondId])->save();
        $quote = Mage::getModel('sales/quote')->setStoreId($this->secondId)->save();

        $rows = Mage::getModel('checkout/cart_api')->licenseAgreement((int) $quote->getId());

        $quote->delete();
        $this->agreement->delete();

        expect(array_column($rows, 'content'))->toContain('<img src="https://second.example.test/media/logo.png">');
    });
});
