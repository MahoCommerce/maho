<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The code of a confirmation or an unsubscribe link must match the stored code exactly.
 * A loose comparison matches two numeric strings with the same value ('1000' and '1e3'),
 * and a subscriber with no code matches an empty code.
 */

function codeTestSubscriber(?string $code, int $status = Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE): Mage_Newsletter_Model_Subscriber
{
    $subscriber = Mage::getModel('newsletter/subscriber')
        ->setEmail('code.' . uniqid('', true) . '@newsletter.test')
        ->setStoreId((int) Mage::app()->getDefaultStoreView()->getId())
        ->setSubscriberStatus($status)
        ->setSubscriberConfirmCode($code)
        ->setImportMode();
    $subscriber->save();

    return $subscriber;
}

function codeTestStatus(Mage_Newsletter_Model_Subscriber $subscriber): ?int
{
    return Mage::getModel('newsletter/subscriber')->load($subscriber->getId())->getStatus();
}

beforeEach(function (): void {
    Mage::app()->getStore()->setConfig(Mage_Newsletter_Model_Subscriber::XML_PATH_SUCCESS_EMAIL_TEMPLATE, '');
    Mage::app()->getStore()->setConfig(Mage_Newsletter_Model_Subscriber::XML_PATH_UNSUBSCRIBE_EMAIL_TEMPLATE, '');
});

describe('matchesCode()', function (): void {
    it('matches the stored code only', function (): void {
        $subscriber = codeTestSubscriber('abc123');

        expect($subscriber->matchesCode('abc123'))->toBeTrue()
            ->and($subscriber->matchesCode('ABC123'))->toBeFalse()
            ->and($subscriber->matchesCode('abc12'))->toBeFalse()
            ->and($subscriber->matchesCode(''))->toBeFalse();
    });

    it('does not match a numeric string with the same value', function (): void {
        $subscriber = codeTestSubscriber('1000');

        expect($subscriber->matchesCode('1e3'))->toBeFalse()
            ->and($subscriber->matchesCode('1000.0'))->toBeFalse()
            ->and($subscriber->matchesCode(' 1000'))->toBeFalse();
    });

    it('matches no code when the subscriber has no code', function (): void {
        expect(codeTestSubscriber(null)->matchesCode(''))->toBeFalse()
            ->and(codeTestSubscriber('')->matchesCode(''))->toBeFalse();
    });
});

describe('the model', function (): void {
    it('confirms with the stored code', function (): void {
        $subscriber = codeTestSubscriber('nlcodetest0000000000000000000001');

        expect($subscriber->confirm('nlcodetest0000000000000000000001'))->toBeTrue()
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
    });

    it('does not confirm with a numeric string that is only loosely equal', function (): void {
        $subscriber = codeTestSubscriber('1000');

        expect($subscriber->confirm('1e3'))->toBeFalse()
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE);
    });

    it('does not confirm an empty code when the subscriber has no code', function (): void {
        $subscriber = codeTestSubscriber(null);

        expect($subscriber->confirm(''))->toBeFalse()
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE);
    });

    it('does not unsubscribe with a check code that is only loosely equal', function (): void {
        $subscriber = codeTestSubscriber('1000', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

        expect(fn(): Mage_Newsletter_Model_Subscriber => $subscriber->setCheckCode('1e3')->unsubscribe())
            ->toThrow(Mage_Core_Exception::class, 'Invalid subscription confirmation code.')
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
    });

    it('does not unsubscribe with an empty check code when the subscriber has no code', function (): void {
        $subscriber = codeTestSubscriber(null, Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

        expect(fn(): Mage_Newsletter_Model_Subscriber => $subscriber->setCheckCode('')->unsubscribe())
            ->toThrow(Mage_Core_Exception::class, 'Invalid subscription confirmation code.')
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
    });

    it('unsubscribes with the stored check code', function (): void {
        $subscriber = codeTestSubscriber('nlcodetest0000000000000000000002', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
        $subscriber->setCheckCode('nlcodetest0000000000000000000002')->unsubscribe();

        expect(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_UNSUBSCRIBED);
    });
});

describe('the service', function (): void {
    it('does not confirm with a numeric string that is only loosely equal', function (): void {
        $subscriber = codeTestSubscriber('1000');

        expect(fn() => Mage::getService('newsletter/subscriber')->confirm((int) $subscriber->getId(), '1e3'))
            ->toThrow(Mage_Core_Exception::class, 'Invalid subscription confirmation code.')
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE);
    });

    it('does not show that a subscriber is confirmed to a wrong code', function (): void {
        $subscriber = codeTestSubscriber('abc123', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
        $service = Mage::getService('newsletter/subscriber');

        expect(fn() => $service->confirm((int) $subscriber->getId(), 'wrong'))
            ->toThrow(Mage_Core_Exception::class, 'Invalid subscription confirmation code.')
            ->and($service->confirm((int) $subscriber->getId(), 'abc123')->getIsStatusChanged())->toBeFalsy();
    });

    it('does not unsubscribe with a numeric string that is only loosely equal', function (): void {
        $subscriber = codeTestSubscriber('1000', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

        expect(fn() => Mage::getService('newsletter/subscriber')->unsubscribe((int) $subscriber->getId(), '1e3'))
            ->toThrow(Mage_Core_Exception::class, 'Invalid subscription confirmation code.')
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
    });

    it('does not unsubscribe with an empty code when the subscriber has no code', function (): void {
        $subscriber = codeTestSubscriber(null, Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

        expect(fn() => Mage::getService('newsletter/subscriber')->unsubscribe((int) $subscriber->getId(), ''))
            ->toThrow(Mage_Core_Exception::class, 'Invalid subscription confirmation code.')
            ->and(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
    });

    it('unsubscribes with the stored code', function (): void {
        $subscriber = codeTestSubscriber('nlcodetest0000000000000000000003', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
        Mage::getService('newsletter/subscriber')->unsubscribe((int) $subscriber->getId(), 'nlcodetest0000000000000000000003');

        expect(codeTestStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_UNSUBSCRIBED);
    });
});
