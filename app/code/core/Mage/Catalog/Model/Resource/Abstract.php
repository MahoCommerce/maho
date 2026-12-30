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
 * @template TModel of Mage_Catalog_Model_Abstract = Mage_Catalog_Model_Abstract
 * @extends Mage_Eav_Model_Entity_Abstract<TModel>
 */
abstract class Mage_Catalog_Model_Resource_Abstract extends Mage_Eav_Model_Entity_Abstract
{
    /**
     * The first value row that the load reads for each attribute, by attribute ID. A later row of the same
     * attribute is the store view value, and the first row is the default value.
     *
     * @var array<int, array<string, DbValue>>
     */
    protected array $_attributes   = [];

    /**
     * Redeclare attribute model
     */
    #[\Override]
    protected function _getDefaultAttributeModel(): string
    {
        return 'catalog/resource_eav_attribute';
    }

    public function getDefaultStoreId(): int
    {
        return Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID;
    }

    /**
     * Check whether the attribute is Applicable to the object
     */
    #[\Override]
    protected function _isApplicableAttribute(Maho\DataObject $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute): bool
    {
        $applyTo = $attribute->getApplyTo();
        return count($applyTo) === 0 || in_array($object->getTypeId(), $applyTo);
    }

    /**
     * Check whether attribute instance (attribute, backend, frontend or source) has method and applicable
     *
     * @param list<TModel> $args array of arguments
     */
    #[\Override]
    protected function _isCallableAttributeInstance(Mage_Eav_Model_Entity_Attribute_Abstract|Mage_Eav_Model_Entity_Attribute_Backend_Abstract|Mage_Eav_Model_Entity_Attribute_Frontend_Abstract|Mage_Eav_Model_Entity_Attribute_Source_Abstract $instance, string $method, array $args): bool
    {
        if ($instance instanceof Mage_Eav_Model_Entity_Attribute_Backend_Abstract
            && ($method === 'beforeSave' || $method === 'afterSave')
        ) {
            $attributeCode = $instance->getAttribute()->getAttributeCode();
            if (isset($args[0]) && $args[0] instanceof \Maho\DataObject && $this->isUseDefaultValue($args[0], $attributeCode)) {
                return false;
            }
        }

        return parent::_isCallableAttributeInstance($instance, $method, $args);
    }

    /**
     * Retrieve select object for loading entity attributes values
     * Join attribute store value
     */
    #[\Override]
    protected function _getLoadAttributesSelect(Maho\DataObject $object, string $table): Maho\Db\Select
    {
        /**
         * This condition is applicable for all cases when we was work in not single
         * store mode, customize some value per specific store view and than back
         * to single store mode. We should load correct values
         */
        if (Mage::app()->isSingleStoreMode()) {
            $storeId = (int) Mage::app()->getStore(true)->getId();
        } else {
            $storeId = (int) $object->getStoreId();
        }

        $setId  = $object->getAttributeSetId();
        $storeIds = [$this->getDefaultStoreId()];
        if ($storeId !== $this->getDefaultStoreId()) {
            $storeIds[] = $storeId;
        }

        $select = $this->_getReadAdapter()->select()
            ->from(['attr_table' => $table], [])
            ->where("attr_table.{$this->getEntityIdField()} = ?", $object->getId())
            ->where('attr_table.store_id IN (?)', $storeIds);
        if (count($storeIds) > 1) {
            $select->order('attr_table.store_id ASC');
        }
        if ($setId) {
            $select->join(
                ['set_table' => $this->getTable('eav/entity_attribute')],
                $this->_getReadAdapter()->quoteInto('attr_table.attribute_id = set_table.attribute_id'
                . ' AND set_table.attribute_set_id = ?', $setId),
                [],
            );
        }
        return $select;
    }

    /**
     * Adds Columns prepared for union
     */
    #[\Override]
    protected function _addLoadAttributesSelectFields(Maho\Db\Select $select, string $table, ?string $type): Maho\Db\Select
    {
        $helper = Mage::getResourceHelper('catalog');
        $select->columns(
            $helper->attributeSelectFields('attr_table', $type),
        );
        return $select;
    }

