<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @method bool hasAttributeSetInfo()
 * @method bool hasIsVisible()
 * @method Mage_Eav_Model_Resource_Entity_Attribute _getResource()
 *
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type FormCondition from \Maho\Data\Form\Condition
 * @phpstan-type AttributeSetInfo array<int|string, array{group_id: DbValue, group_sort: DbValue, sort: DbValue}>
 */
abstract class Mage_Eav_Model_Entity_Attribute_Abstract extends Mage_Core_Model_Abstract implements Mage_Eav_Model_Entity_Attribute_Interface
{
    public const string TYPE_STATIC = 'static';

    /**
     * Attribute name
     */
    protected ?string $_name = null;

    /**
     * Entity instance
     */
    protected ?Mage_Eav_Model_Entity_Abstract $_entity = null;

    /**
     * Backend instance
     */
    protected ?Mage_Eav_Model_Entity_Attribute_Backend_Abstract $_backend = null;

    /**
     * Frontend instance
     */
    protected ?Mage_Eav_Model_Entity_Attribute_Frontend_Abstract $_frontend = null;

    /**
     * Source instance
     */
    protected ?Mage_Eav_Model_Entity_Attribute_Source_Abstract $_source = null;

    /**
     * Attribute id cache
     *
     * @var array<string, ?int>
     */
    protected array $_attributeIdCache            = [];

    /**
     * Attribute data table name
     */
    protected ?string $_dataTable                   = null;

