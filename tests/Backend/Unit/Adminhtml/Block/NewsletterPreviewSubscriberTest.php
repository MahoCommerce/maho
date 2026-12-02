<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The newsletter preview rendered the template, which the request can hold, with the subscriber that the request
 * named. A role with only Newsletter Templates could read the email address and the confirmation code of any
 * subscriber.
 */
beforeEach(function (): void {
    $this->subscriber = Mage::getModel('newsletter/subscriber')
        ->setSubscriberEmail('preview-' . uniqid() . '@example.com')
        ->setStoreId(1)
        ->setSubscriberStatus(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED)
        ->save();
});

afterEach(function (): void {
    $this->subscriber->delete();
    Mage::unregister('_singleton/admin/session');
});

it('shows the data of a subscriber only to a role with the Newsletter Subscribers permission', function (array $allowed, bool $shown): void {
    $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
    $session->method('isAllowed')->willReturnCallback(static fn(string $resource): bool => in_array($resource, $allowed, true));
    Mage::unregister('_singleton/admin/session');
    Mage::register('_singleton/admin/session', $session);

    $request = new Mage_Core_Controller_Request_Http();
    $request->setParam('type', Mage_Newsletter_Model_Template::TYPE_TEXT);
    $request->setParam('text', '{{var subscriber.getSubscriberEmail()}}');
    $request->setParam('subscriber', (string) $this->subscriber->getId());
    $block = $this->createPartialMock(Mage_Adminhtml_Block_Newsletter_Template_Preview::class, ['getRequest']);
    $block->method('getRequest')->willReturn($request);

    $html = new ReflectionMethod($block, '_toHtml')->invoke($block);

    expect(str_contains($html, strstr((string) $this->subscriber->getSubscriberEmail(), '@', true)))->toBe($shown);
})->with([
    'templates only' => [['newsletter/template'], false],
    'with subscribers' => [['newsletter/template', 'newsletter/subscriber'], true],
]);
