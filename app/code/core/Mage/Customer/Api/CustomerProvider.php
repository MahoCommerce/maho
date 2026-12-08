<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api;

use Maho\ApiPlatform\Trait\DateRangeFilterTrait;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\State\Pagination\TraversablePaginator;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Customer State Provider - Fetches customer data for API Platform.
 *
 * SECURITY: Customers can only access their own data.
 * Collection listing requires ROLE_ADMIN.
 */
final class CustomerProvider extends \Maho\ApiPlatform\Provider
{
    use DateRangeFilterTrait;

    private \Mage_Customer_Service_Customer $customerService;

    public function __construct(Security $security)
    {
        parent::__construct($security);
        $this->customerService = \Mage::getService('customer/customer');
    }

    /**
     * Provide customer data based on operation type
     *
     * @return TraversablePaginator<Customer>|Customer|null
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): TraversablePaginator|Customer|null
    {
        $operationName = $operation->getName();

        // Current authenticated customer. REST uses op name 'me_rest'
        // (GET /customers/me); GraphQL uses 'current' (field `currentCustomer`).
        // They must differ: a REST and GraphQL op sharing a name collide in the
        // resource metadata and break the schema (see OperationNamingTest).
        // 'update_profile' (PUT /customers/me) lands here too when API Platform's
        // read phase runs for the PUT; it has no {id} uri variable.
        if ($operationName === 'current' || $operationName === 'me_rest' || $operationName === 'update_profile') {
            $customerId = $this->getAuthenticatedCustomerId();
            $customer = $customerId ? $this->customerService->getById($customerId) : null;
            if ($customer === null) {
                return null;
            }
            $dto = $this->mapToDto($customer);
            // The processor of the PUT sets the pending email after its save
            if ($operationName !== 'update_profile') {
                $dto->pendingEmail = $this->customerService->getPendingEmail($customer);
            }
            return $dto;
        }



        if ($operation instanceof CollectionOperationInterface) {
            return $this->getCollection($context);
        }

        // Single customer lookup. The operation's security already limited this
        // to admin tokens, API-user tokens holding customers/read, and a
        // customer's own token; only the last needs a row-level check, since
        // ROLE_CUSTOMER says nothing about *which* customer is being read.
        $requestedId = (int) ($uriVariables['id'] ?? 0);
        if (!$this->isAdmin() && !$this->isApiUser()) {
            $this->assertCustomerAccess($requestedId);
        }

        $mahoCustomer = $this->customerService->getById($requestedId);
        if (!$mahoCustomer) {
            return null;
        }

        // Website allowlist enforcement for backend tokens; a customer's
        // own token was already limited to itself above.
        if ($this->isAdmin() || $this->isApiUser()) {
            $this->assertWebsiteAllowed($mahoCustomer->getWebsiteId(), $this->requireUser(), 'customer');
        }

        return $this->mapToDto($mahoCustomer);
    }

    /**
     * Caller's website allowlist (null = unrestricted), for the admin GraphQL handler.
     *
     * @return int[]|null
     */
    public function allowedWebsiteIdsForCaller(): ?array
    {
        return $this->allowedWebsiteIds($this->requireUser());
    }

    /**
     * Same website gate as the REST single-customer read, for the admin GraphQL handler.
     */
    public function assertCustomerWebsiteAllowed(\Mage_Customer_Model_Customer $customer): void
    {
        $this->assertWebsiteAllowed($customer->getWebsiteId(), $this->requireUser(), 'customer');
    }

    /** A registration date bound as the other collections take it: UTC, a bare date covering the whole day. */
    private function dateBoundFilter(array $filters, string $key, bool $isUpperBound): ?string
    {
        $value = $this->stringFilter($filters, $key);

        return $value === null ? null : $this->normalizeBoundary($value, $isUpperBound);
    }


