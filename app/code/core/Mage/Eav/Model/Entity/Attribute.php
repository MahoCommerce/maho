<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @method Mage_Eav_Model_Resource_Entity_Attribute _getResource()
 * @method Mage_Eav_Model_Resource_Entity_Attribute getResource()
 * @method Mage_Eav_Model_Resource_Entity_Attribute_Collection getCollection()
 * @method Mage_Eav_Model_Resource_Entity_Attribute_Collection getResourceCollection()
 *
 * @method $this unsIsVisible()
 */
class Mage_Eav_Model_Entity_Attribute extends Mage_Eav_Model_Entity_Attribute_Abstract
{
    /**
     * Prefix of model events names
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix                         = 'eav_entity_attribute';

<<<<<<< HEAD
    public const ATTRIBUTE_CODE_MAX_LENGTH                 = 64;
=======
    public const int ATTRIBUTE_CODE_MAX_LENGTH                 = 64;

    /** The code of a new attribute: a letter a-z, then letters a-z, digits and underscores. "event" is not a valid code. */
    public const string ATTRIBUTE_CODE_PATTERN = '/^(?!event$)[a-z][a-z_0-9]{1,254}$/D';

    /**
     * The code that a save of the model accepts for a new or changed attribute: a letter, then letters, digits and
     * underscores. SQL uses the code of a static attribute as a column name.
     */
    public const string ATTRIBUTE_CODE_IDENTIFIER_PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]*$/D';

    public const int LABEL_MAX_LENGTH = 255;
