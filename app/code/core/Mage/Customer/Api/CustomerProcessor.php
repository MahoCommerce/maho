<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use Maho\ApiPlatform\Exception\ValidationException;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Security\ApiUser;
use Maho\ApiPlatform\Service\StoreContext;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;

/**
 * Customer State Processor - Handles customer mutations for API Platform.
 */
final class CustomerProcessor extends \Maho\ApiPlatform\Processor
{
    /** Writable fields of other operations, which an update of the account does not read. */
    private const array FIELDS_NOT_UPDATED = ['password', 'newPassword', 'captchaToken', 'twofaEnabled', 'twofaCode', 'twofaSecret'];

    private const array CONFIRM_EMAIL_CHANGE_FIELDS = ['token'];

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Customer
    {
        $operationName = $operation->getName();

        // Bridge REST request body into context args (GraphQL populates args natively).
        // The forgot/reset/create-from-order handlers read from $context['args']['input'];
        // for REST callers API Platform does not populate that key, so the JSON body is
        // injected here to keep those endpoints working over REST.
        $this->normalizeGraphQlInput($context);
        $args = $context['args']['input'] ?? [];
        $input = RequestInput::of($args);

        $isAdminUpdate = ($operation instanceof Put || $operation instanceof Patch) && isset($uriVariables['id']);
        $isProfileUpdate = in_array($operationName, ['update_profile', 'patch_profile'], true);
        if ($isProfileUpdate || $isAdminUpdate) {
            $ignored = array_intersect(array_keys($args), $isAdminUpdate ? [...self::FIELDS_NOT_UPDATED, 'currentPassword'] : self::FIELDS_NOT_UPDATED);
            if ($ignored !== []) {
                throw new ExtraAttributesException(array_values($ignored));
            }
        }

        return match (true) {
            $isProfileUpdate => $this->updateProfile($data, $this->sentProperties($operation, $context)),
            $isAdminUpdate => $this->updateCustomerAdmin((int) $uriVariables['id'], $data, $this->sentProperties($operation, $context)),
            $operationName === 'change_password' => $this->changePassword($data->currentPassword ?? '', $data->newPassword ?? ''),
            $operationName === 'forgot_password_rest', $operationName === 'forgotPassword' => $this->forgotPassword($args),
            $operationName === 'reset_password_rest', $operationName === 'resetPassword' => $this->resetPassword($input),
            $operationName === 'create_from_order' => $this->createAccountFromOrder($input),
            $operationName === 'magic_link_rest', $operationName === 'requestMagicLink' => $this->requestMagicLink($input),
            $operationName === 'confirm_rest', $operationName === 'confirm' => $this->confirm($args),
            $operationName === 'confirmation_link_rest', $operationName === 'sendConfirmationLink' => $this->sendConfirmationLink($args),
            $operationName === 'confirm_email_change', $operationName === 'confirmEmailChange' => $this->confirmEmailChange($args),
            $operationName === 'two_factor_rest', $operationName === 'setTwoFactor' => $this->setTwoFactor($args),
            $operationName === 'two_factor_secret_rest', $operationName === 'createTwoFactorSecret' => $this->createTwoFactorSecret(),
            $operation instanceof Post => $this->createCustomer($data),
            $operationName === 'login' => $this->customerLogin($input),
            $operationName === 'update' => $this->updateProfile(...$this->fromGraphQlArgs($input)),
            $operationName === 'changePassword' => $this->changePassword($input->string('currentPassword') ?? '', $input->string('newPassword') ?? ''),
            // A stateless API has no session: the client logs out when it drops its tokens
            $operationName === 'logout' => new Customer(),
            default => $data instanceof Customer ? $data : new Customer(),
        };
    }

