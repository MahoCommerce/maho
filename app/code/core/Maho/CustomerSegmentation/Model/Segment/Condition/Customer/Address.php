<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_CustomerSegmentation
 */

declare(strict_types=1);

class Maho_CustomerSegmentation_Model_Segment_Condition_Customer_Address extends Maho_CustomerSegmentation_Model_Segment_Condition_Abstract
{
    public function __construct()
    {
        parent::__construct();
        $this->setType('customersegmentation/segment_condition_customer_address');
        $this->setValue(null);
    }

    #[\Override]
    public function loadAttributeOptions(): static
    {
        $attributes = [
            'firstname' => Mage::helper('customersegmentation')->__('First Name'),
            'lastname' => Mage::helper('customersegmentation')->__('Last Name'),
            'company' => Mage::helper('customersegmentation')->__('Company'),
            'street' => Mage::helper('customersegmentation')->__('Street Address'),
            'city' => Mage::helper('customersegmentation')->__('City'),
            'region' => Mage::helper('customersegmentation')->__('State/Province'),
            'postcode' => Mage::helper('customersegmentation')->__('ZIP/Postal Code'),
            'country_id' => Mage::helper('customersegmentation')->__('Country'),
            'telephone' => Mage::helper('customersegmentation')->__('Telephone'),
        ];
        $attributes = $this->addCustomAttributeOptions($attributes, 'customer_address');

        asort($attributes);
        $this->setAttributeOption($attributes);
        return $this;
    }

    #[\Override]
    public function getAttributeElement(): \Maho\Data\Form\Element\AbstractElement
    {
        if (!$this->hasAttributeOption()) {
            $this->loadAttributeOptions();
        }

        $element = parent::getAttributeElement();
        // Don't set ShowAsText - allow dropdown selection for customer address attributes
        return $element;
    }

    #[\Override]
    public function getInputType(): string
    {
        $custom = $this->getSelectedCustomAttribute('customer_address');
        if ($custom) {
            return $this->getCustomInputType($custom);
        }
        return match ($this->getAttribute()) {
            'country_id', 'region' => 'select',
            default => 'string',
        };
    }

