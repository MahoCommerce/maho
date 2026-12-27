<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Giftcard Model Constants', function (): void {
    test('has correct status constants', function (): void {
        expect(Maho_Giftcard_Model_Giftcard::STATUS_ACTIVE)->toBe('active');
        expect(Maho_Giftcard_Model_Giftcard::STATUS_USED)->toBe('used');
        expect(Maho_Giftcard_Model_Giftcard::STATUS_EXPIRED)->toBe('expired');
        expect(Maho_Giftcard_Model_Giftcard::STATUS_DISABLED)->toBe('disabled');
    });

    test('has correct action constants', function (): void {
        expect(Maho_Giftcard_Model_Giftcard::ACTION_CREATED)->toBe('created');
        expect(Maho_Giftcard_Model_Giftcard::ACTION_USED)->toBe('used');
        expect(Maho_Giftcard_Model_Giftcard::ACTION_REFUNDED)->toBe('refunded');
        expect(Maho_Giftcard_Model_Giftcard::ACTION_ADJUSTED)->toBe('adjusted');
        expect(Maho_Giftcard_Model_Giftcard::ACTION_EXPIRED)->toBe('expired');
    });
});

describe('Giftcard isValid() Logic', function (): void {
    beforeEach(function (): void {
        $this->giftcard = Mage::getModel('giftcard/giftcard');
        $this->giftcard->setWebsiteIds([1]);
    });

    test('returns false when status is not active', function (): void {
        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_DISABLED);
        $this->giftcard->setBalance(100.00);
        expect($this->giftcard->isValid())->toBeFalse();

        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_USED);
        expect($this->giftcard->isValid())->toBeFalse();

        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_EXPIRED);
        expect($this->giftcard->isValid())->toBeFalse();
    });

    test('returns false when balance is zero or negative', function (): void {
        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_ACTIVE);
        $this->giftcard->setBalance(0);
        expect($this->giftcard->isValid())->toBeFalse();

        $this->giftcard->setBalance(-10.00);
        expect($this->giftcard->isValid())->toBeFalse();
    });

    test('returns true when active with positive balance and no expiration', function (): void {
        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_ACTIVE);
        $this->giftcard->setBalance(50.00);
        $this->giftcard->setExpiresAt(null);
        expect($this->giftcard->isValid())->toBeTrue();
    });

    test('returns true when expiration date is in future', function (): void {
        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_ACTIVE);
        $this->giftcard->setBalance(50.00);
        $futureDate = (new DateTime('+30 days', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $this->giftcard->setExpiresAt($futureDate);
        expect($this->giftcard->isValid())->toBeTrue();
    });
});

describe('Giftcard isValidForWebsite() Logic', function (): void {
    beforeEach(function (): void {
        $this->giftcard = Mage::getModel('giftcard/giftcard');
        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_ACTIVE);
        $this->giftcard->setBalance(100.00);
        $this->giftcard->setWebsiteIds([1]);
    });

    test('returns true for matching website', function (): void {
        expect($this->giftcard->isValidForWebsite(1))->toBeTrue();
    });

    test('returns false for different website', function (): void {
        expect($this->giftcard->isValidForWebsite(2))->toBeFalse();
        expect($this->giftcard->isValidForWebsite(999))->toBeFalse();
    });

    test('returns false if card is not valid regardless of website', function (): void {
        $this->giftcard->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_DISABLED);
        expect($this->giftcard->isValidForWebsite(1))->toBeFalse();
    });
});

describe('Giftcard Balance Getter', function (): void {
    test('returns raw balance when no currency specified', function (): void {
        $giftcard = Mage::getModel('giftcard/giftcard');
        $giftcard->setData('balance', 123.45);
        expect($giftcard->getBalance())->toBe(123.45);
    });

    test('returns balance as float', function (): void {
        $giftcard = Mage::getModel('giftcard/giftcard');
        $giftcard->setData('balance', '99.99');
        expect($giftcard->getBalance())->toBeFloat();
        expect($giftcard->getBalance())->toBe(99.99);
    });
});
