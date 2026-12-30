<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GoogleAnalytics
 */

declare(strict_types=1);

class Mage_GoogleAnalytics_Model_Observer
{
    /**
     * Add order information into GA block to render on checkout success pages
     */
    #[Maho\Config\Observer('checkout_onepage_controller_success_action', area: 'frontend')]
    public function setGoogleAnalyticsOnOrderSuccessPageView(\Maho\Event\Observer $observer): void
    {
        $orderIds = $observer->getEvent()->getOrderIds();
        if (empty($orderIds) || !is_array($orderIds)) {
            return;
        }
        $layout = Mage::app()->getFrontController()->getAction()->getLayout();
        $block = $layout->getBlock('google_analytics');
        if ($block) {
            $block->setOrderIds($orderIds);
        }
        $metaPixelBlock = $layout->getBlock('meta_pixel');
        if ($metaPixelBlock) {
            $metaPixelBlock->setOrderIds($orderIds);
        }
    }

    /**
     * Process items added or removed from cart for GA4 block to render event on cart view
     */
    #[Maho\Config\Observer('sales_quote_item_save_after', area: 'frontend')]
    #[Maho\Config\Observer('sales_quote_item_delete_after', area: 'frontend')]
    public function processItemsAddedOrRemovedFromCart(\Maho\Event\Observer $observer): void
    {
        /** @var Mage_Sales_Model_Quote_Item $item */
        $item = $observer->getEvent()->getItem();
        if ($item->getParentItem()) {
            return;
        }

        // Only the Google Analytics and Meta Pixel blocks remove the cart changes from the session, and only if cookies are allowed
        $helper = Mage::helper('googleanalytics');
        $isAnalyticsEnabled = $helper->isGoogleAnalyticsAvailable() && $helper->isUseAnalytics4();
        if ((!$isAnalyticsEnabled && !$helper->isMetaPixelEnabled())
            || Mage::helper('core/cookie')->isUserNotAllowSaveCookie()
        ) {
            return;
        }

        // Avoid processing the same quote_item more than once.
        // This could happen in case of double save of the same quote_item
        $processedProductsRegistry = Mage::registry('processed_quote_items_for_analytics') ?? new ArrayObject();
        if ($processedProductsRegistry->offsetExists($item->getId())) {
            return;
        }
        $processedProductsRegistry[$item->getId()] = true;
        Mage::register('processed_quote_items_for_analytics', $processedProductsRegistry, true);

        $addedQty = 0;
        $removedQty = 0;
        if ($item->isObjectNew()) {
            $addedQty = $item->getQty();
        } elseif ($item->isDeleted()) {
            $removedQty = $item->getQty();
        } elseif ($item->hasDataChanges()) {
            $newQty = $item->getQty();
            $oldQty = $item->getOrigData('qty');
            if ($newQty > $oldQty) {
                $addedQty = $newQty - $oldQty;
            } elseif ($newQty < $oldQty) {
                $removedQty = $oldQty - $newQty;
            }
        }

        if ($addedQty || $removedQty) {
            $product = $item->getProduct();
            $attribute = $product->getResource()->getAttribute('manufacturer');
            $manufacturer = $attribute ? $attribute->getFrontend()->getValue($product) : '';
            $dataForAnalytics = [
                'id' => $product->getId(),
                'sku' => $helper->getTrackingSku($product) ?: $item->getSku(),
                'name' => $product->getName(),
                'qty' => $addedQty ?: $removedQty,
                'price' => $helper->getPriceInclTax($product),
                'manufacturer' => $manufacturer,
                'category' => $helper->getLastCategoryName($product),
            ];

            $session = Mage::getSingleton('core/session');
            if ($addedQty) {
                $addedProducts = $session->getAddedProductsForAnalytics() ?: [];
                $addedProducts[] = $dataForAnalytics;
                $session->setAddedProductsForAnalytics($addedProducts);
            } else {
                $removedProducts = $session->getRemovedProductsForAnalytics() ?: [];
                $removedProducts[] = $dataForAnalytics;
                $session->setRemovedProductsForAnalytics($removedProducts);
            }
        }
    }
}
