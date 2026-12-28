<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SourceRow from Mage_ImportExport_Model_Import_Adapter_Abstract
 * @phpstan-import-type InsertRow from Maho\Db\Adapter\AdapterInterface
 * @phpstan-type CustomerAttributeParams array{id: int, is_required: ?bool, is_static: bool, rules: array<string, int|string>|null, type: string, options: array<int|string, int|string>}
 */
class Mage_ImportExport_Model_Import_Entity_Customer extends Mage_ImportExport_Model_Import_Entity_Abstract
{
    /**
     * Size of bunch - part of entities to save in one step.
     */
    public const int BUNCH_SIZE = 20;

    /**
     * Data row scopes.
     */
    public const int SCOPE_DEFAULT = 1;
    public const int SCOPE_ADDRESS = -1;
    public const int SCOPE_OPTIONS = 2;

    /**
     * Permanent column names.
     *
     * Names that begins with underscore is not an attribute. This name convention is for
     * to avoid interference with same attribute name.
     */
    public const string COL_EMAIL    = 'email';
    public const string COL_WEBSITE  = '_website';
    public const string COL_STORE    = '_store';
    public const string COL_POSTCODE = '_address_postcode';

    /**
     * Error codes.
     */
    public const string ERROR_INVALID_WEBSITE      = 'invalidWebsite';
    public const string ERROR_INVALID_EMAIL        = 'invalidEmail';
    public const string ERROR_DUPLICATE_EMAIL_SITE = 'duplicateEmailSite';
    public const string ERROR_EMAIL_IS_EMPTY       = 'emailIsEmpty';
    public const string ERROR_ROW_IS_ORPHAN        = 'rowIsOrphan';
    public const string ERROR_VALUE_IS_REQUIRED    = 'valueIsRequired';
    public const string ERROR_INVALID_STORE        = 'invalidStore';
    public const string ERROR_EMAIL_SITE_NOT_FOUND = 'emailSiteNotFound';
    public const string ERROR_PASSWORD_LENGTH      = 'passwordLength';

    /**
     * Customer constants
     */
    public const int DEFAULT_GROUP_ID = 1;
    public const int MAX_PASSWD_LENGTH = 6;

    /**
     * Customer address import entity model.
     */
    protected ?Mage_ImportExport_Model_Import_Entity_Customer_Address $_addressEntity = null;

    /**
     * Customer attributes parameters.
     *
     *  [attr_code_1] => [
     *      'options' => [],
     *      'type' => 'text', 'price', 'textarea', 'select', etc.
     *      'id' => ..
     *  ],
     *  ...
     *
     * @var array<string, CustomerAttributeParams>
     */
    protected array $_attributes = [];

    /**
     * @var array<string, CustomerAttributeParams>
     */
    protected array $_multiSelectAttributes = [];

    /**
     * Customer account sharing. TRUE - is global, FALSE - is per website.
     */
    protected ?bool $_customerGlobal = null;

    /**
     * Customer groups ID-to-name.
     *
     * @var array<int, true>
     */
    protected array $_customerGroups = [];

    /**
     * Customer entity DB table name.
     */
    protected ?string $_entityTable = null;

    /**
     * Array of attribute codes which will be ignored in validation and import procedures.
     * For example, when entity attribute has own validation and import procedures
     * or just to deny this attribute processing.
     *
     * @var list<string>
     */
    protected array $_ignoredAttributes = ['website_id', 'store_id', 'default_billing', 'default_shipping'];

    /**
     * Attributes with index (not label) value.
     *
     * @var list<string>
     */
    #[\Override]
    protected array $_indexValueAttributes = ['group_id'];

    /**
     * Validation failure message template definitions
     *
     * @var array<string, string>
     */
    #[\Override]
    protected array $_messageTemplates = [
        self::ERROR_INVALID_WEBSITE      => 'Invalid value in Website column (website does not exists?)',
        self::ERROR_INVALID_EMAIL        => 'E-mail is invalid',
        self::ERROR_DUPLICATE_EMAIL_SITE => 'E-mail is duplicated in import file',
        self::ERROR_EMAIL_IS_EMPTY       => 'E-mail is not specified',
        self::ERROR_ROW_IS_ORPHAN        => 'Orphan rows that will be skipped due default row errors',
        self::ERROR_VALUE_IS_REQUIRED    => "Required attribute '%s' has an empty value",
        self::ERROR_INVALID_STORE        => 'Invalid value in Store column (store does not exists?)',
        self::ERROR_EMAIL_SITE_NOT_FOUND => 'E-mail and website combination is not found',
        self::ERROR_PASSWORD_LENGTH      => 'Invalid password length',
    ];

