<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

/**
 * @phpstan-import-type ExportRow from Mage_ImportExport_Model_Export_Adapter_Abstract
 * @phpstan-import-type ExportResult from Mage_ImportExport_Model_Export_Entity_Abstract
 * @phpstan-type AddressMultiSelect array<int, array<string, array<int|string, string|false>>>
 */
class Mage_ImportExport_Model_Export_Entity_Customer extends Mage_ImportExport_Model_Export_Entity_Abstract
{
    /**
     * Permanent column names.
     *
     * Names that begins with underscore is not an attribute. This name convention is for
     * to avoid interference with same attribute name.
     */
    public const string COL_EMAIL   = 'email';
    public const string COL_WEBSITE = '_website';
    public const string COL_STORE   = '_store';

    /**
     * Overridden attributes parameters.
     *
     * @var array<string, array<string, string>>
     */
    protected array $_attributeOverrides = [
        'created_at'                  => ['backend_type' => 'datetime'],
        'reward_update_notification'  => ['source_model' => 'eav/entity_attribute_source_boolean'],
        'reward_warning_notification' => ['source_model' => 'eav/entity_attribute_source_boolean'],
    ];

    /**
     * Array of attributes codes which are disabled for export.
     *
     * @var list<string>
     */
    #[\Override]
    protected $_disabledAttrs = ['default_billing', 'default_shipping'];

    /**
     * Attributes with index (not label) value.
     *
     * @var list<string>
     */
    #[\Override]
    protected $_indexValueAttributes = ['group_id', 'website_id', 'store_id'];

    /**
     * Permanent entity columns.
     *
     * @var list<string>
     */
    #[\Override]
    protected $_permanentAttributes = [self::COL_EMAIL, self::COL_WEBSITE, self::COL_STORE];

    public function __construct()
    {
        $this->_disabledAttrs = [...$this->_disabledAttrs, ...Mage::helper('customer')->getAccountTokenAttributeCodes()];
        parent::__construct();

        $this->_initAttrValues()
                ->_initStores()
                ->_initWebsites();
    }

    /**
     * Apply filter to collection and add not skipped attributes to select.
     *
     * @template TCollection of Mage_Eav_Model_Entity_Collection_Abstract
     * @param TCollection $collection
     * @return TCollection
     */
    #[\Override]
    protected function _prepareEntityCollection(Mage_Eav_Model_Entity_Collection_Abstract $collection): Mage_Eav_Model_Entity_Collection_Abstract
    {
        // forced addition default billing and shipping addresses attributes
        return parent::_prepareEntityCollection($collection)->addAttributeToSelect(
            Mage_ImportExport_Model_Import_Entity_Customer_Address::getDefaultAddressAttrMapping(),
        );
    }

    /**
     * Export process and return temporary file through array
     *
     * This method will return following array:
     *
     * [
     *     'rows'  => count of written rows,
     *     'value' => path to created file
     * ]
     *
     * @return ExportResult
     */
    #[\Override]
    public function exportFile(): array
    {
        $this->_prepareExport();

        $writer = $this->getWriter();

        return [
            'rows'  => $writer->getRowsCount(),
            'value' => $writer->getDestination(),
        ];
    }

