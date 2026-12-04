<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

namespace Tests\Helpers;

use Mage;
use Mage_Catalog_Model_Product;
use Mage_Core_Exception;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Item;
use Maho\DataObject;

/**
 * The cart calls of the checkout/cart service of main, built on the 26.11 quote API.
 */
final class BackportCart
{
    public function create(?int $customerId, int $storeId): Mage_Sales_Model_Quote
    {
        return Mage::getService('checkout/cart')->create($customerId, $storeId);
    }

    public function getById(int $cartId): ?Mage_Sales_Model_Quote
    {
        return Mage::getService('checkout/cart')->getById($cartId);
    }

    public function addProduct(
        Mage_Sales_Model_Quote $quote,
        Mage_Catalog_Model_Product $product,
        DataObject $buyRequest,
        mixed $actor = null,
        ?float $customPrice = null,
        bool $save = true,
    ): Mage_Sales_Model_Quote_Item {
        return $this->inQuoteStore($quote, function () use ($quote, $product, $buyRequest, $customPrice, $save): Mage_Sales_Model_Quote_Item {
            if (!$buyRequest->hasQty()) {
                $buyRequest->setQty(1);
            }
            $item = $quote->addProduct($product, $buyRequest);
            if (is_string($item)) {
                throw new Mage_Core_Exception($item);
            }
            if ($customPrice !== null) {
                $item->setCustomPrice($customPrice);
                $item->setOriginalCustomPrice($customPrice);
            }
            if ($save) {
                $quote->getShippingAddress()->setCollectShippingRates(true);
                $this->collect($quote);
                $quote->save();
            }
            return $item;
        });
    }

    public function collectAndSave(Mage_Sales_Model_Quote $quote): void
    {
        $this->inQuoteStore($quote, function () use ($quote): void {
            $this->collect($quote);
            $quote->save();
        });
    }

    public function applyCoupon(Mage_Sales_Model_Quote $quote, string $couponCode, mixed $actor = null): Mage_Sales_Model_Quote
    {
        return $this->inQuoteStore($quote, function () use ($quote, $couponCode): Mage_Sales_Model_Quote {
            $quote->getShippingAddress()->setCollectShippingRates(true);
            $quote->setCouponCode($couponCode);
            $this->collect($quote);
            if ($quote->getCouponCode() !== $couponCode) {
                throw new Mage_Core_Exception("Coupon code '$couponCode' could not be applied");
            }
            $quote->save();
            return $quote;
        });
    }

    public function removeCoupon(Mage_Sales_Model_Quote $quote, mixed $actor = null): Mage_Sales_Model_Quote
    {
        $quote->getShippingAddress()->setCollectShippingRates(true);
        $quote->setCouponCode('');
        $this->collectAndSave($quote);
        return $quote;
    }

    private function collect(Mage_Sales_Model_Quote $quote): void
    {
        // collectTotals() works per address, and an address caches its items before the test adds them
        $quote->getBillingAddress();
        $quote->getShippingAddress();
        foreach ($quote->getAllAddresses() as $address) {
            $address->unsetData('cached_items_all');
        }
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
    }

    private function inQuoteStore(Mage_Sales_Model_Quote $quote, \Closure $callback): mixed
    {
        return $quote->getStoreId() ? Mage::app()->withStore((int) $quote->getStoreId(), $callback) : $callback();
    }
}
