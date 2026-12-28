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
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\ValueLists;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\GraphQl\CustomQueryResolver;

#[ApiResource(
    mahoSection: 'Customers',
    mahoOperations: ['read' => 'View', 'create' => 'Register', 'write' => 'Update'],
    shortName: 'Customer',
    description: 'Customer resource',
    operations: [
        new Get(
            uriTemplate: '/customers/me',
            name: 'me_rest',
            description: 'Get current authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/read')",
        ),
        new Get(
            uriTemplate: '/customers/{id}',
            description: 'Get a customer by ID',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/read')",
        ),
        new GetCollection(
            uriTemplate: '/customers',
            description: 'Get customer collection, newest first. Filters: search (every word must match part of the email, first name, last name, or an address telephone), email (exact), telephone (prefix), groupId, websiteId, createdFrom and createdTo (registration date, UTC)',
            security: "is_granted('ROLE_ADMIN') or is_granted('customers/read')",
        ),
        new Post(
            uriTemplate: '/customers',
            description: 'Create a new customer (register)',
            security: 'true',
        ),
        new Patch(
            uriTemplate: '/customers/me',
            name: 'patch_profile',
            description: 'Change some fields of the profile of the current customer (JSON merge patch): only the fields in the body change, and null resets a field to its default. A new email needs currentPassword',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/write')",
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/customers/me',
            name: 'update_profile',
            description: 'Replace the profile of the current customer: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields. A new email needs currentPassword',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/write')",
        ),
        new Patch(
            uriTemplate: '/customers/{id}',
            description: 'Change some fields of a customer (JSON merge patch): only the fields in the body change, and null resets a field to its default (admin / service token)',
            security: "is_granted('ROLE_ADMIN') or is_granted('customers/write')",
            // No read phase: the provider's item path demands customers/read,
            // which a write-only service token legitimately lacks; the
            // processor loads the customer itself.
            read: false,
        ),
        new Put(
            uriTemplate: '/customers/{id}',
            description: 'Replace a customer: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields (admin / service token). The website and the password stay',
            security: "is_granted('ROLE_ADMIN') or is_granted('customers/write')",
            // No read phase: the provider's item path demands customers/read,
            // which a write-only service token legitimately lacks; the
            // processor loads the customer itself.
            read: false,
        ),
        new Post(
            uriTemplate: '/customers/me/password',
            name: 'change_password',
            description: 'Change current customer password',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/write')",
        ),
        new Post(
            uriTemplate: '/customers/forgot-password',
            name: 'forgot_password_rest',
            description: 'Request password reset email',
            security: 'true',
        ),
        new Post(
            uriTemplate: '/customers/reset-password',
            name: 'reset_password_rest',
            description: 'Reset password with token',
            security: 'true',
        ),
        new Post(
            uriTemplate: '/customers/create-from-order',
            name: 'create_from_order',
            description: 'Create customer account from a placed guest order',
            security: 'true',
        ),
        new Post(
            uriTemplate: '/customers/magic-link',
            name: 'magic_link_rest',
            description: 'Request an email with a login link. Body: email',
            security: 'true',
        ),
        new Post(
            uriTemplate: '/customers/confirm',
            name: 'confirm_rest',
            description: 'Confirm an account with the customer ID and the key of the confirmation email. Body: customerId, key',
            security: 'true',
        ),
        new Post(
            uriTemplate: '/customers/confirmation-link',
            name: 'confirmation_link_rest',
            description: 'Send the account confirmation email again. Body: email, captchaToken',
            security: 'true',
        ),
        new Post(
            uriTemplate: '/customers/email-change/confirm',
            name: 'confirm_email_change',
            description: 'Change the email of a customer with the token of the link in the email that confirms a new email. A token works once. The customer logs in again with the new email',
            security: 'true',
            status: 204,
            output: false,
            deserialize: false,
            openapi: new OpenApiOperation(
                responses: ['204' => new OpenApiResponse(description: 'The email is changed')],
                summary: 'Confirms the new email of a customer.',
                requestBody: new RequestBody(content: new \ArrayObject(['application/json' => ['schema' => [
                    'type' => 'object',
                    'properties' => ['token' => ['type' => 'string', 'description' => 'The token of the link in the confirmation email']],
                    'required' => ['token'],
                ]]])),
            ),
        ),
        new Post(
            uriTemplate: '/customers/me/two-factor',
            name: 'two_factor_rest',
            description: 'Turn two-factor authentication on or off for the current customer. Body: currentPassword, twofaEnabled, twofaCode',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/write')",
        ),
        new Post(
            uriTemplate: '/customers/me/two-factor/secret',
            name: 'two_factor_secret_rest',
            description: 'Get the secret for the authenticator app of the current customer, before two-factor authentication is turned on',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('customers/write')",
        ),
    ],
    graphQlOperations: [
        new Query(name: 'item_query', description: 'Get a customer by ID', security: "is_granted('ROLE_ADMIN') or is_granted('customers/read')"),
        new QueryCollection(
            name: 'collection_query',
            description: 'Search customers by email, phone, or name',
            args: [
                'search' => ['type' => 'String', 'description' => 'Every word must match part of the email, first name, last name, or an address telephone'],
                'email' => ['type' => 'String', 'description' => 'Exact email match'],
                'telephone' => ['type' => 'String', 'description' => 'Address telephone that starts with this value'],
                'groupId' => ['type' => 'Int', 'description' => 'Filter by customer group ID'],
                'websiteId' => ['type' => 'Int', 'description' => 'Filter by website ID'],
                'createdFrom' => ['type' => 'String', 'description' => 'Registered at or after this UTC date or datetime; a bare date means from 00:00:00'],
                'createdTo' => ['type' => 'String', 'description' => 'Registered at or before this UTC date or datetime; a bare date includes the whole day'],
                'pageSize' => ['type' => 'Int', 'description' => 'Number of results per page'],
                'page' => ['type' => 'Int', 'description' => 'Page number'],
            ],
            security: "is_granted('ROLE_ADMIN') or is_granted('customers/read')",
        ),
        // Field `currentCustomer` (name + shortName) — closest reachable to
        // Magento 2's bare `customer`=me without colliding with our admin by-ID
        // `customer` item query. No `id` arg — resolved from the authenticated
        // customer token via CustomQueryResolver, mirroring `customerCart`.
        // ROLE_CUSTOMER only: an admin/API token has no "self" customer, so it is
        // denied (GraphQL surfaces a 403 error) rather than returning an empty node.
        new Query(
            name: 'current',
            args: [],
            description: 'Get the current authenticated customer',
            security: "is_granted('ROLE_CUSTOMER')",
            resolver: CustomQueryResolver::class,
        ),
        new Mutation(
            security: 'true',
            name: 'login',
            description: 'Customer login',
        ),
        new Mutation(
            name: 'logout',
            description: 'Customer logout',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('customers/write')",
        ),
        new Mutation(
            name: 'update',
            args: [
                'firstName' => ['type' => 'String'],
                'lastName' => ['type' => 'String'],
                'email' => ['type' => 'String'],
                'currentPassword' => ['type' => 'String', 'description' => 'Required to change the email'],
                'customAttributes' => ['type' => 'Iterable', 'description' => 'Values of the custom attributes of the Customer Account Edit form, keyed by attribute code'],
            ],
            description: 'Update authenticated customer profile',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('customers/write')",
        ),
        new Mutation(
            name: 'changePassword',
            args: [
                'currentPassword' => ['type' => 'String!'],
                'newPassword' => ['type' => 'String!'],
            ],
            description: 'Change authenticated customer password',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('customers/write')",
        ),
        new Mutation(
            security: 'true',
            name: 'forgotPassword',
            args: [
                'email' => ['type' => 'String!'],
                'captchaToken' => ['type' => 'String', 'description' => 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA'],
            ],
            description: 'Send password reset email',
        ),
        new Mutation(
            name: 'resetPassword',
            args: [
                'email' => ['type' => 'String!'],
                'resetToken' => ['type' => 'String!'],
                'newPassword' => ['type' => 'String!'],
            ],
            description: 'Reset password with token',
            security: 'true',
        ),
        new Mutation(
            security: 'true',
            name: 'requestMagicLink',
            args: [
                'email' => ['type' => 'String!'],
            ],
            description: 'Send an email with a login link',
        ),
        new Mutation(
            security: 'true',
            name: 'confirm',
            args: [
                'customerId' => ['type' => 'ID!', 'description' => 'Customer ID of the confirmation link'],
                'key' => ['type' => 'String!', 'description' => 'Key of the confirmation link'],
            ],
            description: 'Confirm an account with the key of the confirmation email',
        ),
        new Mutation(
            security: 'true',
            name: 'sendConfirmationLink',
            args: [
                'email' => ['type' => 'String!'],
                'captchaToken' => ['type' => 'String', 'description' => 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA'],
            ],
            description: 'Send the account confirmation email again',
        ),
        new Mutation(
            security: 'true',
            name: 'confirmEmailChange',
            args: [
                'token' => ['type' => 'String!', 'description' => 'Token of the link in the email that confirms the new email'],
            ],
            description: 'Change the email of a customer with the token of the email that confirms the new email',
        ),
        new Mutation(
            name: 'setTwoFactor',
            args: [
                'currentPassword' => ['type' => 'String!'],
                'twofaEnabled' => ['type' => 'Boolean!', 'description' => 'true turns two-factor authentication on, false turns it off'],
                'twofaCode' => ['type' => 'String', 'description' => 'Code of the authenticator app, required to turn two-factor authentication on'],
            ],
            description: 'Turn two-factor authentication on or off for the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('customers/write')",
        ),
        new Mutation(
            name: 'createTwoFactorSecret',
            description: 'Get the secret for the authenticator app of the authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('customers/write')",
        ),
    ],
    provider: CustomerProvider::class,
    processor: CustomerProcessor::class,
)]
class Customer extends CrudResource
{
    public const string MODEL = 'customer/customer';

