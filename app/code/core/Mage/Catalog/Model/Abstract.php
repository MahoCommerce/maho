<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Abstract model for catalog entities
 *
 * @package    Mage_Catalog
 */
abstract class Mage_Catalog_Model_Abstract extends Mage_Core_Model_Abstract
{
    /**
     * Identifier of default store
     * used for loading default data for entity
     */
    public const int DEFAULT_STORE_ID = 0;

    /**
     * Attribute default values
     *
     * This array contain default values for attributes which was redefine
     * value for store
     *
     * @var array<string, mixed>
     */
    protected array $_defaultValues = [];

    /**
     * This array contains codes of attributes which have value in current store
     *
     * @var array<string, true>
     */
    protected array $_storeValuesFlags = [];

    /**
     * Locked attributes
     *
     * @var array<string, true>
     */
    protected array $_lockedAttributes = [];

    /**
     * Is model deletable
     */
    protected bool $_isDeleteable = true;

    /**
     * Is model readonly
     */
    protected bool $_isReadonly = false;

    /**
     * Lock attribute
     *
     * @return $this
     */
    public function lockAttribute(string $attributeCode): static
    {
        $this->_lockedAttributes[$attributeCode] = true;
        return $this;
    }

    /**
     * Unlock attribute
     *
     * @return $this
     */
    public function unlockAttribute(string $attributeCode): static
    {
        if ($this->isLockedAttribute($attributeCode)) {
            unset($this->_lockedAttributes[$attributeCode]);
        }

        return $this;
    }

    /**
     * Unlock all attributes
     *
     * @return $this
     */
    public function unlockAttributes(): static
    {
        $this->_lockedAttributes = [];
        return $this;
    }

    /**
     * Retrieve locked attributes
     *
     * @return list<string>
     */
    public function getLockedAttributes(): array
    {
        return array_keys($this->_lockedAttributes);
    }

    /**
     * Checks that model have locked attributes
     */
    public function hasLockedAttributes(): bool
    {
        return !empty($this->_lockedAttributes);
    }

    /**
     * Retrieve locked attributes
     *
     * @param string $attributeCode
     */
    public function isLockedAttribute(int|string|null $attributeCode): bool
    {
        return isset($this->_lockedAttributes[$attributeCode]);
    }

    /**
     * Overwrite data in the object.
     *
     * $key can be string or array.
     * If $key is string, the attribute value will be overwritten by $value
     *
     * If $key is an array, it will overwrite all the data in the object.
     *
     * $isChanged will specify if the object needs to be saved after an update.
     * @param array<mixed>|int|string|false|null $key
     */
    #[\Override]
    public function setData(array|string|int|false|null $key, mixed $value = null): static
    {
        if ($this->hasLockedAttributes()) {
            if (is_array($key)) {
                foreach ($this->getLockedAttributes() as $attribute) {
                    if (isset($key[$attribute])) {
                        unset($key[$attribute]);
                    }
                }
            } elseif ($this->isLockedAttribute($key)) {
                return $this;
            }
        } elseif ($this->isReadonly()) {
            return $this;
        }

        return parent::setData($key, $value);
    }

    /**
     * Unset data from the object.
     *
     * $key can be a string only. Array will be ignored.
     *
     * $isChanged will specify if the object needs to be saved after an update.
     */
    #[\Override]
    public function unsetData(string|false|null $key = null): static
    {
        if ((!is_null($key) && $this->isLockedAttribute($key))
            || $this->isReadonly()
        ) {
            return $this;
        }

        return parent::unsetData($key);
    }

    /**
     * Get collection instance
     *
     * @return Mage_Catalog_Model_Resource_Collection_Abstract<static>
     * @throws \RuntimeException
     */
    #[\Override]
    public function getResourceCollection(): Mage_Catalog_Model_Resource_Collection_Abstract
    {
        $collection = parent::getResourceCollection();
        if (!$collection instanceof Mage_Catalog_Model_Resource_Collection_Abstract) {
            throw new \RuntimeException("Collection {$this->_resourceCollectionName} is not a catalog collection.");
        }
        return $collection->setStoreId($this->getStoreId());
    }

