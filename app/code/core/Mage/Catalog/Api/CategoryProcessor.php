<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use Mage_Core_Model_App;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use Mage;
use Mage_Catalog_Model_Category;
use Mage_Catalog_Service_Category;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Security\ApiUser;
use Maho\ApiPlatform\Service\CustomAttributes;
use Maho\ApiPlatform\Service\StoreContext;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Give a category write to the category service. Requires the categories/write or the categories/delete permission.
 */
final class CategoryProcessor extends \Maho\ApiPlatform\Processor
{
    /** The attribute that each field of the DTO sets. */
    private const array ATTRIBUTE_FIELDS = [
        'name' => 'name',
        'isActive' => 'is_active',
        'includeInMenu' => 'include_in_menu',
        'urlKey' => 'url_key',
        'description' => 'description',
        'position' => 'position',
        'metaTitle' => 'meta_title',
        'metaDescription' => 'meta_description',
        'metaKeywords' => 'meta_keywords',
        'displayMode' => 'display_mode',
        'pageLayout' => 'page_layout',
        'metaRobots' => 'meta_robots',
        'isAnchor' => 'is_anchor',
        'availableSortBy' => 'available_sort_by',
        'defaultSortBy' => 'default_sort_by',
        'landingPageId' => 'landing_page',
        'image' => 'image',
        'customDesign' => 'custom_design',
        'customDesignFrom' => 'custom_design_from',
        'customDesignTo' => 'custom_design_to',
        'customLayoutUpdate' => 'custom_layout_update',
        'customUseParentSettings' => 'custom_use_parent_settings',
        'customApplyToProducts' => 'custom_apply_to_products',
        'filterPriceRange' => 'filter_price_range',
    ];

    private const array NEW_CATEGORY = ['is_active' => 1, 'include_in_menu' => 1];

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Category
    {
        $user = $this->requireUser();
        $service = self::service();

        if ($operation instanceof DeleteOperationInterface) {
            $category = $service->getById((int) $uriVariables['id']);
            $service->assertInStores($category, $user->getAllowedStoreIds());
            $oldData = $category->getData();
            $service->delete($category);
            $this->logApiActivity('catalog/category', 'delete', $oldData, null);
            return null;
        }

        assert($data instanceof Category);
        StoreContext::ensureStore();
        $this->normalizeProductPositions($data);

        if (isset($uriVariables['id'])) {
            $sent = array_map(strval(...), array_keys($this->parseRequestBody($context['request'] ?? null)));
            return $this->handleUpdate((int) $uriVariables['id'], $data, $user, $sent, $operation instanceof Patch);
        }

        $category = $service->newCategory($data->parentId ?? StoreContext::getRootCategoryId(), $user->getAllowedStoreIds());
        $category->assignAttributeSet($data->attributeSetId);
        [$values] = $this->readAttributes($category, $data, [], false);
        $category->addData(array_filter($values, static fn(mixed $value): bool => $value !== null));
        if (!empty($data->productPositions)) {
            $service->setProductPositions($category, $data->productPositions);
        }
        $service->save($category, 'customAttributes.');
        $this->logApiActivity('catalog/category', 'create', null, $category);

        return $this->refreshDto($category);
    }

    private static function service(): Mage_Catalog_Service_Category
    {
        /** @var Mage_Catalog_Service_Category */
        return Mage::getService('catalog/category');
    }