    /**
     * Prepare select object for loading entity attributes values
     */
    #[\Override]
    protected function _prepareLoadSelect(array $selects): Maho\Db\Select
    {
        $select = parent::_prepareLoadSelect($selects);
        $select->order('store_id');
        return $select;
    }

    /**
     * Initialize attribute value for object
     *
     * @param TModel $object
     * @param array<string, DbValue> $valueRow
     */
    #[\Override]
    protected function _setAttributeValue(Maho\DataObject $object, array $valueRow): static
    {
        $attributeId = (int) $valueRow['attribute_id'];
        $attribute = $this->getAttribute($attributeId);
        if ($attribute) {
            $attributeCode = $attribute->getAttributeCode();
            $isDefaultStore = $valueRow['store_id'] == $this->getDefaultStoreId();
            if (isset($this->_attributes[$attributeId])) {
                if ($isDefaultStore) {
                    $object->setAttributeDefaultValue($attributeCode, $valueRow['value']);
                } else {
                    $object->setAttributeDefaultValue(
                        $attributeCode,
                        $this->_attributes[$attributeId]['value'],
                    );
                }
            } else {
                $this->_attributes[$attributeId] = $valueRow;
            }

            $value   = $valueRow['value'];
            $valueId = $valueRow['value_id'];

            $object->setData($attributeCode, $value);
            if (!$isDefaultStore) {
                $object->setExistsStoreValueFlag($attributeCode);
            }
            $attribute->getBackend()->setEntityValueId($object, (int) $valueId);
        }

        return $this;
    }

    /**
     * Insert or Update attribute data
     *
     * @param Mage_Eav_Model_Entity_Attribute_Abstract|Mage_Catalog_Model_Resource_Eav_Attribute $attribute
     * @throws \InvalidArgumentException
     */
    protected function _saveAttributeValue(Mage_Catalog_Model_Abstract|\Maho\DataObject $object, \Mage_Eav_Model_Entity_Attribute_Abstract|false $attribute, mixed $value): static
    {
        if (!$attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute) {
            throw new \InvalidArgumentException('A catalog entity saves only attributes of the type Mage_Catalog_Model_Resource_Eav_Attribute.');
        }
        $write   = $this->_getWriteAdapter();
        $storeId = (int) Mage::app()->getStore($object->getStoreId())->getId();
        $table   = $attribute->getBackend()->getTable();

        /**
         * If we work in single store mode all values should be saved just
         * for default store id
         * In this case we clear all not default values
         */
        if (Mage::app()->isSingleStoreMode()) {
            $storeId = $this->getDefaultStoreId();
            $write->delete($table, [
                'attribute_id = ?' => $attribute->getAttributeId(),
                'entity_id = ?'    => $object->getEntityId(),
                'store_id <> ?'    => $storeId,
            ]);
        }

        $data = new \Maho\DataObject([
            'entity_type_id'    => $attribute->getEntityTypeId(),
            'attribute_id'      => $attribute->getAttributeId(),
            'store_id'          => $storeId,
            'entity_id'         => $object->getEntityId(),
            'value'             => $this->_prepareValueForSave($value, $attribute),
        ]);
        $bind = $this->_prepareDataForTable($data, $table);

        if ($attribute->isScopeStore()) {
            /**
             * Update attribute value for store
             */
            $this->_attributeValuesToSave[$table][] = $bind;
            $this->_markStoreValueOwn($object, $attribute, $storeId);
        } elseif ($attribute->isScopeWebsite() && $storeId !== $this->getDefaultStoreId()) {
            /**
             * Update attribute value for website
             */
            $storeIds = Mage::app()->getStore($storeId)->getWebsite()->getStoreIds();
            foreach ($storeIds as $websiteStoreId) {
                $bind['store_id'] = (int) $websiteStoreId;
                $this->_attributeValuesToSave[$table][] = $bind;
            }
            $this->_markStoreValueOwn($object, $attribute, $storeId);
        } else {
            /**
             * Update global attribute value
             */
            $bind['store_id'] = $this->getDefaultStoreId();
            $this->_attributeValuesToSave[$table][] = $bind;
        }

        return $this;
    }

