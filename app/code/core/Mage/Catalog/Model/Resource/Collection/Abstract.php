<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * Catalog EAV collection resource abstract model
 * Implement using different stores for retrieve attribute values
 *
 * @package    Mage_Catalog
 * @template TItem of Mage_Catalog_Model_Abstract = Mage_Catalog_Model_Abstract
 * @extends Mage_Eav_Model_Entity_Collection_Abstract<TItem>
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Catalog_Model_Resource_Collection_Abstract extends Mage_Eav_Model_Entity_Collection_Abstract
{
    /**
     * Current scope (store Id)
     */
    protected ?int $_storeId = null;

    /**
     * Set store scope
     *
     * @param int|string|Mage_Core_Model_Store $store
     * @return $this
     */
    public function setStore(int|string|\Mage_Core_Model_Store|null $store): static
    {
        $this->setStoreId(Mage::app()->getStore($store)->getId());
        return $this;
    }

    /**
     * Set store scope
     *
     * @param int|string|Mage_Core_Model_Store $storeId
     * @return $this
     */
    public function setStoreId(int|Mage_Core_Model_Store|string|null $storeId): static
    {
        if ($storeId instanceof Mage_Core_Model_Store) {
            $storeId = $storeId->getId();
        }
        $this->_storeId = (int) $storeId;
        return $this;
    }

    /**
     * Return current store id
     *
     * @return int
     */
    public function getStoreId(): int|string|null
    {
        if (is_null($this->_storeId)) {
            $this->setStoreId(Mage::app()->getStore()->getId());
        }
        return $this->_storeId;
    }

    /**
     * Retrieve default store id
     */
    public function getDefaultStoreId(): int
    {
        return Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID;
    }

    /**
     * Retrieve attributes load select
     *
     * @param array<int|string|null> $attributeIds the attribute IDs, as the parent method declares them
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _getLoadAttributesSelect(string $table, array $attributeIds = []): Maho\Db\Select
    {
        if (empty($attributeIds)) {
            $attributeIds = $this->_selectAttributes;
        }
        $storeId = $this->getStoreId();

        if ($storeId) {
            $adapter = $this->getConnection();
            $entity  = $this->getEntity();
            $helper = Mage::getResourceHelper('eav');

            // see also Mage_Catalog_Model_Resource_Abstract::getAttributeRawValue()
            $select = $adapter->select()
                ->from(['e' => $entity->getEntityTable()], [])
                ->where('e.entity_id IN (?)', array_keys($this->_itemsById));
            // attr join
            $select->joinInner(
                ['attr' => $table],
                implode(' AND ', [
                    'attr.entity_id = e.entity_id',
                    $adapter->quoteInto('attr.attribute_id IN (?)', $attributeIds),
                    'attr.store_id IN (' . $this->getDefaultStoreId() . ', ' . $storeId . ')',
                    'attr.entity_type_id = ' . $entity->getTypeId(),
                ]),
                [],
            );
            // t_d join
            $select->joinLeft(
                ['t_d' => $table],
                implode(' AND ', [
                    't_d.entity_id = e.entity_id',
                    't_d.attribute_id = attr.attribute_id',
                    't_d.store_id = ' . $this->getDefaultStoreId(),
                ]),
                [],
            );
            // t_s join - for PostgreSQL, we need to wrap non-grouped columns in aggregate functions
            $attributeIdExpr = $helper->wrapForGroupBy($adapter->getCheckSql(
                't_s.attribute_id IS NULL',
                't_d.attribute_id',
                't_s.attribute_id',
            ));
            $select->joinLeft(
                ['t_s' => $table],
                implode(' AND ', [
                    't_s.entity_id = e.entity_id',
                    't_s.attribute_id = attr.attribute_id',
                    't_s.store_id = ' . $storeId,
                ]),
                ['e.entity_id', 'attribute_id' => $attributeIdExpr],
            );
            $select->group('e.entity_id')->group('attr.attribute_id');
        } else {
            $select = parent::_getLoadAttributesSelect($table)
                ->where('store_id = ?', $this->getDefaultStoreId());
        }

        return $select;
    }

    /**
     * @param Maho\Db\Select $select
     * @param string $table
     * @param string|null $type
     */
    #[\Override]
    protected function _addLoadAttributesSelectValues($select, $table, $type): Maho\Db\Select
    {
        $storeId = $this->getStoreId();
        if ($storeId) {
            $helper = Mage::getResourceHelper('eav');
            $adapter = $this->getConnection();

            // For PostgreSQL, we need to wrap non-grouped columns in aggregate functions
            $defaultValue = $helper->wrapForGroupBy($helper->prepareEavAttributeValue('t_d.value', $type));
            $storeValue = $helper->wrapForGroupBy($helper->prepareEavAttributeValue('t_s.value', $type));
            $valueExpr = $helper->wrapForGroupBy($adapter->getCheckSql(
                't_s.value_id IS NULL',
                $helper->prepareEavAttributeValue('t_d.value', $type),
                $helper->prepareEavAttributeValue('t_s.value', $type),
            ));

            $select->columns([
                'default_value' => $defaultValue,
                'store_value'   => $storeValue,
                'value'         => $valueExpr,
            ]);
        } else {
            $select = parent::_addLoadAttributesSelectValues($select, $table, $type);
        }
        return $select;
    }

    /**
     * @param array<string, DbValue> $valueInfo a row of the attribute values select, with the entity ID, the
     *     attribute ID, the value and the store_value of the store, which is null when the store has no value
     * @return $this
     */
    #[\Override]
    protected function _setItemAttributeValue($valueInfo): static
    {
        parent::_setItemAttributeValue($valueInfo);

        if (($valueInfo['store_value'] ?? null) === null) {
            return $this;
        }

        $attributeCode = $this->_getAttributeCodeByValueInfo($valueInfo);

        foreach ($this->_itemsById[$valueInfo[$this->getEntity()->getEntityIdField()]] as $object) {
            $object->setExistsStoreValueFlag($attributeCode);
            // Record the default value for useDefaultValue(), as a load of the model does
            if (($valueInfo['default_value'] ?? null) !== null) {
                $object->setAttributeDefaultValue($attributeCode, $valueInfo['default_value']);
            }
        }

        return $this;
    }

    /**
     * Adding join statement to collection select instance
     *
     * @param string $method
     * @param object $attribute
     * @param string $tableAlias
     * @param list<string> $condition the SQL conditions of the join
     * @param int|string|null $fieldCode
     * @param Maho\Db\Expr|string $fieldAlias
     * @return $this
     */
    #[\Override]
    protected function _joinAttributeToSelect($method, $attribute, $tableAlias, $condition, $fieldCode, $fieldAlias): static
    {
        $storeId = $this->_joinAttributes[$fieldCode]['store_id'] ?? $this->getStoreId();

        $adapter = $this->getConnection();

        if ($storeId != $this->getDefaultStoreId() && !$attribute->isScopeGlobal()) {
            /**
             * Add joining default value for not default store
             * if value for store is null - we use default value
             */
            $defCondition = '(' . implode(') AND (', $condition) . ')';
            $defAlias     = $tableAlias . '_default';
            $defAlias     = $this->getConnection()->getTableName($defAlias);
            $defFieldAlias = str_replace($tableAlias, $defAlias, $fieldAlias);
            $tableAlias   = $this->getConnection()->getTableName($tableAlias);

            $defCondition = str_replace($tableAlias, $defAlias, $defCondition);
            $defCondition .= $adapter->quoteInto(
                ' AND ' . $adapter->quoteColumnAs("$defAlias.store_id", null) . ' = ?',
                $this->getDefaultStoreId(),
            );

            $this->getSelect()->$method(
                [$defAlias => $attribute->getBackend()->getTable()],
                $defCondition,
                [],
            );

            $method = 'joinLeft';
            $fieldAlias = $this->getConnection()->getCheckSql(
                "{$tableAlias}.value_id > 0",
                $fieldAlias,
                $defFieldAlias,
            );
            $this->_joinAttributes[$fieldCode]['condition_alias'] = $fieldAlias;
            $this->_joinAttributes[$fieldCode]['attribute']       = $attribute;
        } else {
            $storeId = $this->getDefaultStoreId();
        }
        $condition[] = $adapter->quoteInto(
            $adapter->quoteColumnAs("$tableAlias.store_id", null) . ' = ?',
            $storeId,
        );
        return parent::_joinAttributeToSelect($method, $attribute, $tableAlias, $condition, $fieldCode, $fieldAlias);
    }
}