    #[\Override]
    public function getValueElementType(): string
    {
        $custom = $this->getSelectedCustomAttribute('customer_address');
        if ($custom) {
            return $this->getCustomValueElementType($custom);
        }
        return match ($this->getAttribute()) {
            'country_id', 'region' => 'select',
            default => 'text',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[\Override]
    public function getOperatorSelectOptions(): array
    {
        $custom = $this->getSelectedCustomAttribute('customer_address');
        if ($custom && ($customOperators = $this->getCustomOperatorOptions($custom)) !== null) {
            return $customOperators;
        }
        return parent::getOperatorSelectOptions();
    }

    /**
     * @return list<array{value: int|string|list<array{value: int|string, label: string}>, label: string, title?: string|null}>
     */
    #[\Override]
    public function getValueSelectOptions(): array
    {
        $custom = $this->getSelectedCustomAttribute('customer_address');
        if ($custom) {
            return $this->getCustomValueOptions($custom);
        }
        $options = [];
        $options = match ($this->getAttribute()) {
            'country_id' => Mage::getResourceModel('directory/country_collection')->toOptionArray(),
            'region' => Mage::getResourceModel('directory/region_collection')->toOptionArray(),
            default => $options,
        };
        return $options;
    }

    #[\Override]
    public function getConditionsSql(\Maho\Db\Adapter\AdapterInterface $adapter, ?int $websiteId = null): string|false
    {
        $attribute = $this->getAttribute();
        $operator = $this->getMappedSqlOperator();
        $value = $this->getValue();

        if ($attribute === 'region') {
            return $this->buildRegionCondition($adapter, $operator, $value);
        }
        $custom = $this->getSelectedCustomAttribute('customer_address');
        if ($custom) {
            return 'e.entity_id IN (SELECT ca.parent_id FROM ' . $this->getCustomerAddressTable() . ' ca WHERE '
                . $this->buildCustomAttributeCondition($adapter, $custom, 'ca.entity_id') . ')';
        }

        return $this->buildAddressAttributeCondition($adapter, $attribute, $operator, $value);
    }

    /**
     * @param array<int|string>|bool|float|int|string|null $value
     */
    protected function buildAddressAttributeCondition(\Maho\Db\Adapter\AdapterInterface $adapter, string $attributeCode, string $operator, array|bool|float|int|string|null $value): string|false
    {
        $attributeData = $this->getCustomerAddressAttributeTable($attributeCode);
        if (!$attributeData) {
            return false;
        }

        $subselect = $adapter->select()
            ->from(['attr' => $attributeData['table']], ['entity_id'])
            ->where('attr.attribute_id = ?', $attributeData['attribute_id'])
            ->where($this->buildSqlCondition($adapter, 'attr.value', $operator, $value));

        return 'e.entity_id IN (SELECT ca.parent_id FROM ' . $this->getCustomerAddressTable() . ' ca WHERE ca.entity_id IN (' . $subselect . '))';
    }

    /**
     * @param array<int|string>|bool|float|int|string|null $value
     */
    protected function buildRegionCondition(\Maho\Db\Adapter\AdapterInterface $adapter, string $operator, array|bool|float|int|string|null $value): string|false
    {
        // Handle region field which can be either text (EAV varchar attribute) or region_id (EAV int attribute)
        $regionAttributeData = $this->getCustomerAddressAttributeTable('region');
        $regionIdAttributeData = $this->getCustomerAddressAttributeTable('region_id');

        $conditions = [];

        // Check text region field
        if ($regionAttributeData) {
            $regionSubselect = $adapter->select()
                ->from(['region_attr' => $regionAttributeData['table']], ['entity_id'])
                ->where('region_attr.attribute_id = ?', $regionAttributeData['attribute_id'])
                ->where($this->buildSqlCondition($adapter, 'region_attr.value', $operator, $value));
            $conditions[] = 'ca.entity_id IN (' . $regionSubselect . ')';
        }

        // Check directory region lookup via region_id
        if ($regionIdAttributeData) {
            $regionIdSubselect = $adapter->select()
                ->from(['rid_attr' => $regionIdAttributeData['table']], ['entity_id'])
                ->joinLeft(['dr' => $this->getDirectoryRegionTable()], 'rid_attr.value = dr.region_id', [])
                ->where('rid_attr.attribute_id = ?', $regionIdAttributeData['attribute_id'])
                ->where($this->buildSqlCondition($adapter, 'dr.default_name', $operator, $value));
            $conditions[] = 'ca.entity_id IN (' . $regionIdSubselect . ')';
        }

        if (empty($conditions)) {
            return false;
        }

        $combinedCondition = implode(' OR ', $conditions);
        $subselect = $adapter->select()
            ->from(['ca' => $this->getCustomerAddressTable()], ['parent_id'])
            ->where($combinedCondition);

        return 'e.entity_id IN (' . $subselect . ')';
    }

    protected function getCustomerAddressTable(): string
    {
        return Mage::getSingleton('core/resource')->getTableName('customer/address_entity');
    }

    protected function getDirectoryRegionTable(): string
    {
        return Mage::getSingleton('core/resource')->getTableName('directory/country_region');
    }

    #[\Override]
    public function getAttributeName(): string
    {
        $attributeName = parent::getAttributeName();
        return Mage::helper('customersegmentation')->__('Address') . ': ' . $attributeName;
    }

    #[\Override]
    public function asString(string $format = ''): string
    {
        $attribute = $this->getAttribute();
        $this->loadAttributeOptions();
        $attributeOptions = $this->getAttributeOption();
        $attributeLabel = is_array($attributeOptions) && isset($attributeOptions[$attribute]) ? $attributeOptions[$attribute] : $attribute;

        $operatorName = $this->getOperatorName();
        $valueName = $this->getValueName();
        return Mage::helper('customersegmentation')->__('Address') . ': ' . $attributeLabel . ' ' . $operatorName . ' ' . $valueName;
    }
}