>>>>>>> 358034a5 (Fixed the security issues that OpenMage 20.19.2 fixed: admin permissions, escaping, attribute codes, legacy API, layout updates and Dataflow profiles (#2045))

    /**
     * Parameter name in event
     *
     * In observe method you can use $observer->getEvent()->getAttribute() in this case
     *
     * @var string
     */
    #[\Override]
    protected $_eventObject = 'attribute';

    public const CACHE_TAG         = 'EAV_ATTRIBUTE';
    #[\Override]
    protected $_cacheTag    = 'EAV_ATTRIBUTE';

    /**
     * Retrieve default attribute backend model by attribute code
     *
     * @return string
     */
    #[\Override]
    protected function _getDefaultBackendModel()
    {
        return match ($this->getAttributeCode()) {
            'created_at' => 'eav/entity_attribute_backend_time_created',
            'updated_at' => 'eav/entity_attribute_backend_time_updated',
            'store_id' => 'eav/entity_attribute_backend_store',
            'increment_id' => 'eav/entity_attribute_backend_increment',
            default => parent::_getDefaultBackendModel(),
        };
    }

    /**
     * Retrieve default attribute frontend model
     *
     * @return string
     */
    #[\Override]
    protected function _getDefaultFrontendModel()
    {
        return parent::_getDefaultFrontendModel();
    }

    /**
     * Get default source model
     */
    #[\Override]
    public function getDefaultSourceModel(): string
    {
        if ($this->getAttributeCode() == 'store_id') {
            return 'eav/entity_attribute_source_store';
        }
        return parent::getDefaultSourceModel();
    }

    /**
     * Retrieve default attribute source model
     *
     * @return string
     */
    #[\Override]
    #[\Deprecated(message: 'since 26.1 use getDefaultSourceModel() instead')]
    protected function _getDefaultSourceModel()
    {
        return $this->getDefaultSourceModel();
    }

    /**
     * Delete entity
     *
     * @return Mage_Eav_Model_Resource_Entity_Attribute
     */
    public function deleteEntity()
    {
        return $this->_getResource()->deleteEntity($this);
    }

    /**
     * Load entity_attribute_id into $this by $this->attribute_set_id
     *
     * @return $this
     */
    public function loadEntityAttributeIdBySet()
    {
        // load attributes collection filtered by attribute_id and attribute_set_id
        $filteredAttributes = $this->getResourceCollection()
            ->setAttributeSetFilter($this->getAttributeSetId())
            ->addFieldToFilter('entity_attribute.attribute_id', $this->getId())
            ->load();
        if (count($filteredAttributes) > 0) {
            // getFirstItem() can be used as we can have one or zero records in the collection
            $this->setEntityAttributeId($filteredAttributes->getFirstItem()->getEntityAttributeId());
        }
        return $this;
    }

    /**
<<<<<<< HEAD
=======
     * Return the code that the database holds for this attribute. A model that Mage_Eav_Model_Config builds has no
     * original data, so getOrigData() cannot give it.
     */
    protected function getStoredAttributeCode(): ?string
    {
        $storedCode = $this->getOrigData('attribute_code');
        if ($storedCode !== null || !$this->getId()) {
            return $storedCode === null ? null : (string) $storedCode;
        }

        $resource = $this->_getResource();
        $storedCode = $resource->getReadConnection()->fetchOne(
            $resource->getReadConnection()->select()
                ->from($resource->getMainTable(), ['attribute_code'])
                ->where('attribute_id = ?', (int) $this->getId()),
        );

        return $storedCode === false ? null : (string) $storedCode;
    }

    /**
     * The column limits the length of the code. A new code, and a code that changed since the load, must match
     * ATTRIBUTE_CODE_IDENTIFIER_PATTERN. Mage_Eav_Service_Attribute checks the rules of the admin form and of the
     * API with getValidationErrors(), so a setup script can save a code that the form refuses.
     *
>>>>>>> 358034a5 (Fixed the security issues that OpenMage 20.19.2 fixed: admin permissions, escaping, attribute codes, legacy API, layout updates and Dataflow profiles (#2045))
     * @throws Mage_Eav_Exception
     */
    #[\Override]
    protected function _beforeSave()
    {
<<<<<<< HEAD
        /**
         * Check for maximum attribute_code length
         */
        if (isset($this->_data['attribute_code'])) {
            if (!Mage::helper('core')->isValidLength($this->_data['attribute_code'], null, self::ATTRIBUTE_CODE_MAX_LENGTH)) {
                throw Mage::exception('Mage_Eav', Mage::helper('eav')->__('Maximum length of attribute code must be less then %s symbols', self::ATTRIBUTE_CODE_MAX_LENGTH));
            }
=======
        $code = $this->_data['attribute_code'] ?? null;
        if ($code !== null && (!is_string($code) || !preg_match(self::ATTRIBUTE_CODE_IDENTIFIER_PATTERN, $code))
            && ($this->isObjectNew() || $code !== $this->getStoredAttributeCode())
        ) {
            throw Mage::exception('Mage_Eav', Mage::helper('eav')->__('The attribute code can contain only letters (a-z, A-Z), digits (0-9) and underscores (_). The first character must be a letter.'));
        }

        if (isset($this->_data['attribute_code'])
            && !Mage::helper('core')->isValidLength($this->_data['attribute_code'], null, self::ATTRIBUTE_CODE_MAX_LENGTH)
        ) {
            throw Mage::exception('Mage_Eav', Mage::helper('eav')->__('Maximum length of attribute code must be less then %s symbols', self::ATTRIBUTE_CODE_MAX_LENGTH));
>>>>>>> 358034a5 (Fixed the security issues that OpenMage 20.19.2 fixed: admin permissions, escaping, attribute codes, legacy API, layout updates and Dataflow profiles (#2045))
        }

        $defaultValue   = $this->getDefaultValue();
        $hasDefaultValue = ((string) $defaultValue != '');

        if ($this->getBackendType() == 'decimal' && $hasDefaultValue) {
            // Use NumberFormatter to validate and normalize the number
            $parsedValue = Mage::app()->getLocale()->normalizeNumber($defaultValue);

            if ($parsedValue === false) {
                throw Mage::exception('Mage_Eav', Mage::helper('eav')->__('Invalid default decimal value'));
            }

            $this->setDefaultValue((string) $parsedValue);
        }

        if ($this->getBackendType() == 'datetime') {
            if (!$this->getBackendModel()) {
                $this->setBackendModel('eav/entity_attribute_backend_datetime');
            }

            if (!$this->getFrontendModel()) {
                $this->setFrontendModel('eav/entity_attribute_frontend_datetime');
            }

            // save default date value as timestamp
            if ($hasDefaultValue) {
                $format = Mage::app()->getLocale()->getDateFormat(Mage_Core_Model_Locale::FORMAT_TYPE_SHORT);
                try {
                    $parsed = DateTime::createFromFormat($format, $defaultValue);
                    $defaultValue = ($parsed !== false ? $parsed : new DateTime($defaultValue))->getTimestamp();
                    $this->setDefaultValue($defaultValue);
                } catch (Exception) {
                    throw Mage::exception('Mage_Eav', Mage::helper('eav')->__('Invalid default date'));
                }
            }
        }

        if ($this->getBackendType() == 'gallery') {
            if (!$this->getBackendModel()) {
                $this->setBackendModel('eav/entity_attribute_backend_media');
            }
        }

        return parent::_beforeSave();
    }

    /**
     * Save additional data
     */
    #[\Override]
    protected function _afterSave()
    {
        $this->_getResource()->saveInSetIncluding($this);
        return parent::_afterSave();
    }

    /**
     * Detect backend storage type using frontend input type
     *
     * @return string backend_type field value
     * @param string $type frontend_input field value
     */
    public function getBackendTypeByInput($type)
    {
        $field = null;
        $field = match ($type) {
            'text', 'gallery', 'media_image', 'file' => 'varchar',
            'image', 'textarea', 'multiselect' => 'text',
            'date' => 'datetime',
            'select', 'boolean' => 'int',
            'price' => 'decimal',
            default => $field,
        };

        return $field;
    }

    /**
     * Detect default value using frontend input type
     *
     * @return string default_value field value
     * @param string $type frontend_input field name
     */
    public function getDefaultValueByInput($type)
    {
        $field = '';
        switch ($type) {
            case 'select':
            case 'gallery':
            case 'media_image':
                break;
            case 'multiselect':
                $field = null;
                break;

            case 'text':
            case 'price':
            case 'image':
            case 'weight':
                $field = 'default_value_text';
                break;

            case 'textarea':
                $field = 'default_value_textarea';
                break;

            case 'date':
                $field = 'default_value_date';
                break;

            case 'boolean':
                $field = 'default_value_yesno';
                break;
        }

        return $field;
    }

    /**
     * Retrieve attribute codes by frontend type
     *
     * @param string $type
     * @return array
     */
    public function getAttributeCodesByFrontendType($type)
    {
        return $this->getResource()->getAttributeCodesByFrontendType($type);
    }

    /**
     * Return array of labels of stores
     *
     * @return array
     */
    public function getStoreLabels()
    {
        if (!$this->getData('store_labels')) {
            $storeLabel = $this->getResource()->getStoreLabelsByAttributeId($this->getId());
            $this->setData('store_labels', $storeLabel);
        }
        return $this->getData('store_labels');
    }

    /**
     * Return store label of attribute
     *
     * @param int|string|Mage_Core_Model_Store|null $storeId
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public function getStoreLabel($storeId = null): ?string
    {
        if ($this->hasData('store_label')) {
            $value = $this->getData('store_label');
            return $value === null ? null : (string) $value;
        }
        $store = Mage::app()->getStore($storeId);
        if (!$store->isAdmin()) {
            $labels = $this->getStoreLabels();
            if (isset($labels[$store->getId()])) {
                return (string) $labels[$store->getId()];
            }
        }
        $label = $this->getFrontendLabel();
        return is_string($label) ? $label : null;
    }

    public function getAttributeGroupId(): ?int
    {
        $value = $this->getData('attribute_group_id');
        return $value === null ? null : (int) $value;
    }

    public function setDefaultValue(int|string|null $value): static
    {
        return $this->setData('default_value', $value);
    }

    public function getEntityAttributeId(): ?int
    {
        $value = $this->getData('entity_attribute_id');
        return $value === null ? null : (int) $value;
    }

    public function setEntityAttributeId(?int $value): static
    {
        return $this->setData('entity_attribute_id', $value);
    }

    public function getFilterOptions(): ?array
    {
        return $this->getData('filter_options');
    }

    public function setFrontendLabel(?string $value): static
    {
        return $this->setData('frontend_label', $value);
    }

    public function setIsFilterable(?int $value): static
    {
        return $this->setData('is_filterable', $value);
    }

}
