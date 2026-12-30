<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api\GraphQL;

use Mage\Customer\Api\Address;
use Mage\Customer\Api\AddressMapper;
use Mage\Customer\Api\Customer;
use Mage\Customer\Api\CustomerProvider;
use Maho\ApiPlatform\Exception\ValidationException;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Security\AdminAcl;
use Maho\ApiPlatform\Service\StoreContext;

/**
 * Customer Query Handler.
 *
 * Handles all customer-related GraphQL operations for admin API.
 * Uses CustomerProvider::mapToDto() for model-based mapping to ensure
 * events (api_customer_dto_build) and extensions fire consistently.
 *
 * @phpstan-import-type AdminContext from \Maho\ApiPlatform\Controller\AdminGraphQlController
 */
class CustomerQueryHandler
{
    /** The address fields that the input of an operation can hold. */
    private const array ADDRESS_FIELDS = ['street', 'city', 'region', 'regionId', 'postcode', 'countryId', 'telephone'];

    private readonly \Mage_Customer_Service_Customer $customerService;

    public function __construct(private CustomerProvider $customerProvider)
    {
        $this->customerService = \Mage::getService('customer/customer');
    }

    /**
     * Handle searchCustomers query
     *
     * @param array<array-key, mixed> $variables
     * @return array{customers: array{edges: list<array{node: array<string, mixed>}>, items: list<array<string, mixed>>, total: int}}
     */
    public function handleSearchCustomers(array $variables): array
    {
        AdminAcl::checkResource(Customer::class);
        $input = RequestInput::of($variables);

        // Scoped to the caller's website allowlist like the REST collection
        $result = $this->customerService->search(
            $input->string('search', 'query') ?? '',
            $input->string('email'),
            $input->string('telephone'),
            $input->int('page') ?? 1,
            $input->int('pageSize') ?? 20,
            websiteIds: $this->customerProvider->allowedWebsiteIdsForCaller(),
        );
        $customers = $result['customers'] ?? [];
        $edges = array_map(fn(\Mage_Customer_Model_Customer $c): array => ['node' => $this->mapCustomer($c)], $customers);
        return ['customers' => [
            'edges' => $edges,
            'items' => array_map($this->mapCustomer(...), $customers),
            'total' => $result['total'] ?? 0,
        ]];
    }

    /**
     * Handle getCustomer query
     *
     * @param array<array-key, mixed> $variables
     * @return array{customer: array<string, mixed>|null}
     */
    public function handleGetCustomer(array $variables): array
    {
        AdminAcl::checkResource(Customer::class);
        $id = RequestInput::of($variables)->int('id', 'customerId');
        if (!$id) {
            throw ValidationException::requiredField('customerId');
        }
        $customer = $this->customerService->findById($id);
        if ($customer) {
            $this->customerProvider->assertCustomerWebsiteAllowed($customer);
        }
        return ['customer' => $customer ? $this->mapCustomer($customer) : null];
    }

    /**
     * Handle createCustomer mutation on the store of the request. The customer gets a random password and the
     * email with the link to set one. Address fields in the input become the default address, which must be
     * complete.
     *
     * @param array<array-key, mixed> $variables
     * @param AdminContext $context
     * @return array{createCustomer: array{customer: array<string, mixed>, success: true}}
     */
    public function handleCreateCustomer(array $variables, array $context): array
    {
        AdminAcl::checkResource(Customer::class);
        $fields = RequestInput::of($variables)->array('input') ?? $variables;
        $input = RequestInput::of($fields);

        $email = $input->string('email');
        $firstName = $input->string('firstName');
        $lastName = $input->string('lastName');
        if (!$email || !$firstName || !$lastName) {
            throw ValidationException::requiredField('email, firstName, lastName');
        }

        $customer = \Mage::getModel('customer/customer')
            ->setEmail($email)
            ->setFirstname($firstName)
            ->setLastname($lastName);
        $groupId = $input->int('groupId');
        if ($groupId !== null) {
            $customer->setGroupId($groupId);
        }
        $storeId = (int) ($context['store_id'] ?? StoreContext::getDefaultStoreId());
        if (array_intersect_key($fields, array_flip(self::ADDRESS_FIELDS)) !== []) {
            $customer->addAddress($this->fillAddress(
                \Mage::getModel('customer/address')
                    ->setFirstname($firstName)
                    ->setLastname($lastName)
                    ->setCountryId(\Maho\ApiPlatform\Service\StoreDefaults::getCountryId($storeId))
                    ->setIsDefaultBilling(true)
                    ->setIsDefaultShipping(true),
                $fields,
            ));
        }
        $this->customerService->create($customer->setPassword(''), $storeId, $storeId);

        return ['createCustomer' => [
            'customer' => $this->mapCustomer($customer),
            'success' => true,
        ]];
    }

    /**
     * Handle updateCustomerAddress mutation: change the email of the customer and its default billing address,
     * or create that address.
     *
     * @param array<array-key, mixed> $variables
     * @return array{updateCustomerAddress: array{success: true, customer: array<string, mixed>}}
     */
    public function handleUpdateCustomerAddress(array $variables): array
    {
        AdminAcl::checkResource(Address::class);
        $variablesInput = RequestInput::of($variables);
        $customerId = $variablesInput->int('customerId');
        $fields = $variablesInput->array('input') ?? $variables;
        if (!$customerId) {
            throw ValidationException::requiredField('customerId');
        }

        $customer = $this->customerService->getById($customerId);
        $this->customerProvider->assertCustomerWebsiteAllowed($customer);

        $billingId = (int) $customer->getDefaultBilling();
        $address = $billingId
            ? \Mage::getService('customer/address')->getByCustomer($billingId, $customerId)
            : \Mage::getModel('customer/address')
                ->setCustomerId($customerId)
                ->setFirstname($customer->getFirstname())
                ->setLastname($customer->getLastname())
                ->setCountryId(\Maho\ApiPlatform\Service\StoreDefaults::getCountryId())
                ->setIsDefaultBilling(true)
                ->setIsDefaultShipping(true);
        // Check the address before the first save, so that a refused address does not change the email
        $this->fillAddress($address, $fields);
        \Mage_Core_Exception_Input::assertValid($address->validate(), 'address');

        $email = RequestInput::of($fields)->string('email');
        if ($email !== null) {
            $this->customerService->save($customer->setEmail($email));
        }
        \Mage::getService('customer/address')->save($address);

        return ['updateCustomerAddress' => [
            'success' => true,
            'customer' => $this->mapCustomer($this->customerService->getById($customerId)),
        ]];
    }

    /**
     * Write the address fields of $input into $address. A null changes nothing, and neither does an empty region ID.
     *
     * @param array<array-key, mixed> $input
     */
    private function fillAddress(\Mage_Customer_Model_Address $address, array $input): \Mage_Customer_Model_Address
    {
        $fields = array_filter(
            array_intersect_key($input, array_flip(self::ADDRESS_FIELDS)),
            static fn(mixed $value, string $field): bool => $value !== null && ($field !== 'regionId' || $value !== ''),
            ARRAY_FILTER_USE_BOTH,
        );
        AddressMapper::write($address, AddressMapper::fromGraphQlArgs(Address::fromGenericAddress($address), $fields));
        return $address;
    }

    /**
     * Map customer model to array using the Provider DTO.
     * Fires api_customer_dto_build and includes extensions.
     *
     * @return array<string, mixed>
     */
    private function mapCustomer(\Mage_Customer_Model_Customer $customer): array
    {
        return $this->customerProvider->mapToDto($customer)->toArray();
    }
}