    /**
     * Prepare data for export and write its to temporary file through writer.
     */
    protected function _prepareExport(): void
    {
        $collection = $this->_prepareEntityCollection(Mage::getResourceModel('customer/customer_collection'));
        $validAttrCodes = $this->_getExportAttrCodes();
        $writer         = $this->getWriter();
        $defaultAddrMap = Mage_ImportExport_Model_Import_Entity_Customer_Address::getDefaultAddressAttrMapping();

        // prepare address data
        $allAddressAttributeOptions   = [];
        $addrColNames                 = [];
        $customerAddrs                = [];
        $addressAttributeCollection   = Mage::getResourceModel('customer/address_attribute_collection')
            ->addSystemHiddenFilter()
            ->addExcludeHiddenFrontendFilter();
        $addressAttributes            = [];
        $addrAttributeMultiSelect     = [];
        $customerAttributeMultiSelect = [];

        foreach ($addressAttributeCollection as $attribute) {
            $attrCode = $attribute->getAttributeCode();
            $allAddressAttributeOptions[$attrCode] = $this->_getAddressAttributeOptions($attribute);
            $addrColNames[] = Mage_ImportExport_Model_Import_Entity_Customer_Address::getColNameForAttrCode($attrCode);
        }
        foreach (Mage::getResourceModel('customer/address_collection')->addAttributeToSelect('*') as $address) {
            $addrRow = [];

            if (empty($addressAttributes)) {
                $addressAttributes = $address->getAttributes();
            }
            foreach ($allAddressAttributeOptions as $attrCode => $attrValues) {
                $column = Mage_ImportExport_Model_Import_Entity_Customer_Address::getColNameForAttrCode($attrCode);
                if ($address->getData($attrCode) !== null) {
                    if (!isset($addressAttributes[$attrCode])) {
                        $addressAttributes = array_merge($addressAttributes, $address->getAttributes());
                    }
                    $addressAttribute = $addressAttributes[$attrCode];
                    $value            = $address->getData($attrCode);

                    if ($addressAttribute->getFrontendInput() == 'multiselect') {
                        $optionIds   = explode(',', $value);
                        $optionTexts = [];
                        foreach ($optionIds as $optionId) {
                            $optionText             = $addressAttribute->getSource()->getOptionText($optionId);
                            $optionTexts[$optionId] = $optionText;
                        }
                        $addrAttributeMultiSelect[$address['parent_id']][$address->getId()][$column] = $optionTexts;
                    } elseif ($attrValues) {
                        $value = $attrValues[$value];
                    }
                    $addrRow[$column] = $value;
                }
            }
            $customerAddrs[$address['parent_id']][$address->getId()] = $addrRow;
        }

        // create export file
        $writer->setHeaderCols(array_merge(
            $this->_permanentAttributes,
            $validAttrCodes,
            ['password'],
            $addrColNames,
            array_keys($defaultAddrMap),
        ));
        foreach ($collection as $customerId => $customer) {
            $customerAddress = $customerAddrs[$customerId] ?? [];
            $addressMultiselect = $addrAttributeMultiSelect[$customerId] ?? [];

            $row          = $this->_prepareExportRow($customer, $customerAttributeMultiSelect);
            $defaultAddrs = $this->_prepareDefaultAddress($customer);

            $addrRow          = [];
            $currentAddressId = 0;
            if (isset($customerAddrs[$customerId])) {
                [$addressId, $addrRow] = $this->_getNextAddressRow($customerAddress);
                $row              = $this->_addDefaultAddressFields($defaultAddrs, $addressId, $row);
                $addrRow          = $this->_addNextAddressOptions($addressMultiselect, $addressId, $addrRow);
                $currentAddressId = $addressId;
            }
            foreach ($customerAttributeMultiSelect as $column => &$multiSelectOptions) {
                $row[$column] = array_shift($multiSelectOptions);
            }
            unset($multiSelectOptions);
            $writeRow = array_merge($row, $addrRow);
            $writer->writeRow($writeRow);

            $additionalRowsCount = $this->_getAdditionalRowsCount(
                $customerAddress,
                $addressMultiselect,
                $customerAttributeMultiSelect,
            );
            if ($additionalRowsCount) {
                for ($i = 0; $i < $additionalRowsCount; $i++) {
                    $writeRow = [];

                    foreach ($customerAttributeMultiSelect as $column => &$multiSelectOptions) {
                        $writeRow[$column] = array_shift($multiSelectOptions);
                    }
                    unset($multiSelectOptions);
                    if (!$this->_isExistMultiSelectOptions($addressMultiselect, $currentAddressId)) {
                        [$addressId, $addrRow] = $this->_getNextAddressRow($customerAddress);
                        $currentAddressId = $addressId;
                        $addrRow = $this->_addNextAddressOptions($addressMultiselect, $currentAddressId, $addrRow);
                    } else {
                        $addrRow = [];
                        $addrRow = $this->_addNextAddressOptions($addressMultiselect, $currentAddressId, $addrRow);
                    }

                    if ($addrRow) {
                        $writeRow = array_merge($writeRow, $addrRow);
                    }
                    $writer->writeRow($writeRow);
                }
            }
        }
    }

