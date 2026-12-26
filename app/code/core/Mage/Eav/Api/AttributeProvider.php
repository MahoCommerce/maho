<?php

/**
 * Read the attributes of every entity type that the admin manages.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use ApiPlatform\State\Pagination\TraversablePaginator;
use Mage_Eav_Model_Entity_Attribute as AttributeModel;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Service\CustomAttributes;

final class AttributeProvider extends \Maho\ApiPlatform\Provider
{
    use EntityTypeAccessTrait;
    use EntityTypeFilterTrait;

    private static function service(): \Mage_Eav_Service_Attribute
    {
        /** @var \Mage_Eav_Service_Attribute */
        return \Mage::getService('eav/attribute');
    }

    #[\Override]
    protected function provideItem(int|string $id): Attribute
    {
        $attribute = self::service()->getManagedById((int) $id);
        $this->checkEntityTypeAccess(Attribute::class, (string) $attribute->getEntityType()->getEntityTypeCode(), 'read');
        return $this->attributeDto($attribute);
    }

    /**
     * @return TraversablePaginator<Attribute>
     */
    #[\Override]
    protected function provideCollection(array $context): TraversablePaginator
    {
        $filters = ($context['args'] ?? []) + ($context['filters'] ?? []);
        $entityTypeCode = $this->readEntityTypeFilter($filters);
        $this->checkEntityTypeAccess(Attribute::class, $entityTypeCode, 'read');

        $code = $filters['code'] ?? null;
        if (is_string($code) && $code !== '') {
            return $this->singleItemPaginator($this->findByCode($code, $entityTypeCode));
        }

        $entityType = \Mage::getSingleton('eav/config')->getEntityType($entityTypeCode);
        $collection = $entityTypeCode === \Mage_Catalog_Model_Product::ENTITY
            ? \Mage::getResourceModel('catalog/product_attribute_collection')
            : \Mage::helper('eav')->getManagedAttributeCollection($entityType);
        $search = $filters['search'] ?? $filters['q'] ?? null;
        if (is_string($search) && $search !== '') {
            $collection->addFieldToFilter(
                ['main_table.attribute_code', 'main_table.frontend_label'],
                [['like' => "%{$search}%"], ['like' => "%{$search}%"]],
            );
        }
        $collection->setOrder('attribute_code', 'ASC');

        ['page' => $page, 'pageSize' => $pageSize] = $this->extractPagination($context, $this->defaultPageSize, $this->maxPageSize);
        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);

        $attributes = [];
        foreach ($collection as $attribute) {
            // Only the product collection gives the model of its entity type. The model knows the settings of the type
            $attributes[] = $attribute instanceof \Mage_Catalog_Model_Resource_Eav_Attribute
                ? $attribute
                : self::service()->getById((int) $attribute->getId(), $entityTypeCode);
        }
        $ids = array_map(static fn(AttributeModel $attribute): int => (int) $attribute->getId(), $attributes);
        $sets = $this->getSetsOf($ids);
        $labels = $this->getStoreLabelsOf($ids);
        $items = array_map(fn(AttributeModel $attribute): Attribute => $this->toAttribute($attribute, $sets, $labels), $attributes);

        return new TraversablePaginator(new \ArrayIterator($items), $page, $pageSize, (int) $collection->getSize());
    }

    private function findByCode(string $code, string $entityTypeCode): ?Attribute
    {
        try {
            $attribute = self::service()->getByCode($code, $entityTypeCode);
        } catch (\Mage_Core_Exception_NoSuchEntity) {
            return null;
        }
        return self::service()->isManaged($attribute) ? $this->attributeDto($attribute) : null;
    }

    /**
     * Build the resource of one attribute, also for the processor, which runs without a provider read.
     */
    public function attributeDto(AttributeModel $attribute): Attribute
    {
        $id = (int) $attribute->getId();
        return $this->toAttribute($attribute, $this->getSetsOf([$id]), $this->getStoreLabelsOf([$id]));
    }

    /**
     * @param array<int, list<array{id: int, name: string, groupId: int, groupName: string}>> $sets
     * @param array<int, array<int, string>> $storeLabels
     */
    private function toAttribute(AttributeModel $attribute, array $sets, array $storeLabels): Attribute
    {
        $dto = new Attribute();
        $dto->id = (int) $attribute->getId();
        $dto->entityType = (string) $attribute->getEntityType()->getEntityTypeCode();
        $dto->attributeCode = (string) $attribute->getAttributeCode();
        $dto->frontendInput = (string) $attribute->getFrontendInput();
        $dto->backendType = (string) $attribute->getBackendType();
        $dto->isUserDefined = (bool) $attribute->getData('is_user_defined');
        $dto->storeLabels = $storeLabels[$dto->id] ?? null;
        $dto->options = $this->getOptions($attribute);
        $dto->attributeSets = $sets[$dto->id] ?? [];

        $editable = $attribute->getEditableFields();
        foreach (Attribute::SETTINGS as $property => $type) {
            $column = CrudResource::camelToSnake($property);
            if ($type === 'storeLabels' || !in_array($column, $editable, true)) {
                continue;
            }
            $dto->{$property} = self::getSetting($attribute, $column, $type);
        }
        if ($dto->isGlobal !== null) {
            $dto->scope = array_search($dto->isGlobal, Attribute::SCOPES, true) ?: null;
        }

        \Mage::dispatchEvent('api_attribute_dto_build', ['model' => $attribute, 'dto' => $dto]);

        return $dto;
    }

    /**
     * Return the value of one of Attribute::SETTINGS. The raw data is the default value: a getter of a customer
     * attribute gives the value of the current website.
     */
    private static function getSetting(AttributeModel $attribute, string $column, string $type): mixed
    {
        $value = $attribute->getData($column);
        return match ($type) {
            'bool' => (bool) $value,
            'int' => (int) $value,
            'defaultValue' => self::getDefaultValue($attribute),
            'condition' => $attribute->decodeConditionOf($column),
            'list' => self::getList($attribute, $column),
            'websiteModes' => $attribute instanceof \Mage_Customer_Model_Attribute ? ($attribute->getWebsiteModes() ?: null) : null,
            'validateRules' => $attribute->getValidateRules() ?: null,
            default => $value === null || $value === '' ? null : (string) $value,
        };
    }

    /**
     * @return list<string>
     */
    private static function getList(AttributeModel $attribute, string $column): array
    {
        $values = match (true) {
            $column === 'used_in_forms' && $attribute instanceof \Mage_Eav_Model_Attribute => $attribute->getUsedInForms(),
            is_array($attribute->getData($column)) => $attribute->getData($column),
            default => explode(',', (string) $attribute->getData($column)),
        };
        return array_values(array_filter(array_map(strval(...), (array) $values), static fn(string $value): bool => $value !== ''));
    }

    private static function getDefaultValue(AttributeModel $attribute): mixed
    {
        $value = $attribute->getData('default_value');
        if ($value === null || $value === '') {
            return null;
        }
        // The storage of a date in the EAV tables keeps the default value as a timestamp
        if ($attribute->getBackendType() === 'datetime' && is_numeric($value)) {
            return gmdate('Y-m-d', (int) $value);
        }
        return CustomAttributes::toApiValue($attribute, $value);
    }

    /**
     * @return list<array{value: int|string, label: string}>
     */
    private function getOptions(AttributeModel $attribute): array
    {
        if (!in_array($attribute->getFrontendInput(), \Mage_Eav_Service_Attribute::OPTION_INPUT_TYPES, true)) {
            return [];
        }
        try {
            $all = $attribute->getSource()->getAllOptions();
        } catch (\Throwable $e) {
            // A source model of a module that is no longer installed must not hide the attribute
            \Mage::logException($e);
            return [];
        }
        $options = [];
        foreach ($all as $option) {
            $value = $option['value'] ?? '';
            if (is_array($value) || (string) $value === '') {
                continue;
            }
            $options[] = ['value' => is_numeric($value) ? (int) $value : (string) $value, 'label' => (string) ($option['label'] ?? '')];
        }
        return $options;
    }

    /**
     * Return the sets and groups that hold each of $attributeIds, keyed by attribute ID.
     *
     * @param list<int> $attributeIds
     * @return array<int, list<array{id: int, name: string, groupId: int, groupName: string}>>
     */
    private function getSetsOf(array $attributeIds): array
    {
        if (!$attributeIds) {
            return [];
        }
        $resource = \Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $rows = $adapter->fetchAll(
            $adapter->select()
                ->from(['ea' => $resource->getTableName('eav/entity_attribute')], ['attribute_id'])
                ->join(['s' => $resource->getTableName('eav/attribute_set')], 's.attribute_set_id = ea.attribute_set_id', ['attribute_set_id', 'attribute_set_name'])
                ->join(['g' => $resource->getTableName('eav/attribute_group')], 'g.attribute_group_id = ea.attribute_group_id', ['attribute_group_id', 'attribute_group_name'])
                ->where('ea.attribute_id IN (?)', $attributeIds)
                ->order(['s.attribute_set_name', 'g.sort_order']),
        );
        $sets = [];
        foreach ($rows as $row) {
            $sets[(int) $row['attribute_id']][] = [
                'id' => (int) $row['attribute_set_id'],
                'name' => (string) $row['attribute_set_name'],
                'groupId' => (int) $row['attribute_group_id'],
                'groupName' => (string) $row['attribute_group_name'],
            ];
        }
        return $sets;
    }

    /**
     * Return the labels of each of $attributeIds for each store view, keyed by attribute ID and store view ID.
     *
     * @param list<int> $attributeIds
     * @return array<int, array<int, string>>
     */
    private function getStoreLabelsOf(array $attributeIds): array
    {
        if (!$attributeIds) {
            return [];
        }
        $resource = \Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $labels = [];
        foreach ($adapter->fetchAll(
            $adapter->select()
                ->from($resource->getTableName('eav/attribute_label'), ['attribute_id', 'store_id', 'value'])
                ->where('attribute_id IN (?)', $attributeIds)
                ->where('store_id != ?', 0)
                ->order('store_id'),
        ) as $row) {
            $labels[(int) $row['attribute_id']][(int) $row['store_id']] = (string) $row['value'];
        }
        return $labels;
    }
}
