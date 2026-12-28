<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @template TModel of Mage_Eav_Model_Entity_Attribute_Abstract = Mage_Eav_Model_Entity_Attribute_Abstract
 * @extends Mage_Core_Model_Resource_Db_Abstract<TModel>
 *
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type ColumnDescription from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Eav_Model_Resource_Entity_Attribute extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Eav Entity attributes cache: the attribute rows by entity type ID and attribute code
     *
     * @var array<int|string, array<string, array<string, DbValue>>>
     */
    protected static array $_entityAttributes = [];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('eav/attribute', 'attribute_id');
    }

    #[\Override]
    protected function _initUniqueFields(): static
    {
        $this->_uniqueFields = [[
            'field' => ['attribute_code', 'entity_type_id'],
            'title' => Mage::helper('eav')->__('Attribute with the same code'),
        ]];
        return $this;
    }

    /**
     * Load all entity type attributes
     */
    protected function _loadTypeAttributes(int $entityTypeId): static
    {
        if (!isset(self::$_entityAttributes[$entityTypeId])) {
            $adapter = $this->_getReadAdapter();
            $bind    = [':entity_type_id' => $entityTypeId];
            $select  = $adapter->select()
                ->from($this->getMainTable())
                ->where('entity_type_id = :entity_type_id');

            $data    = $adapter->fetchAll($select, $bind);
            foreach ($data as $row) {
                self::$_entityAttributes[$entityTypeId][$row['attribute_code']] = $row;
            }
        }

        return $this;
    }

    /**
     * Load attribute data by attribute code
     *
     * @param TModel $object
     */
    public function loadByCode(Mage_Core_Model_Abstract $object, int $entityTypeId, ?string $code): bool
    {
        if ($code === null) {
            return false;
        }
        $bind   = [':entity_type_id' => $entityTypeId];
        $select = $this->_getLoadSelect('attribute_code', $code, $object)
            ->where('entity_type_id = :entity_type_id');
        $data = $this->_getReadAdapter()->fetchRow($select, $bind);

        if ($data) {
            $object->setData($data);
            $this->_afterLoad($object);
            return true;
        }
        return false;
    }

    /**
     * Retrieve Max Sort order for attribute in group
     */
    private function _getMaxSortOrder(Mage_Core_Model_Abstract $object): int
    {
        if ((int) $object->getAttributeGroupId() > 0) {
            $adapter = $this->_getReadAdapter();
            $bind = [
                ':attribute_set_id'   => $object->getAttributeSetId(),
                ':attribute_group_id' => $object->getAttributeGroupId(),
            ];
            $select = $adapter->select()
                ->from($this->getTable('eav/entity_attribute'), new Maho\Db\Expr('MAX(sort_order)'))
                ->where('attribute_set_id = :attribute_set_id')
                ->where('attribute_group_id = :attribute_group_id');

            return (int) $adapter->fetchOne($select, $bind);
        }

        return 0;
    }

    public function deleteEntity(Mage_Core_Model_Abstract $object): static
    {
        if (!$object->getEntityAttributeId()) {
            return $this;
        }

        $this->_getWriteAdapter()->delete($this->getTable('eav/entity_attribute'), [
            'entity_attribute_id = ?' => $object->getEntityAttributeId(),
        ]);

        return $this;
    }

    /**
     * Refuse to delete a system attribute. The stored row decides, so a change of the flag in memory does not count.
     *
     * @param TModel $object
     * @throws Mage_Core_Exception_Conflict
     */
    #[\Override]
    protected function _beforeDelete(Mage_Core_Model_Abstract $object): static
    {
        $isUserDefined = $this->_getReadAdapter()->fetchOne(
            $this->_getReadAdapter()->select()
                ->from($this->getMainTable(), ['is_user_defined'])
                ->where('attribute_id = ?', (int) $object->getId()),
        );
        if ($isUserDefined !== false && !(int) $isUserDefined) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('eav')->__('A system attribute cannot be deleted.'));
        }
        return parent::_beforeDelete($object);
    }

    /**
     * Validate attribute data before save
     * @param TModel $object
     */
    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        $frontendLabel = $object->getFrontendLabel();
        if (is_array($frontendLabel)) {
            if (!isset($frontendLabel[0]) || is_null($frontendLabel[0]) || $frontendLabel[0] == '') {
                Mage::throwException(Mage::helper('eav')->__('Frontend label is not defined'));
            }
            $object->setFrontendLabel($frontendLabel[0])
                   ->setStoreLabels($frontendLabel);
        }

        /**
         * Set default source model.
         */
        if ($object->usesSource() && !$object->getData('source_model')) {
            $object->setSourceModel($object->getDefaultSourceModel());
        }

        return parent::_beforeSave($object);
    }

    /**
     * Save additional attribute data after save attribute
     * @param TModel $object
     */
    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $object): static
    {
        $this->_saveStoreLabels($object)
             ->_saveAdditionalAttributeData($object)
             ->saveInSetIncluding($object)
             ->_saveOption($object);

        return parent::_afterSave($object);
    }

    protected function _saveStoreLabels(Mage_Core_Model_Abstract $object): static
    {
        $storeLabels = $object->getStoreLabels();
        if (is_array($storeLabels)) {
            $adapter = $this->_getWriteAdapter();
            if ($object->getId()) {
                $condition = ['attribute_id =?' => $object->getId()];
                $adapter->delete($this->getTable('eav/attribute_label'), $condition);
            }
            foreach ($storeLabels as $storeId => $label) {
                if ($storeId == 0 || !strlen((string) $label)) {
                    continue;
                }
                $bind = [
                    'attribute_id' => $object->getId(),
                    'store_id'     => $storeId,
                    'value'        => $label,
                ];
                $adapter->insert($this->getTable('eav/attribute_label'), $bind);
            }
        }

        return $this;
    }

    protected function _saveAdditionalAttributeData(Mage_Core_Model_Abstract $object): static
    {
        $additionalTable = $this->getAdditionalAttributeTable((int) $object->getEntityTypeId());
        if ($additionalTable) {
            $adapter    = $this->_getWriteAdapter();
            $data       = $this->_prepareDataForTable($object, $this->getTable($additionalTable));
            $bind       = [':attribute_id' => $object->getId()];
            $select     = $adapter->select()
                ->from($this->getTable($additionalTable), ['attribute_id'])
                ->where('attribute_id = :attribute_id');
            $result     = $adapter->fetchOne($select, $bind);
            if ($result) {
                $where  = ['attribute_id = ?' => $object->getId()];
                $adapter->update($this->getTable($additionalTable), $data, $where);
            } else {
                $adapter->insert($this->getTable($additionalTable), $data);
            }
        }

        return $this;
    }

    /**
     * Put the attribute into its group of its set. With no sort order, it goes after the last attribute of the group.
     *
     * @throws Mage_Core_Exception_Input for a sort order that the column cannot hold
     */
    public function saveInSetIncluding(Mage_Core_Model_Abstract $object): static
    {
        $attributeId = (int) $object->getId();
        $setId       = (int) $object->getAttributeSetId();
        $groupId     = (int) $object->getAttributeGroupId();

        if ($setId && $groupId && $object->getEntityTypeId()) {
            $adapter = $this->_getWriteAdapter();
            $table   = $this->getTable('eav/entity_attribute');

            $sortOrder = ($object->getSortOrder() ?: $this->_getMaxSortOrder($object) + 1);
            if ($sortOrder > Mage_Eav_Model_Entity_Attribute::SORT_ORDER_MAX) {
                throw new Mage_Core_Exception_Input()->addError('sort_order', Mage::helper('eav')->__('The sort order must be from 0 to %d.', Mage_Eav_Model_Entity_Attribute::SORT_ORDER_MAX));
            }
            $data = [
                'entity_type_id'     => $object->getEntityTypeId(),
                'attribute_set_id'   => $setId,
                'attribute_group_id' => $groupId,
                'attribute_id'       => $attributeId,
                'sort_order'         => $sortOrder,
            ];

            $where = [
                'attribute_id =?'     => $attributeId,
                'attribute_set_id =?' => $setId,
            ];

            $adapter->delete($table, $where);
            $adapter->insert($table, $data);
        }

        return $this;
    }

    /**
     *  Save attribute options
     */
    protected function _saveOption(Mage_Core_Model_Abstract $object): static
    {
        $option = $object->getOption();
        if (is_array($option)) {
            $adapter            = $this->_getWriteAdapter();
            $optionTable        = $this->getTable('eav/attribute_option');
            $optionValueTable   = $this->getTable('eav/attribute_option_value');

            $stores = Mage::app()->getStores(true);
            if (isset($option['value'])) {
                $attributeDefaultValue = [];
                $savedOptions = [];
                if (!is_array($object->getDefault())) {
                    $object->setDefault([]);
                }

                // An option ID of another attribute makes a new option, and its delete does nothing
                $ownOptionIds = array_map(intval(...), $adapter->fetchCol(
                    $adapter->select()->from($optionTable, ['option_id'])->where('attribute_id = ?', (int) $object->getId()),
                ));
                foreach ($option['value'] as $optionId => $values) {
                    $intOptionId = in_array((int) $optionId, $ownOptionIds, true) ? (int) $optionId : 0;
                    if (!empty($option['delete'][$optionId])) {
                        if ($intOptionId) {
                            $adapter->delete($optionTable, ['option_id = ?' => $intOptionId]);
                        }
                        continue;
                    }

                    $sortOrder = empty($option['order'][$optionId]) ? 0 : $option['order'][$optionId];
                    if (!$intOptionId) {
                        $data = [
                            'attribute_id'  => $object->getId(),
                            'sort_order'    => $sortOrder,
                        ];
                        $adapter->insert($optionTable, $data);
                        $intOptionId = $adapter->lastInsertId($optionTable);
                    } else {
                        $data  = ['sort_order'    => $sortOrder];
                        $where = ['option_id =?' => $intOptionId];
                        $adapter->update($optionTable, $data, $where);
                    }

                    if (in_array($optionId, $object->getDefault())) {
                        if ($object->getFrontendInput() == 'multiselect') {
                            $attributeDefaultValue[] = $intOptionId;
                        } elseif ($object->getFrontendInput() == 'select') {
                            $attributeDefaultValue = [$intOptionId];
                        }
                    }

                    // Default value
                    if (!isset($values[0])) {
                        Mage::throwException(Mage::helper('eav')->__('Default option value is not defined'));
                    }

                    $adapter->delete($optionValueTable, ['option_id =?' => $intOptionId]);
                    foreach ($stores as $store) {
                        if (isset($values[$store->getId()])
                            && (!empty($values[$store->getId()])
                            || $values[$store->getId()] == '0')
                        ) {
                            $data = [
                                'option_id' => $intOptionId,
                                'store_id'  => $store->getId(),
                                'value'     => $values[$store->getId()],
                            ];
                            $adapter->insert($optionValueTable, $data);
                        }
                    }

                    $savedOptions[$optionId] = [(int) $intOptionId, (string) $values[0]];
                }
                $bind  = ['default_value' => implode(',', $attributeDefaultValue)];
                $where = ['attribute_id =?' => $object->getId()];
                $adapter->update($this->getMainTable(), $bind, $where);
                $this->saveOptionSwatches($option['swatch'] ?? [], $savedOptions);
            }
        }

        return $this;
    }

    /**
     * @param array<int|string, string> $swatches color by option key, empty to remove the swatch
     * @param array<int|string, array{int, string}> $savedOptions option id and admin label by option key
     */
    private function saveOptionSwatches(array $swatches, array $savedOptions): void
    {
        $swatches = array_intersect_key($swatches, $savedOptions);
        if ($swatches === [] || !Mage::helper('core')->isModuleEnabled('Mage_ConfigurableSwatches')) {
            return;
        }

        $adapter = $this->_getWriteAdapter();
        $table = $this->getTable('eav/attribute_option_swatch');
        $swatchHelper = Mage::helper('configurableswatches');
        foreach ($swatches as $key => $swatch) {
            [$optionId, $adminLabel] = $savedOptions[$key];
            if (!$swatch) {
                $adapter->delete($table, ['option_id = ?' => $optionId]);
                continue;
            }
            if (!Mage::helper('core')->isValidHexColor($swatch)) {
                continue;
            }
            $adapter->insertOnDuplicate($table, [
                'option_id' => $optionId,
                'value' => $swatch,
                'filename' => $swatchHelper->getHyphenatedString($adminLabel) . Mage_ConfigurableSwatches_Helper_Productimg::getSwatchFileExt(),
            ]);
        }
        Mage::helper('configurableswatches/productimg')->clearSwatchesCache();
    }

    /**
     * Retrieve attribute id by entity type code and attribute code
     */
    public function getIdByCode(?string $entityType, string $code): ?string
    {
        $adapter = $this->_getReadAdapter();
        $bind    = [
            ':entity_type_code' => $entityType,
            ':attribute_code'   => $code,
        ];
        $select = $adapter->select()
            ->from(['a' => $this->getTable('eav/attribute')], ['a.attribute_id'])
            ->join(
                ['t' => $this->getTable('eav/entity_type')],
                'a.entity_type_id = t.entity_type_id',
                [],
            )
            ->where('t.entity_type_code = :entity_type_code')
            ->where('a.attribute_code = :attribute_code');

        $attributeId = $adapter->fetchOne($select, $bind);
        return $attributeId === null ? null : (string) $attributeId;
    }

    /**
     * Retrieve attribute codes by front-end type
     *
     * @return list<string>
     */
    public function getAttributeCodesByFrontendType(string $frontendType): array
    {
        $adapter = $this->_getReadAdapter();
        $bind    = [':frontend_input' => $frontendType];
        $select  = $adapter->select()
            ->from($this->getTable('eav/attribute'), 'attribute_code')
            ->where('frontend_input = :frontend_input');

        return $adapter->fetchCol($select, $bind);
    }

    /**
     * Returns the column descriptions for a table
     *
     * @return array<string, ColumnDescription>
     */
    public function describeTable(string $table): array
    {
        return $this->_getReadAdapter()->describeTable($table);
    }

    /**
     * Retrieve additional attribute table name for specified entity type
     */
    public function getAdditionalAttributeTable(int $entityTypeId): string
    {
        return Mage::getResourceSingleton('eav/entity_type')->getAdditionalAttributeTable($entityTypeId);
    }

    /**
     * Load additional attribute data.
     * Load label of current active store
     *
     * @param TModel $object
     */
    #[\Override]
    protected function _afterLoad(Mage_Core_Model_Abstract $object): static
    {
        /** @var Mage_Eav_Model_Entity_Type $entityType */
        $entityType = $object->getData('entity_type');
        if ($entityType) {
            $additionalTable = $entityType->getAdditionalAttributeTable();
        } else {
            $additionalTable = $this->getAdditionalAttributeTable((int) $object->getEntityTypeId());
        }

        if ($additionalTable) {
            $adapter = $this->_getReadAdapter();
            $bind    = [':attribute_id' => $object->getId()];
            $select  = $adapter->select()
                ->from($this->getTable($additionalTable))
                ->where('attribute_id = :attribute_id');

            $result = $adapter->fetchRow($select, $bind);
            if ($result) {
                $object->addData($result);
            }
        }

        return $this;
    }

    /**
     * @return array<int|string, ?string> The labels by store ID
     */
    public function getStoreLabelsByAttributeId(int $attributeId): array
    {
        $adapter   = $this->_getReadAdapter();
        $bind      = [':attribute_id' => $attributeId];
        $select    = $adapter->select()
            ->from($this->getTable('eav/attribute_label'), ['store_id', 'value'])
            ->where('attribute_id = :attribute_id');

        return $adapter->fetchPairs($select, $bind);
    }

    /**
     * Load by given attributes ids and return only exist attribute ids
     *
     * @param array<int|string> $attributeIds
     * @return list<int|string>
     */
    public function getValidAttributeIds(array $attributeIds): array
    {
        $adapter   = $this->_getReadAdapter();
        $select    = $adapter->select()
            ->from($this->getMainTable(), ['attribute_id'])
            ->where('attribute_id IN (?)', $attributeIds);

        return $adapter->fetchIds($select);
    }
}
