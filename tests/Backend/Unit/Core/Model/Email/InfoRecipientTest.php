<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The notification of a new admin user adds the general contact and the additional addresses in one addTo() call.
 * The mailer sends each "To" entry as one address, so an array in one entry broke the email.
 */
describe('Mage_Core_Model_Email_Info::addTo', function (): void {
    it('adds each address of an array as its own recipient with the same name', function (): void {
        $info = Mage::getModel('core/email_info');

        $info->addTo(['first@example.com', 'second@example.com'], 'Store Owner');

        expect($info->getToEmails())->toBe(['first@example.com', 'second@example.com'])
            ->and($info->getToNames())->toBe(['Store Owner', 'Store Owner']);
    });

    it('adds one address with its name', function (): void {
        $info = Mage::getModel('core/email_info');

        $info->addTo('customer@example.com', 'Customer');

        expect($info->getToEmails())->toBe(['customer@example.com'])
            ->and($info->getToNames())->toBe(['Customer']);
    });

    it('skips an empty address, so that the other recipients still get the email', function (): void {
        $info = Mage::getModel('core/email_info');

        $info->addTo(null, 'Guest');
        $info->addTo(['', 'first@example.com'], 'Store Owner');

        expect($info->getToEmails())->toBe(['first@example.com'])
            ->and($info->getToNames())->toBe(['Store Owner']);
    });
});
