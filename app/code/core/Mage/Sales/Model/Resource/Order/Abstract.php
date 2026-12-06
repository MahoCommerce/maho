<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

/**
 * @phpstan-import-type InsertRow from \Maho\Db\Adapter\AdapterInterface
 */
abstract class Mage_Sales_Model_Resource_Order_Abstract extends Mage_Sales_Model_Resource_Abstract
{
    /**
     * Is grid available
     *
     * @var bool
     */
    protected $_grid                         = false;

    /**
     * Use additional is object new check for this resource
     *
     * @var bool
     */
    #[\Override]
    protected $_useIsObjectNew               = true;

    /**
     * Flag for using of increment id
     *
     * @var bool
     */
    protected $_useIncrementId               = false;

    /**
     * Entity code for increment id (Eav entity code)
     *
     * @var string
     */
    protected $_entityTypeForIncrementId     = '';

    /**
     * Grid virtual columns: each alias maps to the joined table, the join condition and the column
     *
     * @var array<string, array{string, array<string, string>, string|\Maho\Db\Expr}>|null
     */
    protected ?array $_virtualGridColumns = null;

    /**
     * @var list<string>|null
     */
    protected ?array $_gridColumns = null;

    /**
     * @var string
     */
    protected $_eventPrefix                  = 'sales_resource';

    /**
     * @var string
     */
    protected $_eventObject                  = 'resource';

    /**
     * Add new virtual grid column
     *
     * @param array<string, string> $joinCondition Each column of the main table maps to a column of $table
     */
    public function addVirtualGridColumn(string $alias, string $table, array $joinCondition, string|\Maho\Db\Expr $column): static
    {
        $table = $this->getTable($table);

        if (!in_array($alias, $this->getGridColumns())) {
            Mage::throwException(
                Mage::helper('sales')->__('Please specify a valid grid column alias name that exists in grid table.'),
            );
        }

        $this->_virtualGridColumns[$alias] = [
            $table, $joinCondition, $column,
        ];

        return $this;
    }

    /**
     * Retrieve virtual grid columns
     *
     * @return array<string, array{string, array<string, string>, string|\Maho\Db\Expr}>
     */
    public function getVirtualGridColumns(): array
    {
        if ($this->_virtualGridColumns === null) {
            $this->_initVirtualGridColumns();
        }

        return $this->_virtualGridColumns ?? [];
    }

    /**
     * Init virtual grid records for entity
     *
     * @return $this
     */
    protected function _initVirtualGridColumns(): static
    {
        $this->_virtualGridColumns = [];
        if ($this->_eventPrefix && $this->_eventObject) {
            Mage::dispatchEvent($this->_eventPrefix . '_init_virtual_grid_columns', [
                $this->_eventObject => $this,
            ]);
        }
        return $this;
    }

    /**
     * Update records in grid table
     *
     * @param int|string|array<int|string>|null $ids
     */
    public function updateGridRecords(int|string|array|null $ids): static
    {
        if ($this->_grid) {
            if (!is_array($ids)) {
                $ids = $ids === null ? [] : [$ids];
            }

            if ($this->_eventPrefix && $this->_eventObject) {
                $proxy = new \Maho\DataObject();
                $proxy->setIds($ids)
                    ->setData($this->_eventObject, $this);

                Mage::dispatchEvent($this->_eventPrefix . '_update_grid_records', ['proxy' => $proxy]);
                $ids = $proxy->getIds();
            }

            if (empty($ids)) { // If nothing to update
                return $this;
            }
            $columnsToSelect = [];
            $table = $this->getGridTable();
            $select = $this->getUpdateGridRecordsSelect($ids, $columnsToSelect);
            $this->_getWriteAdapter()->query($select->insertFromSelect($table, $columnsToSelect, true));
        }

        return $this;
    }

    /**
     * Retrieve update grid records select
     *
     * @param array<int|string> $ids
     * @param array<int, string> $flatColumnsToSelect
     * @param list<string>|null $gridColumns
     */
    public function getUpdateGridRecordsSelect(array $ids, array &$flatColumnsToSelect, ?array $gridColumns = null): Maho\Db\Select
    {
        $flatColumns = array_keys($this->_getReadAdapter()
            ->describeTable(
                $this->getMainTable(),
            ));

        $gridColumns ??= $this->getGridColumns();

        $flatColumnsToSelect = array_intersect($flatColumns, $gridColumns);

        $select = $this->_getWriteAdapter()->select()
                ->from(['main_table' => $this->getMainTable()], $flatColumnsToSelect)
                ->where('main_table.' . $this->getIdFieldName() . ' IN(?)', $ids);

        $this->joinVirtualGridColumnsToSelect('main_table', $select, $flatColumnsToSelect);

        return $select;
    }

    /**
     * Join virtual grid columns to select
     *
     * @param array<int, string> $columnsToSelect
     */
    public function joinVirtualGridColumnsToSelect(string $mainTableAlias, \Maho\Db\Select $select, array &$columnsToSelect): static
    {
        $adapter = $this->_getWriteAdapter();
        foreach ($this->getVirtualGridColumns() as $alias => $expression) {
            [$table, $joinCondition, $column] = $expression;
            $tableAlias = 'table_' . $alias;

            $joinConditionExpr = [];
            foreach ($joinCondition as $fkField => $pkField) {
                $pkField = $adapter->quoteIdentifier(
                    $tableAlias . '.' . $pkField,
                );
                $fkField = $adapter->quoteIdentifier(
                    $mainTableAlias . '.' . $fkField,
                );
                $joinConditionExpr[] = $fkField . '=' . $pkField;
            }

            $select->joinLeft(
                [$tableAlias => $table],
                implode(' AND ', $joinConditionExpr),
                [$alias => str_replace('{{table}}', $tableAlias, (string) $column)],
            );

            $columnsToSelect[] = $alias;
        }

        return $this;
    }

