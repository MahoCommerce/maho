<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rule
 */

declare(strict_types=1);

/**
 * @method $this unsActions()
 * @method bool hasActionsSerialized()
 * @method $this unsActionsSerialized()
 * @method $this unsConditions()
 * @method bool hasConditionsSerialized()
 * @method $this unsConditionsSerialized()
 * @method bool hasCustomerGroupIds()
 * @method bool hasDiscountAmount()
 * @method bool hasWebsiteIds()
 */
abstract class Mage_Rule_Model_Abstract extends Mage_Core_Model_Abstract
{
    /**
     * Store rule combine conditions model
     *
     * @var Mage_Rule_Model_Condition_Combine|null
     */
    protected $_conditions;

    /**
     * Store rule actions model
     *
     * @var Mage_Rule_Model_Action_Collection|Mage_Rule_Model_Condition_Combine
     */
    protected $_actions;

    /**
     * Store rule form instance
     *
     * @var \Maho\Data\Form
     */
    protected $_form;

    /**
     * Is model can be deleted flag
     *
     * @var bool
     */
    protected $_isDeleteable = true;

    /**
     * Is model readonly
     *
     * @var bool
     */
    protected $_isReadonly = false;

    /**
     * Getter for rule combine conditions instance
     *
     * @return Mage_Rule_Model_Condition_Combine
     */
    abstract public function getConditionsInstance();

    /**
     * Getter for rule actions collection instance
     *
     * @return Mage_Rule_Model_Action_Collection|Mage_Rule_Model_Condition_Combine
     */
    abstract public function getActionsInstance();

    /**
     * Decode a serialized column value, supporting both JSON and legacy PHP serialize format.
     * If legacy serialized data is detected, it is converted to JSON and persisted back to the database.
     */
    protected function _decodeRuleData(string $value, string $column): ?array
    {
        if (json_validate($value)) {
            return Mage::helper('core')->jsonDecode($value);
        }

        $data = @unserialize($value, ['allowed_classes' => false]);
        if (!is_array($data)) {
            throw new RuntimeException(
                "Could not decode {$column} in {$this->getResource()->getMainTable()} #{$this->getId()}",
            );
        }

        $json = Mage::helper('core')->jsonEncode($data);
        Mage::getSingleton('core/resource')->getConnection('core_write')->update(
            $this->getResource()->getMainTable(),
            [$column => $json],
            [$this->getResource()->getIdFieldName() . ' = ?' => $this->getId()],
        );

        return $data;
    }

    /**
     * Prepare data before saving
     *
     * @return Mage_Rule_Model_Abstract
     */
    #[\Override]
    protected function _beforeSave()
    {
        // Check if discount amount not negative
        if ($this->hasDiscountAmount()) {
            if ((int) $this->getDiscountAmount() < 0) {
                Mage::throwException(Mage::helper('rule')->__('Invalid discount amount.'));
            }
        }

        // Encode conditions as JSON
        if ($this->getConditions()) {
            try {
                $this->setConditionsSerialized(Mage::helper('core')->jsonEncode($this->getConditions()->asArray()));
            } catch (\JsonException $e) {
                Mage::logException($e);
                throw $e;
            }
            $this->unsConditions();
        }

        // Encode actions as JSON
        if ($this->getActions()) {
            try {
                $this->setActionsSerialized(Mage::helper('core')->jsonEncode($this->getActions()->asArray()));
            } catch (\JsonException $e) {
                Mage::logException($e);
                throw $e;
            }
            $this->unsActions();
        }

        /**
         * Prepare website Ids if applicable and if they were set as string in comma separated format.
         * Backwards compatibility.
         */
        if ($this->hasWebsiteIds()) {
            $websiteIds = $this->getWebsiteIds();
            if (is_string($websiteIds) && !empty($websiteIds)) {
                $this->setWebsiteIds(explode(',', $websiteIds));
            }
        }

        /**
         * Prepare customer group Ids if applicable and if they were set as string in comma separated format.
         * Backwards compatibility.
         */
        if ($this->hasCustomerGroupIds()) {
            $groupIds = $this->getData('customer_group_ids');
            if (is_string($groupIds) && !empty($groupIds)) {
                $this->setCustomerGroupIds(explode(',', $groupIds));
            }
        }

        parent::_beforeSave();
        return $this;
    }

