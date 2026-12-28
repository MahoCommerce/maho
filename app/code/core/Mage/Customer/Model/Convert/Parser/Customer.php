<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

class Mage_Customer_Model_Convert_Parser_Customer extends Mage_Eav_Model_Convert_Parser_Abstract
{
    public const string MULTI_DELIMITER = ' , ';

    protected ?Mage_Customer_Model_Resource_Customer $_resource = null;

    /**
     * Product collections per store
     *
     * @var array<int, Mage_Customer_Model_Resource_Customer_Collection>|null
     */
    protected ?array $_collections = null;

    protected ?Mage_Customer_Model_Customer $_customerModel = null;
    protected ?Mage_Customer_Model_Address $_customerAddressModel = null;
    protected ?Mage_Newsletter_Model_Subscriber $_newsletterModel = null;
    protected ?Mage_Core_Model_Store $_store = null;
    protected ?int $_storeId = null;

    /**
     * @var array<int, Mage_Core_Model_Store>|null
     */
    protected ?array $_stores = null;

    /**
     * Website collection array
     *
     * @var array<int, Mage_Core_Model_Website>|null
     */
    protected ?array $_websites = null;

    /**
     * @var array<string, Mage_Eav_Model_Entity_Attribute_Abstract|false>
     */
    protected array $_attributes = [];

    /** @var Mage_Core_Model_Config_Element[]|SimpleXMLElement|null */
    protected ?SimpleXMLElement $_fields = null;

    /**
     * Array to contain customer groups
     *
     * @var array<int, ?string>|null
     */
    protected ?array $_customerGroups = null;

    /**
     * @return Mage_Core_Model_Config_Element[]|SimpleXMLElement|null
     */
    public function getFields(): ?SimpleXMLElement
    {
        if (!$this->_fields) {
            $this->_fields = Mage::getConfig()->getFieldset('customer_dataflow', 'admin');
        }
        return $this->_fields;
    }

    public function getCustomerModel(): Mage_Customer_Model_Customer
    {
        return $this->_customerModel ??= Mage::getModel('customer/customer');
    }

    public function getCustomerAddressModel(): Mage_Customer_Model_Address
    {
        return $this->_customerAddressModel ??= Mage::getModel('customer/address');
    }

    public function getNewsletterModel(): Mage_Newsletter_Model_Subscriber
    {
        return $this->_newsletterModel ??= Mage::getModel('newsletter/subscriber');
    }

    /**
     * Retrieve current store model
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        if (is_null($this->_store)) {
            try {
                $store = Mage::app()->getStore($this->getVar('store'));
            } catch (Exception $e) {
                $this->addException(Mage::helper('catalog')->__('An invalid store was specified.'), \Maho\Convert\Exception::FATAL);
                throw $e;
            }
            $this->_store = $store;
        }
        return $this->_store;
    }

    public function getStoreId(): int
    {
        $this->_storeId ??= (int) $this->getStore()->getId();
        return $this->_storeId;
    }

    public function getStoreById(?int $storeId): Mage_Core_Model_Store|false
    {
        $this->_stores ??= Mage::app()->getStores(true);
        return $this->_stores[$storeId] ?? false;
    }

    /**
     * Retrieve website model by id
     */
    public function getWebsiteById(?int $websiteId): Mage_Core_Model_Website|false
    {
        $this->_websites ??= Mage::app()->getWebsites(true);
        return $this->_websites[$websiteId] ?? false;
    }

    /**
     * Retrieve eav entity attribute model
     */
    public function getAttribute(string $code): \Mage_Eav_Model_Entity_Attribute_Abstract|false
    {
        $this->_attributes[$code] ??= $this->getCustomerModel()->getResource()->getAttribute($code);
        return $this->_attributes[$code];
    }