    /**
     * A value just written for a store is the store's own from now on, without a reload in between:
     * whatever reads it later in the same request must not derive it again.
     */
    protected function _markStoreValueOwn(\Maho\DataObject $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute, int $storeId): void
    {
        if ($object instanceof Mage_Catalog_Model_Abstract && $storeId !== $this->getDefaultStoreId()) {
            $this->_recordDefaultValue($object, $attribute->getAttributeCode());
            $object->setExistsStoreValueFlag($attribute->getAttributeCode());
        }
    }

    /**
     * Record the default value of $code for useDefaultValue(), before a save changes the store value flag: the
     * original data keeps the old store view value after the save.
     */
    protected function _recordDefaultValue(Mage_Catalog_Model_Abstract $object, string $code): void
    {
        $object->setAttributeDefaultValue($code, $object->getInheritedValue($code));
    }

    /**
     * Insert entity attribute value
     */
    #[\Override]
    protected function _insertAttribute(Maho\DataObject $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute, mixed $value): static
    {
        /**
         * save required attributes in global scope every time if store id different from default
         */
        $storeId = (int) Mage::app()->getStore($object->getStoreId())->getId();
        if ($attribute->getIsRequired() && $this->getDefaultStoreId() !== $storeId) {
            $table = $attribute->getBackend()->getTable();

            $select = $this->_getReadAdapter()->select()
                ->from($table)
                ->where('entity_type_id = ?', $attribute->getEntityTypeId())
                ->where('attribute_id = ?', $attribute->getAttributeId())
                ->where('store_id = ?', $this->getDefaultStoreId())
                ->where('entity_id = ?', $object->getEntityId());
            $row = $this->_getReadAdapter()->fetchOne($select);

            if (!$row) {
                $defaultValue = $this->_prepareValueForSave($value, $attribute);
                $data  = new \Maho\DataObject([
                    'entity_type_id'    => $attribute->getEntityTypeId(),
                    'attribute_id'      => $attribute->getAttributeId(),
                    'store_id'          => $this->getDefaultStoreId(),
                    'entity_id'         => $object->getEntityId(),
                    'value'             => $defaultValue,
                ]);
                $bind  = $this->_prepareDataForTable($data, $table);
                $this->_getWriteAdapter()->insertOnDuplicate($table, $bind, ['value']);
                if ($object instanceof Mage_Catalog_Model_Abstract) {
                    $object->setAttributeDefaultValue($attribute->getAttributeCode(), $defaultValue);
                }
            }
        }

        return $this->_saveAttributeValue($object, $attribute, $value);
    }

    /**
     * Update entity attribute value
     */
    #[\Override]
    protected function _updateAttribute(Maho\DataObject $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute, ?int $valueId, mixed $value): static
    {
        return $this->_saveAttributeValue($object, $attribute, $value);
    }

    /**
     * Update attribute value for specific store
     */
    protected function _updateAttributeForStore(Mage_Catalog_Model_Abstract $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute, mixed $value, int $storeId): static
    {
        $adapter = $this->_getWriteAdapter();
        $table   = $attribute->getBackend()->getTable();
        $entityIdField = $attribute->getBackend()->getEntityIdField();
        $select  = $adapter->select()
            ->from($table, 'value_id')
            ->where('entity_type_id = :entity_type_id')
            ->where("$entityIdField = :entity_field_id")
            ->where('store_id = :store_id')
            ->where('attribute_id = :attribute_id');
        $bind = [
            'entity_type_id'  => $object->getEntityTypeId(),
            'entity_field_id' => $object->getId(),
            'store_id'        => $storeId,
            'attribute_id'    => $attribute->getId(),
        ];
        $valueId = $adapter->fetchOne($select, $bind);
        /**
         * When value for store exist
         */
        if ($valueId) {
            $bind  = ['value' => $this->_prepareValueForSave($value, $attribute)];
            $where = ['value_id = ?' => (int) $valueId];

            $adapter->update($table, $bind, $where);
        } else {
            $bind  = [
                'entity_field_id'   => (int) $object->getId(),
                'entity_type_id'    => (int) $object->getEntityTypeId(),
                'attribute_id'      => (int) $attribute->getId(),
                'value'             => $this->_prepareValueForSave($value, $attribute),
                'store_id'          => $storeId,
            ];

            $adapter->insert($table, $bind);
        }

        return $this;
    }