    /**
     * Load entity by attribute
     *
     * @param Mage_Eav_Model_Entity_Attribute_Interface|int|string|list<array<string, mixed>> $attribute An attribute, or a list of conditions that match with OR
     * @param int|string|array<string, mixed>|null $value A value, or a condition such as ['in' => [1, 2]]
     * @param list<string>|string $additionalAttributes
     */
    public function loadByAttribute(
        Mage_Eav_Model_Entity_Attribute_Interface|int|string|array $attribute,
        int|string|array|null $value,
        string|array $additionalAttributes = '*',
    ): static|false {
        $collection = $this->getResourceCollection()
            ->addAttributeToSelect($additionalAttributes)
            ->addAttributeToFilter($attribute, $value)
            ->setPage(1, 1);

        foreach ($collection as $object) {
            return $object;
        }
        return false;
    }

    /**
     * Retrieve sore object
     *
     * @return Mage_Core_Model_Store
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        return Mage::app()->getStore($this->getStoreId());
    }

    /**
     * Retrieve all store ids of object current website
     *
     * @return array<int, int>
     */
    public function getWebsiteStoreIds(): array
    {
        return $this->getStore()->getWebsite()->getStoreIds();
    }

    /**
     * Adding attribute code and value to default value registry
     *
     * Default value existing is flag for using store value in data
     *
     * @param string $attributeCode
     * @param mixed $value the value of the attribute in the default store
     * @return  $this
     */
    public function setAttributeDefaultValue(?string $attributeCode, mixed $value): static
    {
        $this->_defaultValues[$attributeCode] = $value;
        return $this;
    }

    /**
     * Retrieve default value for attribute code
     *
     * @param   string $attributeCode
     * @return  mixed the value of the attribute in the default store, or false when no value is recorded
     */
    public function getAttributeDefaultValue(?string $attributeCode): mixed
    {
        return array_key_exists($attributeCode, $this->_defaultValues) ? $this->_defaultValues[$attributeCode] : false;
    }

    /**
     * Set attribute code flag if attribute has value in current store and does not use
     * value of default store as value
     *
     * @param   string $attributeCode
     * @return  $this
     */
    public function setExistsStoreValueFlag(?string $attributeCode): static
    {
        $this->_storeValuesFlags[$attributeCode] = true;
        return $this;
    }

    /**
     * Check if object attribute has value in current store
     *
     * @param   string $attributeCode
     */
    public function getExistsStoreValueFlag(?string $attributeCode): bool
    {
        return array_key_exists($attributeCode, $this->_storeValuesFlags);
    }

    public function unsExistsStoreValueFlag(string $attributeCode): static
    {
        unset($this->_storeValuesFlags[$attributeCode]);
        return $this;
    }

    /**
     * Return the value that the store view inherits for $attributeCode: the recorded default value, else the loaded
     * value when the store view had no value of its own, else null.
     */
    public function getInheritedValue(string $attributeCode): mixed
    {
        $default = $this->getAttributeDefaultValue($attributeCode);
        if ($default !== false) {
            return $default;
        }
        return $this->getExistsStoreValueFlag($attributeCode) ? null : $this->getOrigData($attributeCode);
    }

    /**
     * Make the store view use the default value of the attribute $attributeCode. The data gets the default value
     * now, and the next save deletes the store view value. A locked attribute or a read-only model does not change,
     * as with setData().
     */
    public function useDefaultValue(string $attributeCode): static
    {
        if ($this->hasLockedAttributes() ? $this->isLockedAttribute($attributeCode) : $this->isReadonly()) {
            return $this;
        }
        $this->setData($attributeCode, $this->getInheritedValue($attributeCode));
        $codes = $this->getUseDefault() ?? [];
        if (!in_array($attributeCode, $codes, true)) {
            $codes[] = $attributeCode;
        }
        return $this->setUseDefault($codes);
    }

    public function usesDefaultValue(string $attributeCode): bool
    {
        return in_array($attributeCode, $this->getUseDefault() ?? [], true);
    }

