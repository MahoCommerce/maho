<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use ApiPlatform\State\Pagination\TraversablePaginator;
use Maho\ApiPlatform\CrudProvider;
use Maho\ApiPlatform\Resource;

/**
 * Read the attribute sets of every entity type that the admin manages, with the groups and the attributes of each set.
 */
final class AttributeSetProvider extends CrudProvider
{
    use EntityTypeAccessTrait;
    use EntityTypeFilterTrait;

    #[\Override]
    protected array $defaultSort = ['attribute_set_name' => 'ASC'];

    /** @var array<int, array<string>> */
    private array $prefetchedCodes = [];

    /** @var array<int, array<array{id: int, name: string, sortOrder: int, labels: \ArrayObject<int, string>, attributes: array<array{id: int, code: string, sortOrder: int}>}>> */
    private array $prefetchedGroups = [];

    private static function service(): \Mage_Eav_Service_Attribute_Set
    {
        /** @var \Mage_Eav_Service_Attribute_Set */
        return \Mage::getService('eav/attribute_set');
    }

    #[\Override]
    protected function provideItem(int|string $id): AttributeSet
    {
        $set = self::service()->getManagedById((int) $id);
        $this->checkEntityTypeAccess(AttributeSet::class, self::service()->getEntityTypeCode($set), 'read');

        /** @var AttributeSet */
        return $this->toDto($set);
    }

    /**
     * @return TraversablePaginator<AttributeSet>
     */
    #[\Override]
    protected function provideCollection(array $context): TraversablePaginator
    {
        $entityTypeCode = $this->readEntityTypeFilter(($context['args'] ?? []) + ($context['filters'] ?? []), withSets: true);
        $this->checkEntityTypeAccess(AttributeSet::class, $entityTypeCode, 'read');
        $collection = \Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter((int) \Mage::getSingleton('eav/config')->getEntityType($entityTypeCode)->getId());

        foreach ($this->defaultSort as $field => $dir) {
            $collection->setOrder($field, $dir);
        }

        ['page' => $page, 'pageSize' => $pageSize] = $this->extractPagination(
            $context,
            $this->defaultPageSize,
            $this->maxPageSize,
        );
        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);

        $total = (int) $collection->getSize();

        $models = iterator_to_array($collection);
        $this->prefetchSetData(array_map(static fn(\Mage_Core_Model_Abstract $set): int => (int) $set->getId(), $models));

        $items = [];
        foreach ($models as $set) {
            $items[] = $this->toDto($set);
        }

        return new TraversablePaginator(new \ArrayIterator($items), $page, $pageSize, $total);
    }

    /**
     * Build the DTO of a set for the processor, which runs without a provider read.
     */
    public function setDto(\Mage_Eav_Model_Entity_Attribute_Set $set): AttributeSet
    {
        $this->resourceClass ??= AttributeSet::class;
        $this->modelAlias ??= AttributeSet::MODEL;
        $this->prefetchSetData([(int) $set->getId()]);

        /** @var AttributeSet */
        return $this->toDto($set);
    }

    /**
     * Populate the attribute codes and grouped structure assigned to the set.
     */
    #[\Override]
    protected function afterMap(Resource $dto, object $model): void
    {
        if (!$dto instanceof AttributeSet) {
            return;
        }

        if ($model instanceof \Mage_Eav_Model_Entity_Attribute_Set) {
            $dto->entityType = self::service()->getEntityTypeCode($model);
        }
        $setId = (int) $model->getId();
        if (!array_key_exists($setId, $this->prefetchedCodes)) {
            $this->prefetchSetData([$setId]);
        }
        $dto->attributeCodes = $this->prefetchedCodes[$setId];
        $dto->groups = $this->prefetchedGroups[$setId];
    }

    /**
     * Batch-load attribute codes and group structures for a page of sets in three
     * queries instead of four per set.
     *
     * @param array<int> $setIds
     */
    private function prefetchSetData(array $setIds): void
    {
        foreach ($setIds as $setId) {
            $this->prefetchedCodes[$setId] = [];
            $this->prefetchedGroups[$setId] = [];
        }
        if ($setIds === []) {
            return;
        }

        $resource = \Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        $attributesByGroup = [];
        $attributeSelect = $adapter->select()
            ->from(['ea' => $resource->getTableName('eav/entity_attribute')], ['attribute_set_id', 'attribute_group_id', 'sort_order'])
            ->join(['a' => $resource->getTableName('eav/attribute')], 'a.attribute_id = ea.attribute_id', ['attribute_id', 'attribute_code'])
            ->where('ea.attribute_set_id IN (?)', $setIds)
            ->order('ea.sort_order ASC');
        foreach ($adapter->fetchAll($attributeSelect) as $row) {
            $setId = (int) $row['attribute_set_id'];
            $this->prefetchedCodes[$setId][] = (string) $row['attribute_code'];
            $attributesByGroup[(int) $row['attribute_group_id']][] = [
                'id' => (int) $row['attribute_id'],
                'code' => (string) $row['attribute_code'],
                'sortOrder' => (int) $row['sort_order'],
            ];
        }

        $labelsByGroup = [];
        $labelSelect = $adapter->select()
            ->from(['l' => $resource->getTableName('eav/attribute_group_label')], ['attribute_group_id', 'store_id', 'value'])
            ->join(['g' => $resource->getTableName('eav/attribute_group')], 'g.attribute_group_id = l.attribute_group_id', [])
            ->where('g.attribute_set_id IN (?)', $setIds)
            ->order('l.store_id ASC');
        foreach ($adapter->fetchAll($labelSelect) as $row) {
            $labelsByGroup[(int) $row['attribute_group_id']][(int) $row['store_id']] = (string) $row['value'];
        }

        $groupSelect = $adapter->select()
            ->from($resource->getTableName('eav/attribute_group'), ['attribute_set_id', 'attribute_group_id', 'attribute_group_name', 'sort_order'])
            ->where('attribute_set_id IN (?)', $setIds)
            ->order('sort_order ASC');
        foreach ($adapter->fetchAll($groupSelect) as $row) {
            $this->prefetchedGroups[(int) $row['attribute_set_id']][] = [
                'id' => (int) $row['attribute_group_id'],
                'name' => \Mage_Eav_Model_Entity_Attribute_Group::decodeName((string) $row['attribute_group_name']),
                'sortOrder' => (int) $row['sort_order'],
                'labels' => new \ArrayObject($labelsByGroup[(int) $row['attribute_group_id']] ?? []),
                'attributes' => $attributesByGroup[(int) $row['attribute_group_id']] ?? [],
            ];
        }
    }
}
