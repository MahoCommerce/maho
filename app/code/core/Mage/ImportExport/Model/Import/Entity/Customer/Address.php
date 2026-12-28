<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SourceRow from Mage_ImportExport_Model_Import_Adapter_Abstract
 * @phpstan-type AddressAttributeParams array{id: int, code: string, table: string, is_required: ?bool, rules: array<string, int|string>|null, type: string, options: array<int|string, int|string>}
 */
class Mage_ImportExport_Model_Import_Entity_Customer_Address extends Mage_ImportExport_Model_Import_Entity_Abstract
{
    /**
     * Prefix for source file column name, which displays that column contains address data.
     */
    public const string COL_NAME_PREFIX = '_address_';

    /**
     * Particular columns that contains of customer default addresses.
     */
    public const string COL_NAME_DEFAULT_BILLING  = '_address_default_billing_';
    public const string COL_NAME_DEFAULT_SHIPPING = '_address_default_shipping_';

    /**
     * Error codes.
     */
    public const string ERROR_INVALID_REGION = 'invalidRegion';

    /**
     * Customer address attributes parameters.
     *
     *  [attr_code_1] => [
     *      'options' => [],
     *      'type' => 'text', 'price', 'textarea', 'select', etc.
     *      'id' => ..
     *  ],
     *  ...
     *
     * @var array<string, AddressAttributeParams>
     */
    protected array $_attributes = [];

    /**
     * The IDs of the customers whose old addresses this import deleted.
     *
     * @var array<int, true>
     */
    protected array $_cleanedCustomers = [];

    /**
     * Countrys and its regions.
     *
     * [
     *   [country_id_lowercased_1] => [
     *     [region_code_lowercased_1]         => region_id_1,
     *     [region_default_name_lowercased_1] => region_id_1,
     *     ...,
     *     [region_code_lowercased_n]         => region_id_n,
     *     [region_default_name_lowercased_n] => region_id_n
     *   ],
     *   ...
     * ]
     *
     * @var array<string, array<string, int>>
     */
    protected array $_countryRegions = [];

    /**
     * Customer import entity.
     */
    protected ?Mage_ImportExport_Model_Import_Entity_Customer $_customer = null;

    /**
     * Default addresses column names to appropriate customer attribute code.
     *
     * @var array<string, string>
     */
    protected static array $_defaultAddressAttrMapping = [
        self::COL_NAME_DEFAULT_BILLING  => 'default_billing',
        self::COL_NAME_DEFAULT_SHIPPING => 'default_shipping',
    ];

    /**
     * Customer entity DB table name.
     */
    protected ?string $_entityTable = null;

    /**
     * Attributes with index (not label) value.
     *
     * @var list<string>
     */
    #[\Override]
    protected array $_indexValueAttributes = ['country_id'];

    /**
     * Validation failure message template definitions
     *
     * @var array<string, string>
     */
    #[\Override]
    protected array $_messageTemplates = [self::ERROR_INVALID_REGION => 'Region is invalid'];

    /**
     * Column names that holds values with particular meaning.
     *
     * @var list<string>
     */
    #[\Override]
    protected array $_particularAttributes = [self::COL_NAME_DEFAULT_BILLING, self::COL_NAME_DEFAULT_SHIPPING];

    /**
     * Region ID to region default name pairs.
     *
     * @var array<int, string>
     */
    protected array $_regions = [];

    public function __construct(Mage_ImportExport_Model_Import_Entity_Customer $customer)
    {
        parent::__construct();

        $this->_initAttributes()->_initCountryRegions();

        $this->_entityTable = Mage::getModel('customer/address')->getResource()->getEntityTable();
        $this->_customer    = $customer;

        foreach ($this->_messageTemplates as $errorCode => $message) {
            $this->_customer->addMessageTemplate($errorCode, $message);
        }
    }

