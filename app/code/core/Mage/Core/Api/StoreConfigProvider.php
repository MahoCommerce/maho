<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

namespace Mage\Core\Api;

use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\Service\StoreContext;

/**
 * StoreConfig State Provider - Provides store configuration data.
 *
 * @phpstan-type StoreConfigData array{
 *     id: string,
 *     storeCode: string,
 *     storeName: string,
 *     baseCurrencyCode: string,
 *     defaultDisplayCurrencyCode: string,
 *     locale: string,
 *     timezone: string,
 *     weightUnit: string,
 *     baseUrl: string,
 *     baseMediaUrl: string,
 *     allowedCountries: array<string>,
 *     isGuestCheckoutAllowed: bool,
 *     newsletterEnabled: bool,
 *     wishlistEnabled: bool,
 *     reviewsEnabled: bool,
 *     logoUrl: ?string,
 *     logoAlt: ?string,
 *     defaultTitle: ?string,
 *     defaultDescription: ?string,
 *     cmsHomePage: string,
 * }
 */
final class StoreConfigProvider extends \Maho\ApiPlatform\Provider
{
    /**
     * Provide store configuration
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StoreConfig
    {
        $storeCode = $uriVariables['storeCode'] ?? null;
        if ($storeCode) {
            /** @var \Mage_Core_Service_Store $service */
            $service = \Mage::getService('core/store');
            StoreContext::setStore((int) $service->getActiveStore((string) $storeCode)->getId());
        } else {
            StoreContext::ensureStore();
        }

        $storeId = StoreContext::getStoreId();
        $cacheKey = 'api_store_config_' . $storeId;

        // Try cache (1-hour TTL)
        $cached = \Mage::app()->getCache()->load($cacheKey);
        if ($cached !== false) {
            try {
                $data = \Mage::helper('core')->jsonDecode($cached);
            } catch (\JsonException) {
                $data = null;
            }
            if ($this->isStoreConfigData($data)) {
                return $this->arrayToDto($data);
            }
        }

        $store = \Mage::app()->getStore($storeId);

        $dto = new StoreConfig();
        $dto->id = $store->getCode();
        $dto->storeCode = $store->getCode();
        $dto->storeName = \Mage::getStoreConfig('general/store_information/name', $storeId)
            ?: $store->getGroup()->getName()
            ?: $store->getName();
        $dto->baseCurrencyCode = $store->getBaseCurrencyCode();
        $dto->defaultDisplayCurrencyCode = $store->getDefaultCurrencyCode();
        $dto->locale = \Mage::getStoreConfig('general/locale/code', $storeId) ?: 'en_US';
        $dto->timezone = \Mage::getStoreConfig('general/locale/timezone', $storeId) ?: 'UTC';
        $dto->weightUnit = \Mage::getStoreConfig('general/locale/weight_unit', $storeId) ?: 'lbs';
        $dto->baseUrl = $store->getBaseUrl(\Mage_Core_Model_Store::URL_TYPE_WEB);
        $dto->baseMediaUrl = $store->getBaseUrl(\Mage_Core_Model_Store::URL_TYPE_MEDIA);

        $allowedCountries = \Mage::getStoreConfig('general/country/allow', $storeId) ?? '';
        $dto->allowedCountries = $allowedCountries ? explode(',', $allowedCountries) : [];

        $dto->isGuestCheckoutAllowed = (bool) \Mage::getStoreConfig('checkout/options/guest_checkout', $storeId);
        $dto->newsletterEnabled = (bool) \Mage::helper('core')->isModuleEnabled('Mage_Newsletter');
        $dto->wishlistEnabled = (bool) \Mage::getStoreConfigFlag('wishlist/general/active', $storeId);
        $dto->reviewsEnabled = (bool) \Mage::getStoreConfigFlag('catalog/review/active', $storeId);

        // Logo
        $logoSrc = \Mage::getStoreConfig('design/header/logo_src', $storeId) ?: 'images/logo.svg';
        $skinBaseUrl = $store->getBaseUrl(\Mage_Core_Model_Store::URL_TYPE_SKIN);
        $package = \Mage::getStoreConfig('design/package/name', $storeId) ?: 'default';
        $theme = \Mage::getStoreConfig('design/theme/default', $storeId) ?: 'default';
        $dto->logoUrl = $skinBaseUrl . 'frontend/' . $package . '/' . $theme . '/' . $logoSrc;
        $dto->logoAlt = \Mage::getStoreConfig('design/header/logo_alt', $storeId) ?: $dto->storeName;

        // SEO defaults
        $dto->defaultTitle = \Mage::getStoreConfig('design/head/default_title', $storeId) ?: null;
        $dto->defaultDescription = \Mage::getStoreConfig('design/head/default_description', $storeId) ?: null;

        // Homepage CMS page identifier
        $dto->cmsHomePage = \Mage::getStoreConfig('web/default/cms_home_page', $storeId) ?: 'home';

        // Dispatch before caching so observer mutations are persisted in the
        // cached payload, not just on the instance returned this request.
        \Mage::dispatchEvent('api_store_config_dto_build', ['dto' => $dto]);

        // Cache for 24 hours; invalidated on config/store saves by
        // Maho_ApiPlatform_Model_Observer::invalidateStoreConfigCache()
        \Mage::app()->getCache()->save(
            (string) \Mage::helper('core')->jsonEncode($this->dtoToArray($dto)),
            $cacheKey,
            ['API_STORE_CONFIG'],
            86400,
        );

        return $dto;
    }

    /**
     * Convert DTO to array for caching
     *
     * @return StoreConfigData
     */
    private function dtoToArray(StoreConfig $dto): array
    {
        return [
            'id' => $dto->id,
            'storeCode' => $dto->storeCode,
            'storeName' => $dto->storeName,
            'baseCurrencyCode' => $dto->baseCurrencyCode,
            'defaultDisplayCurrencyCode' => $dto->defaultDisplayCurrencyCode,
            'locale' => $dto->locale,
            'timezone' => $dto->timezone,
            'weightUnit' => $dto->weightUnit,
            'baseUrl' => $dto->baseUrl,
            'baseMediaUrl' => $dto->baseMediaUrl,
            'allowedCountries' => $dto->allowedCountries,
            'isGuestCheckoutAllowed' => $dto->isGuestCheckoutAllowed,
            'newsletterEnabled' => $dto->newsletterEnabled,
            'wishlistEnabled' => $dto->wishlistEnabled,
            'reviewsEnabled' => $dto->reviewsEnabled,
            'logoUrl' => $dto->logoUrl,
            'logoAlt' => $dto->logoAlt,
            'defaultTitle' => $dto->defaultTitle,
            'defaultDescription' => $dto->defaultDescription,
            'cmsHomePage' => $dto->cmsHomePage,
        ];
    }

    /**
     * Return true when $data holds every key of dtoToArray() with a value of the same type.
     *
     * @phpstan-assert-if-true StoreConfigData $data
     */
    private function isStoreConfigData(mixed $data): bool
    {
        if (!is_array($data)) {
            return false;
        }
        $expected = $this->dtoToArray(new StoreConfig());
        if (array_keys($data) !== array_keys($expected)) {
            return false;
        }
        foreach ($expected as $key => $default) {
            $value = $data[$key];
            $isValid = match ($key) {
                'allowedCountries' => is_array($value) && array_filter($value, is_string(...)) === $value,
                'logoUrl', 'logoAlt', 'defaultTitle', 'defaultDescription' => $value === null || is_string($value),
                default => get_debug_type($value) === get_debug_type($default),
            };
            if (!$isValid) {
                return false;
            }
        }
        return true;
    }

    /**
     * Reconstruct DTO from cached array
     *
     * @param StoreConfigData $data
     */
    private function arrayToDto(array $data): StoreConfig
    {
        $dto = new StoreConfig();
        $dto->id = $data['id'];
        $dto->storeCode = $data['storeCode'];
        $dto->storeName = $data['storeName'];
        $dto->baseCurrencyCode = $data['baseCurrencyCode'];
        $dto->defaultDisplayCurrencyCode = $data['defaultDisplayCurrencyCode'];
        $dto->locale = $data['locale'];
        $dto->timezone = $data['timezone'];
        $dto->weightUnit = $data['weightUnit'];
        $dto->baseUrl = $data['baseUrl'];
        $dto->baseMediaUrl = $data['baseMediaUrl'];
        $dto->allowedCountries = $data['allowedCountries'];
        $dto->isGuestCheckoutAllowed = $data['isGuestCheckoutAllowed'];
        $dto->newsletterEnabled = $data['newsletterEnabled'];
        $dto->wishlistEnabled = $data['wishlistEnabled'];
        $dto->reviewsEnabled = $data['reviewsEnabled'];
        $dto->logoUrl = $data['logoUrl'];
        $dto->logoAlt = $data['logoAlt'];
        $dto->defaultTitle = $data['defaultTitle'];
        $dto->defaultDescription = $data['defaultDescription'];
        $dto->cmsHomePage = $data['cmsHomePage'];
        \Mage::dispatchEvent('api_store_config_dto_build', ['dto' => $dto]);

        return $dto;
    }
}