    /**
     * Change the fields $sent of the category $id, or with $isMergePatch false, also give each other field the value of
     * a new category. The position in the tree changes only with parentId and position.
     *
     * @param list<string> $sent
     */
    private function handleUpdate(int $id, Category $data, ApiUser $user, array $sent, bool $isMergePatch): Category
    {
        $service = self::service();
        $category = $service->getById($id, $this->resolveWriteScope($user));
        $service->assertInStores($category, $user->getAllowedStoreIds());
        $oldData = $category->getData();
        // In a store view, only the attributes with a value for each store view get the value of a new category
        $isReplace = !$isMergePatch && (int) $category->getStoreId() === Mage_Core_Model_App::ADMIN_STORE_ID;
        $isWritten = static fn(string $field): bool => $isReplace || in_array($field, $sent, true);

        if ($isWritten('parentId') && $data->parentId === null) {
            throw new \Mage_Core_Exception_Input()->addError('parent_id', Mage::helper('catalog')->__('A category must have a parent category.'));
        }
        if ($data->parentId !== null && $data->parentId !== $category->getParentId()) {
            $service->move($category, $data->parentId, storeIds: $user->getAllowedStoreIds());
        }
        if ($isWritten('attributeSetId')) {
            // Without a set, a category takes the set of its parent, as a new one
            ($data->attributeSetId === null ? $category->unsetData('attribute_set_id') : $category)->assignAttributeSet($data->attributeSetId);
        }

        [$values, $useDefault] = $this->readAttributes($category, $data, $sent, $isMergePatch);
        $category->addData($values);
        if (!empty($data->productPositions)) {
            $service->setProductPositions($category, $data->productPositions);
        }
        $service->useDefault($category, $useDefault);

        // A store view write stores only the fields of the request.
        StoreScopeWrite::keepInheritedValues($category, $oldData, $values);
        $service->save($category, 'customAttributes.');
        $this->logApiActivity('catalog/category', 'update', $oldData, $category);

        return $this->refreshDto($category);
    }

    /**
     * Return the attribute values that a write of $category sets, by code, and the codes of the attributes whose
     * store view value goes back to the default value. A null field, and with $isMergePatch false a field that is not
     * in $sent, gets the value of a new category.
     *
     * @param list<string> $sent
     * @return array{array<string, mixed>, list<string>}
     */
    private function readAttributes(Mage_Catalog_Model_Category $category, Category $data, array $sent, bool $isMergePatch): array
    {
        $isStoreReplace = !$isMergePatch && (int) $category->getStoreId() !== Mage_Core_Model_App::ADMIN_STORE_ID;
        [$values, $resets] = $this->collectAttributeData($category, $data, $isMergePatch || $isStoreReplace ? $sent : null);
        $custom = $data->customAttributes ?? [];
        $definitions = array_intersect_key(CustomAttributes::userDefined(Mage_Catalog_Model_Category::ENTITY), $category->getAttributes());
        $values += array_diff_key($this->collectCustomAttributeData($category, $custom), array_filter($custom, is_null(...)));
        $isCustomReplace = !$isMergePatch || in_array('customAttributes', $sent, true) && $data->customAttributes === null;
        $resets = [
            ...array_values(array_diff($resets, ['position'])),
            ...array_keys(array_filter($custom, is_null(...))),
            ...($isCustomReplace ? array_keys(array_diff_key($definitions, $custom)) : []),
        ];
        if ($isStoreReplace) {
            $left = array_values(array_diff_key(self::ATTRIBUTE_FIELDS, array_flip($sent)));
            $resets = array_values(array_filter([...$resets, ...$left], $category->getExistsStoreValueFlag(...)));
        }
        [$defaults, $useDefault] = StoreScopeWrite::resetValues($category, $resets, self::NEW_CATEGORY);
        return [$values + $defaults, [...array_map(strval(...), $data->useDefault ?? []), ...$useDefault]];
    }

    /**
     * Return the attribute values that the dedicated fields of the request set, by code, and the codes of the fields
     * that have no value.
     *
     * @param list<string>|null $fields the fields to read, or null for all of them
     * @return array{array<string, mixed>, list<string>}
     */
    private function collectAttributeData(Mage_Catalog_Model_Category $category, Category $data, ?array $fields): array
    {
        $values = [];
        $missing = [];
        foreach (self::ATTRIBUTE_FIELDS as $property => $code) {
            if ($fields !== null && !in_array($property, $fields, true)) {
                continue;
            }
            $value = $data->$property;
            if ($value === null) {
                $missing[] = $code;
            } elseif ($property !== 'image' || $value === '' || $value !== $category->getImageUrl()) {
                // A read gives the URL of the image, so a client that sends it back keeps the image
                $values[$code] = $this->toModelValue($code, $value);
            }
        }
        return [$values, $missing];
    }

