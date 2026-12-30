<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use Mage;
use Mage_Catalog_Model_Product;
use Mage_Catalog_Model_Product_Status;
use Mage_Catalog_Model_Product_Type;
use Mage_Catalog_Model_Product_Visibility;
use Mage_Catalog_Service_Product;
use Mage\CatalogInventory\Api\StockUpdateProcessor;
use Mage_CatalogInventory_Service_Stock;
use Mage_Core_Exception_Input;
use Mage_Core_Exception_NoSuchEntity;
use Maho\ApiPlatform\Security\ApiUser;
use Maho\ApiPlatform\Service\CustomAttributes;
use Maho\ApiPlatform\Service\StoreContext;

/**
 * Give a product write to the product service. Requires the products/write or the products/delete permission.
 *
 * A fast update (the X-Fast-Update header or ?fast=true) writes the attribute values without a save of the
 * product, so it skips the observers of a save. A request that changes the SKU or the attribute set always saves
 * the product.
 */
final class ProductProcessor extends \Maho\ApiPlatform\Processor
{
    private const array VISIBILITY_MAP = [
        'not_visible' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE,
        'catalog' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_CATALOG,
        'search' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_SEARCH,
        'catalog_search' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH,
    ];

    /** The attribute that each scalar field of the DTO sets. */
    private const array SCALAR_ATTRIBUTE_FIELDS = [
        'name' => 'name',
        'isActive' => 'status',
        'visibility' => 'visibility',
        'taxClassId' => 'tax_class_id',
        'description' => 'description',
        'shortDescription' => 'short_description',
        'price' => 'price',
        'specialPrice' => 'special_price',
        'weight' => 'weight',
        'urlKey' => 'url_key',
        'metaTitle' => 'meta_title',
        'metaDescription' => 'meta_description',
        'metaKeywords' => 'meta_keyword',
        'barcode' => 'barcode',
        'pageLayout' => 'page_layout',
        'cost' => 'cost',
        'msrp' => 'msrp',
        'msrpEnabled' => 'msrp_enabled',
        'msrpDisplayActualPriceType' => 'msrp_display_actual_price_type',
        'giftMessageAvailable' => 'gift_message_available',
        'optionsContainer' => 'options_container',
        'metaRobots' => 'meta_robots',
        'gtin' => 'gtin',
        'mpn' => 'mpn',
        'countryOfManufacture' => 'country_of_manufacture',
        'customDesign' => 'custom_design',
        'customLayoutUpdate' => 'custom_layout_update',
        'imageLabel' => 'image_label',
        'skuType' => 'sku_type',
        'priceType' => 'price_type',
        'weightType' => 'weight_type',
        'priceView' => 'price_view',
        'shipmentType' => 'shipment_type',
        'linksTitle' => 'links_title',
        'linksPurchasedSeparately' => 'links_purchased_separately',
        'samplesTitle' => 'samples_title',
    ];

    /** The attribute that each date field of the DTO sets. An empty string clears the date. */
    private const array DATE_ATTRIBUTE_FIELDS = [
        'specialFromDate' => 'special_from_date',
        'specialToDate' => 'special_to_date',
        'newsFromDate' => 'news_from_date',
        'newsToDate' => 'news_to_date',
        'customDesignFrom' => 'custom_design_from',
        'customDesignTo' => 'custom_design_to',
    ];

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Product
    {
        $user = $this->requireUser();
        $service = self::service();

        if ($operation instanceof DeleteOperationInterface) {
            $product = $service->getById((int) $uriVariables['id']);
            $service->assertInStores($product, $user->getAllowedStoreIds());
            $oldData = $product->getData();
            $service->delete($product);
            $this->logApiActivity('catalog/product', 'delete', $oldData, null);
            return null;
        }

        assert($data instanceof Product);
        StoreContext::ensureStore();

        if (!isset($uriVariables['id'])) {
            return $this->create($data, $user);
        }

        $request = $context['request'] ?? null;
        $sent = $this->sentProperties($operation, $context) ?? [];
        $isFast = $request?->headers->get('X-Fast-Update') === 'true' || $request?->query->get('fast') === 'true';
        // The fast path writes attribute values only, so a change of the SKU or the attribute set takes the full path
        if ($isFast && array_intersect(['sku', 'attributeSetId'], $sent) === []) {
            return $this->fastUpdate((int) $uriVariables['id'], $data, $user, $sent);
        }
        return $this->update((int) $uriVariables['id'], $data, $user, $sent);
    }

    private static function service(): Mage_Catalog_Service_Product
    {
        /** @var Mage_Catalog_Service_Product */
        return Mage::getService('catalog/product');
    }