    /**
     * Import data rows.
     */
    #[\Override]
    protected function _importData(): bool
    {
        /** @var Mage_Customer_Model_Customer $customer */
        $customer       = Mage::getModel('customer/customer');
        /** @var Mage_Customer_Model_Address $resource */
        $resource       = Mage::getModel('customer/address');
        $table          = $resource->getResource()->getEntityTable();
        $helper         = Mage::getResourceHelper('importexport');
        $nextEntityId   = $helper->getNextAutoincrement($table);
        $customerId     = null;
        $regionColName  = self::getColNameForAttrCode('region');
        $countryColName = self::getColNameForAttrCode('country_id');
        /** @var Mage_Customer_Model_Attribute $regionIdAttr */
        $regionIdAttr   = Mage::getSingleton('eav/config')->getAttribute($this->getEntityTypeCode(), 'region_id');
        $regionIdTable  = $regionIdAttr->getBackend()->getTable();
        $regionIdAttrId = $regionIdAttr->getId();
        $isAppendMode   = Mage_ImportExport_Model_Import::BEHAVIOR_APPEND === $this->_customer->getBehavior();
        $multiSelect    = [];
        $this->_cleanedCustomers = [];

        while (($bunch = $this->_dataSourceModel->getNextBunch()) !== null && $bunch !== []) {
            $entityRows = [];
            $attributes = [];
            $defaults   = []; // customer default addresses (billing/shipping) data

            foreach ($bunch as $rowData) {
                $rowScope = $this->_getRowScope($rowData);
                if ($rowScope === Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_DEFAULT) {
                    $customerId = $this->_customer->getCustomerId(
                        $rowData[Mage_ImportExport_Model_Import_Entity_Customer::COL_EMAIL],
                        $rowData[Mage_ImportExport_Model_Import_Entity_Customer::COL_WEBSITE],
                    );
                }
                if ($rowScope !== Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_OPTIONS) {
                    $multiSelect = [];
                }
                if (!$customerId || !$this->_isRowWithAddress($rowData)) {
                    continue;
                }

                /** @var Mage_Customer_Model_Resource_Address_Collection $addressCollection */
                $addressCollection = Mage::getResourceModel('customer/address_collection');
                $addressCollection->addAttributeToFilter('parent_id', $customerId);

                $addressAttributes = [];
                foreach ($this->_attributes as $attrAlias => $attrParams) {
                    if (isset($rowData[$attrAlias]) && strlen((string) $rowData[$attrAlias])) {
                        if ($attrParams['type'] === 'select') {
                            $value = $attrParams['options'][strtolower((string) $rowData[$attrAlias])];
                        } elseif ($attrParams['type'] === 'datetime') {
                            $value = gmdate(Mage_Core_Model_Locale::DATETIME_FORMAT, (int) strtotime((string) $rowData[$attrAlias]));
                        } elseif ($attrParams['type'] === 'multiselect') {
                            $ids = Mage_ImportExport_Model_Import_Entity_Abstract::multiselectOptionIds($attrParams['options'], $rowData[$attrAlias]) ?? [];
                            $multiSelect[$attrParams['id']] = array_merge($multiSelect[$attrParams['id']] ?? [], $ids);
                            $value = implode(',', $ids);
                        } else {
                            $value = $rowData[$attrAlias];
                        }
                        $addressAttributes[$attrParams['id']] = $value;
                        $addressCollection->addAttributeToFilter($attrParams['code'], $value);
                    }
                }

                // skip duplicate address
                if ($isAppendMode && $addressCollection->getSize()) {
                    continue;
                }

                $entityId = $nextEntityId++;

                if ($rowScope === Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_DEFAULT
                    || $rowScope === Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_ADDRESS
                ) {
                    // entity table data
                    $now = Mage::app()->getLocale()->formatDateForDb('now');
                    $entityRows[] = [
                        'entity_id'      => $entityId,
                        'entity_type_id' => $this->_entityTypeId,
                        'parent_id'      => $customerId,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ];
                    // attribute values
                    foreach ($this->_attributes as $attrParams) {
                        if (isset($addressAttributes[$attrParams['id']])) {
                            $attributes[$attrParams['table']][$entityId][$attrParams['id']]
                                = $addressAttributes[$attrParams['id']];
                        }
                    }
                    // customer default addresses
                    foreach (self::getDefaultAddressAttrMapping() as $colName => $customerAttrCode) {
                        if (!empty($rowData[$colName])) {
                            $attribute    = $customer->getAttribute($customerAttrCode);
                            $backendTable = $attribute->getBackend()->getTable();
                            $defaults[$backendTable][$customerId][$attribute->getId()] = $entityId;
                        }
                    }
                    // let's try to find region ID
                    if (!empty($rowData[$regionColName])) {
                        $countryNormalized = strtolower((string) $rowData[$countryColName]);
                        $regionNormalized  = strtolower((string) $rowData[$regionColName]);

                        if (isset($this->_countryRegions[$countryNormalized][$regionNormalized])) {
                            $regionId = $this->_countryRegions[$countryNormalized][$regionNormalized];
                            $attributes[$regionIdTable][$entityId][$regionIdAttrId] = $regionId;
                            // set 'region' attribute value as default name
                            $tbl             = $this->_attributes[$regionColName]['table'];
                            $regionColNameId = $this->_attributes[$regionColName]['id'];
                            $attributes[$tbl][$entityId][$regionColNameId] = $this->_regions[$regionId];
                        }
                    }
                } else {
                    foreach (array_intersect_key($rowData, $this->_attributes) as $attrCode => $value) {
                        $attrParams = $this->_attributes[$attrCode];
                        if ($attrParams['type'] === 'multiselect') {
                            $value = '';
                            if (isset($multiSelect[$attrParams['id']])) {
                                $value = implode(',', $multiSelect[$attrParams['id']]);
                            }
                            $attributes[$this->_attributes[$attrCode]['table']][$entityId][$attrParams['id']] = $value;
                        }
                    }
                }
            }
            $this->_saveAddressEntity($entityRows)
                ->_saveAddressAttributes($attributes)
                ->_saveCustomerDefaults($defaults);
        }
        return true;
    }