    /**
     * Delete entity attribute values
     *
     * @param list<array{attribute_id: int, value_id: ?int}> $info
     */
    #[\Override]
    protected function _deleteAttributes(Maho\DataObject $object, string $table, array $info): static
    {
        $adapter            = $this->_getWriteAdapter();
        $entityIdField      = $this->getEntityIdField();
        $globalValues       = [];
        $websiteAttributes  = [];
        $storeAttributes    = [];

        /**
         * Separate attributes by scope
         */
        foreach ($info as $itemData) {
            $attribute = $this->getAttribute($itemData['attribute_id']);
            if (!$attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute || $attribute->isScopeGlobal()) {
                $globalValues[] = (int) $itemData['value_id'];
                continue;
            }
            if ($attribute->isScopeStore()) {
                $storeAttributes[] = (int) $itemData['attribute_id'];
            } else {
                $websiteAttributes[] = (int) $itemData['attribute_id'];
            }
            if ($object instanceof Mage_Catalog_Model_Abstract) {
                $this->_recordDefaultValue($object, $attribute->getAttributeCode());
                $object->unsExistsStoreValueFlag($attribute->getAttributeCode());
            }
        }

        /**
         * Delete global scope attributes
         */
        if ($globalValues !== []) {
            $adapter->delete($table, ['value_id IN (?)' => $globalValues]);
        }

        $condition = [
            $entityIdField . ' = ?' => $object->getId(),
            'entity_type_id = ?'  => $object->getEntityTypeId(),
        ];

        /**
         * Delete website scope attributes
         */
        if ($websiteAttributes !== []) {
            $storeIds = $object->getWebsiteStoreIds();
            if (!empty($storeIds)) {
                $delCondition = $condition;
                $delCondition['attribute_id IN(?)'] = $websiteAttributes;
                $delCondition['store_id IN(?)'] = $storeIds;

                $adapter->delete($table, $delCondition);
            }
        }

        /**
         * Delete store scope attributes
         */
        if ($storeAttributes !== []) {
            $delCondition = $condition;
            $delCondition['attribute_id IN(?)'] = $storeAttributes;
            $delCondition['store_id = ?']       = (int) $object->getStoreId();

            $adapter->delete($table, $delCondition);
        }

        return $this;
    }

    /**
     * Check if the store view of $object uses the default value of the attribute $code. Code that predates
     * Mage_Catalog_Model_Abstract::useDefaultValue() sets the value to false for this.
     */
    protected function isUseDefaultValue(\Maho\DataObject $object, string $code): bool
    {
        return $object->getData($code) === false
            || ($object instanceof Mage_Catalog_Model_Abstract && $object->usesDefaultValue($code));
    }

    /**
     * The save deletes the store view value of an attribute on the default value. It keeps every other value, an
     * empty one included.
     */
    #[\Override]
    protected function _isAttributeValueDeleted(\Maho\DataObject $object, Mage_Eav_Model_Entity_Attribute_Abstract $attribute, mixed $value): bool
    {
        return $this->isUseDefaultValue($object, (string) $attribute->getAttributeCode());
    }

    /**
     * Retrieve Object instance with original data
     */
    #[\Override]
    protected function _getOrigObject(Mage_Core_Model_Abstract $object): Mage_Core_Model_Abstract
    {
        $className  = $object::class;
        $origObject = new $className();
        $origObject->setData([]);
        $origObject->setStoreId($object->getStoreId());
        $this->load($origObject, $object->getData($this->getEntityIdField()));

        return $origObject;
    }

    /**
     * Validate attribute values, excusing store-scope attributes set to use the default value.
     *
     * In a store view, a required attribute on the default value is not missing: the default scope holds its
     * value (not verified here).
     *
     * @param TModel $object
     * @return array<string, true|string>|true
     */
    #[\Override]
    public function validate(Maho\DataObject $object): array|true
    {
        $result = parent::validate($object);
        if ($result === true || (int) $object->getStoreId() === Mage_Core_Model_App::ADMIN_STORE_ID) {
            return $result;
        }

        foreach (array_keys($result) as $code) {
            if ($this->isUseDefaultValue($object, (string) $code)) {
                unset($result[$code]);
            }
        }

        return $result === [] ? true : $result;
    }