    /**
     * Register a customer (POST /customers). An admin or a service token holding customers/create creates an
     * account that needs no confirmation, and may set the admin-only fields; the securityPostDenormalize gate of
     * those fields has already reset them for any other caller. Any other caller sends the CAPTCHA token, as the
     * registration form of the storefront does. The service makes a new customer active.
     */
    private function createCustomer(Customer $data): Customer
    {
        StoreContext::ensureStore();
        $isPrivileged = $this->canWriteAdminFields('customers/create');
        $storeId = StoreContext::getStoreId();
        $customer = \Mage::getModel('customer/customer');

        // The account lives on the website of the request, and its store is the default store of that website
        if ($data->websiteId !== null) {
            $website = $this->getWebsite($data->websiteId);
            $customer->setWebsiteId((int) $website->getId());
            $defaultStore = $website->getDefaultStore();
            if ($defaultStore) {
                $storeId = (int) $defaultStore->getId();
            }
            // websiteId only survives denormalization for a privileged caller,
            // so the authenticated ApiUser is guaranteed to exist.
            $this->assertWebsiteAllowed($website->getId(), $this->requireUser(), 'customer');
        }

        $customer->setEmail($data->email)
            ->setFirstname($data->firstname ?? '')
            ->setLastname($data->lastname ?? '')
            ->setPassword($data->password ?? '');
        if ($data->groupId !== null) {
            $customer->setGroupId($data->groupId);
        }
        foreach ($this->extractProfileFields($data) as $field => $value) {
            $customer->setData($field, $value);
        }
        $this->applyAdminOnlyFields($customer, $data, null);
        // A registration takes the attributes of the registration form, as the storefront does
        CustomAttributes::apply(
            $customer,
            $isPrivileged ? 'adminhtml_customer' : 'customer_account_create',
            $data->customAttributes ?? [],
        );

        if ($isPrivileged) {
            $this->getService()->create($customer, $storeId, $storeId);
        } else {
            $this->getService()->register(
                $customer,
                $storeId,
                captchaFields: ['captchaToken' => $data->captchaToken],
                agreementIds: $data->agreementIds ?? [],
                client: \Mage::helper('checkout')->getAcceptanceClient(),
            );
        }

        return Customer::fromModel($customer);
    }

    /**
     * Check the email and the password of a customer (GraphQL login), in the website of the request first and then
     * in the others, as the token endpoint does. The service answers a wrong email, password or 2FA code with a 401.
     */
    private function customerLogin(RequestInput $input): Customer
    {
        $email = $input->string('email') ?? '';
        $password = $input->string('password') ?? '';
        if ($email === '' || $password === '') {
            throw new \Mage_Core_Exception_Input()->addError('email', 'Email and password are required');
        }

        StoreContext::ensureStore();
        $websiteId = \Mage::app()->getStore(StoreContext::getStoreId())->getWebsiteId();
        $twofaCode = $input->string('twofaCode');

        return Customer::fromModel($this->getAuthentication()->authenticate(
            $email,
            $password,
            $websiteId,
            $twofaCode === null ? null : trim($twofaCode),
        ));
    }

    /**
     * Save the changes of the customer of the token to their own account (REST PATCH and PUT /customers/me, GraphQL update).
     * Admin-only fields (groupId, isActive, websiteId, taxvat, disableAutoGroupChange) are never read here,
     * so a customer's own token cannot touch them.
     *
     * @param list<string>|null $sent the properties of $data to write, or null for all of them
     */
    private function updateProfile(Customer $data, ?array $sent): Customer
    {
        $customer = $this->getService()->getById($this->requireCustomerId());
        $this->applyProfile($customer, $data, $sent);
        $this->applyCustomAttributes($customer, 'customer_account_edit', $data, $sent);

        // The API asks the current password for a new email only, and checks it when the client sends it
        $dto = Customer::fromModel($this->getService()->updateAccount($customer, $data->currentPassword, requirePassword: false));
        $dto->pendingEmail = $this->getService()->getPendingEmail($customer);
        return $dto;
    }