    /**
     * Set rule combine conditions model
     *
     * @param Mage_Rule_Model_Condition_Combine $conditions
     *
     * @return Mage_Rule_Model_Abstract
     */
    public function setConditions($conditions)
    {
        $this->_conditions = $conditions;
        return $this;
    }

    /**
     * Retrieve rule combine conditions model
     *
     * @return Mage_Rule_Model_Condition_Combine
     */
    public function getConditions()
    {
        if (empty($this->_conditions)) {
            $this->_resetConditions();
        }

        // Load rule conditions if it is applicable
        if ($this->hasConditionsSerialized()) {
            $conditions = $this->getConditionsSerialized();
            if (!empty($conditions)) {
                $conditions = $this->_decodeRuleData($conditions, 'conditions_serialized');
                if (is_array($conditions) && !empty($conditions)) {
                    $this->_conditions->loadArray($conditions);
                }
            }
            $this->unsConditionsSerialized();
        }

        return $this->_conditions;
    }

    /**
     * Set rule actions model
     *
     * @param Mage_Rule_Model_Action_Collection|Mage_Rule_Model_Condition_Combine $actions
     *
     * @return Mage_Rule_Model_Abstract
     */
    public function setActions($actions)
    {
        $this->_actions = $actions;
        return $this;
    }

    /**
     * Retrieve rule actions model
     *
     * @return Mage_Rule_Model_Action_Collection|Mage_Rule_Model_Condition_Combine
     */
    public function getActions()
    {
        if (!$this->_actions) {
            $this->_resetActions();
        }

        // Load rule actions if it is applicable
        if ($this->hasActionsSerialized()) {
            $actions = $this->getActionsSerialized();
            if (!empty($actions)) {
                $actions = $this->_decodeRuleData($actions, 'actions_serialized');
                if (is_array($actions) && !empty($actions)) {
                    $this->_actions->loadArray($actions);
                }
            }
            $this->unsActionsSerialized();
        }

        return $this->_actions;
    }

    /**
     * Reset rule combine conditions
     *
     * @param null|Mage_Rule_Model_Condition_Combine $conditions
     *
     * @return Mage_Rule_Model_Abstract
     */
    protected function _resetConditions($conditions = null)
    {
        $conditions ??= $this->getConditionsInstance();
        $conditions->setRule($this)->setId('1')->setPrefix('conditions');
        $this->setConditions($conditions);

        return $this;
    }

    /**
     * Reset rule actions
     *
     * @param null|Mage_Rule_Model_Action_Collection|Mage_Rule_Model_Condition_Combine $actions
     *
     * @return Mage_Rule_Model_Abstract
     */
    protected function _resetActions($actions = null)
    {
        $actions ??= $this->getActionsInstance();
        $actions->setRule($this)->setId('1')->setPrefix('actions');
        $this->setActions($actions);

        return $this;
    }

    /**
     * Rule form getter
     *
     * @return \Maho\Data\Form
     */
    public function getForm()
    {
        if (!$this->_form) {
            $this->_form = new \Maho\Data\Form();
        }
        return $this->_form;
    }

    /**
     * Initialize rule model data from array
     *
     * @return Mage_Rule_Model_Abstract
     */
    public function loadPost(array $data)
    {
        // The trees come from the posted conditions and actions only, never from a posted stored value
        $data = array_filter($data, static fn(int|string $key): bool => !str_ends_with((string) $key, '_serialized'), ARRAY_FILTER_USE_KEY);
        $arr = $this->_convertFlatToRecursive($data);
        if (isset($arr['conditions'])) {
            $this->getConditions()->setConditions([])->loadArray($arr['conditions'][1]);
        }
        if (isset($arr['actions'])) {
            $this->getActions()->setActions([])->loadArray($arr['actions'][1], 'actions');
        }

        return $this;
    }

    /**
     * Set specified data to current rule.
     * Set conditions and actions recursively.
     * Convert dates into Y-m-d strings.
     *
     * @return array
     */
    protected function _convertFlatToRecursive(array $data)
    {
        $arr = [];
        foreach ($data as $key => $value) {
            if (($key === 'conditions' || $key === 'actions') && is_array($value)) {
                foreach ($value as $id => $data) {
                    $path = explode('--', (string) $id);
                    $node = & $arr;
                    for ($i = 0, $l = count($path); $i < $l; $i++) {
                        $node = & $node[$key][$path[$i]] ?? [];
                    }
                    foreach ($data as $k => $v) {
                        $node[$k] = $v;
                    }
                }
            } else {
                if (in_array($key, ['from_date', 'to_date']) && $value) {
                    $parsed = DateTime::createFromFormat(Mage_Core_Model_Locale::DATE_FORMAT, $value)
                        ?: new DateTime($value);
                    $value = $parsed->format(Mage_Core_Model_Locale::DATE_FORMAT);
                }
                $this->setData($key, $value);
            }
        }

        return $arr;
    }

