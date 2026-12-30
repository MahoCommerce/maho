<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Service\StoreContext;

/**
 * Address State Processor - Handles address mutations.
 *
 * SECURITY: Customers can only modify their own addresses.
 * An admin token or a service token can modify the addresses of a customer of a website in its allowlist.
 */
final class AddressProcessor extends \Maho\ApiPlatform\Processor
{
    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Address
    {
        StoreContext::ensureStore();
        $service = $this->getService();
        $operationName = $operation->getName() ?? '';

        if ($operationName === 'create') {
            $customerId = $this->requireCustomerId();
            return $this->save(AddressMapper::fromGraphQlArgs(new Address(), $context['args']['input'] ?? []), $customerId, null);
        }
        if ($operationName === 'update' || $operationName === 'delete') {
            $args = $context['args']['input'] ?? [];
            $addressId = $this->parseGraphQlId(RequestInput::of($args)->string('id'));
            if (!$addressId) {
                throw new \Mage_Core_Exception_Input()->addError('id', 'Address ID is required');
            }
            $address = $service->getById($addressId);
            $customerId = (int) $address->getCustomerId();
            $customer = $this->getCustomerService()->getById($customerId);
            $this->assertCustomerReachable($customer);
            if ($operationName === 'delete') {
                $service->delete($address);
                return null;
            }
            $dto = Address::fromCustomerAddress($address, $customer);
            return $this->save(AddressMapper::fromGraphQlArgs($dto, $args), $customerId, $address);
        }

        $addressId = (int) ($uriVariables['id'] ?? 0);
        $address = $addressId ? $service->getById($addressId) : null;
        $customerId = match (true) {
            str_contains($operationName, '_me_') || str_starts_with($operationName, 'create_my') => $this->requireCustomerId(),
            isset($uriVariables['customerId']) => (int) $uriVariables['customerId'],
            $address !== null => (int) $address->getCustomerId(),
            default => $this->requireCustomerId(),
        };
        $this->assertCustomerReachable($this->getCustomerService()->getById($customerId));
        if ($address !== null) {
            $address = $service->getByCustomer($addressId, $customerId);
        }

        if ($operation instanceof Delete) {
            if ($address !== null) {
                $service->delete($address);
            }
            return null;
        }
        if ($address === null || $operation instanceof Post) {
            return $this->save($data, $customerId, null);
        }
        $sent = $this->sentProperties($operation, $context) ?? [];
        $isAttributeReset = self::isSent('customAttributes', $sent) && $data->customAttributes === null;
        $data = $this->merge(Address::fromCustomerAddress($address, $this->getCustomerService()->getById($customerId)), $data, $sent);
        return $this->save($data, $customerId, $address, $isAttributeReset);
    }

    /**
     * Put the properties $sent of $data into $stored, the address that the customer has now.
     *
     * @param list<string> $sent
     */
    private function merge(Address $stored, Address $data, array $sent): Address
    {
        // Without the field, the stored values stay: the form of the current group is not checked again
        $stored->customAttributes = null;
        $hadRegionId = $stored->regionId !== null;
        foreach ($sent as $property) {
            $stored->{$property} = $data->{$property};
        }
        $stored->isDefaultBilling ??= false;
        $stored->isDefaultShipping ??= false;
        // An empty ID changes nothing in an address without an ID
        AddressMapper::matchRegion($stored, self::isSent('region', $sent), self::isSent('regionId', $sent) && ($hadRegionId || $stored->regionId));
        return $stored;
    }

    private function save(Address $data, int $customerId, ?\Mage_Customer_Model_Address $address, bool $isAttributeReset = false): Address
    {
        $address ??= \Mage::getModel('customer/address');
        // The custom attributes of the address follow the forms of the customer group
        $address->setCustomerId($customerId);
        AddressMapper::write($address, $data);
        // A new address gets the required attributes of its form, as in the address book
        if ($data->customAttributes !== null || $isAttributeReset || !$address->getId()) {
            CustomAttributes::apply(
                $address,
                $this->hasBackendAccess('addresses') ? 'adminhtml_customer_address' : 'customer_address_edit',
                $data->customAttributes ?? [],
                isReplace: $isAttributeReset,
            );
        }
        $address->setIsDefaultBilling($data->isDefaultBilling)
            ->setIsDefaultShipping($data->isDefaultShipping);
        $this->getService()->save($address);

        return Address::fromCustomerAddress($address, $this->getCustomerService()->getById($customerId));
    }

    private function getService(): \Mage_Customer_Service_Address
    {
        return \Mage::getService('customer/address');
    }

    private function getCustomerService(): \Mage_Customer_Service_Customer
    {
        return \Mage::getService('customer/customer');
    }
}