    /**
     * Read the arguments of the GraphQL update mutation. An argument that is null is not a change.
     *
     * @return array{Customer, list<string>}
     */
    private function fromGraphQlArgs(RequestInput $input): array
    {
        $values = array_filter([
            'firstname' => $input->string('firstName'),
            'lastname' => $input->string('lastName'),
            'email' => $input->string('email'),
            'customAttributes' => $input->array('customAttributes'),
            'currentPassword' => $input->string('currentPassword'),
        ], static fn(mixed $value): bool => $value !== null);
        $data = new Customer();
        foreach ($values as $property => $value) {
            $data->{$property} = $value;
        }
        return [$data, array_keys($values)];
    }

    /**
     * Change the email of a customer with the token of the confirmation link. The client has no token of the customer.
     *
     * @param array<array-key, mixed> $body
     */
    private function confirmEmailChange(array $body): Customer
    {
        self::rejectUnknownFields($body, self::CONFIRM_EMAIL_CHANGE_FIELDS);
        $token = RequestInput::of($body)->string('token') ?? throw ValidationException::requiredField('token');
        $this->getService()->confirmEmailChange($token);
        return new Customer();
    }

    /**
     * Update any customer as an admin or a service token holding customers/write.
     * The operation's security already excludes customer tokens.
     *
     * @param list<string>|null $sent the properties of $data to write, or null for all of them
     */
    private function updateCustomerAdmin(int $customerId, Customer $data, ?array $sent): Customer
    {
        $customer = $this->getService()->getById($customerId);
        $this->assertCustomerReachable($customer);

        // The service refuses another website, so a request without it keeps the website
        if ($data->websiteId !== null) {
            $customer->setWebsiteId($data->websiteId);
        }
        $this->applyProfile($customer, $data, $sent);
        if (self::isWritten('groupId', $sent)) {
            // A customer without a group gets the default group of the store
            $data->groupId === null ? $customer->unsetData('group_id')->getGroupId() : $customer->setGroupId($data->groupId);
        }
        $this->applyAdminOnlyFields($customer, $data, $sent);
        $this->applyCustomAttributes($customer, 'adminhtml_customer', $data, $sent);

        return Customer::fromModel($this->getService()->save($customer));
    }

    /**
     * Write the name, the email and the optional profile fields of $data. A null clears an optional field.
     *
     * @param list<string>|null $sent
     */
    private function applyProfile(\Mage_Customer_Model_Customer $customer, Customer $data, ?array $sent): void
    {
        foreach (['email', 'firstname', 'lastname'] as $field) {
            if (self::isWritten($field, $sent)) {
                $customer->setData($field, (string) $data->{$field});
            }
        }
        $profile = $this->extractProfileFields($data);
        foreach (['prefix', 'middlename', 'suffix', 'gender', 'dob'] as $field) {
            if (self::isWritten($field, $sent)) {
                $customer->setData($field, $profile[$field] ?? null);
            }
        }
    }

    /**
     * Merge the custom attributes of $data into $customer. A request that writes all fields, and a null, replace them.
     *
     * @param list<string>|null $sent
     */
    private function applyCustomAttributes(\Mage_Customer_Model_Customer $customer, string $formCode, Customer $data, ?array $sent): void
    {
        if (self::isWritten('customAttributes', $sent)) {
            CustomAttributes::apply($customer, $formCode, $data->customAttributes ?? [], isReplace: $sent === null || $data->customAttributes === null);
        }
    }

    /**
     * @param list<string>|null $sent
     */
    private static function isWritten(string $property, ?array $sent): bool
    {
        return $sent === null || in_array($property, $sent, true);
    }

    private function changePassword(
        #[\SensitiveParameter]
        string $currentPassword,
        #[\SensitiveParameter]
        string $newPassword,
    ): Customer {
        $customer = $this->getService()->getById($this->requireCustomerId());
        $this->getService()->changePassword($customer, $currentPassword, $newPassword);

        return Customer::fromModel($customer);
    }