    /**
     * Codes of the attributes whose store view value the next save deletes
     *
     * @return list<string>|null
     */
    public function getUseDefault(): ?array
    {
        $value = $this->getData('use_default');
        return is_array($value) ? array_values(array_map(strval(...), $value)) : null;
    }

    /**
     * @param list<string>|null $value
     */
    public function setUseDefault(?array $value): static
    {
        return $this->setData('use_default', $value);
    }

    /**
     * Before save unlock attributes
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $this->unlockAttributes();
        $this->_sanitizeWysiwygAttributes();
        return parent::_beforeSave();
    }

    /**
     * The save deleted the store view values, so a later save must not delete them again
     */
    #[\Override]
    protected function _afterSave(): static
    {
        parent::_afterSave();
        $this->unsetData('use_default');
        return $this;
    }

    /**
     * Sanitize the rich-text attributes of this entity (product description, category description,
     * any custom WYSIWYG-enabled attribute).
     *
     * This covers the markup authored in the field. It is not a complete boundary: what a directive
     * resolves to at render is not sanitized, so a crafted parameter — or a value pulled in by
     * {{customvar}} or {{config}} — still reaches the page unescaped.
     *
     * WYSIWYG-enabled attributes are exactly the ones Mage_Catalog_Helper_Output renders through
     * the template processor, so they are the ones that may hold template directives — hence
     * filterPreservingDirectives(), which sanitizes without mangling them. No link filtering:
     * a description links to other pages of the same catalog.
     *
     * Bulk import writes attribute values straight to the DB rather than through the model, so it
     * is unaffected; admin, API and programmatic saves all pass through here.
     */
    protected function _sanitizeWysiwygAttributes(): void
    {
        $resource = $this->getResource();
        if (!$resource instanceof Mage_Eav_Model_Entity_Abstract) {
            return;
        }
        $entityType = $resource->getEntityType();

        /** @var Mage_Eav_Model_Config $config */
        $config = Mage::getSingleton('eav/config');
        // Membership test first: getAttribute() hydrates a model for every code it is handed,
        // including the non-attribute keys an entity carries around (stores, category_ids, …).
        $attributeCodes = array_flip($config->getEntityAttributeCodes($entityType));

        $filter = Mage::getSingleton('core/input_filter_maliciousCode');
        // The processor Mage_Catalog_Helper_Output renders these attributes with. It resolves far
        // fewer directives than the CMS one, and masking a directive it cannot resolve would emit
        // it verbatim on the storefront — so the mask has to be derived from this exact instance.
        //
        // The stored value keeps its directives even for a store view with parse_url_directives
        // off. Deciding that here would be both wrong and destructive: the flag is per store view
        // and can be changed long after the save, and running the plain filter over a directive
        // mangles it into a broken %7B%7B… URL — permanently, for every store, over a setting that
        // is only about one. Safety belongs at the point of use, so Mage_Catalog_Helper_Output
        // strips unresolved directives when the rendering store will not resolve them.
        $renderer = Mage::helper('catalog')->getPageTemplateProcessor();

        $fields = [];
        foreach ($this->getData() as $code => $value) {
            if (!is_string($value) || $value === '' || !isset($attributeCodes[$code])) {
                continue;
            }
            $attribute = $config->getAttribute($entityType, $code);
            if ($attribute && $attribute->getIsWysiwygEnabled()) {
                $fields[] = $code;
            }
        }

        $filter->sanitizeFields($this, $fields, renderer: $renderer);
    }

    /**
     * Checks model is deletable
     */
    public function isDeleteable(): bool
    {
        return $this->_isDeleteable;
    }

    /**
     * Set is deletable flag
     *
     * @return $this
     */
    public function setIsDeleteable(bool $value): static
    {
        $this->_isDeleteable = (bool) $value;
        return $this;
    }

    /**
     * Checks model is deletable
     */
    public function isReadonly(): bool
    {
        return $this->_isReadonly;
    }

    /**
     * Set is deletable flag
     *
     * @return $this
     */
    public function setIsReadonly(bool $value): static
    {
        $this->_isReadonly = (bool) $value;
        return $this;
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }
}