    private function create(Product $data, ApiUser $user): Product
    {
        $service = self::service();
        $product = $service->newProduct($data->type ?: Mage_Catalog_Model_Product_Type::TYPE_SIMPLE, $data->attributeSetId ?: null);
        $product->setSku($data->sku);
        [$values] = $this->readAttributes($product, $data, null);
        $product->addData(array_filter($values, static fn(mixed $value): bool => $value !== null));
        $allowedStoreIds = $user->getAllowedStoreIds();
        $service->setWebsiteIds($product, $data->websiteIds ?? $service->getDefaultWebsiteIds(StoreContext::getStoreId(), $allowedStoreIds), $allowedStoreIds);
        if ($data->categoryIds !== []) {
            $product->setCategoryIds(array_map(intval(...), $data->categoryIds));
        }
        $this->applyStockData($product, $this->toStockData($data, null));
        $service->save($product);
        $this->logApiActivity('catalog/product', 'create', null, $product);

        return $this->refreshDto($product);
    }

    /**
     * Change the fields $sent of the product $id.
     *
     * @param list<string> $sent
     */
    private function update(int $id, Product $data, ApiUser $user, array $sent): Product
    {
        $service = self::service();
        $product = $service->getById($id, $this->resolveWriteScope($user));
        $service->assertInStores($product, $user->getAllowedStoreIds());
        $this->assertSameType($product, $data, $sent);
        $oldData = $product->getData();

        if (self::isSent('sku', $sent)) {
            $product->setSku($data->sku);
        }
        if (self::isSent('attributeSetId', $sent)) {
            $product->setAttributeSetId($data->attributeSetId ?? $service->newProduct()->getAttributeSetId());
        }
        [$values, $useDefault] = $this->readAttributes($product, $data, $sent);
        $product->addData($values);
        $service->useDefault($product, $useDefault);
        if (self::isSent('websiteIds', $sent)) {
            $allowedStoreIds = $user->getAllowedStoreIds();
            $service->setWebsiteIds($product, $data->websiteIds ?? $service->getDefaultWebsiteIds(StoreContext::getStoreId(), $allowedStoreIds), $allowedStoreIds);
        }
        if (self::isSent('categoryIds', $sent)) {
            $product->setCategoryIds(array_map(intval(...), $data->categoryIds));
        }
        $this->applyStockData($product, $this->toStockData($data, $sent));

        // A store view write stores only the fields of the request.
        $product->getResource()->keepInheritedValues($product, $oldData, $values);
        $service->save($product);
        $this->logApiActivity('catalog/product', 'update', $oldData, $product);

        return $this->refreshDto($product);
    }

    /**
     * @param list<string> $sent
     */
    private function fastUpdate(int $id, Product $data, ApiUser $user, array $sent): Product
    {
        $service = self::service();
        $product = $service->getById($id, $this->resolveWriteScope($user));
        $service->assertInStores($product, $user->getAllowedStoreIds());
        $this->assertSameType($product, $data, $sent);
        $oldData = $product->getData();

        [$values, $useDefault] = $this->readAttributes($product, $data, $sent);
        $allowedStoreIds = $user->getAllowedStoreIds();
        $service->updateWithoutSave(
            $product,
            $values,
            $useDefault,
            $this->toStockData($data, $sent),
            in_array('categoryIds', $sent, true) ? $data->categoryIds : null,
            in_array('websiteIds', $sent, true) ? $data->websiteIds ?? $service->getDefaultWebsiteIds(StoreContext::getStoreId(), $allowedStoreIds) : null,
            $allowedStoreIds,
        );

        $this->logApiActivity('catalog/product', 'update', $oldData, $product);

        return $this->refreshDto($product);
    }

    /**
     * @param list<string> $sent
     * @throws Mage_Core_Exception_Input when the request changes the type of $product
     */
    private function assertSameType(Mage_Catalog_Model_Product $product, Product $data, array $sent): void
    {
        if (in_array('type', $sent, true) && $data->type !== $product->getTypeId()) {
            throw new Mage_Core_Exception_Input()->addError('type', Mage::helper('catalog')->__('The type of a product cannot change.'));
        }
    }

    /**
     * Return the attribute values that a write of $product sets, by code, and the codes of the attributes whose
     * store view value goes back to the default value. A field without a value gets the value of a new product.
     *
     * @param list<string>|null $sent the fields to write, or null for all of them
     * @return array{array<string, mixed>, list<string>}
     */
    private function readAttributes(Mage_Catalog_Model_Product $product, Product $data, ?array $sent): array
    {
        [$values, $resets] = $this->collectAttributeData($data, $sent);
        $isCustomSent = self::isSent('customAttributes', $sent);
        $definitions = $isCustomSent ? Product::customAttributeDefinitions($product) : [];
        $custom = $isCustomSent ? $data->customAttributes ?? [] : [];
        $customResets = StoreScopeWrite::resettableNulls($product, array_intersect_key($custom, $definitions));
        $values += $this->collectCustomAttributeData($product, array_diff_key($custom, $customResets));
        $isCustomReset = $sent === null || $isCustomSent && $data->customAttributes === null;
        $resets = [
            ...$resets,
            ...array_keys($customResets),
            ...($isCustomReset ? array_keys(array_diff_key($definitions, $custom)) : []),
        ];
        [$defaults, $useDefault] = StoreScopeWrite::resetValues($product, $resets, self::service()->newProduct()->getData());
        return [$values + $defaults, [...array_map(strval(...), $data->useDefault ?? []), ...$useDefault]];
    }