    /**
     * Return if attribute exists in original data array.
     * Checks also attribute's store scope:
     * We should insert on duplicate key update values if we unchecked 'STORE VIEW' checkbox in store view.
     *
     * @param mixed $value New value of the attribute.
     */
    #[\Override]
    protected function _canUpdateAttribute(
        Mage_Eav_Model_Entity_Attribute_Abstract $attribute,
        mixed $value,
        array &$origData,
    ): bool {
        $result = parent::_canUpdateAttribute($attribute, $value, $origData);
        if ($result
            && $attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute
            && ($attribute->isScopeStore() || $attribute->isScopeWebsite())
            && $value == $origData[$attribute->getAttributeCode()]
            && isset($origData['store_id']) && $origData['store_id'] != $this->getDefaultStoreId()
        ) {
            return false;
        }

        return $result;
    }

    #[\Override]
    protected function _prepareValueForSave(mixed $value, Mage_Eav_Model_Entity_Attribute_Abstract $attribute): mixed
    {
        $type = $attribute->getBackendType();
        if (($type === 'int' || $type === 'decimal' || $type === 'datetime') && is_string($value) && mb_trim($value) === '') {
            $value = null;
        }

        return parent::_prepareValueForSave($value, $attribute);
    }

    /**
     * Retrieve attribute's raw value from DB.
     *
     * @param int|string|list<int|string> $attribute attribute's ids or codes
     * @return string|int|float|null|array<string, DbValue>|false the value, the values by attribute code when $attribute
     *     has more than one attribute, or false when the entity has no value
     */
    public function getAttributeRawValue(int|string|null $entityId, array|int|string|null $attribute, int|Mage_Core_Model_Store|null $store): array|string|int|float|false|null
    {
        if (!$entityId || empty($attribute)) {
            return false;
        }

        $returnArray = false;
        $entityId = (int) $entityId;

        if (!is_array($attribute)) {
            $attribute = [$attribute];
        } elseif (count($attribute) > 1) {
            $returnArray = true;
        }

        $attributesData   = [];
        $staticAttributes = [];
        $typedAttributes  = [];
        $staticTable      = null;
        $adapter          = $this->_getReadAdapter();
        $getPerStore      = false;

        foreach ($attribute as $_attribute) {
            $_attribute = $this->getAttribute($_attribute);
            if (!$_attribute) {
                continue;
            }
            $attributeCode = $_attribute->getAttributeCode();
            $attrTable     = $_attribute->getBackend()->getTable();
            $isStatic      = $_attribute->getBackend()->isStatic();

            if (!$getPerStore && $_attribute->getIsGlobal() != Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL) {
                $getPerStore = true;
            }

            if ($isStatic) {
                $staticAttributes[] = $attributeCode;
                $staticTable = $attrTable;
            } else {
                /**
                 * That structure needed to avoid farther sql joins for getting attribute's code by id
                 */
                $typedAttributes[$attrTable][$_attribute->getId()] = $attributeCode;
            }
        }

        /**
         * Collecting static attributes
         */
        if ($staticAttributes !== []) {
            $select = $adapter->select()->from($staticTable, $staticAttributes)
                ->where($this->getEntityIdField() . ' = :entity_id');
            $attributesData = $adapter->fetchRow($select, ['entity_id' => $entityId]) ?: [];
        }

        /**
         * Collecting typed attributes, performing separate SQL query for each attribute type table
         */
        if ($typedAttributes !== []) {
            if ($store instanceof Mage_Core_Model_Store) {
                $store = $store->getId();
            }

            $store = (int) $store;

            $helper = Mage::getResourceHelper('eav');

            foreach ($typedAttributes as $table => $attributes) {
                // see also Mage_Catalog_Model_Resource_Collection_Abstract::_getLoadAttributesSelect()
                if ($getPerStore && $store !== $this->getDefaultStoreId()) {
                    $select = $adapter->select()
                        ->from(['e' => $this->getEntityTable()], [])
                        ->where('e.entity_id = ?', $entityId);
                    // attr join
                    $select->joinInner(
                        ['attr' => $table],
                        implode(' AND ', [
                            'attr.entity_id = e.entity_id',
                            $adapter->quoteInto('attr.attribute_id IN (?)', array_keys($attributes)),
                            'attr.store_id IN (' . $this->getDefaultStoreId() . ', ' . $store . ')',
                            'attr.entity_type_id = ' . $this->getTypeId(),
                        ]),
                        [],
                    );
                    // default_value join
                    $select->joinLeft(
                        ['default_value' => $table],
                        implode(' AND ', [
                            'default_value.entity_id = e.entity_id',
                            'default_value.attribute_id = attr.attribute_id',
                            'default_value.store_id = ' . $this->getDefaultStoreId(),
                        ]),
                        [],
                    );
                    // store_value join - for PostgreSQL, wrap non-grouped columns in aggregate functions
                    $valueExpr = $helper->wrapForGroupBy($adapter->getCheckSql(
                        'store_value.attribute_id IS NULL',
                        'default_value.value',
                        'store_value.value',
                    ));
                    $attributeIdExpr = $helper->wrapForGroupBy($adapter->getCheckSql(
                        'store_value.attribute_id IS NULL',
                        'default_value.attribute_id',
                        'store_value.attribute_id',
                    ));
                    $select->joinLeft(
                        ['store_value' => $table],
                        implode(' AND ', [
                            'store_value.entity_id = e.entity_id',
                            'store_value.attribute_id = attr.attribute_id',
                            'store_value.store_id = ' . $store,
                        ]),
                        ['attribute_id' => $attributeIdExpr, 'attr_value' => $valueExpr],
                    );
                    $select->group('attr.attribute_id');
                } else {
                    $select = $adapter->select()
                        ->from(['default_value' => $table], ['attribute_id', 'attr_value' => 'value'])
                        ->where('default_value.entity_id = ?', $entityId)
                        ->where('default_value.attribute_id IN (?)', array_keys($attributes))
                        ->where('default_value.store_id = ?', $this->getDefaultStoreId())
                        ->where('default_value.entity_type_id = ?', $this->getTypeId());
                }

                $result = $adapter->fetchPairs($select);
                foreach ($result as $attrId => $value) {
                    if (!empty($attrId)) {
                        $attrCode = $typedAttributes[$table][$attrId];
                        $attributesData[$attrCode] = $value;
                    }
                }
            }
        }

        if (count($attributesData) === 1 && !$returnArray) {
            return reset($attributesData);
        }

        return $attributesData ?: false;
    }

