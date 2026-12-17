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
            ->and($template->getTemplateText())->toContain('{{var subscriber.getUnsubscriptionLink()}}')
            ->and($template->getTemplateText())->not->toContain('<!--@');
    });

    test('renders the default newsletter as a whole email, with the header, the footer and the link to unsubscribe', function () {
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
            ->and($html)->toContain('>' . htmlspecialchars((string) $store->getFrontendName()) . '</strong>')
            ->and($html)->not->toContain('{{');
    });
});