    /**
     * Email a password reset link. The answer is the same whether an account has the email or not.
     *
     * @param array<array-key, mixed> $args
     */
    private function forgotPassword(array $args): Customer
    {
        StoreContext::ensureStore();
        $email = RequestInput::of($args)->string('email') ?? '';
        if ($this->hasBackendAccess('customers')) {
            $this->getAuthentication()->sendPasswordResetLinkByStaff($email, $this->getWebsiteId());
        } else {
            $this->getAuthentication()->sendPasswordResetLink($email, $this->getWebsiteId(), $args);
        }

        $dto = new Customer();
        $dto->email = $email;
        return $dto;
    }

    /**
     * Email a login link. The answer is the same whether an active account has the email or not.
     */
    private function requestMagicLink(RequestInput $input): Customer
    {
        StoreContext::ensureStore();
        $email = $input->string('email') ?? '';
        $this->getAuthentication()->sendMagicLink($email, $this->getWebsiteId());

        $dto = new Customer();
        $dto->email = $email;
        return $dto;
    }

    /**
     * Confirm an account with the customer ID and the key of the confirmation email.
     *
     * @param array<array-key, mixed> $args
     */
    private function confirm(array $args): Customer
    {
        StoreContext::ensureStore();
        $customerId = $this->parseGraphQlId($args['customerId'] ?? null);
        $key = $args['key'] ?? null;
        if (!$customerId || !is_string($key) || $key === '') {
            throw new \Mage_Core_Exception_Input()->addError('key', 'customerId and key are required');
        }

        // The key proves nothing for an account that is already confirmed, so the answer has no customer data
        $this->getAuthentication()->confirm($customerId, $key);
        $dto = new Customer();
        $dto->id = $customerId;
        $dto->isConfirmed = true;
        return $dto;
    }

    /**
     * Email the confirmation link again. The answer is the same whether an account waits for a confirmation or not.
     *
     * @param array<array-key, mixed> $args
     */
    private function sendConfirmationLink(array $args): Customer
    {
        StoreContext::ensureStore();
        $email = RequestInput::of($args)->string('email') ?? '';
        if ($this->hasBackendAccess('customers')) {
            $this->getAuthentication()->sendConfirmationLinkByStaff($email, $this->getWebsiteId());
        } else {
            $this->getAuthentication()->sendConfirmationLink($email, $this->getWebsiteId(), $args);
        }

        $dto = new Customer();
        $dto->email = $email;
        return $dto;
    }

    /**
     * Turn 2FA on or off for the customer of the token.
     *
     * @param array<array-key, mixed> $args
     */
    private function setTwoFactor(array $args): Customer
    {
        if (!is_bool($args['twofaEnabled'] ?? null)) {
            throw new \Mage_Core_Exception_Input()->addError('twofaEnabled', 'twofaEnabled is required: true or false');
        }
        $input = RequestInput::of($args);
        $code = $input->string('twofaCode');
        $customer = $this->getService()->getById($this->requireCustomerId());
        $this->getAuthentication()->setSecondFactor(
            $customer,
            $input->string('currentPassword') ?? '',
            $args['twofaEnabled'],
            $code === null ? null : trim($code),
        );

        return Customer::fromModel($customer);
    }

    /**
     * Return the secret that the customer of the token puts into an authenticator app before 2FA is turned on.
     */
    private function createTwoFactorSecret(): Customer
    {
        $customer = $this->getService()->getById($this->requireCustomerId());
        $secret = $this->getAuthentication()->getSecondFactorSecret($customer);

        $dto = Customer::fromModel($customer);
        $dto->twofaSecret = $secret;
        return $dto;
    }

    private function getWebsiteId(): int
    {
        return \Mage::app()->getStore(StoreContext::getStoreId())->getWebsiteId();
    }