    /**
     * Validate rule conditions to determine if rule can run
     *
     * @return bool
     */
    public function validate(\Maho\DataObject $object)
    {
        return $this->getConditions()->validate($object);
    }

    /**
     * Validate rule data
     *
     * @return bool|array - return true if validation passed successfully. Array with errors description otherwise
     */
    public function validateData(\Maho\DataObject $object)
    {
        $result   = [];
        $fromDate = $toDate = null;

        if ($object->hasFromDate() && $object->hasToDate()) {
            $fromDate = $object->getFromDate();
            $toDate = $object->getToDate();
        }

        if ($fromDate && $toDate) {
            $fromDate = DateTime::createFromFormat(Mage_Core_Model_Locale::DATE_FORMAT, $fromDate);
            $toDate = DateTime::createFromFormat(Mage_Core_Model_Locale::DATE_FORMAT, $toDate);

            if ($fromDate > $toDate) {
                $result[] = Mage::helper('rule')->__('End Date must be greater than Start Date.');
            }
        }

        if ($object->hasWebsiteIds()) {
            $websiteIds = $object->getWebsiteIds();
            if (empty($websiteIds)) {
                $result[] = Mage::helper('rule')->__('Websites must be specified.');
            }
        }
        if ($object->hasCustomerGroupIds()) {
            $customerGroupIds = $object->getCustomerGroupIds();
            if (empty($customerGroupIds)) {
                $result[] = Mage::helper('rule')->__('Customer Groups must be specified.');
            }
        }

        return empty($result) ? true : $result;
    }

    /**
     * Check availability to delete rule
     *
     * @return bool
     */
    public function isDeleteable()
    {
        return $this->_isDeleteable;
    }

    /**
     * Set is rule can be deleted flag
     *
     * @param bool $value
     *
     * @return Mage_Rule_Model_Abstract
     */
    public function setIsDeleteable($value)
    {
        $this->_isDeleteable = (bool) $value;
        return $this;
    }

    /**
     * Check if rule is readonly
     *
     * @return bool
     */
    public function isReadonly()
    {
        return $this->_isReadonly;
    }

    /**
     * Set is readonly flag to rule
     *
     * @param bool $value
     *
     * @return Mage_Rule_Model_Abstract
     */
    public function setIsReadonly($value)
    {
        $this->_isReadonly = (bool) $value;
        return $this;
    }

    /**
     * Get rule associated website Ids
     *
     * @return array
     */
    public function getWebsiteIds()
    {
        if (!$this->hasWebsiteIds()) {
            $websiteIds = $this->_getResource()->getWebsiteIds($this->getId());
            $this->setData('website_ids', (array) $websiteIds);
        }
        $value = $this->getData('website_ids');
        if (is_array($value)) {
            return $value;
        }
        $value = (string) $value;
        return $value === '' ? [] : explode(',', $value);
    }

    /**
     * @param list<int|string> $value
     */
    public function setWebsiteIds(array $value): static
    {
        return $this->setData('website_ids', $value);
    }

    public function getActionsSerialized(): ?string
    {
        $value = $this->getData('actions_serialized');
        return $value === null ? null : (string) $value;
    }

    public function setActionsSerialized(?string $value): static
    {
        return $this->setData('actions_serialized', $value);
    }

    public function getConditionsSerialized(): ?string
    {
        $value = $this->getData('conditions_serialized');
        return $value === null ? null : (string) $value;
    }

    public function setConditionsSerialized(?string $value): static
    {
        return $this->setData('conditions_serialized', $value);
    }

    /**
     * Older code sets the groups as a comma-separated string, so a string becomes a list.
     */
    public function getCustomerGroupIds(): ?array
    {
        $value = $this->getData('customer_group_ids');
        return $value === null || is_array($value) ? $value : explode(',', (string) $value);
    }

    /**
     * @param list<int|string> $value
     */
    public function setCustomerGroupIds(array $value): static
    {
        return $this->setData('customer_group_ids', $value);
    }

    public function getDiscountAmount(): ?float
    {
        $value = $this->getData('discount_amount');
        return $value === null ? null : (float) $value;
    }
}