    /**
     * Dry-ran customers information from import file.
     *
     * @var array<string, array<string, int|false>>
     */
    protected array $_newCustomers = [];

    /**
     * Existing customers information. In form of:
     *
     * [customer e-mail] => [
     *    [website code 1] => customer_id 1,
     *    [website code 2] => customer_id 2,
     *           ...       =>     ...      ,
     *    [website code n] => customer_id n,
     * ]
     *
     * @var array<string, array<string, int>>
     */
    protected array $_oldCustomers = [];

    /**
     * The same as $_oldCustomers, with each email in lower case.
     *
     * @var array<string, array<string, int>>
     */
    protected array $_oldCustomersToLower = [];

    /**
     * Column names that holds values with particular meaning.
     *
     * @var list<string>
     */
    #[\Override]
    protected array $_particularAttributes = [self::COL_WEBSITE, self::COL_STORE];

    /**
     * Permanent entity columns.
     *
     * @var list<string>
     */
    #[\Override]
    protected array $_permanentAttributes = [self::COL_EMAIL, self::COL_WEBSITE];

    /**
     * All stores code-ID pairs.
     *
     * @var array<string, int>
     */
    protected array $_storeCodeToId = [];

    /**
     * @var array<string, int>
     */
    protected array $_websiteCodeToId = [];

    /**
     * @var array<int, string>
     */
    protected array $_websiteIdToCode = [];

    public function __construct()
    {
        parent::__construct();

        $this->_initWebsites()
            ->_initStores()
            ->_initCustomerGroups()
            ->_initAttributes()
            ->_initCustomers();

        $this->_entityTable   = Mage::getModel('customer/customer')->getResource()->getEntityTable();
        $this->_addressEntity = Mage::getModel('importexport/import_entity_customer_address', $this);
    }

    protected function _deleteCustomers(): static
    {
        while (($bunch = $this->_dataSourceModel->getNextBunch()) !== null && $bunch !== []) {
            $idToDelete = [];

            foreach ($bunch as $rowNum => $rowData) {
                if (self::SCOPE_DEFAULT === $this->getRowScope($rowData) && $this->validateRow($rowData, $rowNum)) {
                    $idToDelete[] = $this->_oldCustomers[$rowData[self::COL_EMAIL]][$rowData[self::COL_WEBSITE] ?? ''];
                }
            }
            if ($idToDelete !== []) {
                $this->_connection->query(
                    $this->_connection->quoteInto(
                        "DELETE FROM {$this->_entityTable} WHERE entity_id IN (?)",
                        $idToDelete,
                    ),
                );
            }
        }
        return $this;
    }

    /**
     * Save customer data to DB.
     *
     * @throws Exception
     * @return bool Result of operation.
     */
    #[\Override]
    protected function _importData(): bool
    {
        if (Mage_ImportExport_Model_Import::BEHAVIOR_DELETE === $this->getBehavior()) {
            $this->_deleteCustomers();
        } else {
            $this->_saveCustomers();
            $this->_addressEntity->importData();
        }
        return true;
    }

    /**
     * Initialize customer attributes.
     */
    protected function _initAttributes(): static
    {
        $collection = Mage::getResourceModel('customer/attribute_collection')->addSystemHiddenFilterWithPasswordHash();
        /** @var Mage_Eav_Model_Attribute $attribute */
        foreach ($collection as $attribute) {
            $attributeArray = [
                'id'          => (int) $attribute->getId(),
                'is_required' => $attribute->getIsRequired(),
                'is_static'   => $attribute->isStatic(),
                'rules'       => $attribute->getValidateRules() ?: null,
                'type'        => Mage_ImportExport_Model_Import::getAttributeType($attribute),
                'options'     => $this->getAttributeOptions($attribute),
            ];
            $this->_attributes[$attribute->getAttributeCode()] = $attributeArray;
            if (Mage_ImportExport_Model_Import::getAttributeType($attribute) === 'multiselect') {
                $this->_multiSelectAttributes[$attribute->getAttributeCode()] = $attributeArray;
            }
        }
        return $this;
    }

    protected function _initCustomerGroups(): static
    {
        foreach (Mage::getResourceModel('customer/group_collection') as $customerGroup) {
            $this->_customerGroups[$customerGroup->getId()] = true;
        }
        return $this;
    }