    /** Admin ACL gate. Mirrors backend Mage_Adminhtml_CustomerController. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_CustomerController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    public string $email = '';

    public ?string $firstname = null;

    public ?string $lastname = null;

    public ?string $prefix = null;

    public ?string $middlename = null;

    public ?string $suffix = null;

    #[ApiProperty(description: 'Gender option id; 0 clears', extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::customerGenders'])]
    public ?int $gender = null;

    #[ApiProperty(description: 'Date of birth as Y-m-d; empty string clears')]
    public ?string $dob = null;

    #[ApiProperty(description: 'Tax/VAT number; admin or service token only', securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('customers/create') or is_granted('customers/write')")]
    public ?string $taxvat = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $fullName = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public bool $isSubscribed = false;

    #[ApiProperty(description: 'Customer group id; admin or service token only', securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('customers/create') or is_granted('customers/write')", extraProperties: [EnumSource::KEY => 'customer/customer_attribute_source_group'])]
    public ?int $groupId = null;

    #[ApiProperty(description: 'Account enabled flag; admin or service token only', securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('customers/create') or is_granted('customers/write')")]
    public ?bool $isActive = null;

    #[ApiProperty(description: 'Website id; admin or service token, settable on create only', securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('customers/create') or is_granted('customers/write')", extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::websites'])]
    public ?int $websiteId = null;

    #[ApiProperty(writable: false, extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::storeViews'])]
    public ?int $storeId = null;

    #[ApiProperty(writable: false)]
    public ?string $createdIn = null;

    #[ApiProperty(description: 'Exclude from automatic (VAT) group changes; admin or service token only', securityPostDenormalize: "is_granted('ROLE_ADMIN') or is_granted('customers/create') or is_granted('customers/write')")]
    public ?bool $disableAutoGroupChange = null;

    #[ApiProperty(description: 'The new email that waits for the link of its confirmation email. Only GET, PATCH and PUT /customers/me return it', writable: false, security: "is_granted('ROLE_CUSTOMER')", extraProperties: ['computed' => true])]
    public ?string $pendingEmail = null;

    /** True when the account needs no (or has completed) email confirmation */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public bool $isConfirmed = false;

