<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function cookieHelperWithAcceptedList(string $cookieValue): Mage_Core_Helper_Cookie
{
    $cookie = new class ($cookieValue) extends Mage_Core_Model_Cookie {
        public function __construct(private readonly string $value) {}

        #[\Override]
        public function get(?string $name = null): string
        {
            return $this->value;
        }
    };

    return new Mage_Core_Helper_Cookie(['cookie_model' => $cookie, 'website' => Mage::app()->getWebsite(1)]);
}

it('writes only website IDs into the script of the cookie notice', function (): void {
    $helper = cookieHelperWithAcceptedList('{"2":1,"x\'-alert(1)-\'":1,"3":"\'-alert(2)-\'"}');

    expect($helper->getAcceptedSaveCookiesWebsiteIds())->toBe('{"2":1,"3":1,"1":1}');
});

it('adds the current website to the websites that the cookie accepts', function (): void {
    $helper = cookieHelperWithAcceptedList('{"2":1}');

    expect($helper->getAcceptedSaveCookiesWebsiteIds())->toBe('{"2":1,"1":1}');
});