    /**
     * Get Additional Rows Count
     *
     * @param array<int, ExportRow> $customerAddress
     * @param AddressMultiSelect $addrMultiSelect
     * @param array<string, array<mixed>> $customerMultiSelect
     */
    protected function _getAdditionalRowsCount(array $customerAddress, array $addrMultiSelect, array $customerMultiSelect): int
    {
        $additionalRowsCount = count($customerAddress);
        $addressRowCount     = 0;
        $allAddressRowCount  = [];

        foreach ($addrMultiSelect as $addressId => $addressAttributeOptions) {
            foreach ($addressAttributeOptions as $options) {
                $addressRowCount                = max(count($options), $addressRowCount);
                $allAddressRowCount[$addressId] = $addressRowCount;
            }
            $addressRowCount = 0;
        }

        $additionalRowsCount = max(array_sum($allAddressRowCount), $additionalRowsCount);

        foreach ($customerMultiSelect as $options) {
            $additionalRowsCount = max(count($options), $additionalRowsCount);
        }

        return $additionalRowsCount;
    }

    /**
     * Get Next Address Row
     *
     * @param array<int, ExportRow> $customerAddress
     * @param-out array<int, ExportRow> $customerAddress
     * @return array{int, ExportRow}|array{null, null}
     */
    protected function _getNextAddressRow(array &$customerAddress): array
    {
        if (!empty($customerAddress)) {
            $addressId  = array_key_first($customerAddress);
            $addressRow = current($customerAddress);
            unset($customerAddress[$addressId]);

            return [$addressId, $addressRow];
        }
        return [null, null];
    }

    /**
     * Clean up already loaded attribute collection.
     *
     * @return Mage_Eav_Model_Resource_Entity_Attribute_Collection
     */
    #[\Override]
    public function filterAttributeCollection(Mage_Eav_Model_Resource_Entity_Attribute_Collection $collection)
    {
        foreach (parent::filterAttributeCollection($collection) as $attribute) {
            if (!empty($this->_attributeOverrides[$attribute->getAttributeCode()])) {
                $data = $this->_attributeOverrides[$attribute->getAttributeCode()];

                if (isset($data['options_method']) && method_exists($this, $data['options_method'])) {
                    $data['filter_options'] = $this->{$data['options_method']}();
                }
                $attribute->addData($data);
            }
        }
        return $collection;
    }

    /**
     * Entity attributes collection getter.
     *
     * @return Mage_Customer_Model_Resource_Attribute_Collection
     */
    #[\Override]
    public function getAttributeCollection()
    {
        return Mage::getResourceModel('customer/attribute_collection');
    }

    /**
     * EAV entity type code getter.
     *
     * @return string
     */
    #[\Override]
    public function getEntityTypeCode()
    {
        return 'customer';
    }

    /**
     * Get Address Attributes
     *
     * @return array<int|string, string>
     */
    protected function _getAddressAttributeOptions(Mage_Eav_Model_Entity_Attribute_Abstract $attribute): array
    {
        $options  = [];
        $attrCode = $attribute->getAttributeCode();

        if ($attribute->usesSource() && $attrCode != 'country_id') {
            foreach ($attribute->getSource()->getAllOptions(false) as $option) {
                $innerOptions = is_array($option['value']) ? $option['value'] : [$option];
                foreach ($innerOptions as $innerOption) {
                    // skip ' -- Please Select -- ' option
                    if (strlen($innerOption['value'])) {
                        $options[$innerOption['value']] = $innerOption['label'];
                    }
                }
            }
        }
        return $options;
    }

