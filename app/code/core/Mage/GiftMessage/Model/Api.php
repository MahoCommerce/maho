<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GiftMessage
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_GiftMessage_Model_Api extends Mage_Checkout_Model_Api_Resource_Product
{
    /**
     * Return an Array of attributes.
     */
    protected function _prepareData(array $arr): array
    {
        if (is_array($arr)) {
            return $arr;
        }
        return [];
    }

    /**
     * Raise event for setting a giftMessage.
     *
     * @return array<string, mixed>|\stdClass
     */
    protected function _setGiftMessage(string $entityId, Mage_Core_Controller_Request_Http $request, Mage_Sales_Model_Quote $quote): array|\stdClass
    {
        /**
         * Below code will catch exceptions only in DeveloperMode
         * @see Mage_Core_Model_App::_callObserverMethod($object, $method, $observer)
         * And result of Mage::dispatchEvent will always return an Object of Mage_Core_Model_App.
         */
        try {
            Mage::dispatchEvent(
                'checkout_controller_onepage_save_shipping_method',
                ['request' => $request, 'quote' => $quote],
            );
            return ['entityId' => $entityId, 'result' => true, 'error' => ''];
        } catch (Exception $e) {
            return ['entityId' => $entityId, 'result' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Set GiftMessage for a Quote.
     *
     * @param int $quoteId
     * @param array[] $giftMessage
     * @param string $store
     * @return array[]
     */
    public function setForQuote(mixed $quoteId, mixed $giftMessage, mixed $store = null): \stdClass|array
    {
        $quote = $this->_getQuote($quoteId, $store);

        $giftMessage = $this->_prepareData($giftMessage);
        if ($giftMessage === []) {
            $this->_fault('giftmessage_invalid_data');
        }

        $giftMessage['type'] = 'quote';
        $giftMessages = [$quoteId => $giftMessage];
        $request = new Mage_Core_Controller_Request_Http();
        $request->setParam('giftmessage', $giftMessages);

        return $this->_setGiftMessage($quote->getId(), $request, $quote);
    }

    /**
     * Set a GiftMessage to QuoteItem by product
     *
     * @param int $quoteId
     * @param array $productsAndMessages
     * @param string $store
     */
    public function setForQuoteProduct(mixed $quoteId, mixed $productsAndMessages, mixed $store = null): array
    {
        $quote = $this->_getQuote($quoteId, $store);

        $productsAndMessages = $this->_prepareData($productsAndMessages);
        if ($productsAndMessages === []) {
            $this->_fault('invalid_data');
        }

        if (count($productsAndMessages) === 2
                && isset($productsAndMessages['product'])
                && isset($productsAndMessages['message'])
        ) {
            $productsAndMessages = [$productsAndMessages];
        }

        $results = [];
        foreach ($productsAndMessages as $productAndMessage) {
            if (isset($productAndMessage['product']) && isset($productAndMessage['message'])) {
                $product = $this->_prepareData($productAndMessage['product']);
                if ($product === []) {
                    $this->_fault('product_invalid_data');
                }
                $message = $this->_prepareData($productAndMessage['message']);
                if ($message === []) {
                    $this->_fault('giftmessage_invalid_data');
                }

                if (isset($product['product_id'])) {
                    $productByItem = $this->_getProduct($product['product_id'], $store, 'id');
                } elseif (isset($product['sku'])) {
                    $productByItem = $this->_getProduct($product['sku'], $store, 'sku');
                } else {
                    continue;
                }

                $productObj = $this->_getProductRequest($product);
                $quoteItem = $this->_getQuoteItemByProduct($quote, $productByItem, $productObj);
                $results[] = $this->setForQuoteItem($quoteItem->getId(), $message, $store);
            }
        }

        return $results;
    }

    /**
     * Set GiftMessage for a QuoteItem by its Id.
     *
     * @param string $quoteItemId
     * @param array[] $giftMessage
     * @param string $store
     * @return array[]
     */
    public function setForQuoteItem(mixed $quoteItemId, array $giftMessage, mixed $store = null): \stdClass|array
    {
        /** @var Mage_Sales_Model_Quote_Item $quoteItem */
        $quoteItem = Mage::getModel('sales/quote_item')->load($quoteItemId);
        if (is_null($quoteItem->getId())) {
            $this->_fault('quote_item_not_exists');
        }

        $quote = $this->_getQuote($quoteItem->getQuoteId(), $store);

        $giftMessage = $this->_prepareData($giftMessage);
        $giftMessage['type'] = 'quote_item';

        $giftMessages = [$quoteItem->getId() => $giftMessage];

        $request = new Mage_Core_Controller_Request_Http();
        $request->setParam('giftmessage', $giftMessages);

        return $this->_setGiftMessage($quoteItemId, $request, $quote);
    }
}