    private function resetPassword(RequestInput $input): Customer
    {
        StoreContext::ensureStore();
        $email = $input->string('email') ?? '';
        $resetToken = $input->string('resetToken') ?? '';
        $newPassword = $input->string('newPassword') ?? '';
        if ($email === '' || $resetToken === '' || $newPassword === '') {
            throw new \Mage_Core_Exception_Input()->addError('reset_token', 'Email, reset token, and new password are required');
        }

        $this->getAuthentication()->resetPassword($email, $resetToken, $newPassword);

        $dto = new Customer();
        $dto->email = $email;
        return $dto;
    }

    /**
     * Create a customer account from a placed guest order, with the HMAC-signed accountToken of the order.
     */
    private function createAccountFromOrder(RequestInput $input): Customer
    {
        $accountToken = $input->string('accountToken') ?? '';
        $password = $input->string('password') ?? '';
        if ($accountToken === '' || $password === '') {
            throw new \Mage_Core_Exception_Input()->addError('account_token', 'Account token and password are required.');
        }

        return Customer::fromModel($this->getService()->registerFromOrder($accountToken, $password));
    }

    /**
     * Whether the caller may write admin-only customer fields: an admin token,
     * or a service (API-user) token holding the given permission.
     */
    private function canWriteAdminFields(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $user = $this->security?->getUser();
        return $user instanceof ApiUser && $user->isApiUser() && $user->hasPermission($permission);
    }

    /**
     * @throws \Mage_Core_Exception_Input
     */
    private function getWebsite(int $websiteId): \Mage_Core_Model_Website
    {
        try {
            $website = \Mage::app()->getWebsite($websiteId);
        } catch (\Mage_Core_Exception) {
            $website = null;
        }
        return $website ?? throw new \Mage_Core_Exception_Input()->addError('website_id', "Website {$websiteId} does not exist");
    }

    /**
     * Self-service-safe profile fields with a non-null value on the DTO,
     * normalized and keyed by model attribute; a null value clears the attribute.
     *
     * @return array<string, mixed>
     */
    private function extractProfileFields(Customer $data): array
    {
        $profile = [];
        foreach (['prefix', 'middlename', 'suffix'] as $field) {
            if ($data->{$field} !== null) {
                $profile[$field] = $data->{$field};
            }
        }
        if ($data->gender !== null) {
            $profile['gender'] = $data->gender ?: null;
        }
        if ($data->dob !== null) {
            $profile['dob'] = $this->normalizeDobInput($data->dob);
        }
        return $profile;
    }

    /**
     * Apply admin-only scalar fields; callers have already verified privilege. A null gives the value of a new customer.
     *
     * @param list<string>|null $sent
     */
    private function applyAdminOnlyFields(\Mage_Customer_Model_Customer $customer, Customer $data, ?array $sent): void
    {
        if (self::isWritten('taxvat', $sent)) {
            $customer->setData('taxvat', $data->taxvat === '' ? null : $data->taxvat);
        }
        if (self::isWritten('isActive', $sent)) {
            $customer->setData('is_active', (int) ($data->isActive ?? true));
        }
        if (self::isWritten('disableAutoGroupChange', $sent)) {
            $customer->setData('disable_auto_group_change', (int) $data->disableAutoGroupChange);
        }
    }

    /**
     * Normalize a dob input to the midnight 'Y-m-d H:i:s' form the admin
     * stores; empty string clears the value (returns null).
     *
     * formatDateForDb() reads a numeric string as a unix timestamp and accepts
     * relative expressions like 'tomorrow', so the calendar-date shape is
     * enforced here to match the documented Y-m-d contract.
     */
    private function normalizeDobInput(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
            throw new \Mage_Core_Exception_Input()->addError('dob', 'Invalid date for dob; use Y-m-d format.');
        }

        return $date->format(\Mage_Core_Model_Locale::DATETIME_FORMAT);
    }

    private function getService(): \Mage_Customer_Service_Customer
    {
        return \Mage::getService('customer/customer');
    }

    private function getAuthentication(): \Mage_Customer_Service_Authentication
    {
        return \Mage::getService('customer/authentication');
    }
}
