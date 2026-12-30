<?php

/**
 * Load, check, save and delete the EAV attributes of every entity type, with their options, for the admin pages, the
 * API and the importer.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

use Mage_Eav_Model_Entity_Attribute as Attribute;

class Mage_Eav_Service_Attribute
{
    public const array OPTION_INPUT_TYPES = ['select', 'multiselect'];

    private const string OPTION_SOURCE_MODEL = 'eav/entity_attribute_source_table';

    /** The largest value of the unsigned SMALLINT column on MySQL. A stored position must stay valid */
    private const int OPTION_POSITION_MAX = 65535;

    /**
     * Return a new attribute of the entity type $entityTypeCode, with the attribute model and the default settings of
     * the type.
     */
    public function newAttribute(string $entityTypeCode): Attribute
    {
        $attribute = $this->createModel($entityTypeCode);
        return $attribute->addData($attribute->getDefaultSettings());
    }

    /**
     * Return the default value that the attribute tables give to $column, or null when there is none.
     */
    public function getColumnDefault(Attribute $attribute, string $column): ?string
    {
        $resource = $attribute->getResource();
        $tables = [$resource->getMainTable(), $resource->getTable($resource->getAdditionalAttributeTable((int) $attribute->getEntityTypeId()))];
        foreach ($tables as $table) {
            $description = $resource->getReadConnection()->describeTable($table)[$column] ?? null;
            if ($description !== null) {
                return $description['DEFAULT'] === null ? null : (string) $description['DEFAULT'];
            }
        }
        return null;
    }

    /**
     * @throws Mage_Core_Exception_NoSuchEntity when $id is not an attribute of the entity type $entityTypeCode
     */
    public function getById(int $id, string $entityTypeCode): Attribute
    {
        $attribute = $this->createModel($entityTypeCode);
        $entityTypeId = (int) $attribute->getEntityTypeId();
        $attribute->load($id);
        if (!$attribute->getId() || (int) $attribute->getEntityTypeId() !== $entityTypeId) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('eav')->__('This attribute no longer exists.'));
        }
        return $attribute;
    }

    /**
     * @throws Mage_Core_Exception_NoSuchEntity when the entity type $entityTypeCode has no attribute $code
     */
    public function getByCode(string $code, string $entityTypeCode): Attribute
    {
        $attribute = $this->createModel($entityTypeCode);
        $attribute->loadByCode((int) $attribute->getEntityTypeId(), $code);
        if (!$attribute->getId()) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('eav')->__('This attribute no longer exists.'));
        }
        return $attribute;
    }

    /**
     * Load the attribute $id of any entity type that the admin manages.
     *
     * @throws Mage_Core_Exception_NoSuchEntity when no admin page manages the attribute, as isManaged() tells
     */
    public function getManagedById(int $id): Attribute
    {
        /** @var Attribute $row */
        $row = Mage::getModel('eav/entity_attribute')->load($id);
        $code = $row->getId() ? (string) $row->getEntityType()->getEntityTypeCode() : '';
        if (!in_array($code, Mage::helper('eav')->getManagedEntityTypeCodes(), true) || !$this->isManaged($row)) {
            throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('eav')->__('This attribute no longer exists.'));
        }
        return $this->getById($id, $code);
    }

    /**
     * Tell whether an admin can edit $attribute. System > Attributes shows only the attributes that an admin added,
     * because the edit pages and the templates place the system attributes themselves. Products have no such limit.
     */
    public function isManaged(Attribute $attribute): bool
    {
        return $attribute->getIsUserDefined() || $attribute->getEntityType()->getEntityTypeCode() === Mage_Catalog_Model_Product::ENTITY;
    }

    /**
     * Check $attribute as a save does, and save nothing. A new attribute gets the models of its input type and
     * becomes user-defined. The labels lose their HTML tags, except the tags that an option label of an attribute
     * with HTML on the storefront can keep.
     *
     * @throws Mage_Core_Exception_Input with one error for each invalid field
     * @throws Mage_Core_Exception_Conflict when another attribute of the entity type has the code
     */
    public function validate(Attribute $attribute): void
    {
        $this->sanitize($attribute);
        $errors = new Mage_Core_Exception_Input();
        if (!$attribute->getId()) {
            $this->applyInputType($attribute, $errors);
        }
        foreach ($attribute->getValidationErrors()->getErrors() as $error) {
            $errors->addError($error['field'], $error['message']);
        }
        $this->addOptionErrors($attribute, $errors);
        $this->addDefaultOptionError($attribute, $errors);
        $errors->throwIfErrors();

        $code = (string) $attribute->getAttributeCode();
        $codeOwnerId = Mage::getResourceSingleton('eav/entity_attribute')->getIdByCode($attribute->getEntityType()->getEntityTypeCode(), $code);
        if ($codeOwnerId && (int) $codeOwnerId !== (int) $attribute->getId()) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('eav')->__('Attribute with the same code already exists'));
        }
    }

    /**
     * Check and save $attribute. The transport puts its input into the attribute first.
     *
     * @throws Mage_Core_Exception_Input with one error for each invalid field
     * @throws Mage_Core_Exception_Conflict when another attribute has the code, or the state of the attribute
     *                                      does not allow the change
     */
    public function save(Attribute $attribute): Attribute
    {
        $this->validate($attribute);
        $attribute->save();
        // The translation cache holds the attribute labels
        Mage::app()->cleanCache([Mage_Core_Model_Translate::CACHE_TAG]);
        return $attribute;
    }

    /**
     * Delete $attribute and the values that the records hold for it.
     *
     * @throws Mage_Core_Exception_Conflict for a system attribute, for an attribute of configurable products and
     *                                      for an attribute that a condition of another attribute reads
     */
    public function delete(Attribute $attribute): void
    {
        $dependents = $attribute->getDependentAttributeCodes(['depends_on', 'required_when'], otherTypes: true);
        if ($dependents !== []) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('eav')->__('The condition of %s reads this attribute. Remove the condition first.', implode(', ', $dependents)));
        }
        $attribute->delete();
    }

    /**
     * Tell whether $attribute keeps its options in its own list, which saveOptions() changes.
     */
    public function hasOwnOptions(Attribute $attribute): bool
    {
        $sourceModel = (string) $attribute->getData('source_model');
        return in_array($attribute->getFrontendInput(), self::OPTION_INPUT_TYPES, true)
            && ($sourceModel === '' || $sourceModel === self::OPTION_SOURCE_MODEL);
    }

    /**
     * @return array<int, array{order: int, labels: array<int, string>}> the options by ID, in position order
     */
    public function getOptions(Attribute $attribute): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        $options = [];
        $select = $adapter->select()
            ->from($resource->getTableName('eav/attribute_option'), ['option_id', 'sort_order'])
            ->where('attribute_id = ?', (int) $attribute->getId())
            ->order(['sort_order ASC', 'option_id ASC']);
        foreach ($adapter->fetchAll($select) as $row) {
            $options[(int) $row['option_id']] = ['order' => (int) $row['sort_order'], 'labels' => []];
        }
        if ($options === []) {
            return [];
        }

        $select = $adapter->select()
            ->from($resource->getTableName('eav/attribute_option_value'), ['option_id', 'store_id', 'value'])
            ->where('option_id IN (?)', array_keys($options));
        foreach ($adapter->fetchAll($select) as $row) {
            $options[(int) $row['option_id']]['labels'][(int) $row['store_id']] = (string) $row['value'];
        }
        return $options;
    }

    /**
     * Save the options of $changes. Each other option keeps its labels, its position and its default flag. A key
     * is an option ID, or a text that is not a number, such as option_0, for a new option. An entry can give:
     * - labels: the label of each store view ID. 0 is the admin label, which a new option must have. An empty
     *   label of a store view removes it.
     * - order: the position. A new option without a position goes after the options before it.
     * - default: true makes the option a default value. A select attribute has one default value.
     * - swatch: a hex color such as #ff0000, or an empty text that removes the swatch. Another value is ignored.
     * - delete: true deletes the option.
     *
     * @param array<int|string, array{labels?: array<int, string>, order?: int, default?: bool, swatch?: string, delete?: bool}> $changes
     * @throws Mage_Core_Exception when the attribute has no option list of its own
     * @throws Mage_Core_Exception_NoSuchEntity when an option ID is not an option of the attribute
     * @throws Mage_Core_Exception_Input
     */
    public function saveOptions(Attribute $attribute, array $changes): Attribute
    {
        if (!$this->hasOwnOptions($attribute)) {
            throw new Mage_Core_Exception(Mage::helper('eav')->__('Only a select or multiselect attribute with its own option list has options.'));
        }
        $options = $this->getOptions($attribute);
        $defaults = $this->getDefaultOptionIds($attribute);

        // The resource writes the default value from the options that it saves, so the payload lists them all
        $payload = ['value' => [], 'order' => [], 'delete' => [], 'swatch' => []];
        foreach ($options as $id => $option) {
            $payload['value'][$id] = $option['labels'];
            $payload['order'][$id] = $option['order'];
        }

        foreach ($changes as $key => $change) {
            $isNew = !isset($options[$key]);
            if ($isNew && is_int($key)) {
                throw new Mage_Core_Exception_NoSuchEntity(Mage::helper('eav')->__('Attribute option not found'));
            }
            if (!empty($change['delete'])) {
                if (!$isNew) {
                    $payload['delete'][$key] = 1;
                }
                $defaults = array_values(array_diff($defaults, [$key]));
                continue;
            }

            $labels = $payload['value'][$key] ?? [];
            foreach ($change['labels'] ?? [] as $storeId => $label) {
                if ($label === '' && (int) $storeId !== 0) {
                    unset($labels[$storeId]);
                } else {
                    $labels[$storeId] = $label;
                }
            }
            $payload['value'][$key] = $labels;

            if (isset($change['order'])) {
                $payload['order'][$key] = $change['order'];
            } elseif ($isNew || array_key_exists('order', $change)) {
                $payload['order'][$key] = max([0, ...array_values(array_diff_key($payload['order'], [$key => true]))]) + 1;
            }

            if (isset($change['default'])) {
                $others = array_values(array_diff($defaults, [$key]));
                $defaults = match (true) {
                    !$change['default'] => $others,
                    $attribute->getFrontendInput() === 'multiselect' => [...$others, $key],
                    default => [$key],
                };
            }
            if (isset($change['swatch'])) {
                $payload['swatch'][$key] = $change['swatch'];
            }
        }

        $attribute->setData('option', $payload);
        $attribute->setData('default', $defaults);
        return $this->save($attribute);
    }

    /**
     * Return an empty attribute model of the entity type. A form attribute gets the admin website, so a load and a save
     * use the default values and not the values of the website of the current store.
     */
    private function createModel(string $entityTypeCode): Attribute
    {
        $type = Mage::getSingleton('eav/config')->getEntityType($entityTypeCode);
        /** @var Attribute $attribute */
        $attribute = Mage::getModel($type->getAttributeModel());
        if ($attribute instanceof Mage_Eav_Model_Attribute) {
            $attribute->setWebsite(0);
        }
        return $attribute->setEntityTypeId((int) $type->getId());
    }

    /**
     * @return list<int>
     */
    private function getDefaultOptionIds(Attribute $attribute): array
    {
        $value = (string) $attribute->getData('default_value');
        if ($value === '') {
            return [];
        }
        return array_values(array_map(intval(...), array_filter(explode(',', $value), is_numeric(...))));
    }

    /**
     * Give a new attribute the backend, source and frontend models of its input type, the storage of the input
     * type when it has none, and the user-defined flag.
     */
    private function applyInputType(Attribute $attribute, Mage_Core_Exception_Input $errors): void
    {
        $input = (string) $attribute->getFrontendInput();
        $type = $attribute->getInputTypes()[$input] ?? null;
        if ($type === null) {
            $errors->addError('frontend_input', Mage::helper('eav')->__('Input type "%s" not found in the input types list.', $input));
            return;
        }
        // A dropdown or a multiple select of any entity type keeps its own options in the option table
        $sourceModel = $type['source_model'] ?? (in_array($input, self::OPTION_INPUT_TYPES, true) ? self::OPTION_SOURCE_MODEL : null);
        $attribute->setBackendModel($type['backend_model'] ?? null)
            ->setSourceModel($sourceModel)
            ->setFrontendModel($type['frontend_model'] ?? null);
        if (!$attribute->getBackendType()) {
            $attribute->setBackendType($attribute->getBackendTypeByInput($input));
        }
        $attribute->setData('is_user_defined', 1);
    }

    /**
     * Remove the HTML tags from the labels and the note. An option label of an attribute with HTML on the storefront
     * keeps the allowed tags of the attribute, without the attributes that run a script.
     */
    private function sanitize(Attribute $attribute): void
    {
        $helper = Mage::helper('core');
        $strip = static fn(mixed $text): mixed => is_string($text) ? trim($helper->stripTags($text)) : $text;
        foreach (['frontend_label', 'store_labels'] as $field) {
            $value = $attribute->getData($field);
            if (is_array($value)) {
                $attribute->setData($field, array_map($strip, $value));
            } elseif (is_string($value)) {
                $attribute->setData($field, $strip($value));
            }
        }
        if (is_string($attribute->getData('note'))) {
            $attribute->setData('note', $helper->stripTags($attribute->getData('note')));
        }

        $option = $attribute->getData('option');
        if (!is_array($option) || !is_array($option['value'] ?? null)) {
            return;
        }
        $tags = $attribute->getData('is_html_allowed_on_front') ? $attribute->getAllowedOptionTags() : [];
        $allowed = $tags !== [] ? '<' . implode('><', $tags) . '>' : null;
        $filter = Mage::getSingleton('core/input_filter_maliciousCode');
        foreach ($option['value'] as $key => $labels) {
            foreach (is_array($labels) ? $labels : [] as $storeId => $label) {
                if (is_string($label)) {
                    $label = trim($helper->stripTags($label, $allowed));
                    // An allowed tag keeps its attributes, such as onclick
                    $option['value'][$key][$storeId] = $allowed !== null ? $filter->filter($label) : $label;
                }
            }
        }
        $attribute->setData('option', $option);
    }

    /**
     * Refuse a new default value that is not an option ID of $attribute.
     */
    private function addDefaultOptionError(Attribute $attribute, Mage_Core_Exception_Input $errors): void
    {
        $value = (string) $attribute->getData('default_value');
        if ($value === '' || !$this->hasOwnOptions($attribute) || $value === (string) $attribute->getOrigData('default_value')) {
            return;
        }
        if (array_diff(explode(',', $value), array_keys($this->getOptions($attribute))) !== []) {
            $errors->addError('default_value', Mage::helper('eav')->__('The default value must be the ID of an option of the attribute.'));
        }
    }

    /**
     * Check the options of the option data of the admin form: an admin label for each option that stays, labels
     * of known store views with at most 255 characters, and a valid position.
     */
    private function addOptionErrors(Attribute $attribute, Mage_Core_Exception_Input $errors): void
    {
        $option = $attribute->getData('option');
        if (!is_array($option) || !is_array($option['value'] ?? null)) {
            return;
        }
        $helper = Mage::helper('eav');
        $maxPosition = $this->getMaxOptionPosition();
        $found = [];
        foreach ($option['value'] as $key => $labels) {
            if (!empty($option['delete'][$key])) {
                continue;
            }
            $labels = is_array($labels) ? $labels : [];
            if (!is_string($labels[0] ?? null) || $labels[0] === '') {
                $found['label'] = $helper->__('An option must have an admin label.');
            }
            foreach ($labels as $storeId => $label) {
                $message = $helper->getStoreLabelError($storeId, $label);
                if ($message !== null) {
                    $found[$storeId === 0 ? 'label' : 'store_labels'] = $message;
                }
            }
            $order = $option['order'][$key] ?? null;
            $range = ['min_range' => 0, 'max_range' => $maxPosition];
            if ($order !== null && $order !== '' && filter_var($order, FILTER_VALIDATE_INT, ['options' => $range]) === false) {
                $found['sort_order'] = $helper->__('The position of an option must be an integer from 0 to %d.', $maxPosition);
            }
        }
        foreach ($found as $field => $message) {
            $errors->addError($field, $message);
        }
    }

    private function getMaxOptionPosition(): int
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $column = $adapter->describeTable($resource->getTableName('eav/attribute_option'))['sort_order'];
        return $adapter->canColumnHoldValue($column, self::OPTION_POSITION_MAX) ? self::OPTION_POSITION_MAX : Attribute::SORT_ORDER_MAX;
    }
}