    /**
     * Retrieve list of grid columns
     *
     * @return list<string>
     */
    public function getGridColumns(): array
    {
        if ($this->_gridColumns === null) {
            if ($this->_grid) {
                $this->_gridColumns = array_keys(
                    $this->_getReadAdapter()->describeTable($this->getGridTable()),
                );
            } else {
                $this->_gridColumns = [];
            }
        }

        return $this->_gridColumns;
    }

    /**
     * Retrieve grid table
     *
     * @return string|false
     */
    public function getGridTable()
    {
        if ($this->_grid) {
            return $this->getTable($this->_mainTable . '_grid');
        }
        return false;
    }

    /**
     * Before save object attribute
     *
     * @param array<string> $attribute
     */
    protected function _beforeSaveAttribute(Mage_Core_Model_Abstract $object, array $attribute): static
    {
        if ($this->_eventObject && $this->_eventPrefix) {
            Mage::dispatchEvent($this->_eventPrefix . '_save_attribute_before', [
                $this->_eventObject => $this,
                'object' => $object,
                'attribute' => $attribute,
            ]);
        }
        return $this;
    }

    /**
     * After save object attribute
     *
     * @param array<string> $attribute
     */
    protected function _afterSaveAttribute(Mage_Core_Model_Abstract $object, array $attribute): static
    {
        if ($this->_eventObject && $this->_eventPrefix) {
            Mage::dispatchEvent($this->_eventPrefix . '_save_attribute_after', [
                $this->_eventObject => $this,
                'object' => $object,
                'attribute' => $attribute,
            ]);
        }
        return $this;
    }

    /**
     * Perform actions after object save
     *
     * @param string|string[]|Mage_Eav_Model_Entity_Attribute_Abstract $attribute
     * @return $this
     */
    public function saveAttribute(Mage_Core_Model_Abstract $object, Mage_Eav_Model_Entity_Attribute_Abstract|array|string $attribute): static
    {
        if ($attribute instanceof Mage_Eav_Model_Entity_Attribute_Abstract) {
            $attribute = $attribute->getAttributeCode();
        }

        if (is_string($attribute)) {
            $attribute = [$attribute];
        }

        if (is_array($attribute) && !empty($attribute)) {
            $this->beginTransaction();
            try {
                $this->_beforeSaveAttribute($object, $attribute);
                $data = new \Maho\DataObject();
                foreach ($attribute as $code) {
                    $data->setData($code, $object->getData($code));
                }

                $updateArray = $this->_prepareDataForTable($data, $this->getMainTable());
                $this->_postSaveFieldsUpdate($object, $updateArray);
                if (!$object->getForceUpdateGridRecords()
                    && count(array_intersect($this->getGridColumns(), $attribute)) > 0
                ) {
                    $this->updateGridRecords($object->getId());
                }
                $this->_afterSaveAttribute($object, $attribute);
                $this->commit();
            } catch (Exception $e) {
                $this->rollBack();
                throw $e;
            }
        }

        return $this;
    }

    /**
     * Perform actions before object save
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object)
    {
        if ($this->_useIncrementId && !$object->getIncrementId()) {
            /** @var Mage_Eav_Model_Entity_Type $entityType */
            $entityType = Mage::getSingleton('eav/config')->getEntityType($this->_entityTypeForIncrementId);
            $object->setIncrementId($entityType->fetchNewIncrementId($object->getStoreId()));
        }
        parent::_beforeSave($object);
        return $this;
    }

    /**
     * Update field in table if model have been already saved
     *
     * @param InsertRow $data
     */
    protected function _postSaveFieldsUpdate(Mage_Core_Model_Abstract $object, array $data): static
    {
        if ($object->getId() && !empty($data)) {
            $table = $this->getMainTable();
            $this->_getWriteAdapter()->update(
                $table,
                $data,
                [$this->getIdFieldName() . '=?' => (int) $object->getId()],
            );
            $object->addData($data);
        }

        return $this;
    }

    /**
     * Set main resource table
     *
     * @return $this
     */
    public function setMainTable(string $table): static
    {
        $this->_mainTable = $table;
        return $this;
    }

    /**
     * Save object data
     *
     * @return $this
     */
    #[\Override]
    public function save(Mage_Core_Model_Abstract $object): static
    {
        if (!$object->getForceObjectSave()) {
            parent::save($object);
        }

        return $this;
    }

    /**
     * Update grid table on entity update
     *
     * @param string $field
     * @param int $entityId
     * @return $this
     */
    public function updateOnRelatedRecordChanged($field, $entityId): static
    {
        $adapter = $this->_getWriteAdapter();
        $column = [];
        $select = $adapter->select()
            ->from(['main_table' => $this->getMainTable()], $column)
            ->where('main_table.' . $field . ' = ?', $entityId);
        $this->joinVirtualGridColumnsToSelect('main_table', $select, $column);
        $fieldsToUpdate = $adapter->fetchRow($select);
        if ($fieldsToUpdate) {
            $adapter->update(
                $this->getGridTable(),
                $fieldsToUpdate,
                $adapter->quoteInto($this->getGridTable() . '.' . $field . ' = ?', $entityId),
            );
        }
        return $this;
    }
}