    // readableLink: true embeds the Address resource inline rather than
    // serialising as a hydra IRI string. Storefront / headless clients
    // building an address-management UI need the full address shape
    // (id, firstname, street, etc.), without readableLink they receive
    // `"/api/rest/v2/addresses/9"` and lose access to every other field.
    #[ApiProperty(writable: false, readableLink: true, extraProperties: ['computed' => true])]
    public ?Address $defaultBillingAddress = null;

    #[ApiProperty(writable: false, readableLink: true, extraProperties: ['computed' => true])]
    public ?Address $defaultShippingAddress = null;

    /** @var Address[] */
    #[ApiProperty(writable: false, readableLink: true, extraProperties: ['computed' => true])]
    public array $addresses = [];

    #[ApiProperty(writable: false)]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false)]
    public ?string $updatedAt = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Values of the user-defined customer attributes, keyed by attribute code. A multiselect is a list of option IDs, a dropdown an option ID, a Yes/No a boolean, a date Y-m-d. An admin or API token reads and writes the attributes of the Admin Customer form. A customer or a guest reads and writes the attributes that the storefront forms show: Customer Registration for a registration, Customer Account Edit for an update. The set of the customer group and the mode of the website apply. GET /attributes?entityType=customer lists the attributes and their options', extraProperties: [CustomAttributeSchema::KEY => 'customer'])]
    public ?array $customAttributes = null;

