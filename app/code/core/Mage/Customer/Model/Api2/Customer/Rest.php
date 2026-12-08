<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
abstract class Mage_Customer_Model_Api2_Customer_Rest extends Mage_Customer_Model_Api2_Customer
{
    /**
     * Create customer
     */
    protected function _create(array $data): string
    {
        /** @var Mage_Api2_Model_Resource_Validator_Eav $validator */
        $validator = Mage::getResourceModel('api2/validator_eav', ['resource' => $this]);

        $data = $validator->filter($data);
        if (!$validator->isValidData($data)) {
            foreach ($validator->getErrors() as $error) {
                $this->_error($error, Mage_Api2_Model_Server::HTTP_BAD_REQUEST);
            }
            $this->_critical(self::RESOURCE_DATA_PRE_VALIDATION_ERROR);
        }

        /** @var Mage_Customer_Model_Customer $customer */
        $customer = Mage::getModel('customer/customer');
        if (array_key_exists('confirmation', $data)) {
            $data['confirmation'] = Mage::helper('customer')->prepareApiConfirmationForWrite($customer, $data['confirmation']);
        }
        $customer->setData($data);
        // Staff creates the customer, so the account waits for a confirmation link only when the client asks for it
        if (!$customer->getConfirmation()) {
            $customer->setForceConfirmed();
        }

        try {
            $customer->save();
        } catch (Mage_Core_Exception $e) {
            $this->_error($e->getMessage(), Mage_Api2_Model_Server::HTTP_INTERNAL_ERROR);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_critical(self::RESOURCE_INTERNAL_ERROR);
        }

        return $this->_getLocation($customer);
    }

    /**
     * Retrieve information about customer
     *
     * @throws Mage_Api2_Exception
     * @return array
     */
    protected function _retrieve()
    {
        $customer = $this->_loadCustomerById($this->getRequest()->getParam('id'));
        return $this->_prepareCustomerDataForResponse($customer->getData());
    }

    /**
     * Get customers list
     */
    protected function _retrieveCollection(): array
    {
        $data = $this->_getCollectionForRetrieve()->load()->toArray();
        $items = $data['items'] ?? $data;

        foreach ($items as $key => $item) {
            if (is_array($item)) {
                $items[$key] = $this->_prepareCustomerDataForResponse($item);
            }
        }

        return $items;
    }

    /**
     * Refuse a collection filter that can find a credential or the confirmation key, whatever attributes the API
     * role allows. See Mage_Customer_Helper_Data::isApiFilterAllowed().
     *
     * @throws Mage_Api2_Exception
     */
    protected function _validateSecretFilters(): void
    {
        $filter = $this->getRequest()->getFilter();
        if (!is_array($filter)) {
            return;
        }

        $helper = Mage::helper('customer');
        foreach ($filter as $filterEntry) {
            if (!is_array($filterEntry) || !isset($filterEntry['attribute']) || !is_scalar($filterEntry['attribute'])) {
                continue;
            }

            $attributeCode = strtolower(trim((string) $filterEntry['attribute']));
            unset($filterEntry['attribute']);
            if (!$helper->isApiFilterAllowed([$attributeCode], $filterEntry)) {
                $this->_critical(self::RESOURCE_COLLECTION_FILTERING_ERROR);
            }
        }
    }

    /**
     * Remove the credentials from customer data before the response, whatever attributes the API role allows. For
     * the confirmation key, return only whether the confirmation is pending.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function _prepareCustomerDataForResponse(array $data): array
    {
        $helper = Mage::helper('customer');
        foreach ($helper->getApiSecretAttributeCodes() as $attributeCode) {
            unset($data[$attributeCode]);
        }

        if (array_key_exists('confirmation', $data)) {
            $data['confirmation'] = $helper->prepareApiConfirmationForRead($data['confirmation']);
        }

        return $data;
    }

    /**
     * Update customer
     *
     * @throws Mage_Api2_Exception
     */
    protected function _update(array $data)
    {
        $customer = $this->_loadCustomerById($this->getRequest()->getParam('id'));
        /** @var Mage_Api2_Model_Resource_Validator_Eav $validator */
        $validator = Mage::getResourceModel('api2/validator_eav', ['resource' => $this]);

        $data = $validator->filter($data);

        unset($data['website_id']); // website is not allowed to change

        if (!$validator->isValidData($data, true)) {
            foreach ($validator->getErrors() as $error) {
                $this->_error($error, Mage_Api2_Model_Server::HTTP_BAD_REQUEST);
            }
            $this->_critical(self::RESOURCE_DATA_PRE_VALIDATION_ERROR);
        }

        if (array_key_exists('confirmation', $data)) {
            $data['confirmation'] = Mage::helper('customer')->prepareApiConfirmationForWrite($customer, $data['confirmation']);
        }

        $customer->addData($data);

        try {
            $customer->save();
        } catch (Mage_Core_Exception $e) {
            $this->_error($e->getMessage(), Mage_Api2_Model_Server::HTTP_INTERNAL_ERROR);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_critical(self::RESOURCE_INTERNAL_ERROR);
        }
    }

    /**
     * Load customer by id
     *
     * @throws Mage_Api2_Exception
     */
    protected function _loadCustomerById(int $id): Mage_Customer_Model_Customer
    {
        /** @var Mage_Customer_Model_Customer $customer */
        $customer = Mage::getModel('customer/customer')->load($id);
        if (!$customer->getId()) {
            $this->_critical(self::RESOURCE_NOT_FOUND);
        }
        return $customer;
    }

    /**
     * Retrieve collection instances
     *
     * @return Mage_Customer_Model_Resource_Customer_Collection
     */
    protected function _getCollectionForRetrieve()
    {
        /** @var Mage_Customer_Model_Resource_Customer_Collection $collection */
        $collection = Mage::getResourceModel('customer/customer_collection');
        $collection->addAttributeToSelect(array_keys(
            $this->getAvailableAttributes($this->getUserType(), Mage_Api2_Model_Resource::OPERATION_ATTRIBUTE_READ),
        ));

        $this->_validateSecretFilters();
        $this->_applyCollectionModifiers($collection);
        return $collection;
    }
}