    /**
     * Retrieve attribute's raw value from DB using its source model if available.
     *
     * @param int|string|list<int|string> $attribute attribute's ids or codes
     * @return string|int|float|null|list<string>|array<string, DbValue|list<string>|false>|false the value or the option text,
     *     the values by attribute code when $attribute has more than one attribute, or false when the entity has
     *     no value or the source has no option for the value
     */
    public function getAttributeRawText(int $entityId, array|int|string $attribute, Mage_Core_Model_Store|int $store): array|string|int|float|false|null
    {
        if (!$entityId || empty($attribute)) {
            return false;
        }

        if ($store instanceof Mage_Core_Model_Store) {
            $store = $store->getId();
        }

        $store = (int) $store;
        $attribute = is_array($attribute) ? $attribute : [$attribute];
        $value = $this->getAttributeRawValue($entityId, $attribute, $store);

        if (!$value) {
            return false;
        }

        // Ensure we have an associative array of attribute => values
        $values = is_array($value) ? $value : array_combine($attribute, [$value]);

        foreach ($values as $_attribute => &$optionText) {
            $_attribute = (clone $this->getAttribute($_attribute))->setStoreId($store);
            if ($_attribute->getSourceModel() || $_attribute->getFrontendInput() === 'select' || $_attribute->getFrontendInput() === 'multiselect') {
                $optionText = $_attribute->getSource()->getOptionText($optionText);
            }
        }

        return count($values) === 1 ? reset($values) : $values;
    }