    /**
     * Return the attribute values that the dedicated fields of the request set, by code, and the codes of the fields
     * that have no value. A date is in the midnight form of the admin, and a flag is 0 or 1.
     *
     * @param list<string>|null $fields the fields to read, or null for all of them
     * @return array{array<string, mixed>, list<string>}
     * @throws Mage_Core_Exception_Input for an invalid date or visibility
     */
    private function collectAttributeData(Product $data, ?array $fields): array
    {
        $values = [];
        $missing = [];
        foreach (self::SCALAR_ATTRIBUTE_FIELDS + self::DATE_ATTRIBUTE_FIELDS as $property => $code) {
            if (!self::isSent($property, $fields)) {
                continue;
            }
            $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $code);
            if (!$attribute || !$attribute->getId()) {
                // An attribute that this install does not have, such as gtin on an old install, is skipped
                continue;
            }
            $value = $data->$property;
            if ($value === null) {
                $missing[] = $code;
                continue;
            }
            $values[$code] = match (true) {
                $property === 'isActive' => $value ? Mage_Catalog_Model_Product_Status::STATUS_ENABLED : Mage_Catalog_Model_Product_Status::STATUS_DISABLED,
                $property === 'visibility' => $this->toVisibility($value),
                isset(self::DATE_ATTRIBUTE_FIELDS[$property]) => $this->toDate($value, $code),
                is_bool($value) => (int) $value,
                default => $value,
            };
        }
        return [$values, $missing];
    }

    /**
     * Return the values of the customAttributes map, by code: the user-defined attributes without a dedicated field.
     * A user-defined attribute must be in the set of $product, because the nightly eav_clean_orphaned_records cron
     * deletes a value whose attribute is not in the set.
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     * @throws Mage_Core_Exception_Input
     */
    private function collectCustomAttributeData(Mage_Catalog_Model_Product $product, array $attributes): array
    {
        if ($attributes === []) {
            return [];
        }
        $values = new \Maho\DataObject();
        CustomAttributes::apply(
            $values,
            $attributes,
            Product::customAttributeDefinitions(),
            array_keys(Product::customAttributeDefinitions($product)),
        );
        return $values->getData();
    }

    /**
     * Return the stock change of the request: the stockData map, in snake case or camel case, and the stockQty
     * shortcut. In a PATCH, a null gives the value of a new stock item: for one column, or for the whole map.
     *
     * @param list<string>|null $sent the fields to read, or null for all of them
     * @return array<string, float|int>
     */
    private function toStockData(Product $data, ?array $sent): array
    {
        // The quantity decides the stock status of a new stock item
        $newItem = array_fill_keys(array_diff(array_keys(Mage_CatalogInventory_Service_Stock::COLUMNS), ['is_in_stock']), null);
        $stockData = self::isSent('stockData', $sent) ? $data->stockData ?? $newItem : [];
        if (!isset($stockData['qty']) && self::isSent('stockQty', $sent)) {
            $stockData['qty'] = $data->stockQty;
        }
        return StockUpdateProcessor::readColumns($stockData, 'stockData', $sent !== null);
    }

    /**
     * @param array<string, float|int> $stockData
     */
    private function applyStockData(Mage_Catalog_Model_Product $product, array $stockData): void
    {
        if ($stockData !== []) {
            $product->setStockData($stockData);
        }
    }

    /**
     * @throws Mage_Core_Exception_Input for an unknown visibility
     */
    private function toVisibility(string $visibility): int
    {
        return self::VISIBILITY_MAP[$visibility] ?? throw new Mage_Core_Exception_Input()->addError(
            'visibility',
            'visibility must be one of: ' . implode(', ', array_keys(self::VISIBILITY_MAP)),
        );
    }

    /**
     * Return the date $value in the midnight 'Y-m-d H:i:s' form of the admin. An empty string clears the date.
     *
     * @throws Mage_Core_Exception_Input
     */
    private function toDate(string $value, string $code): ?string
    {
        $field = lcfirst(str_replace('_', '', ucwords($code, '_')));
        // formatDateForDb() reads a numeric string as a unix timestamp, so "20260801" would store 1970-08-22
        try {
            $date = is_numeric($value) ? false : Mage::app()->getLocale()->formatDateForDb($value, withTime: false);
        } catch (\Exception) {
            $date = false;
        }
        if ($date === false) {
            throw new Mage_Core_Exception_Input()->addError($code, "Invalid date for {$field}; use Y-m-d format.");
        }
        return $date === null ? null : $date . ' 00:00:00';
    }

    /**
     * Return the product as a GET of the same caller shows it, with the values that a fast update writes directly.
     */
    private function refreshDto(Mage_Catalog_Model_Product $product): Product
    {
        $productId = (int) $product->getId();
        // The inventory observer keeps the stock item of each loaded product for the request
        $product->clearInstance();

        return new ProductProvider($this->security)->loadProductDto($productId, visibleOnly: false)
            ?? throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('catalog')->__('Product not found'));
    }
}
