<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Catalog_Model_Resource_Product_Type_Configurable extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_super_link', 'link_id');
    }

    /**
     * Save configurable product relations
     *
     * @param ?Mage_Catalog_Model_Product $mainProduct the parent id
     * @param array<int|string> $productIds the child product IDs. The product type gives them as the keys of the
     *     posted configurable products data.
     */
    public function saveProducts(?Mage_Catalog_Model_Product $mainProduct, array $productIds): static
    {
        $isProductInstance = false;
        if ($mainProduct instanceof Mage_Catalog_Model_Product) {
            $mainProductId = $mainProduct->getId();
            $isProductInstance = true;
        } else {
            $mainProductId = $mainProduct;
        }
        /** @var Mage_Catalog_Model_Product_Type_Configurable $productType */
        $productType = $mainProduct->getTypeInstance();
        $old = $productType->getUsedProductIds();

        $insert = array_diff($productIds, $old);
        $delete = array_diff($old, $productIds);

        if (($insert !== [] || $delete !== []) && $isProductInstance) {
            $mainProduct->setIsRelationsChanged();
        }

        if ($delete !== []) {
            $this->deleteProducts((int) $mainProductId, $delete);
        }
        if ($insert !== []) {
            $data = [];
            foreach ($insert as $childId) {
                $data[] = [
                    'product_id' => (int) $childId,
                    'parent_id'  => (int) $mainProductId,
                ];
            }
            $this->_getWriteAdapter()->insertMultiple($this->getMainTable(), $data);
        }

        // configurable product relations should be added to relation table
        Mage::getResourceSingleton('catalog/product_relation')
            ->processRelations($mainProductId, $productIds);

        return $this;
    }

    /**
     * Delete the links between the configurable product $parentId and the children $childIds.
     *
     * @param array<int|string> $childIds
     */
    public function deleteProducts(int $parentId, array $childIds): void
    {
        $this->_getWriteAdapter()->delete($this->getMainTable(), [
            'parent_id = ?'    => $parentId,
            'product_id IN(?)' => $childIds,
        ]);
    }

    /**
     * Delete the links between the configurable product $parentId and each child that is not in $childIds.
     *
     * @param list<int> $childIds
     */
    public function deleteOtherProducts(int $parentId, array $childIds): void
    {
        $where = ['parent_id = ?' => $parentId];
        if ($childIds !== []) {
            $where['product_id NOT IN(?)'] = $childIds;
        }
        $this->_getWriteAdapter()->delete($this->getMainTable(), $where);
    }

    /**
     * Return the IDs of the child products of $parentId that have no required options, in group 0 and by product ID
     *
     * @return array{0: array<int, int>}
     */
    public function getChildrenIds(int $parentId, bool $required = true): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from(['l' => $this->getMainTable()], ['product_id', 'parent_id'])
            ->join(
                ['e' => $this->getTable('catalog/product')],
                'e.entity_id = l.product_id AND e.required_options = 0',
                [],
            )
            ->where('parent_id = ?', $parentId);

        $childrenIds = [0 => []];
        foreach ($this->_getReadAdapter()->fetchAll($select) as $row) {
            $childrenIds[0][(int) $row['product_id']] = (int) $row['product_id'];
        }

        return $childrenIds;
    }

    /**
     * Retrieve parent ids array by requered child
     *
     * @param int|string|array<int|string> $childId the child product ID or IDs, as the product type passes them
     * @return list<int> the parent product IDs
     */
    public function getParentIdsByChild(int|string|array $childId): array
    {
        $parentIds = [];

        $select = $this->_getReadAdapter()->select()
            ->from($this->getMainTable(), ['product_id', 'parent_id'])
            ->where('product_id IN(?)', $childId);
        foreach ($this->_getReadAdapter()->fetchAll($select) as $row) {
            $parentIds[] = (int) $row['parent_id'];
        }

        return $parentIds;
    }

    /**
     * Collect product options with values according to the product instance and attributes, that were received
     *
     * @param array<Mage_Catalog_Model_Resource_Eav_Attribute> $attributes
     * @return array<int, list<array<string, DbValue>>> the option rows of each attribute, by attribute ID. A row has
     *     the keys sku, product_id, attribute_code, option_title, pricing_value and pricing_is_percent.
     */
    public function getConfigurableOptions(Mage_Catalog_Model_Product $product, array $attributes): array
    {
        $attributesOptionsData = [];
        foreach ($attributes as $superAttribute) {
            $select = $this->_getReadAdapter()->select()
                ->from(
                    [
                        'super_attribute'       => $this->getTable('catalog/product_super_attribute'),
                    ],
                    [
                        'sku'                   => 'entity.sku',
                        'product_id'            => 'super_attribute.product_id',
                        'attribute_code'        => 'attribute.attribute_code',
                        'option_title'          => 'option_value.value',
                        'pricing_value'         => 'attribute_pricing.pricing_value',
                        'pricing_is_percent'    => 'attribute_pricing.is_percent',
                    ],
                )->joinInner(
                    [
                        'product_link'          => $this->getTable('catalog/product_super_link'),
                    ],
                    'product_link.parent_id = super_attribute.product_id',
                    [],
                )->joinInner(
                    [
                        'attribute'             => $this->getTable('eav/attribute'),
                    ],
                    'attribute.attribute_id = super_attribute.attribute_id',
                    [],
                )->joinInner(
                    [
                        'entity'                => $this->getTable('catalog/product'),
                    ],
                    'entity.entity_id = product_link.product_id',
                    [],
                )->joinInner(
                    [
                        'entity_value'          => $superAttribute->getBackendTable(),
                    ],
                    implode(
                        ' AND ',
                        [
                            $this->_getReadAdapter()
                                ->quoteInto('entity_value.entity_type_id = ?', $product->getEntityTypeId()),
                            'entity_value.attribute_id = super_attribute.attribute_id',
                            'entity_value.store_id = 0',
                            'entity_value.entity_id = product_link.product_id',
                        ],
                    ),
                    [],
                )->joinLeft(
                    [
                        'option_value'          => $this->getTable('eav/attribute_option_value'),
                    ],
                    implode(' AND ', [
                        'option_value.option_id = entity_value.value',
                        'option_value.store_id = ' . Mage_Core_Model_App::ADMIN_STORE_ID,
                    ]),
                    [],
                )->joinLeft(
                    [
                        'attribute_pricing'     => $this->getTable('catalog/product_super_attribute_pricing'),
                    ],
                    implode(' AND ', [
                        'super_attribute.product_super_attribute_id = attribute_pricing.product_super_attribute_id',
                        'entity_value.value = attribute_pricing.value_index',
                    ]),
                    [],
                )->where('super_attribute.product_id = ?', $product->getId());

            $attributesOptionsData[$superAttribute->getAttributeId()] = $this->_getReadAdapter()->fetchAll($select);
        }
        return $attributesOptionsData;
    }
}
