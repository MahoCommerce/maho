<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

use Maho\ApiPlatform\Trait\FilterValueTrait;

/**
 * Finds, searches and saves customers, and changes and resets their passwords.
 */
class Mage_Customer_Service_Customer
{
    use FilterValueTrait;

    /**
     * Get customer by ID
     */
    public function getById(int $id): ?\Mage_Customer_Model_Customer
    {
        $customer = \Mage::getModel('customer/customer')->load($id);

        return $customer->getId() ? $customer : null;
    }

    /**
     * Get customer by email
     *
     * @phpstan-impure Hits the DB; the result changes as customers are created,
     *                 so two calls with the same email can legitimately differ
     *                 (used to detect a concurrent registration race).
     */
    public function getByEmail(#[\SensitiveParameter]
        string $email): ?\Mage_Customer_Model_Customer
    {
        $customer = \Mage::getModel('customer/customer')
            ->setWebsiteId(\Mage::app()->getStore()->getWebsiteId())
            ->loadByEmail($email);

        return $customer->getId() ? $customer : null;
    }

    public const MAX_PAGE_SIZE = 100;

    /**
     * Search customers like the admin customer grid, newest first.
     *
     * Every word of $search must appear in the email, the first name, the last name,
     * or the telephone of an address of the customer. The match ignores case.
     * Only the first MAX_SEARCH_WORDS words count.
     * $email is an exact match and $telephone matches the start of an address telephone.
     *
     * @param int[]|null $websiteIds Restrict matches to these websites; null means unrestricted
     * @return array{customers: list<\Mage_Customer_Model_Customer>, total: int}
     */
    public function search(
        string $search = '',
        #[\SensitiveParameter]
        ?string $email = null,
        ?string $telephone = null,
        int $page = 1,
        int $pageSize = 20,
        ?array $websiteIds = null,
        ?int $groupId = null,
        ?int $websiteId = null,
        ?string $createdFrom = null,
        ?string $createdTo = null,
    ): array {
        $resource = \Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $select = $adapter->select()->from(['c' => $resource->getTableName('customer/entity')], ['entity_id']);

        if ($websiteIds !== null) {
            $select->where('c.website_id IN (?)', $websiteIds === [] ? [-1] : array_map(intval(...), $websiteIds));
        }
        if ($websiteId !== null) {
            $select->where('c.website_id = ?', $websiteId);
        }
        if ($groupId !== null) {
            $select->where('c.group_id = ?', $groupId);
        }
        if ($createdFrom !== null) {
            $select->where('c.created_at >= ?', $createdFrom);
        }
        if ($createdTo !== null) {
            $select->where('c.created_at <= ?', $createdTo);
        }
        if ($email !== null && $email !== '') {
            $select->where('c.email = ?', $email);
        }
        if ($telephone !== null && $telephone !== '') {
            $select->where(
                'EXISTS (' . $this->addressTelephoneSelect(['like' => $telephone . '%']) . ')',
                null,
                \Maho\Db\Select::TYPE_CONDITION,
            );
        }

        $words = $this->searchWords($search);
        if ($words !== []) {
            $eavConfig = \Mage::getSingleton('eav/config');
            $varcharTable = $resource->getTableName('customer_entity_varchar');
            foreach (['firstname', 'lastname'] as $code) {
                $attributeId = (int) $eavConfig->getAttribute('customer', $code)->getId();
                $select->joinLeft(
                    [$code => $varcharTable],
                    "{$code}.entity_id = c.entity_id AND {$code}.attribute_id = {$attributeId}",
                    [],
                );
            }
            foreach ($words as $word) {
                $like = ['like' => '%' . $word . '%'];
                $select->where(implode(' OR ', [
                    $adapter->prepareSqlCondition('c.email', $like),
                    $adapter->prepareSqlCondition('firstname.value', $like),
                    $adapter->prepareSqlCondition('lastname.value', $like),
                    'EXISTS (' . $this->addressTelephoneSelect($like) . ')',
                ]), null, \Maho\Db\Select::TYPE_CONDITION);
            }
        }

        $countSelect = clone $select;
        $countSelect->reset(\Maho\Db\Select::COLUMNS)->columns(['total' => new \Maho\Db\Expr('COUNT(*)')]);
        $total = (int) $adapter->fetchOne($countSelect);

        $pageSize = max(1, min($pageSize, self::MAX_PAGE_SIZE));
        $select->order('c.entity_id DESC')->limitPage(max(1, $page), $pageSize);
        $ids = array_map(intval(...), $adapter->fetchCol($select));

        if ($ids === []) {
            return ['customers' => [], 'total' => $total];
        }

        $collection = \Mage::getModel('customer/customer')
            ->getCollection()
            ->addAttributeToSelect([
                'firstname', 'lastname', 'email', 'default_billing', 'group_id',
                'prefix', 'middlename', 'suffix', 'gender', 'dob', 'taxvat',
                'created_in', 'confirmation',
            ])
            ->addFieldToFilter('entity_id', ['in' => $ids]);

        $customerMap = [];
        foreach ($collection as $customer) {
            $customerMap[(int) $customer->getId()] = $customer;
        }

        $customers = [];
        foreach ($ids as $id) {
            if (isset($customerMap[$id])) {
                $customers[] = $customerMap[$id];
            }
        }

        return ['customers' => $customers, 'total' => $total];
    }

