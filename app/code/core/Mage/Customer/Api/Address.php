<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api;

use ApiPlatform\Metadata\Patch;
use Maho\ApiPlatform\Metadata\CustomAttributeSchema;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\DeleteMutation;
use Maho\ApiPlatform\CrudResource;
use ApiPlatform\Metadata\Exception\AccessDeniedException as MetadataAccessDeniedException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[ApiResource(
    mahoSection: 'Customers',
    mahoOperations: ['read' => 'View', 'write' => 'Manage'],
    mahoCustomerScoped: true,
    shortName: 'Address',
    description: 'View, create, update, and delete saved addresses',
    operations: [
        new Get(
            uriTemplate: '/addresses/{id}',
            description: 'Get a specific address by ID',
            // Row-level: post-read ownership, denial maps to 404 so a foreign
            // id is indistinguishable from a missing one.
            security: "has_backend_access('addresses') or is_owner(object, 'customerId')",
            exceptionToStatus: [AccessDeniedException::class => 404, MetadataAccessDeniedException::class => 404],
        ),
        new Patch(
            uriTemplate: '/addresses/{id}',
            description: 'Change some fields of an address (JSON merge patch): only the fields in the body change, and null resets a field to its default',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/addresses/{id}',
            description: 'Replace an address: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
        new Delete(
            uriTemplate: '/addresses/{id}',
            description: 'Delete an address',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
        new GetCollection(
            name: 'get_my_addresses',
            uriTemplate: '/addresses',
            description: 'List all addresses for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/read')",
        ),
        new Post(
            name: 'create_my_address',
            uriTemplate: '/addresses',
            description: 'Create a new address for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
        new GetCollection(
            name: 'get_me_addresses',
            uriTemplate: '/customers/me/addresses',
            description: 'List all addresses for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/read')",
        ),
        new Post(
            name: 'create_me_address',
            uriTemplate: '/customers/me/addresses',
            description: 'Create a new address for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
        new Get(
            name: 'get_me_address',
            uriTemplate: '/customers/me/addresses/{id}',
            description: 'Get an address for the authenticated customer',
            security: "has_backend_access('addresses') or is_owner(object, 'customerId')",
            exceptionToStatus: [AccessDeniedException::class => 404, MetadataAccessDeniedException::class => 404],
        ),
        new Patch(
            name: 'patch_me_address',
            uriTemplate: '/customers/me/addresses/{id}',
            description: 'Change some fields of an address of the authenticated customer (JSON merge patch): only the fields in the body change, and null resets a field to its default',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            name: 'update_me_address',
            uriTemplate: '/customers/me/addresses/{id}',
            description: 'Replace an address of the authenticated customer: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
        new Delete(
            name: 'delete_me_address',
            uriTemplate: '/customers/me/addresses/{id}',
            description: 'Delete an address for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
        new GetCollection(
            name: 'get_customer_addresses',
            uriTemplate: '/customers/{customerId}/addresses',
            uriVariables: [
                'customerId' => new Link(toProperty: 'customerId'),
            ],
            description: 'List all addresses for a customer',
            security: "is_granted('ROLE_ADMIN') or is_granted('addresses/read')",
        ),
        new Post(
            name: 'create_customer_address',
            uriTemplate: '/customers/{customerId}/addresses',
            uriVariables: [
                'customerId' => new Link(toProperty: 'customerId'),
            ],
            description: 'Create a new address for a customer',
            security: "is_granted('ROLE_ADMIN') or is_granted('addresses/write')",
        ),
    ],
    graphQlOperations: [
        // Row-level denial is converted to a null result by OwnershipDenialProvider.
        new Query(name: 'item_query', description: 'Get an address by ID', security: "has_backend_access('addresses') or is_owner(object, 'customerId')"),
        new QueryCollection(name: 'collection_query', description: 'Get addresses', security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/read')"),
        // Named 'my' → field `myAddresses` (not `myAddressesAddresses`).
        new QueryCollection(
            name: 'my',
            args: [],
            description: 'Get all addresses for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('addresses/read')",
        ),
        // Names omit the "Address" noun (shortName appends it): create/update/delete
        // → createAddress / updateAddress / deleteAddress. A by-id lookup is served
        // by the built-in `address` item query (item_query), so no custom op here.
        new Mutation(
            name: 'create',
            args: [
                'firstName' => ['type' => 'String!'],
                'lastName' => ['type' => 'String!'],
                'street' => ['type' => '[String!]!'],
                'city' => ['type' => 'String!'],
                'region' => ['type' => 'String'],
                'regionId' => ['type' => 'Int'],
                'postcode' => ['type' => 'String'],
                'countryId' => ['type' => 'String!'],
                'telephone' => ['type' => 'String!'],
                'company' => ['type' => 'String'],
                'isDefaultBilling' => ['type' => 'Boolean'],
                'isDefaultShipping' => ['type' => 'Boolean'],
                'customAttributes' => ['type' => 'Iterable', 'description' => 'Values of the custom address attributes, keyed by attribute code'],
            ],
            description: 'Create a new address for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('addresses/write')",
        ),
        new Mutation(
            name: 'update',
            args: [
                'id' => ['type' => 'ID!'],
                'firstName' => ['type' => 'String'],
                'lastName' => ['type' => 'String'],
                'street' => ['type' => '[String!]'],
                'city' => ['type' => 'String'],
                'region' => ['type' => 'String'],
                'regionId' => ['type' => 'Int'],
                'postcode' => ['type' => 'String'],
                'countryId' => ['type' => 'String'],
                'telephone' => ['type' => 'String'],
                'company' => ['type' => 'String'],
                'isDefaultBilling' => ['type' => 'Boolean'],
                'isDefaultShipping' => ['type' => 'Boolean'],
                'customAttributes' => ['type' => 'Iterable', 'description' => 'Values of the custom address attributes, keyed by attribute code'],
            ],
            description: 'Update an existing address. The id is the address ID or its IRI',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('addresses/write')",
            // The processor loads the address, so the id can be a plain ID and not only an IRI
            read: false,
        ),
        new DeleteMutation(
            name: 'delete',
            args: ['id' => ['type' => 'ID!']],
            description: 'Delete an address. The id is the address ID or its IRI',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('addresses/write')",
            read: false,
        ),
    ],
    provider: AddressProvider::class,
    processor: AddressProcessor::class,
)]
class Address extends CrudResource
{
    public const string MODEL = 'customer/address';

    /** Admin ACL gate. Customer addresses are gated by the same node as customer mgmt. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_CustomerController::ADMIN_RESOURCE;

    /** An address has no admin page of its own: it is a tab of the customer page. */
    public const bool ADMIN_RECORD_PAGE = false;

    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    #[ApiProperty(identifier: false, extraProperties: ['modelField' => 'parent_id'])]
    public ?int $customerId = null;

    public string $firstname = '';

    public string $lastname = '';

    public ?string $prefix = null;

    public ?string $middlename = null;

    public ?string $suffix = null;

    public ?string $company = null;

    /** @var string[]|string Street lines (accepts string or array, normalized to array in processor) */
    public array|string $street = [];

    public string $city = '';
    public ?string $region = null;

    /**
     * Region ID. The serializer accepts an int and the string that an HTML select sends.
     * The processor turns it into an int before it saves the address.
     */
    public int|string|null $regionId = null;

    public string $postcode = '';

    public string $countryId = '';

    public string $telephone = '';

    public ?string $fax = null;

    #[ApiProperty(description: 'VAT number (attribute vat_id)')]
    public ?string $vatId = null;

    #[ApiProperty(writable: false)]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false)]
    public ?string $updatedAt = null;

    // Order/quote-context fields, populated by fromGenericAddress() only and
    // read-only there; a customer address entity has no such attributes.
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $email = null;

    #[ApiProperty(description: 'billing or shipping (order/quote addresses only)', writable: false, extraProperties: ['computed' => true])]
    public ?string $addressType = null;

    #[ApiProperty(description: 'Source customer address book id (order/quote addresses only)', writable: false, extraProperties: ['computed' => true])]
    public ?int $customerAddressId = null;

    // `writable: true` because AddressProcessor::process() reads these on
    // create/update to flip the customer's default_billing / default_shipping
    // pointers, declaring the property writable: false silently dropped the
    // input value, leaving the flag at its default `false` and the
    // processor's "if ($data->isDefaultBilling)" branch unreachable.
    // The `computed` extra still indicates that on READ the value is derived
    // from the customer's default_billing column, not a column on the
    // address itself.
    #[ApiProperty(extraProperties: ['computed' => true])]
    public ?bool $isDefaultBilling = null;

    #[ApiProperty(extraProperties: ['computed' => true])]
    public ?bool $isDefaultShipping = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Values of the user-defined address attributes, keyed by attribute code. A multiselect is a list of option IDs, a dropdown an option ID, a Yes/No a boolean, a date Y-m-d, a multiline a list of lines. An admin or API token reads and writes the attributes of the Admin Customer Address form. A customer or a guest reads and writes the attributes of the Address Book and Checkout form. The set of the customer group and the mode of the website apply. GET /attributes?entityType=customer_address lists the attributes and their options', extraProperties: [CustomAttributeSchema::KEY => 'customer_address'])]
    public ?array $customAttributes = null;

    /** @var array<string, string|list<string>>|null */
    #[ApiProperty(description: 'Order addresses only: the option labels of the dropdown, multiselect and Yes/No values of customAttributes, keyed by attribute code, as the customer saw them when the order was placed. A multiselect has a list of labels. A customer or a guest gets the attributes of the storefront address forms only', writable: false, extraProperties: ['computed' => true])]
    public ?array $customAttributeLabels = null;

    public static function afterLoad(self $dto, object $model): void
    {
        // Normalize street to array
        $street = $model->getStreet();
        $dto->street = is_array($street) ? $street : ($street ? [$street] : []);

        // Normalize regionId
        $regionId = $model->getData('region_id');
        $dto->regionId = $regionId ? (int) $regionId : null;

        if ($model instanceof \Maho\DataObject) {
            $dto->customAttributes = CustomAttributes::readAddress($model);
        }
    }

    /**
     * Create Address DTO from an order address model.
     */
    public static function fromOrderAddress(\Mage_Sales_Model_Order_Address $address): self
    {
        $dto = self::fromGenericAddress($address);
        $dto->customAttributes = CustomAttributes::readAddress($address);
        $dto->customAttributeLabels = $address->getCustomAttributeLabels();
        return $dto;
    }

    /**
     * Create Address DTO from a quote address model.
     */
    public static function fromQuoteAddress(\Mage_Sales_Model_Quote_Address $address): self
    {
        $dto = self::fromGenericAddress($address);
        $dto->customAttributes = CustomAttributes::readAddress($address);
        return $dto;
    }

    /**
     * Create Address DTO from a customer address model with default billing/shipping info.
     */
    public static function fromCustomerAddress(
        \Mage_Customer_Model_Address $address,
        ?\Mage_Customer_Model_Customer $customer = null,
    ): self {
        $dto = self::fromModel($address);

        if ($customer !== null) {
            $dto->isDefaultBilling = $address->getId() == $customer->getDefaultBilling();
            $dto->isDefaultShipping = $address->getId() == $customer->getDefaultShipping();
        }

        return $dto;
    }

    /**
     * Map common address fields from any address-like model (order, quote).
     */
    public static function fromGenericAddress(\Maho\DataObject $address): self
    {
        $dto = new self();
        $dto->id = (int) $address->getId();
        $dto->firstname = $address->getData('firstname') ?? '';
        $dto->lastname = $address->getData('lastname') ?? '';
        $dto->prefix = $address->getData('prefix');
        $dto->middlename = $address->getData('middlename');
        $dto->suffix = $address->getData('suffix');
        $dto->company = $address->getData('company');
        $dto->street = $address->getStreet();
        $dto->city = $address->getData('city') ?? '';
        $dto->region = $address->getData('region');
        $dto->regionId = $address->getData('region_id') ? (int) $address->getData('region_id') : null;
        $dto->postcode = $address->getData('postcode') ?? '';
        $dto->countryId = $address->getData('country_id') ?? '';
        $dto->telephone = $address->getData('telephone') ?? '';
        $dto->fax = $address->getData('fax');
        $dto->vatId = $address->getData('vat_id');
        $dto->email = $address->getData('email');
        $dto->addressType = $address->getData('address_type');
        $dto->customerAddressId = $address->getData('customer_address_id')
            ? (int) $address->getData('customer_address_id') : null;
        $dto->createdAt = $address->getData('created_at');
        $dto->updatedAt = $address->getData('updated_at');

        return $dto;
    }
}