    /**
     * Initialize customer address attributes.
     */
    protected function _initAttributes(): static
    {
        $addrCollection = Mage::getResourceModel('customer/address_attribute_collection')
            ->addSystemHiddenFilter()
            ->addExcludeHiddenFrontendFilter();

        foreach ($addrCollection as $attribute) {
            $attributeCode = $attribute->getAttributeCode();
            $this->_attributes[self::getColNameForAttrCode($attributeCode)] = [
                'id'          => (int) $attribute->getId(),
                'code'        => $attributeCode,
                'table'       => $attribute->getBackend()->getTable(),
                'is_required' => $attribute->getIsRequired(),
                'rules'       => $attribute->getValidateRules() ?: null,
                'type'        => Mage_ImportExport_Model_Import::getAttributeType($attribute),
                'options'     => $this->getAttributeOptions($attribute),
            ];
        }
        return $this;
    }

    /**
     * Initialize country regions hash for clever recognition.
     */
    protected function _initCountryRegions(): static
    {
        foreach (Mage::getResourceModel('directory/region_collection') as $regionRow) {
            $countryNormalized = strtolower((string) $regionRow['country_id']);
            $regionCode = strtolower((string) $regionRow['code']);
            $regionName = strtolower((string) $regionRow['default_name']);
            $regionId = (int) $regionRow['region_id'];
            $this->_countryRegions[$countryNormalized][$regionCode] = $regionId;
            $this->_countryRegions[$countryNormalized][$regionName] = $regionId;
            $this->_regions[$regionId] = $regionRow['default_name'];
        }
        return $this;
    }

    /**
     * Check address data availability in row data.
     *
     * @param SourceRow $rowData
     */
    protected function _isRowWithAddress(array $rowData): bool
    {
        return array_any(array_keys($this->_attributes), fn(string $colName): bool => isset($rowData[$colName]) && strlen((string) $rowData[$colName]));
    }

    /**
     * Save customer address attributes.
     *
     * @param array<string, array<int, array<int, scalar|null>>> $attributesData
     */
    protected function _saveAddressAttributes(array $attributesData): static
    {
        foreach ($attributesData as $tableName => $data) {
            $tableData = [];

            foreach ($data as $addressId => $attrData) {
                foreach ($attrData as $attributeId => $value) {
                    $tableData[] = [
                        'entity_id'      => $addressId,
                        'entity_type_id' => $this->_entityTypeId,
                        'attribute_id'   => $attributeId,
                        'value'          => $value,
                    ];
                }
            }
            $this->_connection->insertMultiple($tableName, $tableData);
        }
        return $this;
    }