    /**
     * Make each product position an integer. As for the other fields, null leaves the stored value.
     */
    private function normalizeProductPositions(Category $data): void
    {
        $input = RequestInput::of($data->productPositions ?? [], 'productPositions');
        $positions = [];
        foreach (array_keys($data->productPositions ?? []) as $productId) {
            $positions[$productId] = $input->int((string) $productId);
        }
        $data->productPositions = array_filter($positions, is_int(...)) ?: null;
    }

    /**
     * Convert a value of the request into the value of the model attribute $code: an empty value clears the
     * attribute. The service checks the value.
     *
     * @param array<mixed>|bool|float|int|string $value
     * @return array<mixed>|bool|float|int|string|null
     */
    private function toModelValue(string $code, array|bool|float|int|string $value): array|bool|float|int|string|null
    {
        return match ($code) {
            'is_active', 'include_in_menu', 'is_anchor', 'custom_use_parent_settings', 'custom_apply_to_products' => $value ? 1 : 0,
            'filter_price_range' => (float) $value > 0 ? (float) $value : null,
            'landing_page' => (int) $this->scalarValue($code, $value) > 0 ? (int) $value : null,
            'available_sort_by' => $this->toSortByCodes($value),
            'custom_design_from', 'custom_design_to' => $this->normalizeDateInput($this->scalarValue($code, $value), $code),
            'image', 'default_sort_by', 'meta_robots', 'custom_design' => $this->scalarValue($code, $value) === '' ? null : (string) $value,
            'custom_layout_update' => trim($this->scalarValue($code, $value)) === '' ? null : (string) $value,
            default => $value,
        };
    }

    /**
     * @param array<mixed>|bool|float|int|string $value
     */
    private function scalarValue(string $code, array|bool|float|int|string $value): string
    {
        if (!is_scalar($value)) {
            throw new BadRequestHttpException("Attribute '{$code}' must be a scalar value");
        }
        return (string) $value;
    }

    /**
     * @param array<mixed>|bool|float|int|string $value
     * @return list<mixed>
     */
    private function toSortByCodes(array|bool|float|int|string $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if (is_string($value)) {
            return array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn(string $code): bool => $code !== ''));
        }
        throw new BadRequestHttpException('available_sort_by must be an array of sort-by codes');
    }

    private function normalizeDateInput(string $value, string $field): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            return Mage::app()->getLocale()->formatDateForDb($value, withTime: false);
        } catch (\Throwable) {
            throw new \Mage_Core_Exception_Input()->addError($field, "{$field} must be a valid date (Y-m-d)");
        }
    }

    /**
     * Return the values of the customAttributes map, by code: the user-defined attributes of the category. A
     * user-defined attribute must be in the set of the category, because the nightly
     * eav_clean_orphaned_records cron deletes a value whose attribute is not in the set.
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     * @throws \Mage_Core_Exception_Input
     */
    private function collectCustomAttributeData(Mage_Catalog_Model_Category $category, array $attributes): array
    {
        if ($attributes === []) {
            return [];
        }
        $values = new \Maho\DataObject();
        CustomAttributes::apply(
            $values,
            $attributes,
            CustomAttributes::userDefined(Mage_Catalog_Model_Category::ENTITY),
            array_keys($category->getAttributes()),
        );
        return $values->getData();
    }

    /**
     * Map the response from a new load in the same store scope, as a GET does: the save changes several values.
     */
    private function refreshDto(Mage_Catalog_Model_Category $category): Category
    {
        $fresh = self::service()->getById((int) $category->getId(), (int) $category->getStoreId());
        return new CategoryProvider($this->security)->mapToDto($fresh, withStoreOverrides: true);
    }
}
