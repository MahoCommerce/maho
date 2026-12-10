<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function devAllowedFor(string $allowedIps, string|false $remoteAddr, string $httpHost = 'shop.example.com'): bool
{
    $http = new class ($remoteAddr, $httpHost) extends Mage_Core_Helper_Http {
        public function __construct(private readonly string|false $remoteAddr, private readonly string $httpHost) {}

        #[\Override]
        public function getRemoteAddr(bool $ipToLong = false): string|false
        {
            return $this->remoteAddr;
        }

        #[\Override]
        public function getHttpHost(bool $clean = true): string
        {
            return $this->httpHost;
        }
    };

    $store = Mage::app()->getStore();
    $previous = $store->getConfig(Mage_Core_Helper_Data::XML_PATH_DEV_ALLOW_IPS);
    Mage::unregister('_helper/core/http');
    Mage::register('_helper/core/http', $http);
    $store->setConfig(Mage_Core_Helper_Data::XML_PATH_DEV_ALLOW_IPS, $allowedIps);

    try {
        return Mage::helper('core')->isDevAllowed();
    } finally {
        $store->setConfig(Mage_Core_Helper_Data::XML_PATH_DEV_ALLOW_IPS, $previous);
        Mage::unregister('_helper/core/http');
    }
}

it('allows every client when the list is empty', function () {
    expect(devAllowedFor('', '198.51.100.7'))->toBeTrue()
        ->and(devAllowedFor(' , ', false))->toBeTrue();
});

it('allows a client whose address is in the list', function () {
    expect(devAllowedFor('203.0.113.5, 198.51.100.7', '198.51.100.7'))->toBeTrue();
});

it('refuses a client whose address is not in the list', function () {
    expect(devAllowedFor('203.0.113.5', '198.51.100.7'))->toBeFalse();
});

it('refuses a client that sends an allowed address as the Host header', function () {
    expect(devAllowedFor('203.0.113.5', '198.51.100.7', '203.0.113.5'))->toBeFalse();
});

it('refuses a client without an address when the list is not empty', function () {
    expect(devAllowedFor('203.0.113.5', false))->toBeFalse()
        ->and(devAllowedFor('203.0.113.5', ''))->toBeFalse()
        ->and(devAllowedFor('203.0.113.5', 'not-an-ip'))->toBeFalse();
});

it('matches the compressed and the expanded form of an IPv6 address', function () {
    expect(devAllowedFor('2001:db8::1', '2001:0db8:0000:0000:0000:0000:0000:0001'))->toBeTrue()
        ->and(devAllowedFor('2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1'))->toBeTrue();
});

it('matches an IPv4-mapped IPv6 client address with its IPv4 address', function () {
    expect(devAllowedFor('203.0.113.5', '::ffff:203.0.113.5'))->toBeTrue();
});

it('matches a client address in a CIDR range', function () {
    expect(devAllowedFor('203.0.113.0/24', '203.0.113.200'))->toBeTrue()
        ->and(devAllowedFor('203.0.113.0/24', '203.0.114.1'))->toBeFalse()
        ->and(devAllowedFor('2001:db8::/32', '2001:db8:1::5'))->toBeTrue();
});
