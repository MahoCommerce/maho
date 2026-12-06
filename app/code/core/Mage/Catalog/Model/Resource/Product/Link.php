<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * One attribute of a link type, such as position or qty.
 * - id: the link attribute ID
 * - code: the attribute code
 * - type: the data type of the value: int, decimal or varchar
 * @phpstan-type LinkAttribute array{id: int, code: string, type: string}
 */
class Mage_Catalog_Model_Resource_Product_Link extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Product Link Attributes Table
     *
     * @var string
     */
    protected $_attributesTable;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_link', 'link_id');
        $this->_attributesTable = $this->getTable('catalog/product_link_attribute');
    }

    /**
     * Save Product Links process
     *
     * @param array<int, array<string, string|int|float|null>> $data The value of each link attribute (position, qty), by attribute code and by the ID of the linked product
     */
    public function saveProductLinks(Mage_Catalog_Model_Product $product, array $data, int $typeId): static
    {
        $attributes = $this->getAttributesByType($typeId);
        $adapter    = $this->_getWriteAdapter();

        $bind   = [
            ':product_id'    => (int) $product->getId(),
            ':link_type_id'  => (int) $typeId,
        ];
        $select = $adapter->select()
            ->from($this->getMainTable(), ['linked_product_id', 'link_id'])
            ->where('product_id = :product_id')
            ->where('link_type_id = :link_type_id');

        $links   = $adapter->fetchPairs($select, $bind);

        $deleteIds = [];
        foreach ($links as $linkedProductId => $linkId) {
            if (!isset($data[$linkedProductId])) {
                $deleteIds[] = (int) $linkId;
            }
        }
        if (!empty($deleteIds)) {
            $adapter->delete($this->getMainTable(), [
                'link_id IN (?)' => $deleteIds,
            ]);
        }

        foreach ($data as $linkedProductId => $linkInfo) {
            if (isset($links[$linkedProductId])) {
                $linkId = $links[$linkedProductId];
                unset($links[$linkedProductId]);
            } else {
                $bind = [
                    'product_id'        => $product->getId(),
                    'linked_product_id' => $linkedProductId,
                    'link_type_id'      => $typeId,
                ];
                $adapter->insert($this->getMainTable(), $bind);
                $linkId = $adapter->lastInsertId($this->getMainTable());
            }

            foreach ($attributes as $attributeInfo) {
                $attributeTable = $this->getAttributeTypeTable($attributeInfo['type']);
                if ($attributeTable) {
                    if (isset($linkInfo[$attributeInfo['code']])) {
                        $value = $this->_prepareAttributeValue(
                            $attributeInfo['type'],
                            $linkInfo[$attributeInfo['code']],
                        );
                        $bind = [
                            'product_link_attribute_id' => $attributeInfo['id'],
                            'link_id'                   => $linkId,
                            'value'                     => $value,
                        ];
                        $adapter->insertOnDuplicate($attributeTable, $bind, ['value']);
                    } else {
                        $adapter->delete($attributeTable, [
                            'link_id = ?'                   => $linkId,
                            'product_link_attribute_id = ?' => $attributeInfo['id'],
                        ]);
                    }
                }
            }
        }

        return $this;
    }

    /**
     * Prepare link attribute value by attribute type
     *
     * @param string $type
     * @param mixed $value
     * @return mixed
     */
    protected function _prepareAttributeValue($type, $value)
    {
        if ($type == 'int') {
            $value = (int) $value;
        } elseif ($type == 'decimal') {
            $value = (float) sprintf('%F', $value);
        }
        return $value;
    }

    /**
     * Retrieve product link attributes by link type
     *
     * @return list<LinkAttribute>
     */
    public function getAttributesByType(?int $typeId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->_attributesTable, [
                'id'    => 'product_link_attribute_id',
                'code'  => 'product_link_attribute_code',
                'type'  => 'data_type',
            ])
            ->where('link_type_id = ?', $typeId);
        $attributes = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $attributes[] = ['id' => (int) $row['id'], 'code' => $row['code'], 'type' => $row['type']];
        }
        return $attributes;
    }

    /**
     * Returns table for link attribute by attribute type
     *
     * @param string $type
     * @return string
     */
    public function getAttributeTypeTable($type)
    {
        return $this->getTable('catalog/product_link_attribute_' . $type);
    }

    /**
     * Retrieve Required children ids
     * Return grouped array, ex [
     *   group => [ids]
     * ]
     *
     * @return array<int, array<int, int>> the IDs of the linked products, by link type ID, each by itself
     */
    public function getChildrenIds(int $parentId, int $typeId): array
    {
        $adapter     = $this->_getReadAdapter();
        $childrenIds = [];
        $bind        = [
            ':product_id'    => (int) $parentId,
            ':link_type_id'  => (int) $typeId,
        ];
        $select = $adapter->select()
            ->from(['l' => $this->getMainTable()], ['linked_product_id'])
            ->where('product_id = :product_id')
            ->where('link_type_id = :link_type_id');
        if ($typeId == Mage_Catalog_Model_Product_Link::LINK_TYPE_GROUPED) {
            $select->join(
                ['e' => $this->getTable('catalog/product')],
                'e.entity_id = l.linked_product_id AND e.required_options = 0',
                [],
            );
        }

        $childrenIds[$typeId] = [];
        $result = $adapter->fetchAll($select, $bind);
        foreach ($result as $row) {
            $childId = (int) $row['linked_product_id'];
            $childrenIds[$typeId][$childId] = $childId;
        }

        return $childrenIds;
    }

    /**
     * Retrieve parent ids array by required child
     *
     * @param int|string|array<int> $childId the product ID or a list of product IDs
     * @return list<int>
     */
    public function getParentIdsByChild(int|string|array $childId, int $typeId): array
    {
        $parentIds  = [];
        $adapter    = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable(), ['product_id', 'linked_product_id'])
            ->where('linked_product_id IN(?)', $childId)
            ->where('link_type_id = ?', $typeId);

        $result = $adapter->fetchAll($select);
        foreach ($result as $row) {
            $parentIds[] = (int) $row['product_id'];
        }

        return $parentIds;
    }

    /**
     * Save grouped product relations
     *
     * @param array<int, array<string, string|int|float|null>> $data The value of each link attribute (position, qty), by attribute code and by the ID of the linked product
     */
    public function saveGroupedLinks(Mage_Catalog_Model_Product $product, array $data, int $typeId): static
    {
        $adapter = $this->_getWriteAdapter();
        // check for change relations
        $bind    = [
            'product_id'    => (int) $product->getId(),
            'link_type_id'  => (int) $typeId,
        ];
        $select = $adapter->select()
            ->from($this->getMainTable(), ['linked_product_id'])
            ->where('product_id = :product_id')
            ->where('link_type_id = :link_type_id');
        $old = $adapter->fetchCol($select, $bind);
        $new = array_keys($data);

        if (array_diff($old, $new) || array_diff($new, $old)) {
            $product->setIsRelationsChanged();
        }

        // save product links attributes
        $this->saveProductLinks($product, $data, $typeId);

        // Grouped product relations should be added to relation table
        Mage::getResourceSingleton('catalog/product_relation')
            ->processRelations($product->getId(), $new);

        return $this;
    }
}