    /**
     * Attribute validation flag
     */
    protected bool $_attributeValidationPassed   = false;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('eav/entity_attribute');
    }

    /**
     * Load attribute data by code
     */
    public function loadByCode(Mage_Eav_Model_Entity_Type|int|string $entityType, string $code): static
    {
        \Maho\Profiler::start('_LOAD_ATTRIBUTE_BY_CODE__');
        $model = Mage::getSingleton('eav/config')->getAttribute($entityType, $code);
        if ($model) {
            $this->setData($model->getData());
        } else {
            if (is_numeric($entityType)) {
                $entityTypeId = $entityType;
            } elseif (is_string($entityType)) {
                $entityType = Mage::getSingleton('eav/config')->getEntityType($entityType);
            }
            if ($entityType instanceof Mage_Eav_Model_Entity_Type) {
                $entityTypeId = $entityType->getId();
            }
            if (empty($entityTypeId)) {
                throw Mage::exception('Mage_Eav', Mage::helper('eav')->__('Invalid entity supplied.'));
            }
            $this->_getResource()->loadByCode($this, (int) $entityTypeId, $code);
        }
        $this->_afterLoad();
        $this->setOrigData();
        $this->_hasDataChanges = false;
        \Maho\Profiler::stop('_LOAD_ATTRIBUTE_BY_CODE__');
        return $this;
    }

    /**
     * Mark current attribute as passed validation
     */
    public function setAttributeValidationAsPassed(): void
    {
        $this->_attributeValidationPassed = true;
    }

    /**
     * Retrieve attribute configuration (deprecated)
     *
     * @return $this
     */
    public function getConfig(): static
    {
        return $this;
    }

    /**
     * Get attribute name
     */
    public function getName(): ?string
    {
        $value = $this->getData('attribute_code');
        return $value === null ? null : (string) $value;
    }

    /**
     * Specify attribute identifier
     *
     * @return  $this
     */
    public function setAttributeId(int $data): static
    {
        $this->_data['attribute_id'] = $data;
        return $this;
    }

    /**
     * Get attribute identifier
     */
    public function getAttributeId(): ?int
    {
        $value = $this->getData('attribute_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * @return $this
     */
    public function setAttributeCode(string $data): static
    {
        return $this->setData('attribute_code', $data);
    }

    #[\Override]
    public function getAttributeCode(): ?string
    {
        return $this->_getData('attribute_code');
    }

    /**
     * @return $this
     */
    public function setAttributeModel(string $data): static
    {
        return $this->setData('attribute_model', $data);
    }

    public function getAttributeModel(): ?string
    {
        $value = $this->getData('attribute_model');
        return $value === null ? null : (string) $value;
    }

    /**
     * @return $this
     */
    public function setBackendType(?string $data): static
    {
        return $this->setData('backend_type', $data);
    }

    public function getBackendType(): ?string
    {
        $value = $this->getData('backend_type');
        return $value === null ? null : (string) $value;
    }

    /**
     * @return $this
     */
    public function setBackendModel(?string $data): static
    {
        return $this->setData('backend_model', $data);
    }

    public function getBackendModel(): ?string
    {
        $value = $this->getData('backend_model');
        return $value === null ? null : (string) $value;
    }

    /**
     * @return $this
     */
    public function setBackendTable(?string $data): static
    {
        return $this->setData('backend_table', $data);
    }

    public function getIsVisibleOnFront(): ?bool
    {
        $value = $this->getData('is_visible_on_front');
        return $value === null ? null : (bool) $value;
    }

    public function getDefaultValue(): ?string
    {
        $value = $this->getData('default_value');
        return $value === null ? null : (string) $value;
    }

    public function getAttributeSetId(): ?int
    {
        $value = $this->getData('attribute_set_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * @return $this
     */
    public function setAttributeSetId(?int $id): static
    {
        $this->_data['attribute_set_id'] = $id;
        return $this;
    }

    public function getEntityTypeId(): ?int
    {
        $value = $this->getData('entity_type_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * @return $this
     */
    public function setEntityTypeId(?int $id): static
    {
        $this->_data['entity_type_id'] = $id;
        return $this;
    }

    /**
     * @return $this
     */
    public function setEntityType(Mage_Eav_Model_Entity_Type $type): static
    {
        $this->setData('entity_type', $type);
        return $this;
    }

    /**
     * Get attribute alias as "entity_type/attribute_code"
     *
     * @param Mage_Eav_Model_Entity_Abstract $entity exclude this entity
     */
    public function getAlias(?Mage_Eav_Model_Entity_Abstract $entity = null): string
    {
        $alias = '';
        if (($entity === null) || ($entity->getType() !== $this->getEntity()->getType())) {
            $alias .= $this->getEntity()->getType() . '/';
        }
        $alias .= $this->getAttributeCode();

        return  $alias;
    }

    /**
     * Set attribute name
     *
     * @return  $this
     */
    public function setName(string $name): static
    {
        return $this->setData('attribute_code', $name);
    }

    /**
     * Retrieve entity type
     */
    public function getEntityType(): Mage_Eav_Model_Entity_Type
    {
        return Mage::getSingleton('eav/config')->getEntityType($this->getEntityTypeId());
    }

    /**
     * Set attribute entity instance
     *
     * @return $this
     */
    public function setEntity(Mage_Eav_Model_Entity_Abstract $entity): static
    {
        $this->_entity = $entity;
        return $this;
    }

    public function getEntity(): Mage_Eav_Model_Entity_Abstract
    {
        if (!$this->_entity) {
            $this->_entity = $this->getEntityType()->getEntity();
        }
        return $this->_entity;
    }

    /**
     * Retrieve entity type
     */
    public function getEntityIdField(): string
    {
        return $this->getEntity()->getValueEntityIdField();
    }

    /**
     * Retrieve backend instance
     *
     * @throws Mage_Eav_Exception when the backend model does not exist
     */
    public function getBackend(): Mage_Eav_Model_Entity_Attribute_Backend_Abstract
    {
        if (empty($this->_backend)) {
            if (!$this->getBackendModel()) {
                $this->setBackendModel($this->_getDefaultBackendModel());
            }
            /** @var Mage_Eav_Model_Entity_Attribute_Backend_Abstract|false $backend */
            $backend = Mage::getModel($this->getBackendModel());
            if (!$backend) {
                throw Mage::exception('Mage_Eav', 'Invalid backend model specified: ' . $this->getBackendModel());
            }
            $this->_backend = $backend->setAttribute($this);
        }

        return $this->_backend;
    }

    /**
     * Retrieve frontend instance
     */
    public function getFrontend(): Mage_Eav_Model_Entity_Attribute_Frontend_Abstract
    {
        if (empty($this->_frontend)) {
            if (!$this->getFrontendModel()) {
                $this->setFrontendModel($this->_getDefaultFrontendModel());
            }
            /** @var Mage_Eav_Model_Entity_Attribute_Frontend_Abstract $frontend */
            $frontend = Mage::getModel($this->getFrontendModel());
            $this->_frontend = $frontend->setAttribute($this);
        }

        return $this->_frontend;
    }

    /**
     * Retrieve source instance
     *
     * @throws Mage_Eav_Exception when the source model does not exist
     */
    public function getSource(): Mage_Eav_Model_Entity_Attribute_Source_Abstract
    {
        if (empty($this->_source)) {
            if (!$this->getSourceModel()) {
                $this->setSourceModel($this->getDefaultSourceModel());
            }
            /** @var Mage_Eav_Model_Entity_Attribute_Source_Abstract|false $source */
            $source = Mage::getModel($this->getSourceModel());
            if (!$source) {
                throw Mage::exception(
                    'Mage_Eav',
                    Mage::helper('eav')->__(
                        'Source model "%s" not found for attribute "%s"',
                        $this->getSourceModel(),
                        $this->getAttributeCode(),
                    ),
                );
            }
            $this->_source = $source->setAttribute($this);
        }
        return $this->_source;
    }

    public function usesSource(): bool
    {
        return $this->getFrontendInput() === 'select' || $this->getFrontendInput() === 'multiselect'
            || $this->getData('source_model') != '';
    }

    protected function _getDefaultBackendModel(): string
    {
        return Mage_Eav_Model_Entity::DEFAULT_BACKEND_MODEL;
    }

    protected function _getDefaultFrontendModel(): string
    {
        return Mage_Eav_Model_Entity::DEFAULT_FRONTEND_MODEL;
    }

    /**
     * Return the source model of an attribute that stores none. A Yes/No attribute never stores one, so it gets
     * the Yes/No source. Any other attribute gets the default of its entity model.
     */
    public function getDefaultSourceModel(): string
    {
        if ($this->getFrontendInput() === 'boolean') {
            return 'eav/entity_attribute_source_boolean';
        }
        return (string) $this->getEntity()->getDefaultAttributeSourceModel();
    }

    #[\Deprecated(message: 'since 26.1 use getDefaultSourceModel() instead')]
    protected function _getDefaultSourceModel(): string
    {
        return $this->getDefaultSourceModel();
    }

    /**
     * @throws Mage_Core_Exception
     */
    public function isValueEmpty(mixed $value): bool
    {
        $attrType = $this->getBackend()->getType();
        return is_array($value)
            || ($value === null)
            || $value === false && $attrType !== 'int'
            || $value === '' && ($attrType === 'int' || $attrType === 'decimal' || $attrType === 'datetime');
    }

    /**
     * Check if attribute is valid
     */
    public function isAttributeValidationPassed(): bool
    {
        return $this->_attributeValidationPassed;
    }

    /**
     * Check if attribute in specified set
     *
     * @param int|string|array<int|string> $setId
     */
    public function isInSet(array|int|string|null $setId): bool
    {
        if (!$this->hasAttributeSetInfo()) {
            return true;
        }

        if (is_array($setId)
            && count(array_intersect($setId, array_keys($this->getAttributeSetInfo())))
        ) {
            return true;
        }

        if (!is_array($setId)
            && array_key_exists($setId, $this->getAttributeSetInfo())
        ) {
            return true;
        }

        return false;
    }

    /**
     * Check if attribute in specified group
     */
    public function isInGroup(int $setId, int $groupId): bool
    {
        $dataPath = sprintf('attribute_set_info/%s/group_id', $setId);
        if ($this->isInSet($setId) && $this->getData($dataPath) == $groupId) {
            return true;
        }

        return false;
    }

    /**
     * Return attribute id
     */
    public function getIdByCode(string $entityType, string $code): ?int
    {
        $k = "{$entityType}|{$code}";
        if (!array_key_exists($k, $this->_attributeIdCache)) {
            $id = $this->_getResource()->getIdByCode($entityType, $code);
            $this->_attributeIdCache[$k] = $id === null ? null : (int) $id;
        }
        return $this->_attributeIdCache[$k];
    }

    /**
     * Check if attribute is static
     */
    public function isStatic(): bool
    {
        return $this->getBackendType() == self::TYPE_STATIC || $this->getBackendType() == '';
    }

    /**
     * Get attribute backend table name
     *
     * @return string
     */
    public function getBackendTable(): ?string
    {
        if ($this->_dataTable === null) {
            if ($this->isStatic()) {
                $this->_dataTable = $this->getEntityType()->getValueTablePrefix();
            } else {
                $backendTable = trim((string) $this->_getData('backend_table'));
                if (empty($backendTable)) {
                    $entityTable  = [$this->getEntity()->getEntityTablePrefix(), $this->getBackendType()];
                    $backendTable = $this->getResource()->getTable($entityTable);
                }
                $this->_dataTable = $backendTable;
            }
        }
        return $this->_dataTable;
    }

    /**
     * @return list<string> The product types of the attribute, or none for all types
     */
    public function getApplyTo(): array
    {
        return [];
    }

    /**
     * @return AttributeSetInfo|null The group and the sort order of the attribute by attribute set ID
     */
    public function getAttributeSetInfo(): ?array
    {
        return $this->getData('attribute_set_info');
    }

    /**
     * @param AttributeSetInfo|null $value
     */
    public function setAttributeSetInfo(?array $value): static
    {
        return $this->setData('attribute_set_info', $value);
    }

    public function setAttributeGroupId(?int $value): static
    {
        return $this->setData('attribute_group_id', $value);
    }

    /**
     * Return the condition that shows this attribute in a form, in the format of Maho\Data\Form\Condition,
     * or null when the attribute is always shown. An invalid stored value is null.
     *
     * @return FormCondition|null
     */
    public function getDependsOn(): ?array
    {
        return $this->decodeCondition('depends_on');
    }

    /**
     * @param FormCondition|null $value
     */
    public function setDependsOn(?array $value): static
    {
        return $this->setData('depends_on', $value ? Mage::helper('core')->jsonEncode($value) : null);
    }

    /**
     * Return the condition that makes this attribute required when the form shows it, in the format of
     * Maho\Data\Form\Condition, or null when only the Required flag decides. An invalid stored value is null.
     *
     * @return FormCondition|null
     */
    public function getRequiredWhen(): ?array
    {
        return $this->decodeCondition('required_when');
    }

    /**
     * @param FormCondition|null $value
     */
    public function setRequiredWhen(?array $value): static
    {
        return $this->setData('required_when', $value ? Mage::helper('core')->jsonEncode($value) : null);
    }

    /**
     * Tell whether a form shows this attribute when its fields hold $values.
     *
     * @param array<string, mixed> $values
     */
    public function isDependencyMet(array $values): bool
    {
        $condition = $this->getDependsOn();
        return $condition === null || \Maho\Data\Form\Condition::evaluate($condition, $this->conditionValues($values));
    }

    /**
     * Tell whether the condition of getRequiredWhen() is met when the fields hold $values. False when the attribute
     * has no such condition.
     *
     * @param array<string, mixed> $values
     */
    public function isRequiredWhenMet(array $values): bool
    {
        $condition = $this->getRequiredWhen();
        return $condition !== null && \Maho\Data\Form\Condition::evaluate($condition, $this->conditionValues($values));
    }

    /**
     * Tell whether a form requires this attribute when its fields hold $values: the form shows it, and the Required
     * flag is set or the condition of getRequiredWhen() is met.
     *
     * @param array<string, mixed> $values
     */
    public function isRequiredFor(array $values): bool
    {
        return $this->isDependencyMet($values) && ($this->getIsRequired() || $this->isRequiredWhenMet($values));
    }

    /**
     * Return the values that a condition reads, from the values of the fields. A subclass adds a value that a save
     * gives later.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    protected function conditionValues(array $values): array
    {
        return $values;
    }

    /**
     * Return the condition that the column $column holds, or null when it holds none or a value that does not follow
     * the format of Maho\Data\Form\Condition.
     *
     * @return FormCondition|null
     */
    protected function decodeCondition(string $column): ?array
    {
        $condition = $this->decodeConditionData($column);
        return $condition !== null && \Maho\Data\Form\Condition::isValid($condition) ? $condition : null;
    }

    /**
     * Return the array that the column $column holds as JSON or as an array, before a check of its format. Return
     * null when the column holds no array or invalid JSON.
     *
     * @return array<array-key, mixed>|null
     */
    protected function decodeConditionData(string $column): ?array
    {
        $value = $this->getData($column);
        if (is_string($value) && $value !== '') {
            try {
                $value = Mage::helper('core')->jsonDecode($value);
            } catch (\JsonException) {
                return null;
            }
        }
        return is_array($value) && $value !== [] ? $value : null;
    }

    public function getFrontendClass(): ?string
    {
        $value = $this->getData('frontend_class');
        return $value === null ? null : (string) $value;
    }

    public function getFrontendInput(): ?string
    {
        $value = $this->getData('frontend_input');
        return $value === null ? null : (string) $value;
    }

    /**
     * @return array<int|string, string>|string|null The label, or the labels by store ID that the admin form posts
     */
    public function getFrontendLabel(): array|string|null
    {
        return $this->getData('frontend_label');
    }

    public function getFrontendModel(): ?string
    {
        $value = $this->getData('frontend_model');
        return $value === null ? null : (string) $value;
    }

    public function setFrontendModel(?string $value): static
    {
        return $this->setData('frontend_model', $value);
    }

    public function getIsConfigurable(): ?bool
    {
        $value = $this->getData('is_configurable');
        return $value === null ? null : (bool) $value;
    }

    public function getIsFilterable(): ?int
    {
        $value = $this->getData('is_filterable');
        return $value === null ? null : (int) $value;
    }

    public function getIsFilterableInSearch(): ?bool
    {
        $value = $this->getData('is_filterable_in_search');
        return $value === null ? null : (bool) $value;
    }

    public function setIsGlobal(?int $value): static
    {
        return $this->setData('is_global', $value);
    }

    public function getIsRequired(): ?bool
    {
        $value = $this->getData('is_required');
        return $value === null ? null : (bool) $value;
    }

    public function getIsSearchable(): ?bool
    {
        $value = $this->getData('is_searchable');
        return $value === null ? null : (bool) $value;
    }

    public function getIsUnique(): ?bool
    {
        $value = $this->getData('is_unique');
        return $value === null ? null : (bool) $value;
    }

    public function getIsUserDefined(): ?bool
    {
        $value = $this->getData('is_user_defined');
        return $value === null ? null : (bool) $value;
    }

    public function getIsVisible(): ?bool
    {
        $value = $this->getData('is_visible');
        return $value === null ? null : (bool) $value;
    }

    public function getIsVisibleInAdvancedSearch(): ?bool
    {
        $value = $this->getData('is_visible_in_advanced_search');
        return $value === null ? null : (bool) $value;
    }

    public function getSourceModel(): ?string
    {
        $value = $this->getData('source_model');
        return $value === null ? null : (string) $value;
    }

    public function setSourceModel(?string $value): static
    {
        return $this->setData('source_model', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getStoreLabel(): ?string
    {
        $value = $this->getData('store_label');
        return $value === null ? null : (string) $value;
    }

    public function getUsedForSortBy(): ?bool
    {
        $value = $this->getData('used_for_sort_by');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return array<string, int|string> The rules by name, such as max_text_length or input_validation
     */
    public function getValidateRules(): array
    {
        $rules = $this->getData('validate_rules');
        if (is_array($rules)) {
            return $rules;
        }
        if (!empty($rules)) {
            return Mage::helper('core/unserializeArray')->unserialize($rules);
        }
        return [];
    }

    /**
     * @param array<string, int|string>|string|null $value
     */
    public function setValidateRules(array|string|null $value): static
    {
        if (empty($value)) {
            $value = null;
        } elseif (is_array($value)) {
            $value = Mage::helper('core')->jsonEncode($value);
        }
        return $this->setData('validate_rules', $value);
    }
}