    public function getCollection(int $storeId): Mage_Customer_Model_Resource_Customer_Collection
    {
        $this->_collections[$storeId] ??= Mage::getResourceModel('customer/customer_collection');
        return $this->_collections[$storeId];
    }

    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function unparse(): static
    {
        $systemFields = Mage::helper('customer')->getAccountTokenAttributeCodes();
        foreach ($this->getFields() as $code => $node) {
            if ($node->is('system')) {
                $systemFields[] = $code;
            }
        }

        $entityIds = $this->getData();

        foreach ($entityIds as $i => $entityId) {
            $customer = $this->getCustomerModel()
                ->setData([])
                ->load($entityId);

            $position = Mage::helper('catalog')->__('Line %d, Email: %s', ($i + 1), $customer->getEmail());
            $this->setPosition($position);

            $row = [];

            foreach ($customer->getData() as $field => $value) {
                if ($field == 'website_id') {
                    $website = $this->getWebsiteById($value === null ? null : (int) $value);
                    if ($website === false) {
                        $website = $this->getWebsiteById(0);
                    }
                    $row['website'] = $website->getCode();
                    continue;
                }

                if (in_array($field, $systemFields) || is_object($value)) {
                    continue;
                }

                $attribute = $this->getAttribute((string) $field);
                if (!$attribute) {
                    continue;
                }

                if ($attribute->usesSource()) {
                    $option = $attribute->getSource()->getOptionText($value);
                    if ($value && empty($option)) {
                        $message = Mage::helper('catalog')->__('An invalid option ID is specified for %s (%s), skipping the record.', $field, $value);
                        $this->addException($message, Mage_Dataflow_Model_Convert_Exception::ERROR);
                        continue;
                    }
                    if (is_array($option)) {
                        $value = implode(self::MULTI_DELIMITER, $option);
                    } else {
                        $value = $option;
                    }
                    unset($option);
                } elseif (is_array($value)) {
                    continue;
                }
                $row[$field] = $value;
            }

            $defaultBillingId  = $customer->getDefaultBilling();
            $defaultShippingId = $customer->getDefaultShipping();

            $customerAddress = $this->getCustomerAddressModel();

            if (!$defaultBillingId) {
                foreach ($this->getFields() as $code => $node) {
                    if ($node->is('billing')) {
                        $row['billing_' . $code] = null;
                    }
                }
            } else {
                $customerAddress->load($defaultBillingId);

                foreach ($this->getFields() as $code => $node) {
                    if ($node->is('billing')) {
                        $row['billing_' . $code] = $customerAddress->getDataUsingMethod($code);
                    }
                }
            }

            if (!$defaultShippingId) {
                foreach ($this->getFields() as $code => $node) {
                    if ($node->is('shipping')) {
                        $row['shipping_' . $code] = null;
                    }
                }
            } else {
                if ($defaultShippingId != $defaultBillingId) {
                    $customerAddress->load($defaultShippingId);
                }
                foreach ($this->getFields() as $code => $node) {
                    if ($node->is('shipping')) {
                        $row['shipping_' . $code] = $customerAddress->getDataUsingMethod($code);
                    }
                }
            }

            $store = $this->getStoreById($customer->getStoreId());
            if ($store === false) {
                $store = $this->getStoreById(0);
            }
            $row['created_in'] = $store->getCode();

            $newsletter = $this->getNewsletterModel()
                ->setData([])
                ->loadByCustomer($customer);
            $row['is_subscribed'] = ($newsletter->getId()
                && $newsletter->getSubscriberStatus() == Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED)
                ? 1 : 0;

            if ($customer->getGroupId()) {
                $groupCode = $this->_getCustomerGroupCode($customer);
                if (is_null($groupCode)) {
                    $this->addException(
                        Mage::helper('catalog')->__('An invalid group ID is specified, skipping the record.'),
                        Mage_Dataflow_Model_Convert_Exception::ERROR,
                    );
                    continue;
                }
                $row['group'] = $groupCode;
            }

            $this->getBatchExportModel()
                ->setId(null)
                ->setBatchId($this->getBatchModel()->getId() === null ? null : (int) $this->getBatchModel()->getId())
                ->setBatchData($row)
                ->setStatus(1)
                ->save();
        }

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getExternalAttributes(): array
    {
        $internal = [
            'store_id',
            'entity_id',
            'website_id',
            'group_id',
            'created_in',
            'default_billing',
            'default_shipping',
            'country_id',
        ];

        $customerAttributes = Mage::getResourceModel('customer/attribute_collection')
            ->load()->getIterator();

        $addressAttributes = Mage::getResourceModel('customer/address_attribute_collection')
            ->load()->getIterator();

        $attributes = [
            'website'       => 'website',
            'email'         => 'email',
            'group'         => 'group',
            'create_in'     => 'create_in',
            'is_subscribed' => 'is_subscribed',
        ];

        foreach ($customerAttributes as $attr) {
            $code = $attr->getAttributeCode();
            if (in_array($code, $internal) || $attr->getFrontendInput() == 'hidden') {
                continue;
            }
            $attributes[$code] = $code;
        }
        $attributes['password_hash'] = 'password_hash';

        foreach ($addressAttributes as $attr) {
            $code = $attr->getAttributeCode();
            if (in_array($code, $internal) || $attr->getFrontendInput() == 'hidden') {
                continue;
            }

            if ($code == 'street') {
                $attributes['billing_' . $code . '_full'] = 'billing_' . $code;
            } else {
                $attributes['billing_' . $code] = 'billing_' . $code;
            }
        }
        $attributes['billing_country'] = 'billing_country';

        foreach ($addressAttributes as $attr) {
            $code = $attr->getAttributeCode();
            if (in_array($code, $internal) || $attr->getFrontendInput() == 'hidden') {
                continue;
            }

            if ($code == 'street') {
                $attributes['shipping_' . $code . '_full'] = 'shipping_' . $code;
            } else {
                $attributes['shipping_' . $code] = 'shipping_' . $code;
            }
        }
        $attributes['shipping_country'] = 'shipping_country';

        return $attributes;
    }

    /**
     * Gets group code by customer's groupId
     */
    protected function _getCustomerGroupCode(Mage_Customer_Model_Customer $customer): ?string
    {
        if (is_null($this->_customerGroups)) {
            $groups = Mage::getResourceModel('customer/group_collection')
                    ->load();

            /** @var Mage_Customer_Model_Group $group */
            foreach ($groups as $group) {
                $this->_customerGroups[(int) $group->getId()] = $group->getCustomerGroupCode();
            }
        }

        return $this->_customerGroups[$customer->getGroupId()] ?? null;
    }

    #[\Override]
    #[\Deprecated(message: 'not used anymore')]
    public function parse(): static
    {
        $data = $this->getData();

        $entityTypeId = Mage::getSingleton('eav/config')->getEntityType('customer')->getEntityTypeId();
        foreach ($data as $i => $row) {
            $this->setPosition('Line: ' . ($i + 1));
            try {
                // validate SKU
                if (empty($row['email'])) {
                    $this->addException(Mage::helper('customer')->__('Missing email, skipping the record.'), \Maho\Convert\Exception::ERROR);
                    continue;
                }
                $this->setPosition('Line: ' . ($i + 1) . ', email: ' . $row['email']);

                // if attribute_set not set use default
                if (empty($row['attribute_set'])) {
                    $row['attribute_set'] = 'Default';
                }

                // get attribute_set_id, if not throw error
                $row['attribute_set_id'] = $this->getAttributeSetId($entityTypeId, (string) $row['attribute_set']);
                if (!$row['attribute_set_id']) {
                    $this->addException(Mage::helper('customer')->__('Invalid attribute set specified, skipping the record.'), \Maho\Convert\Exception::ERROR);
                    continue;
                }

                if (empty($row['group'])) {
                    $row['group'] = 'General';
                }

                if (empty($row['firstname'])) {
                    $this->addException(Mage::helper('customer')->__('Missing firstname, skipping the record.'), \Maho\Convert\Exception::ERROR);
                    continue;
                }

                if (empty($row['lastname'])) {
                    $this->addException(Mage::helper('customer')->__('Missing lastname, skipping the record.'), \Maho\Convert\Exception::ERROR);
                    continue;
                }

                // get store ids
                $storeIds = $this->getStoreIds($this->_toNullableString($row['store'] ?? $this->getVar('store')));
                if ($storeIds === []) {
                    $this->addException(Mage::helper('customer')->__('Invalid store specified, skipping the record.'), \Maho\Convert\Exception::ERROR);
                    continue;
                }

                // import data
                $rowError = false;
                foreach ($storeIds as $storeId) {
                    $collection = $this->getCollection($storeId);
                    $entity = $collection->getEntity();

                    $model = Mage::getModel('customer/customer');
                    $model->setStoreId($storeId);
                    if (!empty($row['entity_id'])) {
                        $model->load($row['entity_id']);
                    }
                    foreach ($row as $field => $value) {
                        $attribute = $entity->getAttribute($field);
                        if (!$attribute) {
                            continue;
                        }

                        if ($attribute->usesSource()) {
                            $source = $attribute->getSource();
                            $optionId = $this->getSourceOptionId($source, $value);
                            if (is_null($optionId)) {
                                $rowError = true;
                                $this->addException(
                                    Mage::helper('customer')->__(
                                        'Invalid attribute option specified for attribute %s (%s), skipping the record.',
                                        $field,
                                        $value,
                                    ),
                                    \Maho\Convert\Exception::ERROR,
                                );
                                continue;
                            }
                            $value = $optionId;
                        }
                        $model->setData($field, $value);
                    }//foreach ($row as $field=>$value)

                    $billingAddress = $model->getPrimaryBillingAddress();
                    /** @var Mage_Customer_Model_Customer $customer */
                    $customer = Mage::getModel('customer/customer')->load($model->getId());

                    if (!$billingAddress instanceof Mage_Customer_Model_Address) {
                        $billingAddress = Mage::getModel('customer/address');
                        if ($customer->getId() && $customer->getDefaultBilling()) {
                            $billingAddress->setId($customer->getDefaultBilling());
                        }
                    }

                    $regions = Mage::getResourceModel('directory/region_collection')
                        ->addRegionNameFilter($this->_toNullableString($row['billing_region']))
                        ->load();
                    if ($regions) {
                        /** @var Mage_Directory_Model_Region $region */
                        foreach ($regions as $region) {
                            $regionId = $region->getId();
                        }
                    }

                    $billingAddress->setFirstname($this->_toNullableString($row['firstname']));
                    $billingAddress->setLastname($this->_toNullableString($row['lastname']));
                    $billingAddress->setCity($this->_toNullableString($row['billing_city']));
                    $billingAddress->setRegion($this->_toNullableString($row['billing_region']));
                    if (isset($regionId)) {
                        $billingAddress->setRegionId($regionId);
                    }
                    $billingAddress->setCountryId($this->_toNullableString($row['billing_country']));
                    $billingAddress->setPostcode($this->_toNullableString($row['billing_postcode']));
                    $billingAddress->setStreet([(string) $row['billing_street1'], (string) $row['billing_street2']]);
                    if (!empty($row['billing_telephone'])) {
                        $billingAddress->setTelephone($this->_toNullableString($row['billing_telephone']));
                    }

                    if (!$model->getDefaultBilling()) {
                        $billingAddress->setCustomerId($model->getEntityId());
                        $billingAddress->setIsDefaultBilling();
                        $billingAddress->save();
                        $model->setDefaultBilling($billingAddress->getEntityId());
                        $model->addAddress($billingAddress);
                        if ($customer->getDefaultBilling()) {
                            $model->setDefaultBilling($customer->getDefaultBilling());
                        } else {
                            $billingAddress->save();
                            $model->setDefaultShipping($billingAddress->getEntityId());
                            $model->addAddress($billingAddress);
                        }
                    }

                    $shippingAddress = $model->getPrimaryShippingAddress();
                    if (!$shippingAddress instanceof Mage_Customer_Model_Address) {
                        $shippingAddress = Mage::getModel('customer/address');
                        if ($customer->getId() && $customer->getDefaultShipping()) {
                            $shippingAddress->setId($customer->getDefaultShipping());
                        }
                    }

                    $regions = Mage::getResourceModel('directory/region_collection')
                        ->addRegionNameFilter($this->_toNullableString($row['shipping_region']))
                        ->load();
                    $regionId = null;
                    if ($regions) {
                        foreach ($regions as $region) {
                            $regionId = $region->getId();
                        }
                    }

                    $shippingAddress->setFirstname($this->_toNullableString($row['firstname']));
                    $shippingAddress->setLastname($this->_toNullableString($row['lastname']));
                    $shippingAddress->setCity($this->_toNullableString($row['shipping_city']));
                    $shippingAddress->setRegion($this->_toNullableString($row['shipping_region']));
                    $shippingAddress->setRegionId($regionId);
                    $shippingAddress->setCountryId($this->_toNullableString($row['shipping_country']));
                    $shippingAddress->setPostcode($this->_toNullableString($row['shipping_postcode']));
                    $shippingAddress->setStreet([(string) $row['shipping_street1'], (string) $row['shipping_street2']]);
                    $shippingAddress->setCustomerId($model->getEntityId());
                    if (!empty($row['shipping_telephone'])) {
                        $shippingAddress->setTelephone($this->_toNullableString($row['shipping_telephone']));
                    }

                    if (!$model->getDefaultShipping()) {
                        if ($customer->getDefaultShipping()) {
                            $model->setDefaultShipping($customer->getDefaultShipping());
                        } else {
                            $shippingAddress->save();
                            $model->setDefaultShipping($shippingAddress->getEntityId());
                            $model->addAddress($shippingAddress);
                        }
                        $shippingAddress->setIsDefaultShipping();
                    }

                    if (!$rowError) {
                        $collection->addItem($model);
                    }
                } //foreach ($storeIds as $storeId)
            } catch (Exception $e) {
                if (!$e instanceof Mage_Dataflow_Model_Convert_Exception) {
                    $this->addException(Mage::helper('customer')->__('An error occurred while retrieving the option value: %s.', $e->getMessage()), Mage_Dataflow_Model_Convert_Exception::FATAL);
                }
            }
        }
        $this->setData($this->_collections);
        return $this;
    }

    private function _toNullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
