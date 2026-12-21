<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element extends Mage_Adminhtml_Block_Widget_Form_Renderer_Fieldset_Element
{
    /**
     * Initialize block template
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('catalog/form/renderer/fieldset/element.phtml');
    }

    public function getDataObject(): ?Mage_Catalog_Model_Abstract
    {
        $object = $this->getElement()->getForm()->getDataObject();
        return $object instanceof Mage_Catalog_Model_Abstract ? $object : null;
    }

    /**
     * Retireve associated with element attribute object
     */
    public function getAttribute(): ?Mage_Catalog_Model_Resource_Eav_Attribute
    {
        return $this->getElement()->getEntityAttribute();
    }

    /**
     * Retrieve associated attribute code
     */
    public function getAttributeCode(): ?string
    {
        return $this->getAttribute()->getAttributeCode();
    }

    /**
     * Check "Use default" checkbox display availability
     */
    public function canDisplayUseDefault(): bool
    {
        if (!$attribute = $this->getAttribute()) {
            return false;
        }

        if (!$attribute->isScopeGlobal()
            && $this->getDataObject()
            && $this->getDataObject()->getId()
            && $this->getDataObject()->getStoreId()
        ) {
            // A form can attach a synthetic attribute code, such as simple_product_*:
            // only a real EAV attribute has a store view default.
            $entityTypeId = $attribute->getEntityTypeId();
            $eavAttribute = $entityTypeId
                ? Mage::getSingleton('eav/config')->getAttribute($entityTypeId, (string) $attribute->getAttributeCode())
                : false;
            return $eavAttribute !== false && (bool) $eavAttribute->getId();
        }

        return false;
    }

    /**
     * Check default value usage fact
     */
    public function usedDefault(): bool
    {
        $attributeCode = $this->getAttribute()->getAttributeCode();
        $defaultValue = $this->getDataObject()->getAttributeDefaultValue($attributeCode);
        if (!$this->getDataObject()->getExistsStoreValueFlag($attributeCode)) {
            return true;
        }

        if ($this->getElement()->getValue() == $defaultValue
            && $this->getDataObject()->getStoreId() != $this->_getDefaultStoreId()) {
            return false;
        }
        if ($defaultValue === false && !$this->getAttribute()->getIsRequired() && $this->getElement()->getValue()) {
            return false;
        }
        return $defaultValue === false;
    }

    /**
     * Check whether a global-scope attribute is being edited on a specific store view,
     * where it cannot legitimately be overridden (global attributes have no per-store value)
     */
    public function isGlobalAttributeEditedInStoreScope(): bool
    {
        $attribute = $this->getAttribute();
        if ($attribute === null || !$attribute->isScopeGlobal()) {
            return false;
        }

        $dataObject = $this->getDataObject();
        return $dataObject !== null && (bool) $dataObject->getStoreId();
    }

    /**
     * Disable field in default value using case
     */
    public function checkFieldDisable(): static
    {
        if ($this->canDisplayUseDefault() && $this->usedDefault()) {
            $this->getElement()->setDisabled(true);
        }
        if ($this->isGlobalAttributeEditedInStoreScope()) {
            $this->getElement()->setDisabled(true);
        }
        return $this;
    }

    /**
     * Retrieve label of attribute scope
     *
     * GLOBAL | WEBSITE | STORE
     */
    public function getScopeLabel(): string
    {
        $html = '';
        $attribute = $this->getElement()->getEntityAttribute();
        if (!$attribute || Mage::app()->isSingleStoreMode() || $attribute->getFrontendInput() == 'gallery') {
            return $html;
        }

        /*
         * Check if the current attribute is a 'price' attribute. If yes, check
         * the config setting 'Catalog Price Scope' and modify the scope label.
         */
        $isGlobalPriceScope = false;
        if ($attribute->getFrontendInput() == 'price') {
            $priceScope = Mage::getStoreConfig('catalog/price/scope');
            if ($priceScope == 0) {
                $isGlobalPriceScope = true;
            }
        }

        if ($attribute->isScopeGlobal() || $isGlobalPriceScope) {
            $html .= Mage::helper('adminhtml')->__('[GLOBAL]');
        } elseif ($attribute->isScopeWebsite()) {
            $html .= Mage::helper('adminhtml')->__('[WEBSITE]');
        } elseif ($attribute->isScopeStore()) {
            $html .= Mage::helper('adminhtml')->__('[STORE VIEW]');
        }

        return $html;
    }

    public function getElementLabelHtml(): string
    {
        $element = $this->getElement();
        $label = $element->getLabel();
        if (!empty($label)) {
            $element->setLabel($this->__($label));
        }
        return $element->getLabelHtml();
    }

    public function getElementHtml(): string
    {
        return $this->getElement()->getElementHtml();
    }

    /**
     * Default sore ID getter
     */
    protected function _getDefaultStoreId(): int
    {
        return Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID;
    }
}