    /**
     * Update and insert data in entity table.
     *
     * @param list<array{entity_id: int, entity_type_id: ?int, parent_id: int, created_at: string, updated_at: string}> $entityRows Rows for insert
     */
    protected function _saveAddressEntity(array $entityRows): static
    {
        if ($entityRows !== []) {
            if (Mage_ImportExport_Model_Import::BEHAVIOR_APPEND !== $this->_customer->getBehavior()) {
                $customersToClean = [];

                foreach ($entityRows as $entityData) {
                    $customersToClean[$entityData['parent_id']] = true;
                }
                // the addresses of one customer can be in two groups of rows
                $customersToClean = array_diff_key($customersToClean, $this->_cleanedCustomers);
                $this->_cleanedCustomers += $customersToClean;
                if ($customersToClean !== []) {
                    $this->_connection->delete(
                        $this->_entityTable,
                        $this->_connection->quoteInto('parent_id IN (?)', array_keys($customersToClean)),
                    );
                }
            }
            $this->_connection->insertMultiple($this->_entityTable, $entityRows);
        }
        return $this;
    }

    /**
     * Save customer default addresses.
     *
     * @param array<string, array<int, array<int, int>>> $defaults
     */
    protected function _saveCustomerDefaults(array $defaults): static
    {
        foreach ($defaults as $tableName => $data) {
            $tableData = [];

            foreach ($data as $customerId => $attrData) {
                foreach ($attrData as $attributeId => $value) {
                    $tableData[] = [
                        'entity_id'      => $customerId,
                        'entity_type_id' => $this->_customer->getEntityTypeId(),
                        'attribute_id'   => $attributeId,
                        'value'          => $value,
                    ];
                }
            }
            $this->_connection->insertOnDuplicate($tableName, $tableData, ['value']);
        }
        return $this;
    }

    /**
     * Get column name which holds value for attribute with specified code.
     *
     * @static
     */
    public static function getColNameForAttrCode(?string $attrCode): string
    {
        return self::COL_NAME_PREFIX . $attrCode;
    }

    /**
     * Customer default addresses column name to customer attribute mapping array.
     *
     * @static
     * @return array<string, string>
     */
    public static function getDefaultAddressAttrMapping(): array
    {
        return self::$_defaultAddressAttrMapping;
    }

    /**
     * EAV entity type code getter.
     */
    #[\Override]
    public function getEntityTypeCode(): string
    {
        return 'customer_address';
    }

    /**
     * Is attribute contains particular data (not plain entity attribute).
     */
    #[\Override]
    public function isAttributeParticular(string $attrCode): bool
    {
        return isset($this->_attributes[$attrCode]) || in_array($attrCode, $this->_particularAttributes);
    }

    /**
     * @param SourceRow $rowData
     */
    #[\Override]
    public function validateRow(array $rowData, int $rowNum): bool
    {
        $rowIsValid = true;

        if ($this->_isRowWithAddress($rowData)) {
            foreach ($this->_attributes as $colName => $attrParams) {
                if (isset($rowData[$colName]) && strlen((string) $rowData[$colName])) {
                    $rowIsValid = $this->_customer->isAttributeValid($colName, $attrParams, $rowData, $rowNum) && $rowIsValid;
                } elseif ($attrParams['is_required']) {
                    $this->_customer->addRowError(
                        Mage_ImportExport_Model_Import_Entity_Customer::ERROR_VALUE_IS_REQUIRED,
                        $rowNum,
                        $colName,
                    );
                    $rowIsValid = false;
                }
            }
            // validate region for countries with known region list
            if ($rowIsValid) {
                $regionColName  = self::getColNameForAttrCode('region');
                $countryColName = self::getColNameForAttrCode('country_id');
                $countryRegions = $this->_countryRegions[strtolower((string) $rowData[$countryColName])] ?? [];

                if (!empty($rowData[$regionColName])
                    && !empty($countryRegions)
                    && !isset($countryRegions[strtolower($rowData[$regionColName])])
                ) {
                    $this->_customer->addRowError(self::ERROR_INVALID_REGION, $rowNum);

                    $rowIsValid = false;
                }
            }
        }
        return $rowIsValid;
    }

    /**
     * @param SourceRow $rowData
     */
    protected function _getRowScope(array $rowData): int
    {
        if (strlen(trim((string) $rowData[Mage_ImportExport_Model_Import_Entity_Customer::COL_EMAIL]))) {
            $scope = Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_DEFAULT;
        } elseif (strlen(trim((string) $rowData[Mage_ImportExport_Model_Import_Entity_Customer::COL_POSTCODE]))) {
            $scope = Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_ADDRESS;
        } else {
            $scope = Mage_ImportExport_Model_Import_Entity_Customer::SCOPE_OPTIONS;
        }
        return $scope;
    }
}
