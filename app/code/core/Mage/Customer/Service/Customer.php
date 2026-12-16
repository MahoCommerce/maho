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

    public const string XML_PATH_CHANGE_PASSWORD_RATE_LIMIT = 'system/rate_limit/change_password';

    public const int RATE_LIMIT_WINDOW = 3600;

    public const int EMAIL_CHANGE_LINK_HOURS = 24;

<<<<<<< HEAD
    private const string XML_PATH_CONFIRMATION_LINK_RATE_LIMIT = 'system/rate_limit/confirmation_link';
=======
    /**
     * Return the customer $id for a client that already has a login, such as a token to refresh.
     *
     * @throws Mage_Core_Exception_NoSuchEntity
     * @throws Mage_Core_Exception_Forbidden when the account is not active
     */
    public function requireActiveById(int $id): Customer
    {
        $customer = $this->getById($id);
        $this->assertActive($customer);
        return $customer;
    }

    /**
     * Refuse a customer that an admin set to not active. Each login calls this: the password, a magic link,
     * a social sign-in and a token refresh.
     *
     * @throws Mage_Core_Exception_Forbidden
     */
    public function assertActive(Customer $customer): void
    {
        if (!$customer->getIsActive()) {
            throw new Mage_Core_Exception_Forbidden(Mage::helper('customer')->__('This account is not active.'));
        }
    }

    /**
     * Return the store views where $customer can log in, or null when one account serves all websites. When the
     * accounts are per website, the storefront of another website does not know the account.
     *
     * @return list<int>|null
     */
    public function getAccountStoreIds(Customer $customer): ?array
    {
        if ($customer->getSharingConfig()->isGlobalScope()) {
            return null;
        }

        // A customer of the admin website (0) gets the admin store view, which is not a store of the storefront
        $storeIds = array_map(intval(...), $customer->getSharedStoreIds());

        return array_values(array_filter($storeIds, static fn(int $id): bool => $id > 0));
    }

    /**
     * Return $storeId when $customer can use that store view. Else return the default store view of the website of
     * $customer, or another active store view of that website. Return null when the website has no active store view.
     */
    public function getStoreIdFor(Customer $customer, int $storeId): ?int
    {
        $storeIds = $this->getAccountStoreIds($customer);

        return $storeIds === null ? $storeId : $this->getStoreIdIn($storeIds, $storeId);
    }

    /**
     * Return $storeId when $storeIds holds it. Else return the default store view of the website of $storeIds, or
     * another active store view of $storeIds. Return null when no store view of $storeIds is active.
     *
     * @param array<int> $storeIds the store views of one website, as getAccountStoreIds() returns them
     */
    public function getStoreIdIn(array $storeIds, int $storeId): ?int
    {
        if (in_array($storeId, $storeIds, true)) {
            return $storeId;
        }
        if ($storeIds === []) {
            return null;
        }

        $defaultStore = Mage::app()->getStore(reset($storeIds))->getWebsite()?->getDefaultStore();
        foreach (array_unique([(int) $defaultStore?->getId(), ...$storeIds]) as $id) {
            if (in_array($id, $storeIds, true) && Mage::app()->getStore($id)->getIsActive()) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Refuse a customer flow (register, log in) on a store that has the customer accounts turned off.
     * $storeId defaults to the current store. A flow of the staff does not call this.
     *
     * @throws Mage_Core_Exception_Forbidden
     */
    public function assertAccountsEnabled(?int $storeId = null): void
    {
        if (!Mage::getStoreConfigFlag(self::XML_PATH_ACCOUNTS_ENABLED, $storeId)) {
            throw new Mage_Core_Exception_Forbidden(Mage::helper('customer')->__('Customer accounts are not available in this store.'));
        }
    }
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))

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
     * Save a customer. Another customer of the same website must not use its email.
     */
    public function save(\Mage_Customer_Model_Customer $customer): \Mage_Customer_Model_Customer
    {
        $email = $customer->getEmail();
        if ($email !== null && $customer->dataHasChangedFor('email')) {
            $existing = $this->getByEmail($email);
            if ($existing && $existing->getId() !== $customer->getId()) {
                throw new \Mage_Core_Exception_Conflict('This email is already in use.');
            }
        }

        $customer->save();

        return $customer;
    }

    /**
     * Refuse the email of $customer when another customer of the same website uses it. A save does the same check:
     * call this method to tell the client before the save.
     *
     * @throws \Mage_Core_Exception_Conflict
     */
    public function assertEmailNotInUse(\Mage_Customer_Model_Customer $customer): void
    {
        $existing = \Mage::getModel('customer/customer')
            ->setWebsiteId((int) $customer->getWebsiteId())
            ->loadByEmail((string) $customer->getEmail());
        if ($existing->getId() && (int) $existing->getId() !== (int) $customer->getId()) {
            throw new \Mage_Core_Exception_Conflict(\Mage::helper('customer')->__('This email is already in use.'));
        }
    }

    /**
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
     * @throws \Mage_Core_Exception_TooManyRequests when the client or the customer is over the password change limit,
     *                                               or the client or the new email is over the confirmation link limit
     * @throws \Mage_Core_Exception when $currentPassword is wrong
     * @throws \Mage_Core_Exception_Input with one error for each problem of the customer, when a new email has
     *                                     no $currentPassword, or when a store without passwords gets a new password
     * @throws \Mage_Core_Exception_Conflict when another customer has the email
     */
    public function updateAccount(
        \Mage_Customer_Model_Customer $customer,
        #[\SensitiveParameter]
        ?string $currentPassword = null,
        bool $requirePassword = false,
    ): \Mage_Customer_Model_Customer {
        $oldEmail = (string) $customer->getOrigData('email');
        $isChangeEmail = $oldEmail !== '' && $oldEmail !== (string) $customer->getEmail();

        if (!$this->isPasswordless((int) \Mage::app()->getStore()->getWebsiteId())) {
            if ($requirePassword || $currentPassword !== null) {
                $this->verifyPassword($customer, (string) $currentPassword);
            } elseif ($isChangeEmail) {
                throw new \Mage_Core_Exception_Input()
                    ->addError('current_password', \Mage::helper('customer')->__('Enter your current password to change your email.'));
            }
        }
        $isChangePassword = $customer->getPassword() !== '';
        // The customer proves the session with a link to the mailbox only, so a password must not replace that proof
        if ($isChangePassword && $this->isPasswordless((int) \Mage::app()->getStore()->getWebsiteId())) {
            throw new \Mage_Core_Exception_Input()
                ->addError('password', \Mage::helper('customer')->__('This store does not use passwords.'));
        }

        $this->assertValid($customer);

        $newEmail = (string) $customer->getEmail();
        $isPendingEmail = $isChangeEmail && strcasecmp($oldEmail, $newEmail) !== 0;
        if ($isPendingEmail) {
            $this->assertEmailNotInUse($customer);
            $this->throwIfTooManyConfirmationLinks($newEmail);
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
            } catch (\Exception $e) {
                \Mage::logException($e);
            }
        }
        return $customer;
    }

    /**
     * Check that $password is the stored password of $customer. Each check counts in the password change limit.
     *
     * @throws \Mage_Core_Exception_TooManyRequests when the client or the customer is over the password change limit
     * @throws \Mage_Core_Exception when the password is wrong
     */
    public function verifyPassword(
        \Mage_Customer_Model_Customer $customer,
        #[\SensitiveParameter]
        string $password,
    ): void {
        $core = \Mage::helper('core');
        $limit = (int) \Mage::getStoreConfig(self::XML_PATH_CHANGE_PASSWORD_RATE_LIMIT);
        $this->attemptOrThrow($core->rateLimiter('change_password', $limit, self::RATE_LIMIT_WINDOW, \Maho\Security\RateLimitScope::Ip));
        $this->attemptOrThrow($core->rateLimiterBy('change_password', 'change_password:customer:' . $customer->getId(), $limit, self::RATE_LIMIT_WINDOW));

        // The transport can set the new password on $customer before this check, so compare with the stored hash
        $hash = (string) ($customer->getId() ? $customer->getOrigData('password_hash') : $customer->getPasswordHash());
        if ($hash === '' || !$core->validateHash($password, $hash)) {
            throw new \Mage_Core_Exception(\Mage::helper('customer')->__('Current password is incorrect.'));
        }
    }

    /**
     * Save $newEmail as the pending email of $customer, in place of an older one, and email the link to $newEmail.
     * The account keeps its email until confirmEmailChange() runs: the link is the only proof that the customer owns
     * the new email, and other flows, such as a magic link or the guest orders of the email, trust the email of the
     * account.
     */
    protected function requestEmailChange(\Mage_Customer_Model_Customer $customer, #[\SensitiveParameter]
        string $newEmail): void
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = (string) \Mage::app()->getLocale()->formatDateForDb(time() + self::EMAIL_CHANGE_LINK_HOURS * 3600);
        $this->getEmailChangeResource()->savePending((int) $customer->getId(), $newEmail, hash('sha256', $token), $expiresAt);
        try {
            $this->sendEmailChangeLink($customer, $newEmail, $token);
        } catch (\Exception $e) {
            \Mage::logException($e);
        }
    }

    /**
     * Change the email of the customer to the new email of the link with $token. The other sessions of the customer
     * end, the password reset link stops working, and the customer gets an email about the change at the old address.
     * A token works once.
     *
     * @throws \Mage_Core_Exception when no pending change has the token, or the link expired
     * @throws \Mage_Core_Exception_Conflict when another customer of the website took the new email
     */
    public function confirmEmailChange(#[\SensitiveParameter]
        string $token): \Mage_Customer_Model_Customer
    {
        [$change, $tokenHash] = $this->findEmailChange($token);
        $customer = $this->getById($change['customer_id']) ?? throw $this->invalidEmailChangeLink();
        $oldEmail = (string) $customer->getEmail();
        $customer->setEmail($change['email']);
        $this->assertEmailNotInUse($customer);
        $this->invalidateCredentials($customer);

        $resource = $this->getEmailChangeResource();
        $resource->beginTransaction();
        try {
            if (!$resource->consume($change['customer_id'], $tokenHash)) {
                throw $this->invalidEmailChangeLink();
            }
            $customer->save();
            $resource->commit();
        } catch (\Throwable $e) {
            $resource->rollBack();
            throw $e;
        }

        $customer->setOldEmail($oldEmail)->setIsChangeEmail(true)->setIsChangePassword(false);
        try {
            $customer->sendChangedPasswordOrEmail();
        } catch (\Exception $e) {
            \Mage::logException($e);
        }
        return $customer;
    }

    /**
     * Return the new email of the link with $token, and do not change the account.
     *
     * @throws \Mage_Core_Exception when no pending change has the token, or the link expired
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
    public function getPendingEmail(\Mage_Customer_Model_Customer $customer): ?string
    {
        return $customer->getId() ? $this->getEmailChangeResource()->getPendingEmail((int) $customer->getId()) : null;
    }

    /**
     * Email the link with $token, which confirms $newEmail, to $newEmail.
     */
    protected function sendEmailChangeLink(
        \Mage_Customer_Model_Customer $customer,
        string $newEmail,
        #[\SensitiveParameter]
        string $token,
    ): void {
        $customer->sendEmailChangeConfirmation($newEmail, $token, self::EMAIL_CHANGE_LINK_HOURS);
    }

    /**
     * Return the pending change of the link with $token, and the hash of the token.
     *
     * @return array{array{customer_id: int, email: string, expires_at: string}, string}
     * @throws \Mage_Core_Exception
     */
    protected function findEmailChange(#[\SensitiveParameter]
        string $token): array
    {
        $tokenHash = hash('sha256', $token);
        $change = $this->getEmailChangeResource()->findByTokenHash($tokenHash);
        if ($change === null || $change['expires_at'] <= \Mage_Core_Model_Locale::nowUtc()) {
            throw $this->invalidEmailChangeLink();
        }
        return [$change, $tokenHash];
    }

    protected function invalidEmailChangeLink(): \Mage_Core_Exception
    {
        return new \Mage_Core_Exception(\Mage::helper('customer')->__('This link is not valid or has expired.'));
    }

    protected function getEmailChangeResource(): \Mage_Customer_Model_Resource_Email_Change
    {
        return \Mage::getResourceSingleton('customer/email_change');
    }

    /**
     * Tell whether the customers of the website $websiteId log in with a magic link only.
     */
    public function isPasswordless(int $websiteId): bool
    {
        $store = \Mage::app()->getStore();
        if ((int) $store->getWebsiteId() !== $websiteId) {
            $store = \Mage::app()->getWebsite($websiteId)->getDefaultStore() ?? \Mage::app()->getStore(\Mage_Core_Model_App::ADMIN_STORE_ID);
        }
        return \Mage::helper('customer')->isPasswordless((int) $store->getId());
    }

    /**
     * Refuse a password when the customers of the website $websiteId log in with a magic link only. Call it before
     * the password check: the answer must not tell whether the password is right.
     *
     * @throws \Mage_Core_Exception_Forbidden
     */
    public function assertPasswordAccepted(int $websiteId): void
    {
        if ($this->isPasswordless($websiteId)) {
            throw new \Mage_Core_Exception_Forbidden(\Mage::helper('customer')->__('This store does not use passwords. Log in with the link that we send to your email.'));
        }
    }

    /**
     * Count one confirmation link to $email, for the client and for $email.
     *
     * @throws \Mage_Core_Exception_TooManyRequests when the client or $email is over the confirmation link limit
     */
    private function throwIfTooManyConfirmationLinks(#[\SensitiveParameter]
        string $email): void
    {
        $core = \Mage::helper('core');
        $limit = (int) \Mage::getStoreConfig(self::XML_PATH_CONFIRMATION_LINK_RATE_LIMIT);
        // The limit of the client comes first: a client that sends many addresses gets past the limit of one address
        $this->attemptOrThrow($core->rateLimiter('confirmation_link', $limit, self::RATE_LIMIT_WINDOW, \Maho\Security\RateLimitScope::Ip));
        $this->attemptOrThrow($core->rateLimiterBy('confirmation_link', 'confirmation_link:email:' . strtolower($email), $limit, self::RATE_LIMIT_WINDOW));
    }

    /**
     * Count one attempt in $limiter.
     *
     * @throws \Mage_Core_Exception_TooManyRequests when the key is over its budget
     */
    private function attemptOrThrow(\Maho\Security\RateLimiter $limiter): void
    {
        if (!$limiter->attempt()) {
            throw new \Mage_Core_Exception_TooManyRequests(
                \Mage::helper('core')->__('Too many requests. Please try again later.'),
                self::RATE_LIMIT_WINDOW,
            );
        }
    }

    /**
     * Throw the problems of validate() of $customer, one error for each problem.
     *
     * @throws \Mage_Core_Exception_Input
     */
    private function assertValid(\Mage_Customer_Model_Customer $customer): void
    {
        $errors = new \Mage_Core_Exception_Input();
        $result = $customer->validate();
        if (is_array($result)) {
            foreach ($result as $message) {
                $errors->addError('customer', (string) $message);
            }
        }
        $errors->throwIfErrors();
    }

    /**
     * End the other sessions of the customer and invalidate the password reset link.
     */
    private function invalidateCredentials(\Mage_Customer_Model_Customer $customer): void
    {
        $customer->setRpToken(null)
            ->setRpTokenCreatedAt(null)
            ->setRpCustomerId(null)
            ->setPasswordCreatedAt(time());
    }

    /**
     * Change customer password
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
     *
     * @throws \Mage_Core_Exception when the token is not valid, or when the new password is not valid
     * @throws \Mage_Core_Exception_Forbidden when the website takes a magic link only
     */
    public function resetPassword(#[\SensitiveParameter]
        string $email, #[\SensitiveParameter]
        string $token, #[\SensitiveParameter]
        string $newPassword): bool
    {
        $this->assertPasswordAccepted((int) \Mage::app()->getStore()->getWebsiteId());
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
