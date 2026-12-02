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
describe('the subscriber of the newsletter preview', function () {
    it('loads the subscriber only for a user with the Newsletter Subscribers permission', function (?string $param, array $allowed, int $expected): void {
        $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
        $session->method('isAllowed')->willReturnCallback(static fn(string $resource): bool => in_array($resource, $allowed, true));
        Mage::unregister('_singleton/admin/session');
        Mage::register('_singleton/admin/session', $session);

        $request = new Mage_Core_Controller_Request_Http();
        if ($param !== null) {
            $request->setParam('subscriber', $param);
        }
        $block = $this->createPartialMock(Mage_Adminhtml_Block_Newsletter_Template_Preview::class, ['getRequest']);
        $block->method('getRequest')->willReturn($request);

        expect((new ReflectionMethod($block, '_getSubscriberId'))->invoke($block))->toBe($expected);
    })->with([
        'templates only, subscriber named' => ['42', ['newsletter/template'], 0],
        'templates only, no subscriber' => [null, ['newsletter/template'], 0],
        'with subscribers, subscriber named' => ['42', ['newsletter/template', 'newsletter/subscriber'], 42],
        'with subscribers, no subscriber' => [null, ['newsletter/template', 'newsletter/subscriber'], 0],
        'with subscribers, negative ID' => ['-3', ['newsletter/template', 'newsletter/subscriber'], 0],
        'with subscribers, ID with text after it' => ['42 OR 1=1', ['newsletter/template', 'newsletter/subscriber'], 42],
    ]);
});
