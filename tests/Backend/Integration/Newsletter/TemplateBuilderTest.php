<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('A builder newsletter template', function (): void {
    test('a new template starts with the default newsletter of the locale, in the email builder format', function (): void {
        $template = Mage::getModel('newsletter/template')->loadDefault('en_US');

        expect($template->isBuilder())->toBeTrue()
            ->and($template->getTemplateSubject())->toBe('Our latest news')
            ->and($template->getTemplateText())->toContain('<h1>')
            ->and($template->getTemplateText())->not->toContain('<!--@');
    });

    test('renders the default newsletter as a whole email, with the newsletter footer and its link to unsubscribe', function (): void {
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

    test('a transactional email of the email builder keeps the email footer, without the link to unsubscribe', function (): void {
        $store = Mage::app()->getDefaultStoreView();
        $template = Mage::getModel('core/email_template')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p>Order</p>');

        $html = Mage::app()->emulate((int) $store->getId(), fn(): string => $template->getProcessedTemplate([]));

        expect($html)->toContain('href="mailto:')
            ->and($html)->not->toContain('newsletter/subscriber/unsubscribe');
    });

    test('includes a builder newsletter by its code without a second frame, in the preview and in the email that the queue sends', function (string $alias): void {
        $store = Mage::app()->getDefaultStoreView();
        $part = Mage::getModel('newsletter/template')
            ->setTemplateCode('pest_builder_part')
            ->setTemplateSubject('Part')
            ->setTemplateSenderName('Pest')
            ->setTemplateSenderEmail('pest@example.com')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p>Included part</p>')
            ->save();
        $template = Mage::getModel($alias)
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText('<p>Before</p><p>{{include template="pest_builder_part"}}</p>');

        try {
            $html = Mage::app()->emulate((int) $store->getId(), fn(): string => $template->getProcessedTemplate([]));

            expect(substr_count($html, '<!DOCTYPE html>'))->toBe(1)
                ->and(substr_count($html, 'subscribed to the newsletter of'))->toBe(1)
                ->and($html)->toContain('>Before</p>')
                ->and($html)->toContain('Included part');
        } finally {
            $part->delete();
        }
    })->with(['newsletter/template', 'newsletter/email']);

    test('includes an email template when no newsletter has the code, and nothing for an unknown code', function (string $alias): void {
        $store = Mage::app()->getDefaultStoreView();
        $part = Mage::getModel('core/email_template')
            ->setTemplateCode('pest_email_part')
            ->setTemplateSubject('Part')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_HTML)
            ->setTemplateText('<p>Email part</p>')
            ->save();
        $template = Mage::getModel($alias)
            ->setTemplateType(Mage_Core_Model_Template::TYPE_HTML)
            ->setTemplateText('<p>Before</p>{{include template="pest_email_part"}}{{include template="pest_no_such_part"}}<p>After</p>');

        try {
            $html = Mage::app()->emulate((int) $store->getId(), fn(): string => $template->getProcessedTemplate([]));

            expect($html)->toContain('Before')->toContain('Email part')->toContain('After');
        } finally {
            $part->delete();
        }
    })->with(['newsletter/template', 'newsletter/email']);

    test('the live preview of a newsletter shows the newsletter footer', function (): void {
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