    /**
     * Get customer collection with pagination and search
     *
     * @return TraversablePaginator<Customer>
     */
    private function getCollection(array $context): TraversablePaginator
    {
        ['page' => $page, 'pageSize' => $pageSize] = $this->extractPagination($context, 15, \Mage_Customer_Service_Customer::MAX_PAGE_SIZE);
        $filters = $context['args'] ?? $context['filters'] ?? [];

        $result = $this->customerService->search(
            search: $this->stringFilter($filters, 'search') ?? '',
            email: $this->stringFilter($filters, 'email'),
            telephone: $this->stringFilter($filters, 'telephone'),
            page: $page,
            pageSize: $pageSize,
            websiteIds: $this->allowedWebsiteIds($this->requireUser()),
            groupId: $this->intFilter($filters, 'groupId'),
            websiteId: $this->intFilter($filters, 'websiteId'),
            createdFrom: $this->dateBoundFilter($filters, 'createdFrom', false),
            createdTo: $this->dateBoundFilter($filters, 'createdTo', true),
        );

        if ($result['customers'] === []) {
            return new TraversablePaginator(new \ArrayIterator([]), $page, $pageSize, $result['total']);
        }

        // Pre-load default billing addresses for all customers in a single query
        $defaultBillingIds = [];
        foreach ($result['customers'] as $mahoCustomer) {
            $customerId = (int) $mahoCustomer->getId();
            $billingId = $mahoCustomer->getDefaultBilling();
            if ($billingId) {
                $defaultBillingIds[$customerId] = (int) $billingId;
            }
        }

        // Load all default billing addresses in one query
        $addressMap = [];
        if (!empty($defaultBillingIds)) {
            $addressCollection = \Mage::getResourceModel('customer/address_collection')
                ->addAttributeToSelect(['firstname', 'lastname', 'street', 'city', 'postcode', 'region', 'region_id', 'country_id', 'telephone', 'company'])
                ->addFieldToFilter('entity_id', ['in' => array_values($defaultBillingIds)]);

            foreach ($addressCollection as $address) {
                $addressMap[(int) $address->getId()] = $address;
            }
        }

        // Map customers with pre-loaded addresses
        $customers = [];
        foreach ($result['customers'] as $mahoCustomer) {
            $customers[] = $this->mapToDtoForSearch($mahoCustomer, $defaultBillingIds, $addressMap);
        }

        return new TraversablePaginator(new \ArrayIterator($customers), $page, $pageSize, $result['total']);
    }

    /**
     * Map Maho customer model to Customer DTO (full version with all addresses)
     */
    public function mapToDto(\Mage_Customer_Model_Customer $customer): Customer
    {
        $dto = Customer::fromModel($customer);

        $subscriber = \Mage::getModel('newsletter/subscriber')->loadByCustomer($customer);
        $dto->isSubscribed = $subscriber->isSubscribed();

        $dto->addresses = [];
        foreach ($customer->getAddresses() as $address) {
            $addressDto = Address::fromCustomerAddress($address);

            if ($address->getId() == $customer->getDefaultBilling()) {
                $addressDto->isDefaultBilling = true;
                $dto->defaultBillingAddress = $addressDto;
            }
            if ($address->getId() == $customer->getDefaultShipping()) {
                $addressDto->isDefaultShipping = true;
                $dto->defaultShippingAddress = $addressDto;
            }

            $dto->addresses[] = $addressDto;
        }

        return $dto;
    }

    /**
     * Map Maho customer to DTO for search results (optimized - only default billing address)
     *
     * @param array<int, int> $defaultBillingIds Map of customer_id => address_id
     * @param array<int, \Mage_Customer_Model_Address> $addressMap Map of address_id => address
     */
    public function mapToDtoForSearch(
        \Mage_Customer_Model_Customer $customer,
        array $defaultBillingIds,
        array $addressMap,
    ): Customer {
        $dto = Customer::fromModel($customer);

        // Only include default billing address from pre-loaded map
        $customerId = (int) $customer->getId();
        if (isset($defaultBillingIds[$customerId])) {
            $addressId = $defaultBillingIds[$customerId];
            if (isset($addressMap[$addressId])) {
                $addressDto = Address::fromCustomerAddress($addressMap[$addressId]);
                $addressDto->isDefaultBilling = true;
                $dto->defaultBillingAddress = $addressDto;
            }
        }

        \Mage::dispatchEvent('api_customer_dto_build', ['customer' => $customer, 'dto' => $dto]);

        return $dto;
    }

}