    /** @var string|null Write-only password for registration */
    #[ApiProperty(readable: false, writable: true)]
    public ?string $password = null;

    /** @var string|null Current password for a password change, or for a profile update that changes the email */
    #[ApiProperty(readable: false, writable: true)]
    public ?string $currentPassword = null;

    /** @var string|null New password for password change */
    #[ApiProperty(readable: false, writable: true)]
    public ?string $newPassword = null;

    #[ApiProperty(description: 'CAPTCHA token from the client-side widget, when the store uses a CAPTCHA. For a registration, a password reset email and a confirmation email', readable: false, writable: true, extraProperties: ['computed' => true])]
    public ?string $captchaToken = null;

    /** @var list<int>|null */
    #[ApiProperty(description: 'For a registration: the IDs of the terms and conditions that the customer accepted. Each agreement that GET /checkout-agreements?location=registration lists must be in it', readable: false, writable: true, extraProperties: ['computed' => true])]
    public ?array $agreementIds = null;

    #[ApiProperty(description: 'true turns two-factor authentication on, false turns it off (POST /customers/me/two-factor)', readable: false, writable: true, extraProperties: ['computed' => true])]
    public ?bool $twofaEnabled = null;

    #[ApiProperty(description: 'Code of the authenticator app, required to turn two-factor authentication on', readable: false, writable: true, extraProperties: ['computed' => true])]
    public ?string $twofaCode = null;

    #[ApiProperty(description: 'Secret for the authenticator app. Only POST /customers/me/two-factor/secret returns it', writable: false, security: "is_granted('ROLE_CUSTOMER')", extraProperties: ['computed' => true])]
    public ?string $twofaSecret = null;

    public static function afterLoad(self $dto, object $model): void
    {
        $dto->fullName = trim(($dto->firstname ?? '') . ' ' . ($dto->lastname ?? ''));
        $dto->password = null;
        if ($dto->dob !== null) {
            $dto->dob = substr($dto->dob, 0, 10);
        }
        // Derived only; the confirmation token itself is never exposed
        $dto->isConfirmed = !$model->getData('confirmation');
        if ($model instanceof \Mage_Customer_Model_Customer) {
            $dto->customAttributes = CustomAttributes::readCustomer($model);
        }
    }
}