    /**
     * Prepare Export Row
     *
     * @param array<string, array<mixed>> $attributeMultiSelect
     * @return ExportRow
     */
    protected function _prepareExportRow(Mage_Customer_Model_Customer $customer, array &$attributeMultiSelect): array
    {
        $row            = [];
        $validAttrCodes = $this->_getExportAttrCodes();

        // go through all valid attribute codes
        foreach ($validAttrCodes as $attrCode) {
            $attribute = $customer->getAttribute($attrCode);
            $attrValue = $customer->getData($attrCode);

            if ($attribute && $attribute->getFrontendInput() == 'multiselect') {
                $optionText = (array) $attribute->getSource()->getOptionText($attrValue);
                if ($optionText) {
                    $attributeMultiSelect[$attrCode] = $optionText;
                    $attrValue                       = null;
                }
            } elseif (isset($this->_attributeValues[$attrCode])
                && isset($this->_attributeValues[$attrCode][$attrValue])
            ) {
                $attrValue = $this->_attributeValues[$attrCode][$attrValue];
            }
            if ($attrValue !== null) {
                $row[$attrCode] = $attrValue;
            }
        }
        $row[self::COL_WEBSITE] = $this->_websiteIdToCode[$customer['website_id'] ?? 0];
        $row[self::COL_STORE]   = $this->_storeIdToCode[$customer['store_id']];

        return $row;
    }

    /**
     * Prepare Default Address
     *
     * @return array<int, list<string>>
     */
    protected function _prepareDefaultAddress(Mage_Customer_Model_Customer $customer): array
    {
        $defaultAddrMap = Mage_ImportExport_Model_Import_Entity_Customer_Address::getDefaultAddressAttrMapping();
        $defaultAddrs   = [];

        foreach ($defaultAddrMap as $colName => $addrAttrCode) {
            if (!empty($customer[$addrAttrCode])) {
                $defaultAddrs[$customer[$addrAttrCode]][] = $colName;
            }
        }
        return $defaultAddrs;
    }

    /**
     * Add default fields to row
     *
     * @param array<int, list<string>> $defaultAddrs
     * @param ExportRow $row
     * @return ExportRow
     */
    protected function _addDefaultAddressFields(array $defaultAddrs, ?int $addressId, array $row): array
    {
        if (isset($defaultAddrs[$addressId])) {
            foreach ($defaultAddrs[$addressId] as $colName) {
                $row[$colName] = 1;
            }
            return $row;
        }
        return $row;
    }

    /**
     * Get Next Address MultiSelect option
     *
     * @param AddressMultiSelect $addrAttributeMultiSelect
     * @param ExportRow|null $addrRow
     * @return ExportRow|null
     */
    protected function _addNextAddressOptions(array &$addrAttributeMultiSelect, ?int $addressId, ?array $addrRow): ?array
    {
        if (!isset($addrAttributeMultiSelect[$addressId])) {
            return $addrRow;
        }
        $addrMultiSelectOption = &$addrAttributeMultiSelect[$addressId];
        if (is_array($addrMultiSelectOption)) {
            foreach ($addrMultiSelectOption as $column => &$options) {
                $addrRow[$column] = array_shift($options);
            }
        }
        return $addrRow;
    }

    /**
     * Check if exist MultiSelect Options
     *
     * @param AddressMultiSelect $addrAttributeMultiSelect
     */
    protected function _isExistMultiSelectOptions(array $addrAttributeMultiSelect, ?int $addressId): bool
    {
        $result = false;
        if (!isset($addrAttributeMultiSelect[$addressId])) {
            return $result;
        }
        $addrMultiSelectOption = $addrAttributeMultiSelect[$addressId];
        if (is_array($addrMultiSelectOption)) {
            foreach ($addrMultiSelectOption as $option) {
                if (!empty($option)) {
                    $result = true;
                    break;
                }
            }
        }
        return $result;
    }
}
