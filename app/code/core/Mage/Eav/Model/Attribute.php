<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

abstract class Mage_Eav_Model_Attribute extends Mage_Eav_Model_Entity_Attribute
{
    /**
     * Name of the module
     * Override it
     */
    //const MODULE_NAME = 'Mage_Eav';
    /**
     * Prefix of model events object
     */
    #[\Override]
    protected string $_eventObject = 'attribute';

    /**
     * Active Website instance
     */
    protected ?Mage_Core_Model_Website $_website = null;

    /**
     * Set active website instance
     */
    public function setWebsite(Mage_Core_Model_Website|int $website): static
    {
        $this->_website = Mage::app()->getWebsite($website);
        return $this;
    }

    /**
     * Return active website instance
     */
    public function getWebsite(): Mage_Core_Model_Website
    {
        $this->_website ??= Mage::app()->getWebsite();
        return $this->_website;
    }

    #[\Override]
    protected function _afterSave(): static
    {
        Mage::getSingleton('eav/config')->clear();
        return parent::_afterSave();
    }

    /**
     * @throws \RuntimeException
     */
    #[\Override]
    protected function _getResource(): Mage_Eav_Model_Resource_Attribute
    {
        $resource = parent::_getResource();
        if (!$resource instanceof Mage_Eav_Model_Resource_Attribute) {
            throw new \RuntimeException('The resource model of an attribute must extend Mage_Eav_Model_Resource_Attribute.');
        }
        return $resource;
    }

    /**
     * Return forms in which the attribute
     *
     * @return list<string> The form codes
     */
    public function getUsedInForms(): ?array
    {
        $forms = $this->getData('used_in_forms');
        if (is_null($forms)) {
            $forms = $this->_getResource()->getUsedInForms($this);
            $this->setData('used_in_forms', $forms);
        }
        return $forms;
    }

    /**
     * Return scope value by key
     */
    protected function _getScopeValue(string $key): mixed
    {
        $scopeKey = sprintf('scope_%s', $key);
        return $this->getData($scopeKey) ?? $this->getData($key);
    }

    /**
     * Return is attribute value required
     */
    #[\Override]
    public function getIsRequired(): ?bool
    {
        $value = $this->_getScopeValue('is_required');
        return $value === null ? null : (bool) $value;
    }

    /**
     * Return is visible attribute flag
     */
    #[\Override]
    public function getIsVisible(): ?bool
    {
        $value = $this->_getScopeValue('is_visible');
        return $value === null ? null : (bool) $value;
    }

    /**
     * Return default value for attribute
     */
    #[\Override]
    public function getDefaultValue(): ?string
    {
        $value = $this->_getScopeValue('default_value');
        return $value === null ? null : (string) $value;
    }

    /**
     * Return count of lines for multiply line attribute
     */
    public function getMultilineCount(): ?int
    {
        $value = $this->_getScopeValue('multiline_count');
        return $value === null ? null : (int) $value;
    }
}