    /**
     * Reset firstly loaded attributes
     */
    #[\Override]
    public function load(\Mage_Core_Model_Abstract $object, string|int|null $entityId, ?array $attributes = []): static
    {
        $this->_attributes = [];
        return parent::load($object, $entityId, $attributes);
    }

    /**
     * Mark each attribute that the store view of $model inherits with useDefaultValue(), as the "Use Default"
     * checkboxes of the admin forms do. Call it before the save.
     *
     * A model that is loaded for a store view holds the default value of each inherited attribute, and a save writes
     * every value that is not empty as a store view value. An attribute is written when the store view has its own
     * value, when $requestedValues names it, or when its value changed after the load.
     *
     * @param array<string, mixed> $loadedData the model data after the load
     * @param array<string, mixed> $requestedValues the values that the caller writes, by attribute code
     */
    public function keepInheritedValues(Mage_Catalog_Model_Abstract $model, array $loadedData, array $requestedValues = []): void
    {
        $storeId = (int) $model->getStoreId();
        if ($storeId === Mage_Core_Model_App::ADMIN_STORE_ID) {
            return;
        }

        /** @var array<string, Mage_Catalog_Model_Resource_Eav_Attribute> $candidates */
        $candidates = [];
        foreach ($this->getAttributesByCode() as $code => $attribute) {
            $code = (string) $code;
            if (!$attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute
                || $attribute->isScopeGlobal()
                || $attribute->getBackend()->isStatic()
                || $model->getExistsStoreValueFlag($code)
                || array_key_exists($code, $requestedValues)
            ) {
                continue;
            }
            $value = $model->getData($code);
            if ($value !== ($loadedData[$code] ?? null)) {
                continue;
            }
            // Most array values are not EAV value rows: the tier and group price
            // backends save them to their own tables, and read `false` as "delete
            // all the rows of the website". The sort-by backend is different: it
            // loads a value row as an array and writes it back as a string.
            if (is_array($value) && !$attribute->getBackend() instanceof Mage_Catalog_Model_Category_Attribute_Backend_Sortby) {
                continue;
            }
            $candidates[$code] = $attribute;
        }

        $websiteValues = $this->otherWebsiteStoreValues($model, $storeId, array_filter(
            $candidates,
            static fn(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): bool => $attribute->isScopeWebsite(),
        ));

        foreach (array_keys($candidates) as $code) {
            if (array_key_exists($code, $websiteValues)) {
                // "Use the default value" on a website attribute deletes the rows of all
                // the store views of the website. Another store view of the website has a
                // value, so the save writes that website value instead.
                $model->setData($code, $websiteValues[$code]);
                continue;
            }
            $model->useDefaultValue($code);
        }
    }

    /**
     * Values that the other store views of the same website have for website-scope
     * attributes, keyed by attribute code (the first store view wins).
     *
     * @param array<string, Mage_Catalog_Model_Resource_Eav_Attribute> $attributes
     * @return array<string, mixed>
     */
    private function otherWebsiteStoreValues(Mage_Catalog_Model_Abstract $model, int $storeId, array $attributes): array
    {
        if ($attributes === []) {
            return [];
        }
        $storeIds = array_values(array_diff(
            array_map(intval(...), $model->getWebsiteStoreIds()),
            [$storeId, Mage_Core_Model_App::ADMIN_STORE_ID],
        ));
        if ($storeIds === []) {
            return [];
        }

        $byTable = [];
        foreach ($attributes as $code => $attribute) {
            $byTable[$attribute->getBackend()->getTable()][(int) $attribute->getId()] = $code;
        }

        $adapter = $this->_getReadAdapter();
        $values = [];
        foreach ($byTable as $table => $codesById) {
            $select = $adapter->select()
                ->from($table, ['attribute_id', 'value'])
                ->where('entity_id = ?', (int) $model->getId())
                ->where('attribute_id IN (?)', array_keys($codesById))
                ->where('store_id IN (?)', $storeIds)
                ->order('store_id ASC');
            foreach ($adapter->fetchAll($select) as $row) {
                $code = $codesById[(int) $row['attribute_id']];
                if (!array_key_exists($code, $values)) {
                    $values[$code] = $row['value'];
                }
            }
        }

        return $values;
    }
}
