<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * One image of a product gallery, as a database row with these keys.
 * - value_id: the ID of the gallery row
 * - file: the path of the image below the media folder of the products
 * - product_id: the product ID
 * - label, position, disabled: the values of the store view, null when the store view has no own value
 * - label_default, position_default, disabled_default: the values of the default store view
 * @phpstan-type GalleryRow array<string, DbValue>
 */
class Mage_Catalog_Model_Resource_Product_Attribute_Backend_Media extends Mage_Core_Model_Resource_Db_Abstract
{
    public const string GALLERY_TABLE       = 'catalog/product_attribute_media_gallery';
    public const string GALLERY_VALUE_TABLE = 'catalog/product_attribute_media_gallery_value';

    protected string $_eventPrefix = 'catalog_product_attribute_backend_media';

    private ?int $_attributeId = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init(self::GALLERY_TABLE, 'value_id');
    }

    /**
     * Load gallery images for product using reusable select method
     *
     * @return list<GalleryRow>
     */
    public function loadGallery(Mage_Catalog_Model_Product $product, Mage_Catalog_Model_Product_Attribute_Backend_Media $object): array
    {
        $eventObjectWrapper = new \Maho\DataObject(
            [
                'product' => $product,
                'backend_attribute' => $object,
            ],
        );
        Mage::dispatchEvent(
            $this->_eventPrefix . '_load_gallery_before',
            ['event_object_wrapper' => $eventObjectWrapper],
        );

        if ($eventObjectWrapper->hasProductIdsOverride()) {
            $productIds = $eventObjectWrapper->getProductIdsOverride();
        } else {
            $productIds = [$product->getId()];
        }

        $select = $this->_getLoadGallerySelect($productIds, $product->getStoreId(), (int) $object->getAttribute()->getId());

        $adapter = $this->_getReadAdapter();
        $result = $adapter->fetchAll($select);
        $this->_removeDuplicates($result);
        return $result;
    }

    /**
     * Remove duplicates
     *
     * @param array<int, GalleryRow> $result
     * @param-out list<GalleryRow> $result
     */
    protected function _removeDuplicates(array &$result): static
    {
        $fileToId = [];
        $unique = [];

        foreach ($result as $row) {
            if (!isset($fileToId[$row['file']])) {
                $fileToId[$row['file']] = $row['value_id'];
            } elseif ($fileToId[$row['file']] != $row['value_id']) {
                $this->deleteGallery((int) $row['value_id']);
                continue;
            }
            $unique[] = $row;
        }

        $result = $unique;
        return $this;
    }

    /**
     * Insert gallery value to db and retrieve last id
     *
     * @param array{attribute_id: int, entity_id: int, value: DbValue} $data the gallery attribute ID, the product ID and the path of the image file
     */
    public function insertGallery(array $data): int
    {
        $adapter = $this->_getWriteAdapter();
        $data    = $this->_prepareDataForTable(new \Maho\DataObject($data), $this->getMainTable());
        $adapter->insert($this->getMainTable(), $data);

        return (int) $adapter->lastInsertId($this->getMainTable());
    }

    /**
     * @return list<int> the value IDs of the images of the product $productId in the gallery attribute $attributeId
     */
    public function getValueIds(int $productId, int $attributeId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable(), 'value_id')
            ->where('entity_id = ?', $productId)
            ->where('attribute_id = ?', $attributeId);

        return array_map(intval(...), $adapter->fetchCol($select));
    }

    /**
     * Delete gallery value in db
     *
     * @param list<int>|int $valueId
     */
    public function deleteGallery(array|int $valueId): static
    {
        if (is_array($valueId) && count($valueId) > 0) {
            $condition = $this->_getWriteAdapter()->quoteInto('value_id IN(?) ', $valueId);
        } elseif (!is_array($valueId)) {
            $condition = $this->_getWriteAdapter()->quoteInto('value_id = ? ', $valueId);
        } else {
            return $this;
        }

        $this->_getWriteAdapter()->delete($this->getMainTable(), $condition);
        return $this;
    }

    /**
     * Insert gallery value for store to db
     *
     * @param array<string, DbValue> $data
     */
    public function insertGalleryValueInStore(array $data): static
    {
        $data = $this->_prepareDataForTable(new \Maho\DataObject($data), $this->getTable(self::GALLERY_VALUE_TABLE));
        $this->_getWriteAdapter()->insert($this->getTable(self::GALLERY_VALUE_TABLE), $data);

        return $this;
    }

    /**
     * Delete gallery value for store in db
     *
     * @param int $valueId
     * @param int $storeId
     * @return $this
     */
    public function deleteGalleryValueInStore($valueId, $storeId): static
    {
        $adapter = $this->_getWriteAdapter();

        $conditions = implode(' AND ', [
            $adapter->quoteInto('value_id = ?', (int) $valueId),
            $adapter->quoteInto('store_id = ?', (int) $storeId),
        ]);

        $adapter->delete($this->getTable(self::GALLERY_VALUE_TABLE), $conditions);

        return $this;
    }

    /**
     * Duplicates gallery db values
     *
     * @param array<array-key, string> $newFiles the path of each copied image file, by the value ID of its gallery row
     */
    public function duplicate(
        Mage_Catalog_Model_Product_Attribute_Backend_Media $object,
        array $newFiles,
        ?int $originalProductId,
        int $newProductId,
    ): static {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getMainTable(), ['value_id', 'value'])
            ->where('attribute_id = ?', $object->getAttribute()->getId())
            ->where('entity_id = ?', $originalProductId);

        $valueIdMap = [];
        // Duplicate main entries of gallery
        foreach ($this->_getReadAdapter()->fetchAll($select) as $row) {
            $data = [
                'attribute_id' => (int) $object->getAttribute()->getId(),
                'entity_id'    => $newProductId,
                'value'        => $newFiles[$row['value_id']] ?? $row['value'],
            ];

            $valueIdMap[$row['value_id']] = $this->insertGallery($data);
        }

        if (count($valueIdMap) == 0) {
            return $this;
        }

        // Duplicate per store gallery values
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable(self::GALLERY_VALUE_TABLE))
            ->where('value_id IN(?)', array_keys($valueIdMap));

        foreach ($this->_getReadAdapter()->fetchAll($select) as $row) {
            $row['value_id'] = $valueIdMap[$row['value_id']];
            $this->insertGalleryValueInStore($row);
        }

        return $this;
    }

    /**
     * Get select to retrieve media gallery images
     * for given product IDs.
     *
     * @param list<int|string> $productIds
     */
    protected function _getLoadGallerySelect(array $productIds, int $storeId, int $attributeId): Maho\Db\Select
    {
        $adapter = $this->_getReadAdapter();

        $positionCheckSql = $adapter->getCheckSql('value.position IS NULL', 'default_value.position', 'value.position');

        // Select gallery images for product
        return $adapter->select()
            ->from(
                ['main' => $this->getMainTable()],
                ['value_id', 'value AS file', 'product_id' => 'entity_id'],
            )
            ->joinLeft(
                ['value' => $this->getTable(self::GALLERY_VALUE_TABLE)],
                $adapter->quoteInto('main.value_id = value.value_id AND value.store_id = ?', (int) $storeId),
                ['label','position','disabled'],
            )
            ->joinLeft( // Joining default values
                ['default_value' => $this->getTable(self::GALLERY_VALUE_TABLE)],
                'main.value_id = default_value.value_id AND default_value.store_id = 0',
                [
                    'label_default' => 'label',
                    'position_default' => 'position',
                    'disabled_default' => 'disabled',
                ],
            )
            ->where('main.attribute_id = ?', $attributeId)
            ->where('main.entity_id in (?)', $productIds)
            ->order(new Maho\Db\Expr($positionCheckSql . ' ' . Maho\Db\Select::SQL_ASC));
    }

    /**
     * Get attribute ID
     *
     * @return int
     */
    protected function _getAttributeId(): ?int
    {
        if (is_null($this->_attributeId)) {
            $attribute = Mage::getModel('eav/entity_attribute')
                ->loadByCode(Mage_Catalog_Model_Product::ENTITY, 'media_gallery');

            $this->_attributeId = $attribute->getId();
        }
        return $this->_attributeId;
    }

    /**
     * Get media gallery set for given product IDs
     *
     * @param list<int|string> $productIds
     * @return list<GalleryRow>
     */
    public function loadGallerySet(array $productIds, int $storeId): array
    {
        $select = $this->_getLoadGallerySelect($productIds, $storeId, $this->_getAttributeId());

        $adapter = $this->_getReadAdapter();
        $result = $adapter->fetchAll($select);
        $this->_removeDuplicates($result);
        return $result;
    }
}