    /**
     * Select the addresses of customer `c` whose telephone matches $condition.
     */
    private function addressTelephoneSelect(array $condition): \Maho\Db\Select
    {
        $resource = \Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $attributeId = (int) \Mage::getSingleton('eav/config')->getAttribute('customer_address', 'telephone')->getId();

        return $adapter->select()
            ->from(['a' => $resource->getTableName('customer/address_entity')], ['entity_id'])
            ->join(
                ['tel' => $resource->getTableName('customer_address_entity_varchar')],
                "tel.entity_id = a.entity_id AND tel.attribute_id = {$attributeId}",
                [],
            )
            ->where('a.parent_id = c.entity_id')
            ->where($adapter->prepareSqlCondition('tel.value', $condition), null, \Maho\Db\Select::TYPE_CONDITION);
    }

    /**
<<<<<<< HEAD
     * Save a customer. Another customer of the same website must not use its email.
=======
     * Register $customer, who signs up on the store $storeId through a form or the API. The transport puts the
     * input into the customer and its new addresses first, and sets the password and its confirmation. In the
     * passwordless registration mode a missing password becomes a random one. Send the confirmation link when the
     * customer must confirm the email, and the welcome email otherwise.
     * $backUrl goes into the confirmation link.
     * $captchaFields is what the client sent, the form POST or the API body: the CAPTCHA module finds its token in
     * it.
     * The registration counts in the registration limit when its input is valid, before the save.
     * The event customer_register_success gets the customer and the entries of $eventData.
     * $agreementIds must hold each registration agreement of the store. The account keeps the proof of each one,
     * with the client of $client (its remote_ip and user_agent).
     *
     * @param array<array-key, mixed> $captchaFields
     * @param array<string, mixed> $eventData
     * @param list<int> $agreementIds
     * @throws Mage_Core_Exception_Forbidden when the store has the customer accounts turned off, or when an observer
     *                                        of customer_registration_is_allowed refuses the registration
     * @throws Mage_Core_Exception_TooManyRequests when the client is over the registration limit
     * @throws Mage_Core_Exception_Input with one error for each problem of the customer and of its new addresses,
     *                                    when the CAPTCHA refuses the token, or when an agreement is not accepted
     * @throws Mage_Core_Exception_Conflict when another customer has the email
>>>>>>> 3c2e0979 (Fixed customers registering with, or changing to, an email that they do not own: the confirmation link is now always required (#2119))
     */
    public function save(\Mage_Customer_Model_Customer $customer): \Mage_Customer_Model_Customer
    {
<<<<<<< HEAD
        $email = $customer->getEmail();
        if ($email !== null && $customer->dataHasChangedFor('email')) {
            $existing = $this->getByEmail($email);
            if ($existing && $existing->getId() !== $customer->getId()) {
                throw new \Mage_Core_Exception_Conflict('This email is already in use.');
=======
        $this->assertRegistrationAllowed($storeId);

        return $this->saveRegistration($customer, $storeId, '', $placeOrder, []);
    }

    /**
     * Register $customer, whom a sign-in provider of the store $storeId identified. The provider proves the person,
     * so this entry asks no CAPTCHA. The rules, the limit, the event and the emails are those of register().
     *
     * @throws Mage_Core_Exception_Forbidden|Mage_Core_Exception_TooManyRequests|Mage_Core_Exception_Input|Mage_Core_Exception_Conflict
     *         as register() does
     */
    public function registerFromProvider(Customer $customer, int $storeId): Customer
    {
        $this->assertRegistrationAllowed($storeId);

        return $this->saveRegistration($customer, $storeId, '', null, []);
    }

    /**
     * @throws Mage_Core_Exception_Forbidden
     */
    protected function assertRegistrationAllowed(int $storeId): void
    {
        $this->assertAccountsEnabled($storeId);
        if (!Mage::helper('customer')->isRegistrationAllowed()) {
            throw new Mage_Core_Exception_Forbidden(Mage::helper('customer')->__('The registration of new customers is not allowed.'));
        }
    }

    /**
     * Do the registration that register() describes, after the gates of the entry. $save saves the customer, when
     * the entry does not want a plain save.
     *
     * @param (Closure(): void)|null $save
     * @param array<string, mixed> $eventData
     */
    protected function saveRegistration(Customer $customer, int $storeId, string $backUrl, ?Closure $save, array $eventData): Customer
    {
        $limiter = Mage::helper('core')->rateLimiter(
            'create_customer',
            (int) Mage::getStoreConfig(self::XML_PATH_REGISTER_RATE_LIMIT, $storeId),
            self::RATE_LIMIT_WINDOW,
            RateLimitScope::Ip,
        );
        $limiter->throwIfTooManyAttempts();

        $isPasswordless = $customer->getPassword() === '' && $this->isPasswordless();
        if ($isPasswordless) {
            $password = $customer->generatePassword(32);
            $customer->setPassword($password)->setPasswordConfirmation($password);
        }
        $this->validateNew($customer, $storeId);
        $limiter->hit();
        $save ? $save() : $customer->save();
        Mage::dispatchEvent('customer_register_success', ['customer' => $customer] + $eventData);

        try {
            if ($customer->getConfirmation()) {
                $this->sendNewAccountEmail($customer, 'confirmation', $storeId, $backUrl);
            } else {
                $this->sendNewAccountEmail($customer, 'registered', $storeId);
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
        return $customer;
    }

    /**
     * Register the customer of a guest order, who gives the account token of the order and a password. The customer
     * gets the name and the billing address of the order, and the order becomes an order of the customer. The token
     * proves that the client placed the order, so this entry asks no CAPTCHA.
     *
     * @throws Mage_Core_Exception when the token or its order is not valid
     * @throws Mage_Core_Exception_Forbidden|Mage_Core_Exception_TooManyRequests|Mage_Core_Exception_Input|Mage_Core_Exception_Conflict
     *         as register() does
     */
    public function registerFromOrder(
        #[\SensitiveParameter]
        string $accountToken,
        #[\SensitiveParameter]
        string $password,
    ): Customer {
        $tokenData = Mage::helper('sales/accountToken')->verify($accountToken, 3600);
        if ($tokenData['action'] !== 'create_account') {
            throw new Mage_Core_Exception(Mage::helper('customer')->__('Invalid token action.'));
        }
        /** @var Mage_Sales_Service_Order $orders */
        $orders = Mage::getService('sales/order');
        $order = $orders->findById((int) $tokenData['orderId']);
        if (!$order || $order->getCustomerEmail() !== $tokenData['email']) {
            throw new Mage_Core_Exception(Mage::helper('customer')->__('Order not found.'));
        }

        $storeId = (int) $order->getStoreId();
        // A virtual order can have no billing address
        $billingAddress = $order->getBillingAddress();
        $customer = Mage::getModel('customer/customer')
            ->setWebsiteId((int) Mage::app()->getStore($storeId)->getWebsiteId())
            ->setStoreId($storeId)
            ->setEmail($tokenData['email'])
            ->setFirstname($billingAddress ? (string) $billingAddress->getFirstname() : '')
            ->setLastname($billingAddress ? (string) $billingAddress->getLastname() : '')
            ->setPassword($password);
        if ($billingAddress) {
            $address = Mage::getModel('customer/address')->setIsDefaultBilling(true)->setIsDefaultShipping(true);
            foreach (['firstname', 'lastname', 'company', 'street', 'city', 'region_id', 'region', 'postcode', 'country_id', 'telephone'] as $field) {
                $address->setData($field, $billingAddress->getData($field));
            }
            $customer->addAddress($address->setShouldIgnoreValidation(true));
        }
        $this->assertRegistrationAllowed($storeId);
        $this->saveRegistration($customer, $storeId, '', null, []);
        $orders->assignToCustomer($order, $customer);
        return $customer;
    }

    /**
     * Create $customer for an admin, the CLI or an API integration, on the store $storeId. The account needs no
     * confirmation. When the transport sets no password, the customer gets a random one. With $welcomeEmailStoreId,
     * send the welcome email from that store. When the password is random, the welcome email has the link to set
     * a password. $save saves the customer: the admin order create gives the placement of its order, as register()
     * describes.
     *
     * @param (Closure(): void)|null $save
     * @throws Mage_Core_Exception_Input with one error for each problem of the customer and of its new addresses
     * @throws Mage_Core_Exception_Conflict when another customer has the email
     */
    public function create(Customer $customer, int $storeId, ?int $welcomeEmailStoreId = null, ?Closure $save = null): Customer
    {
        $isPasswordRandom = $customer->getPassword() === '';
        if ($isPasswordRandom) {
            $password = $customer->generatePassword(16);
            $customer->setPassword($password)->setPasswordConfirmation($password);
        }
        $customer->setForceConfirmed(true);
        $this->validateNew($customer, $storeId);
        $save ? $save() : $customer->save();

        if ($welcomeEmailStoreId !== null) {
            try {
                if ($isPasswordRandom) {
                    $this->sendPasswordLinkEmail($customer, $welcomeEmailStoreId);
                } else {
                    $this->sendNewAccountEmail($customer, 'registered', $welcomeEmailStoreId);
                }
            } catch (Exception $e) {
                Mage::logException($e);
>>>>>>> 3c2e0979 (Fixed customers registering with, or changing to, an email that they do not own: the confirmation link is now always required (#2119))
            }
        }

        $customer->save();

        return $customer;
    }

    /**
<<<<<<< HEAD
     * Change customer password
=======
     * Save the changes that the customer made to their own account. Check $currentPassword first when
     * $requirePassword is true, when the customer changes the email, or when the transport gives a password. The
     * storefront form requires the password for each change. The API requires it for a new email only. A store that
     * registers customers without a password does not check it, and refuses a new password.
     * A new email does not change the account: the customer keeps the old email, and the new email gets a link.
     * confirmEmailChange() changes the email when the customer opens the link. The other changes of the save apply
     * at once. The link is the only proof that the customer owns the new email: other flows, such as a magic link
     * or the guest orders of the email, trust the email of the account.
     * A new email or a new password, set with its confirmation,
     * ends the other sessions of the customer and invalidates the password reset link, and the customer gets an
     * email about the change at the old address.
     *
     * @throws Mage_Core_Exception_TooManyRequests when the client or the customer is over the password change limit,
     *                                              or the client or the new email is over the confirmation link limit
     * @throws Mage_Core_Exception when $currentPassword is wrong
     * @throws Mage_Core_Exception_Input with one error for each problem of the customer, when a new email has
     *                                    no $currentPassword, or when a store without passwords gets a new password
     * @throws Mage_Core_Exception_Conflict when another customer has the email
     */
    public function updateAccount(
        Customer $customer,
        #[\SensitiveParameter]
        ?string $currentPassword = null,
        bool $requirePassword = false,
    ): Customer {
        $oldEmail = (string) $customer->getOrigData('email');
        $isChangeEmail = $oldEmail !== '' && $oldEmail !== (string) $customer->getEmail();

        if (!$this->isPasswordless()) {
            if ($requirePassword || $currentPassword !== null) {
                $this->verifyPassword($customer, (string) $currentPassword);
            } elseif ($isChangeEmail) {
                throw new Mage_Core_Exception_Input()
                    ->addError('current_password', Mage::helper('customer')->__('Enter your current password to change your email.'));
            }
        }
        $isChangePassword = $customer->getPassword() !== '';
        // The customer proves the session with a link to the mailbox only, so a password must not replace that proof
        if ($isChangePassword && $this->isPasswordless()) {
            throw new Mage_Core_Exception_Input()
                ->addError('password', Mage::helper('customer')->__('This store does not use passwords.'));
        }

        $this->assertValid($customer, true);

        $newEmail = (string) $customer->getEmail();
        $isPendingEmail = $isChangeEmail && strcasecmp($oldEmail, $newEmail) !== 0;
        if ($isPendingEmail) {
            $this->assertEmailNotInUse($customer);
            Mage::getService('customer/authentication')->throwIfTooManyConfirmationLinks($newEmail);
            $customer->setEmail($oldEmail);
            $isChangeEmail = false;
        }

        if ($isChangeEmail || $isChangePassword) {
            $this->invalidateCredentials($customer);
        }
        $customer->cleanPasswordsValidationData();
        $customer->save();

        if ($isPendingEmail) {
            $this->requestEmailChange($customer, $newEmail);
        }

        if ($isChangeEmail || $isChangePassword) {
            $customer->setOldEmail($oldEmail)
                ->setIsChangeEmail($isChangeEmail)
                ->setIsChangePassword($isChangePassword);
            try {
                $customer->sendChangedPasswordOrEmail();
            } catch (Exception $e) {
                Mage::logException($e);
            }
        }
        return $customer;
    }

    /**
     * Change the email of the customer to the new email of the link with $token. The other sessions of the customer
     * end, the password reset link stops working, and the customer gets an email about the change at the old address.
     * A token works once.
     *
     * @throws Mage_Core_Exception when no pending change has the token, or the link expired
     * @throws Mage_Core_Exception_Conflict when another customer of the website took the new email
     */
    public function confirmEmailChange(#[\SensitiveParameter]
        string $token): Customer
    {
        [$change, $tokenHash] = $this->findEmailChange($token);
        $customer = $this->findById($change['customer_id']) ?? throw $this->invalidEmailChangeLink();
        $oldEmail = (string) $customer->getEmail();
        $customer->setEmail($change['email']);

        $resource = $this->getEmailChangeResource();
        $resource->beginTransaction();
        try {
            if (!$resource->consume($change['customer_id'], $tokenHash)) {
                throw $this->invalidEmailChangeLink();
            }
            $this->invalidateCredentials($customer);
            $customer->save();
            $resource->commit();
        } catch (Throwable $e) {
            $resource->rollBack();
            throw $e;
        }

        $customer->setOldEmail($oldEmail)->setIsChangeEmail(true)->setIsChangePassword(false);
        try {
            $customer->sendChangedPasswordOrEmail();
        } catch (Exception $e) {
            Mage::logException($e);
        }
        return $customer;
    }

    /**
     * Return the new email of the link with $token, and do not change the account.
     *
     * @throws Mage_Core_Exception when no pending change has the token, or the link expired
     */
    public function getEmailByChangeToken(#[\SensitiveParameter]
        string $token): string
    {
        return $this->findEmailChange($token)[0]['email'];
    }

    /**
     * Return the new email that waits for the confirmation link of $customer, or null when there is none or the
     * link expired.
     */
    public function getPendingEmail(Customer $customer): ?string
    {
        return $customer->getId() ? $this->getEmailChangeResource()->getPendingEmail((int) $customer->getId()) : null;
    }

    /**
     * Change the password of the customer, who gives the current one. $confirmation defaults to $newPassword.
     *
     * @throws Mage_Core_Exception_TooManyRequests when the client or the customer is over the password change limit
     * @throws Mage_Core_Exception when $currentPassword is wrong
     * @throws Mage_Core_Exception_Input when the new password is not valid
>>>>>>> 3c2e0979 (Fixed customers registering with, or changing to, an email that they do not own: the confirmation link is now always required (#2119))
     */
    public function changePassword(
        \Mage_Customer_Model_Customer $customer,
        string $currentPassword,
        #[\SensitiveParameter]
        string $newPassword,
    ): bool {
        // Validate current password
        if (!$customer->validatePassword($currentPassword)) {
            throw new \Mage_Core_Exception('Current password is incorrect.');
        }

        $customer->setPassword($newPassword);
        $customer->save();

        return true;
    }

    /**
     * Reset password using token
     */
    public function resetPassword(#[\SensitiveParameter]
        string $email, #[\SensitiveParameter]
        string $token, #[\SensitiveParameter]
        string $newPassword): bool
    {
        $customer = $this->getByEmail($email);

        if (!$customer) {
            throw new \Mage_Core_Exception('Invalid or expired reset token.');
        }

        // One message for a wrong token and an expired token, so the response does not tell which one it is
        if (!$customer->validateResetPasswordLinkToken($token)) {
            throw new \Mage_Core_Exception('Invalid or expired reset token.');
        }

        // The API takes the new password once, so it is its own confirmation
        $customer->setPassword($newPassword);
        $customer->setPasswordConfirmation($newPassword);
        $errors = $customer->validateResetPassword();
        if (is_array($errors)) {
            throw new \Mage_Core_Exception(implode(' ', $errors));
        }

        $customer->completePasswordReset()->save();

        return true;
    }
}