    /**
     * Initialize existent customers data.
     */
    protected function _initCustomers(): static
    {
        foreach (Mage::getResourceModel('customer/customer_collection') as $customer) {
            $email   = (string) $customer->getEmail();
            $website = $this->_websiteIdToCode[$customer->getWebsiteId() ?? ''] ?? '';

            $this->_oldCustomers[$email][$website] = (int) $customer->getId();
            $this->_oldCustomersToLower[strtolower($email)][$website] = (int) $customer->getId();
        }
        $this->_customerGlobal = Mage::getModel('customer/customer')->getSharingConfig()->isGlobalScope();

        return $this;
    }

    /**
     * Initialize stores hash.
     */
    protected function _initStores(): static
    {
        foreach (Mage::app()->getStores(true) as $store) {
            $this->_storeCodeToId[$store->getCode()] = $store->getId();
        }
        return $this;
    }

    protected function _initWebsites(): static
    {
        foreach (Mage::app()->getWebsites(true) as $website) {
            $this->_websiteCodeToId[$website->getCode()] = (int) $website->getId();
            $this->_websiteIdToCode[$website->getId()]   = $website->getCode();
        }
        return $this;
    }

    /**
     * Gather and save information about customer entities.
     */
    protected function _saveCustomers(): static
    {
        /** @var Mage_Customer_Model_Customer $resource */
        $resource       = Mage::getModel('customer/customer');
        $table = $resource->getResource()->getEntityTable();
        $helper         = Mage::getResourceHelper('importexport');
        $nextEntityId   = $helper->getNextAutoincrement($table);
        $passId         = $resource->getAttribute('password_hash')->getId();
        $passTable      = $resource->getAttribute('password_hash')->getBackend()->getTable();
        $multiSelect    = [];
        $entityId       = null;

        while (($bunch = $this->_dataSourceModel->getNextBunch()) !== null && $bunch !== []) {
            $entityRowsIn = [];
            $entityRowsUp = [];
            $attributes   = [];

            foreach ($bunch as $rowNum => $rowData) {
                if (!$this->validateRow($rowData, $rowNum)) {
                    continue;
                }
                if (self::SCOPE_DEFAULT === $this->getRowScope($rowData)) {
                    // entity table data
                    $now = Mage::app()->getLocale()->formatDateForDb('now');
                    $entityRow = [
                        'group_id'   => empty($rowData['group_id']) ? self::DEFAULT_GROUP_ID : $rowData['group_id'],
                        'store_id'   => empty($rowData[self::COL_STORE])
                                        ? 0 : $this->_storeCodeToId[$rowData[self::COL_STORE]],
                        'created_at' => empty($rowData['created_at'])
                                        ? $now : gmdate(Mage_Core_Model_Locale::DATETIME_FORMAT, (int) strtotime((string) $rowData['created_at'])),
                        'updated_at' => $now,
                    ];

                    $oldCustomerId = $this->_getOldCustomerId((string) $rowData[self::COL_EMAIL], (string) $rowData[self::COL_WEBSITE]);
                    if ($oldCustomerId !== null) { // edit
                        $entityId = $oldCustomerId;
                        $entityRow['entity_id'] = $entityId;
                        $entityRowsUp[] = $entityRow;
                    } else { // create
                        $entityId                      = $nextEntityId++;
                        $entityRow['entity_id']        = $entityId;
                        $entityRow['entity_type_id']   = $this->_entityTypeId;
                        $entityRow['attribute_set_id'] = 0;
                        $entityRow['website_id']       = $this->_websiteCodeToId[$rowData[self::COL_WEBSITE]];
                        $entityRow['email']            = $rowData[self::COL_EMAIL];
                        $entityRow['is_active']        = 1;
                        $entityRowsIn[]                = $entityRow;

                        $this->_newCustomers[$rowData[self::COL_EMAIL]][$rowData[self::COL_WEBSITE]] = $entityId;
                    }
                    // attribute values
                    foreach (array_intersect_key($rowData, $this->_attributes) as $attrCode => $value) {
                        if (!$this->_attributes[$attrCode]['is_static'] && strlen((string) $value)) {
                            $attribute  = $resource->getAttribute($attrCode);
                            $backModel  = $attribute->getBackendModel();
                            $attrParams = $this->_attributes[$attrCode];

                            if ($attrParams['type'] === 'select') {
                                $value = $attrParams['options'][strtolower((string) $value)];
                            } elseif ($attrParams['type'] === 'datetime') {
                                $value = gmdate(Mage_Core_Model_Locale::DATETIME_FORMAT, (int) strtotime((string) $value));
                            } elseif ($attrParams['type'] === 'multiselect') {
                                $value = self::multiselectOptionIds($attrParams['options'], $value) ?? [];
                                $attribute->getBackend()->beforeSave($resource->setData($attrCode, $value));
                                $value = $resource->getData($attrCode);
                                $multiSelect[$entityId][] = $value;
                            } elseif ($backModel) {
                                $attribute->getBackend()->beforeSave($resource->setData($attrCode, $value));
                                $value = $resource->getData($attrCode);
                            }
                            $attributes[$attribute->getBackend()->getTable()][$entityId][$attrParams['id']] = $value;

                            // restore 'backend_model' to avoid default setting
                            $attribute->setBackendModel($backModel);
                        }
                    }
                    // password change/set
                    if (isset($rowData['password']) && strlen((string) $rowData['password'])) {
                        $attributes[$passTable][$entityId][$passId] = $resource->hashPassword((string) $rowData['password']);
                    }
                } elseif (self::SCOPE_OPTIONS === $this->getRowScope($rowData)) {
                    foreach (array_intersect_key($rowData, $this->_attributes) as $attrCode => $value) {
                        $attribute  = $resource->getAttribute($attrCode);
                        $attrParams = $this->_attributes[$attrCode];
                        if ($attrParams['type'] === 'multiselect') {
                            if (!isset($attrParams['options'][strtolower((string) $value)])) {
                                continue;
                            }
                            $value = $attrParams['options'][strtolower((string) $value)];
                            if (isset($multiSelect[$entityId])) {
                                $multiSelect[$entityId][] = $value;
                                $value = $multiSelect[$entityId];
                            }
                            $attribute->getBackend()->beforeSave($resource->setData($attrCode, $value));
                            $value = $resource->getData($attrCode);
                            $attributes[$attribute->getBackend()->getTable()][$entityId][$attrParams['id']] = $value;
                        }
                    }
                }
            }
            $this->_saveCustomerEntity($entityRowsIn, $entityRowsUp)->_saveCustomerAttributes($attributes);
        }
        return $this;
    }

