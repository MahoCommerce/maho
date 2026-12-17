<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('A builder newsletter template', function () {
    test('a new template starts with the default newsletter of the locale, in the email builder format', function () {
        $template = Mage::getModel('newsletter/template')->loadDefault('en_US');

        expect($template->isBuilder())->toBeTrue()
            ->and($template->getTemplateSubject())->toBe('Our latest news')
            ->and($template->getTemplateText())->toContain('<h1>')
            ->and($template->getTemplateText())->not->toContain('<!--@');
    });

    test('renders the default newsletter as a whole email, with the newsletter footer and its link to unsubscribe', function () {
        $store = Mage::app()->getDefaultStoreView();
        $template = Mage::getModel('newsletter/template')->loadDefault('en_US');
        $subscriber = Mage::getModel('newsletter/subscriber')->setData([
            'subscriber_id' => 42,
            'subscriber_confirm_code' => 'abc',
            'store_id' => (int) $store->getId(),
        ]);

        $html = Mage::app()->emulate((int) $store->getId(), fn(): string => $template->getProcessedTemplate(['subscriber' => $subscriber]));

        expect($html)->toStartWith('<!DOCTYPE html>')
            ->and($html)->toContain('class="card"')
            ->and($html)->toMatch('#href="[^"]*newsletter/subscriber/unsubscribe/\?code=abc&amp;id=42"#')
            ->and($html)->toContain('subscribed to the newsletter of ' . htmlspecialchars((string) $store->getFrontendName()))
            ->and($html)->not->toContain('href="mailto:')
            ->and($html)->not->toContain('{{');
    });

    test('shows the CMS block that the config selects in place of the default newsletter footer', function () {
        $store = Mage::app()->getDefaultStoreView();
        $path = sprintf(Mage_Core_Model_Email_Template_Abstract::XML_PATH_DESIGN_EMAIL_BUILDER_BLOCK, Mage_Core_Model_Email_Template_Abstract::BUILDER_NEWSLETTER_FOOTER);
        $block = Mage::getModel('cms/block')->setData([
            'title' => 'Pest newsletter footer',
            'identifier' => 'pest_newsletter_footer',
            'content' => '<p>Pest Newsletter Footer</p>',
            'is_active' => 1,
            'stores' => [Mage_Core_Model_App::ADMIN_STORE_ID],
        ])->save();
        $default = Mage::getStoreConfig($path, $store);
        $template = Mage::getModel('newsletter/template')->loadDefault('en_US');

        try {
            $store->setConfig($path, 'pest_newsletter_footer');
            $html = Mage::app()->emulate((int) $store->getId(), fn(): string => $template->getProcessedTemplate([]));
        } finally {
            $store->setConfig($path, $default);
            $block->delete();
        }

        expect(strpos($html, 'Pest Newsletter Footer'))->toBeGreaterThan(strpos($html, '<h1'))
            ->and($html)->not->toContain('newsletter/subscriber/unsubscribe');
    });

    test('a transactional email of the email builder keeps the email footer, without the link to unsubscribe', function () {
        $store = Mage::app()->getDefaultStoreView();
        $template = Mage::getModel('core/email_template')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p>Order</p>');

        $html = Mage::app()->emulate((int) $store->getId(), fn(): string => $template->getProcessedTemplate([]));

        expect($html)->toContain('href="mailto:')
            ->and($html)->not->toContain('newsletter/subscriber/unsubscribe');
    });

    test('the live preview of a newsletter shows the newsletter footer', function () {
        $store = Mage::app()->getDefaultStoreView();
        $action = new Mage_Core_Controller_Front_Action(Mage::app()->getRequest(), new Mage_Core_Controller_Response_Http());

        Mage::getModel('adminhtml/newsletter_template_preview')->render($action, [
            'store_id' => (int) $store->getId(),
            'data' => ['template_subject' => 'News', 'template_text' => '<p>News</p>'],
        ]);
        $html = (string) $action->getResponse()->getBody();

        expect($html)->toContain('subscribed to the newsletter of')
            ->and($html)->not->toContain('href="mailto:');
    });
});
