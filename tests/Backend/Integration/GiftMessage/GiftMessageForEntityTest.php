<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The storefront reads the gift message object of an order or a quote, and of their items. setGiftMessage() of these
 * models takes a string, so the object cannot go through that setter.
 */
beforeEach(function (): void {
    $this->message = Mage::getModel('giftmessage/message')
        ->setSender('Sender')
        ->setRecipient('Recipient')
        ->setMessage('Happy new year')
        ->save();
});

afterEach(function (): void {
    $this->message->delete();
});

it('returns the gift message of the entity', function (string $alias): void {
    $entity = Mage::getModel($alias)->setGiftMessageId((int) $this->message->getId());
    $helper = Mage::helper('giftmessage/message');

    $first = $helper->getGiftMessageForEntity($entity);

    expect($first)->toBeInstanceOf(Mage_GiftMessage_Model_Message::class)
        ->and($first->getMessage())->toBe('Happy new year')
        ->and($helper->getGiftMessageForEntity($entity))->toBe($first);
})->with(['sales/order', 'sales/order_item', 'sales/quote', 'sales/quote_item']);

it('returns the gift message of a quote item to the gift options form', function (): void {
    $item = Mage::getModel('sales/quote_item')->setGiftMessageId((int) $this->message->getId());
    $block = Mage::app()->getLayout()->createBlock('giftmessage/message_inline')->setEntity(Mage::getModel('sales/quote'));

    expect($block->getMessage($item)?->getMessage())->toBe('Happy new year');
});

it('returns an empty gift message to the gift options form for an item without one', function (): void {
    $block = Mage::app()->getLayout()->createBlock('giftmessage/message_inline')->setEntity(Mage::getModel('sales/quote'));
    $message = $block->getMessage(Mage::getModel('sales/quote_item'));

    expect($message)->toBeInstanceOf(Mage_GiftMessage_Model_Message::class)
        ->and($message->getMessage())->toBeNull();
});