    /**
     * @param array<string, array<int, array<int, scalar|null>>> $attributesData
     */
    protected function _saveCustomerAttributes(array $attributesData): static
    {
        foreach ($attributesData as $tableName => $data) {
            $tableData = [];

            foreach ($data as $customerId => $attrData) {
                foreach ($attrData as $attributeId => $value) {
                    $tableData[] = [
                        'entity_id'      => $customerId,
                        'entity_type_id' => $this->_entityTypeId,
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
     * Update and insert data in entity table.
     *
     * @param list<InsertRow> $entityRowsIn Row for insert
     * @param list<InsertRow> $entityRowsUp Row for update
     */
    protected function _saveCustomerEntity(array $entityRowsIn, array $entityRowsUp): static
    {
        if ($entityRowsIn !== []) {
            $this->_connection->insertMultiple($this->_entityTable, $entityRowsIn);
        }
        if ($entityRowsUp !== []) {
            $this->_connection->insertOnDuplicate(
                $this->_entityTable,
                $entityRowsUp,
                ['group_id', 'store_id', 'updated_at', 'created_at'],
            );
        }
        return $this;
    }

    /**
     * Get customer ID. Method tries to find ID from old and new customers. If it fails - it returns NULL.
     *
     * A row that failed its validation has no customer ID.
     */
    public function getCustomerId(
        #[\SensitiveParameter]
        string $email,
        string $websiteCode,
    ): ?int {
        $customerId = $this->_getOldCustomerId($email, $websiteCode) ?? $this->_newCustomers[$email][$websiteCode] ?? null;
        return $customerId === false ? null : $customerId;
    }

    /**
     * Two customers can have emails that differ only in case, so the exact email comes first.
     */
    protected function _getOldCustomerId(
        #[\SensitiveParameter]
        string $email,
        string $websiteCode,
    ): ?int {
        return $this->_oldCustomers[$email][$websiteCode] ?? $this->_oldCustomersToLower[strtolower($email)][$websiteCode] ?? null;
    }

    /**
     * EAV entity type code getter.
     *
     * @abstract
     */
    #[\Override]
    public function getEntityTypeCode(): string
    {
        return 'customer';
    }

    /**
     * Obtain scope of the row from row data.
     *
     * @param SourceRow $rowData
     */
    public function getRowScope(array $rowData): int
    {
        $foundOptions = false;
        foreach (array_keys($this->_multiSelectAttributes) as $attrCode) {
            if (!empty($rowData[$attrCode])) {
                $foundOptions = true;
            }
        }

        $scope = self::SCOPE_OPTIONS;
        if (strlen(trim((string) $rowData[self::COL_EMAIL]))) {
            $scope = self::SCOPE_DEFAULT;
        } elseif (!$foundOptions && strlen(trim((string) $rowData[self::COL_POSTCODE]))) {
            $scope = self::SCOPE_ADDRESS;
        }
        return $scope;
    }

    /**
     * Is attribute contains particular data (not plain entity attribute).
     */
    #[\Override]
    public function isAttributeParticular(string $attrCode): bool
    {
        return parent::isAttributeParticular($attrCode) || $this->_addressEntity->isAttributeParticular($attrCode);
    }

    /**
     * @param SourceRow $rowData
     */
    #[\Override]
    public function validateRow(array $rowData, int $rowNum): bool
    {
        static $email   = null; // e-mail is remembered through all customer rows
        static $website = null; // website is remembered through all customer rows

        if (isset($this->_validatedRows[$rowNum])) { // check that row is already validated
            return !isset($this->_invalidRows[$rowNum]);
        }
        $this->_validatedRows[$rowNum] = true;

        $rowScope = $this->getRowScope($rowData);

        if (self::SCOPE_DEFAULT === $rowScope) {
            $this->_processedEntitiesCount++;
            $email   = $rowData[self::COL_EMAIL];
            $website = $rowData[self::COL_WEBSITE] ?? '';
        }

        $emailToLower = strtolower((string) $rowData[self::COL_EMAIL]);

        $newCustomersToLower = array_change_key_case($this->_newCustomers, CASE_LOWER);

        // BEHAVIOR_DELETE use specific validation logic
        if (Mage_ImportExport_Model_Import::BEHAVIOR_DELETE === $this->getBehavior()) {
            if (self::SCOPE_DEFAULT === $rowScope
                && !isset($this->_oldCustomers[$email][$website]) // a delete needs the exact email
            ) {
                $this->addRowError(self::ERROR_EMAIL_SITE_NOT_FOUND, $rowNum);
            }
        } elseif (self::SCOPE_DEFAULT === $rowScope) { // row is SCOPE_DEFAULT = new customer block begins
            if (!Mage::helper('core')->isValidEmail($email)) {
                $this->addRowError(self::ERROR_INVALID_EMAIL, $rowNum);
            } elseif (!isset($this->_websiteCodeToId[$website])) {
                $this->addRowError(self::ERROR_INVALID_WEBSITE, $rowNum);
            } else {
                if (isset($newCustomersToLower[$emailToLower][$website])) {
                    $this->addRowError(self::ERROR_DUPLICATE_EMAIL_SITE, $rowNum);
                }
                $this->_newCustomers[$email][$website] = false;

                if (!empty($rowData[self::COL_STORE]) && !isset($this->_storeCodeToId[$rowData[self::COL_STORE]])) {
                    $this->addRowError(self::ERROR_INVALID_STORE, $rowNum);
                }
                // check password
                if (isset($rowData['password']) && strlen((string) $rowData['password'])
                    && Mage::helper('core/string')->strlen($rowData['password']) < self::MAX_PASSWD_LENGTH
                ) {
                    $this->addRowError(self::ERROR_PASSWORD_LENGTH, $rowNum);
                }
                // check simple attributes
                foreach ($this->_attributes as $attrCode => $attrParams) {
                    if (in_array($attrCode, $this->_ignoredAttributes)) {
                        continue;
                    }
                    if (isset($rowData[$attrCode]) && strlen((string) $rowData[$attrCode])) {
                        $this->isAttributeValid($attrCode, $attrParams, $rowData, $rowNum);
                    } elseif ($attrParams['is_required'] && $this->_getOldCustomerId($email, $website) === null) {
                        $this->addRowError(self::ERROR_VALUE_IS_REQUIRED, $rowNum, $attrCode);
                    }
                }
            }
        } else {
            if ($email === null) { // first row is not SCOPE_DEFAULT
                $this->addRowError(self::ERROR_EMAIL_IS_EMPTY, $rowNum);
            } elseif ($email === false) { // SCOPE_DEFAULT row is invalid
                $this->addRowError(self::ERROR_ROW_IS_ORPHAN, $rowNum);
            }
        }

        if ($rowScope !== self::SCOPE_OPTIONS) {
            $this->_addressEntity->validateRow($rowData, $rowNum);
        }
        if (self::SCOPE_DEFAULT === $rowScope && isset($this->_invalidRows[$rowNum])) {
            $email = false; // mark row as invalid for next address and option rows
        }

        return !isset($this->_invalidRows[$rowNum]);
    }
}
