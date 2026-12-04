<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @method Mage_Sales_Model_Resource_Order_Status _getResource()
 * @method Mage_Sales_Model_Resource_Order_Status getResource()
 * @method Mage_Sales_Model_Resource_Order_Status_Collection getCollection()
 *
 * @method bool hasStoreLabels()
 */
class Mage_Sales_Model_Order_Status extends Mage_Core_Model_Abstract
{
    public const string CODE_PATTERN = '/^[a-z][a-z0-9_]{1,31}$/D';

    #[\Override]
    protected function _construct()
    {
        $this->_init('sales/order_status');
    }

    /**
     * An existing status keeps a code that it has from before this rule. A color that is not a hex color is removed.
     *
     * @throws Mage_Core_Exception_Input when the code is new and is not a valid status code
     */
    #[\Override]
    protected function _beforeSave()
    {
        $code = $this->getData('status');
        $isOldCode = $this->getOrigData('status') !== null && (string) $this->getOrigData('status') === (string) $code;
        if (!$isOldCode && (!is_string($code) || preg_match(self::CODE_PATTERN, $code) !== 1)) {
            new Mage_Core_Exception_Input()->addError('status', Mage::helper('core')->__(
                'Please use only letters (a-z), numbers (0-9) or underscore(_) in this field, first character should be a letter.',
            ))->throwIfErrors();
        }

        $color = $this->getData('color');
        if ($color !== null && (!is_string($color) || preg_match(\Maho\Data\Form\Element\Color::VALIDATION_REGEX_WITH_HASH, $color) !== 1)) {
            $this->setData('color');
        }

        return parent::_beforeSave();
    }

    /**
     * Assign order status to particular state
     *
     * @param string  $state
     * @param bool $isDefault make the status as default one for state
     * @return $this
     */
    public function assignState($state, $isDefault = false)
    {
        $this->_getResource()->beginTransaction();
        try {
            $this->_getResource()->assignState($this->getStatus(), $state, $isDefault);
            $this->_getResource()->commit();
        } catch (Exception $e) {
            $this->_getResource()->rollBack();
            throw $e;
        }
        return $this;
    }

    /**
     * Unassigns order status from particular state
     *
     * @param string  $state
     * @return $this
     */
    public function unassignState($state)
    {
        $this->_getResource()->beginTransaction();
        try {
            $this->_getResource()->unassignState($this->getStatus(), $state);
            $this->_getResource()->commit();
        } catch (Exception $e) {
            $this->_getResource()->rollBack();
            throw $e;
        }
        return $this;
    }

    /**
     * Getter for status labels per store
     *
     * @return array
     */
    public function getStoreLabels()
    {
        if ($this->hasData('store_labels')) {
            return $this->_getData('store_labels');
        }
        $labels = $this->_getResource()->getStoreLabels($this);
        $this->setData('store_labels', $labels);
        return $labels;
    }

    /**
     * Get status label by store
     *
     * @param mixed $store
     * @return string
     */
    public function getStoreLabel($store = null)
    {
        $store = Mage::app()->getStore($store);
        if (!$store->isAdmin()) {
            $labels = $this->getStoreLabels();
            if (isset($labels[$store->getId()])) {
                return $labels[$store->getId()];
            }
        }
        return Mage::helper('sales')->__($this->getLabel());
    }

    /**
     * Load default status per state
     *
     * @param string $state
     * @return Mage_Sales_Model_Order_Status
     */
    public function loadDefaultByState($state)
    {
        $this->load($state, 'default_state');
        return $this;
    }

    public function getLabel(): ?string
    {
        $value = $this->getData('label');
        return $value === null ? null : (string) $value;
    }

    public function getStatus(): ?string
    {
        $value = $this->getData('status');
        return $value === null ? null : (string) $value;
    }

}
