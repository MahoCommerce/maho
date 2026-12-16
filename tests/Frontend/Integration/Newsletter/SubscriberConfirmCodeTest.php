<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoFrontendTestCase::class);

/**
 * The confirmation link must carry the exact code of the subscriber. A wrong code must not show that the subscriber
 * is already confirmed.
 */

function confirmCodeSubscriber(string $code, int $status): Mage_Newsletter_Model_Subscriber
{
    $subscriber = Mage::getModel('newsletter/subscriber')
        ->setEmail('confirm.' . uniqid('', true) . '@newsletter.test')
        ->setStoreId((int) Mage::app()->getDefaultStoreView()->getId())
        ->setSubscriberStatus($status)
        ->setSubscriberConfirmCode($code)
        ->setImportMode();
    $subscriber->save();

    return $subscriber;
}

/**
 * Open the confirmation link and return the messages of the session, by type.
 *
 * @return array{error: list<string>, notice: list<string>, success: list<string>}
 */
function confirmCodeOpenLink(Mage_Newsletter_Model_Subscriber $subscriber, string $code): array
{
    $path = '/newsletter/subscriber/confirm';
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create(
        $path . '?' . http_build_query(['id' => (int) $subscriber->getId(), 'code' => $code]),
        'GET',
    ));
    $request->setPathInfo($path);
    $request->setRouteName('newsletter')
        ->setControllerName('subscriber')
        ->setActionName('confirm')
        ->setControllerModule('Mage_Newsletter')
        ->setDispatched(true);
    Mage::app()->setRequest($request);

    (new Mage_Newsletter_SubscriberController($request, new Mage_Core_Controller_Response_Http()))->confirmAction();

    $messages = Mage::getSingleton('core/session')->getMessages(true);
    $texts = static fn(string $type): array => array_map(
        static fn(Mage_Core_Model_Message_Abstract $message): string => (string) $message->getText(),
        $messages->getItemsByType($type),
    );

    return ['error' => $texts('error'), 'notice' => $texts('notice'), 'success' => $texts('success')];
}

function confirmCodeStatus(Mage_Newsletter_Model_Subscriber $subscriber): ?int
{
    return Mage::getModel('newsletter/subscriber')->load($subscriber->getId())->getSubscriberStatus();
}

beforeEach(function () {
    $_SESSION = [];
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);

    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
    Mage::app()->getStore()->setConfig(Mage_Newsletter_Model_Subscriber::XML_PATH_SUCCESS_EMAIL_TEMPLATE, '');
    Mage::getSingleton('core/session')->getMessages(true);
});

afterEach(function () {
    $_SESSION = [];
});

it('confirms the subscriber with the stored code', function () {
    $subscriber = confirmCodeSubscriber('nlconfirmtest00000000000000000001', Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE);

    $messages = confirmCodeOpenLink($subscriber, 'nlconfirmtest00000000000000000001');

    expect($messages['success'])->toBe([Mage::helper('newsletter')->__('Your subscription has been confirmed.')])
        ->and(confirmCodeStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);
});

it('does not confirm the subscriber with a numeric string that is only loosely equal', function () {
    $subscriber = confirmCodeSubscriber('1000', Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE);

    $messages = confirmCodeOpenLink($subscriber, '1e3');

    expect($messages['error'])->toBe([Mage::helper('newsletter')->__('Invalid subscription confirmation code.')])
        ->and(confirmCodeStatus($subscriber))->toBe(Mage_Newsletter_Model_Subscriber::STATUS_NOT_ACTIVE);
});

it('does not show that a subscriber is confirmed to a wrong code', function () {
    $subscriber = confirmCodeSubscriber('abc123', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

    $wrong = confirmCodeOpenLink($subscriber, 'wrong');
    $right = confirmCodeOpenLink($subscriber, 'abc123');

    expect($wrong['error'])->toBe([Mage::helper('newsletter')->__('Invalid subscription confirmation code.')])
        ->and($wrong['notice'])->toBe([])
        ->and($right['notice'])->toBe([Mage::helper('newsletter')->__('This email address is already confirmed.')]);
});
