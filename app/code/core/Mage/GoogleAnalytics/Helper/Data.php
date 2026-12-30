<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_GoogleAnalytics
 */

declare(strict_types=1);

class Mage_GoogleAnalytics_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Config paths for using throughout the code
     */
    public const string XML_PATH_ACTIVE        = 'google/analytics/active';
    public const string XML_PATH_TYPE          = 'google/analytics/type';
    public const string XML_PATH_ACCOUNT       = 'google/analytics/account';
    public const string XML_PATH_DEBUG         = 'google/analytics/debug';
    public const string XML_PATH_USERID        = 'google/analytics/user_id';

    public const string XML_PATH_GTM_ACTIVE    = 'google/gtm/active';
    public const string XML_PATH_GTM_CONTAINER_ID   = 'google/gtm/container_id';

    /**
     * @var string google analytics 4
     */
    public const string TYPE_ANALYTICS4 = 'analytics4';

    #[\Override]
    protected ?string $_moduleName = 'Mage_GoogleAnalytics';

    /** @var list<array<string, mixed>>|null */
    protected ?array $_addedProductsForAnalytics = null;

    /** @var list<array<string, mixed>>|null */
    protected ?array $_removedProductsForAnalytics = null;

    /**
     * The first call removes the list from the session. The next calls on the same page return the same list.
     *
     * @return list<array<string, mixed>>
     */
    public function getAddedProductsForAnalytics(): array
    {
        return $this->_addedProductsForAnalytics
            ??= Mage::getSingleton('core/session')->getAddedProductsForAnalytics(true) ?: [];
    }

    /**
     * The first call removes the list from the session. The next calls on the same page return the same list.
     *
     * @return list<array<string, mixed>>
     */
    public function getRemovedProductsForAnalytics(): array
    {
        return $this->_removedProductsForAnalytics
            ??= Mage::getSingleton('core/session')->getRemovedProductsForAnalytics(true) ?: [];
    }

    public function isMetaPixelEnabled(): bool
    {
        return Mage::getStoreConfigFlag('google/meta_pixel/active');
    }

    public function getMetaPixelId(): string
    {
        return Mage::getStoreConfig('google/meta_pixel/account');
    }

    public function isMetaPixelAdvancedMatchingEnabled(): bool
    {
        return Mage::getStoreConfigFlag('google/meta_pixel/advanced_matching');
    }

    /**
     * Whether GTM is ready to use
     */
    public function isGoogleTagManagerAvailable(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        $containerId = Mage::getStoreConfig(self::XML_PATH_GTM_CONTAINER_ID, $store);
        return $containerId && Mage::getStoreConfigFlag(self::XML_PATH_GTM_ACTIVE, $store);
    }

    /**
     * Whether GA is ready to use
     */
    public function isGoogleAnalyticsAvailable(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        $accountId = Mage::getStoreConfig(self::XML_PATH_ACCOUNT, $store);
        return $accountId && Mage::getStoreConfigFlag(self::XML_PATH_ACTIVE, $store);
    }

    /**
     * Get GA account id
     */
    public function getAccountId(?string $store = null): ?string
    {
        return Mage::getStoreConfig(self::XML_PATH_ACCOUNT, $store);
    }

    /**
     * Get GTM account id
     */
    public function getGoogleTagManagerContainerId(?string $store = null): ?string
    {
        return Mage::getStoreConfig(self::XML_PATH_GTM_CONTAINER_ID, $store);
    }

    /**
     * Returns true if should use Google Tag Manager
     */
    public function isUseGoogleTagManager(?string $store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_GTM_ACTIVE, $store);
    }

    /**
     * Returns true if should use Google Universal Analytics 4
     */
    public function isUseAnalytics4(?string $store = null): bool
    {
        return Mage::getStoreConfig(self::XML_PATH_TYPE, $store) == self::TYPE_ANALYTICS4;
    }

    /**
     * Whether GA Debug Mode is enabled (only for development IP)
     */
    public function isDebugModeEnabled(Mage_Core_Model_Store|int|null $store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_DEBUG, $store) && Mage::helper('core')->isDevAllowed();
    }

    /**
     * Log debug message
     */
    public function log(?string $message = null): void
    {
        $filename = sprintf('google%s.log', Mage::getStoreConfig(self::XML_PATH_TYPE));
        Mage::log($message, Mage::LOG_DEBUG, $filename, true);
    }

    /**
     * Whether GA IP Anonymization is enabled
     */
    public function isUserIdEnabled(Mage_Core_Model_Store|int|null $store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_USERID, $store);
    }

    public function getLastCategoryName(Mage_Catalog_Model_Product $product): string
    {
        $storeRootCategoryId = Mage::app()->getStore()->getRootCategoryId();
        $storeRootCategory = Mage::getModel('catalog/category')->load($storeRootCategoryId);
        $lastCategory = Mage::getResourceModel('catalog/category_collection')
            ->addAttributeToSelect('name')
            ->addIdFilter($product->getCategoryIds())
            ->addIsActiveFilter()
            ->addFieldToFilter('path', ['like' => $storeRootCategory->getPath() . '/%'])
            ->addOrder('level')
            ->getFirstItem();
        return $lastCategory->getName() ?: '';
    }

    /**
     * Feed-matching SKU: the raw catalog SKU (the variant's for configurables), never the
     * composite one getSku() builds on cart products from custom options or bundle selections
     */
    public function getTrackingSku(?Mage_Catalog_Model_Product $product): ?string
    {
        if (!$product) {
            return null;
        }
        $simpleOption = $product->getCustomOption('simple_product');
        if ($simpleOption?->getProduct()) {
            return $simpleOption->getProduct()->getData('sku');
        }
        return $product->getData('sku');
    }

    public function formatPrice(float|string|null $price): string
    {
        return number_format((float) $price, 2, '.', '');
    }

    /**
     * Final price including tax, in the current display currency, regardless of the store's price display settings
     */
    public function getPriceInclTax(Mage_Catalog_Model_Product $product): float
    {
        /** @var Mage_Tax_Helper_Data $taxHelper */
        $taxHelper = Mage::helper('tax');
        $store = Mage::app()->getStore();
        // Catalog prices are in base currency; every event pairs this value with the current currency code.
        // The cart adds the tax to the price rounded to cents, as the price template does.
        $price = $store->roundPrice($store->convertPrice((float) $product->getFinalPrice()));
        if ($taxHelper->needPriceConversion($store)) {
            $price = (float) $taxHelper->getPrice($product, $price, true);
        } elseif ($price && $product->getTaxClassId()) {
            // Prices entered and displayed excluding tax: getPrice() skips conversion, so apply the rate directly
            /** @var Mage_Tax_Model_Calculation $calculation */
            $calculation = Mage::getSingleton('tax/calculation');
            $rate = $calculation->getRate(
                $calculation->getRateRequest(null, null, null, $store)->setProductClassId($product->getTaxClassId()),
            );
            $price *= 1 + $rate / 100;
        }
        return $store->roundPrice($price);
    }
}
