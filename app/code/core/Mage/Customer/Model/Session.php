<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Customer session model
 *
 * @package    Mage_Customer
 *
 * @method $this unsBeforeWishlistRequest()
 * @method bool  hasDisplayOutOfStockProducts()
 * @method $this unsForgottenEmail()
 * @method $this unsNoReferer(bool $value)
 * @method $this unsRequireTwofa()
 * @method $this unsTwofaPendingCustomerId()
 * @method bool hasWishlistItemCount()
 */
class Mage_Customer_Model_Session extends Mage_Core_Model_Session_Abstract
{
    /**
     * Customer object
     */
    protected ?Mage_Customer_Model_Customer $_customer = null;

    /**
     * Flag with customer id validations result
     */
    protected ?bool $_isCustomerIdChecked = null;

    protected ?int $_checkedCustomerId = null;

    /**
     * Retrieve customer sharing configuration model
     */
    public function getCustomerConfigShare(): Mage_Customer_Model_Config_Share
    {
        return Mage::getSingleton('customer/config_share');
    }

    public function __construct()
    {
        parent::__construct();
        $namespace = 'customer';
        if ($this->getCustomerConfigShare()->isWebsiteScope()) {
            $namespace .= '_' . (Mage::app()->getStore()->getWebsite()->getCode());
        }

        $this->init($namespace);
        Mage::dispatchEvent('customer_session_init', ['customer_session' => $this]);
    }

    #[\Override]
    public function validate(): self
    {
        parent::validate();

        if ($this->useValidateSessionPasswordTimestamp() && !$this->isPasswordTimeCurrent()) {
            $session = $this->getSymfonySession();
            if ($session !== null && $session->isStarted()) {
                $session->invalidate();
            }
            $this->getCookie()->delete($this->getSessionName());
            throw new Mage_Core_Model_Session_Exception('');
        }

        return $this;
    }

    private function isPasswordTimeCurrent(): bool
    {
        $customerId = (int) $this->getData('id');
        if ($customerId <= 0) {
            return true;
        }
        $stored = $this->getPasswordCreatedAt();
        if ($stored === null) {
            return false;
        }
        return $stored === Mage::helper('customer')->getPasswordTimestamp($customerId);
    }

    public function getPasswordCreatedAt(): ?int
    {
        $value = $this->getData('password_created_at');
        return $value === null ? null : (int) $value;
    }

    public function setPasswordCreatedAt(?int $value): static
    {
        return $this->setData('password_created_at', $value);
    }

    #[\Override]
    protected function getDisposableKeys(): array
    {
        return ['wishlist_item_count'];
    }

    /**
     * Set customer object and setting customer id in session
     */
    public function setCustomer(Mage_Customer_Model_Customer $customer): static
    {
        // check if customer is not confirmed
        if ($customer->getConfirmation()) {
            return $this->_logout();
        }
        $customerId = $customer->getId();
        $previousCustomerId = $this->getId();
        $this->_customer = $customer;
        $this->setId($customerId);
        if ((int) $customerId !== (int) $previousCustomerId) {
            $this->setPasswordCreatedAt($customerId ? $this->getCustomerPasswordTime($customer) : null);
        }
        return $this;
    }

    private function getCustomerPasswordTime(Mage_Customer_Model_Customer $customer): int
    {
        // A model with the hash was loaded with its attributes: a missing time is 0, not the time in the database now
        if ($customer->getPasswordCreatedAt() !== null || $customer->getPasswordHash() !== null) {
            return (int) $customer->getPasswordCreatedAt();
        }
        return Mage::helper('customer')->getPasswordTimestamp((int) $customer->getId());
    }

    /**
     * Retrieve customer model object
     */
    public function getCustomer(): ?Mage_Customer_Model_Customer
    {
        if ($this->_customer instanceof Mage_Customer_Model_Customer) {
            return $this->_customer;
        }

        $customer = Mage::getModel('customer/customer')
            ->setWebsiteId(Mage::app()->getStore()->getWebsiteId());
        if ($this->getId()) {
            $customer->load($this->getId());
        }

        $this->setCustomer($customer);
        return $this->_customer;
    }

    public function setCustomerId(?int $id): static
    {
        $this->setData('customer_id', $id);
        return $this;
    }

    /**
     * Retrieve customer id from current session
     *
     * A session of an older release holds the id as a string.
     */
    public function getCustomerId(): ?int
    {
        if ($this->getData('customer_id')) {
            return (int) $this->getData('customer_id');
        }
        return $this->isLoggedIn() ? (int) $this->getId() : null;
    }

    public function setCustomerGroupId(?int $id): static
    {
        $this->setData('customer_group_id', $id);
        return $this;
    }

    /**
     * If customer is not logged in system, 'not logged in' group id will be returned
     */
    public function getCustomerGroupId(): int
    {
        if ($this->getData('customer_group_id')) {
            return (int) $this->getData('customer_group_id');
        }
        if ($this->isLoggedIn() && $this->getCustomer()) {
            return (int) $this->getCustomer()->getGroupId();
        }
        return Mage_Customer_Model_Group::NOT_LOGGED_IN_ID;
    }

    /**
     * Checking customer login status
     */
    public function isLoggedIn(): bool
    {
        return (bool) $this->getId() && $this->checkCustomerId((int) $this->getId());
    }

    /**
     * Check exists customer (light check)
     */
    public function checkCustomerId(int $customerId): bool
    {
        // Keyed by id: the session can point at another customer later in the request
        if ($this->_isCustomerIdChecked === null || $this->_checkedCustomerId !== $customerId) {
            $this->_checkedCustomerId = $customerId;
            $this->_isCustomerIdChecked = Mage::getResourceSingleton('customer/customer')->checkCustomerId($customerId);
        }
        return $this->_isCustomerIdChecked;
    }

    /**
     * Check if 2fa is required for the given credentials
     */
    public function prelogin(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password): void
    {
        if ($username === '' || $password === '') {
            return;
        }
        try {
            $this->getAuthentication()->authenticate($username, $password, Mage::app()->getStore()->getWebsiteId());
        } catch (Mage_Customer_Exception_SecondFactorRequired) {
            $this->setRequireTwofa();
        } catch (Exception) {
            // Mage::logException($e); // PA DSS violation: this exception log can disclose customer password
        }
    }

    /**
     * Customer authorization
     */
    public function login(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $twofaVerificationCode = null): bool
    {
        $this->setCustomerAsLoggedIn($this->getAuthentication()->authenticate(
            $username,
            $password,
            Mage::app()->getStore()->getWebsiteId(),
            $twofaVerificationCode,
        ));
        return true;
    }

    public function setCustomerAsLoggedIn(Mage_Customer_Model_Customer $customer): static
    {
        $this->setCustomer($customer);
        if ($this->getId()) {
            // The time that was loaded with the password hash, so that a change during the login ends this session too
            $this->setPasswordCreatedAt($this->getCustomerPasswordTime($customer));
        }
        $this->renewSession();
        Mage::getSingleton('core/session')->renewFormKey();
        Mage::dispatchEvent('customer_login', ['customer' => $customer]);
        return $this;
    }

    /**
     * Authorization customer by identifier
     */
    public function loginById(int $customerId): bool
    {
        $customer = Mage::getModel('customer/customer')->load($customerId);
        if ($customer->getId()) {
            // Programmatic entry point: it cannot drive the interactive 2FA challenge,
            // so it refuses rather than silently bypassing an enabled second factor.
            if ($this->shouldChallengeTwofa($customer)) {
                return false;
            }
            $this->setCustomerAsLoggedIn($customer);
            return true;
        }
        return false;
    }

    /**
     * Whether the given customer must clear a 2FA challenge before being logged in
     */
    public function shouldChallengeTwofa(Mage_Customer_Model_Customer $customer): bool
    {
        return $customer->isTwofaRequired();
    }

    /**
     * Remember which customer is mid-way through a 2FA challenge (identity proven, not yet logged in)
     */
    public function startTwofaChallenge(Mage_Customer_Model_Customer $customer): void
    {
        $this->setTwofaPendingCustomerId((int) $customer->getId());
    }

    /**
     * Customer currently waiting on a 2FA challenge, if any
     */
    public function getTwofaPendingCustomer(): ?Mage_Customer_Model_Customer
    {
        $customerId = $this->getTwofaPendingCustomerId();
        if (!$customerId) {
            return null;
        }
        /** @var Mage_Customer_Model_Customer $customer */
        $customer = Mage::getModel('customer/customer')->load($customerId);
        return $customer->getId() ? $customer : null;
    }

    /**
     * Check the 2FA code of the pending customer with Mage_Customer_Service_Authentication::verifySecondFactor(). When the
     * code is right, log the customer in.
     *
     * @throws Mage_Core_Exception_TooManyRequests when the client or the email is over the login limit
     */
    public function completeTwofaChallenge(#[\SensitiveParameter] string $code): bool
    {
        $customer = $this->getTwofaPendingCustomer();
        if (!$customer) {
            return false;
        }
        try {
            Mage::getService('customer/authentication')->verifySecondFactor($customer, $code);
        } catch (Mage_Core_Exception_TooManyRequests $e) {
            throw $e;
        } catch (Mage_Core_Exception) {
            return false;
        }
        $this->unsTwofaPendingCustomerId();
        $this->setCustomerAsLoggedIn($customer);
        return true;
    }

    /**
     * Logout customer
     */
    public function logout(): static
    {
        if ($this->isLoggedIn()) {
            Mage::dispatchEvent('customer_logout', ['customer' => $this->getCustomer()]);
            $this->_logout();
        }
        return $this;
    }

    /**
     * Authenticate controller action by login customer
     */
    public function authenticate(Mage_Core_Controller_Varien_Action $action, ?string $loginUrl = null): bool
    {
        if ($this->isLoggedIn()) {
            return true;
        }

        $this->setBeforeAuthUrl($action->getRequest()->isGet()
            ? Mage::getUrl('*/*/*', ['_current' => true])
            : Mage::helper('customer')->getDefaultBeforeAuthUrl());

        if (isset($loginUrl)) {
            $action->getResponse()->setRedirect($loginUrl);
        } else {
            $action->setRedirectWithCookieCheck(
                Mage_Customer_Helper_Data::ROUTE_ACCOUNT_LOGIN,
                Mage::helper('customer')->getLoginUrlParams(),
            );
        }

        return false;
    }

    protected function _setAuthUrl(string $key, string $url): static
    {
        return $this->setData($key, Mage::getModel('core/url')->getRebuiltUrl($url));
    }

    /**
     * Logout without dispatching event
     */
    protected function _logout(): static
    {
        $this->setId(null);
        $this->setPasswordCreatedAt(null);
        $this->unsRememberMe();
        $this->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
        $this->getCookie()->delete($this->getSessionName());
        Mage::getSingleton('core/session')->renewFormKey();
        return $this;
    }

    public function setBeforeAuthUrl(string $url): static
    {
        return $this->_setAuthUrl('before_auth_url', $url);
    }

    public function getBeforeAuthUrl(bool $clear = false): string
    {
        // null, not false: any non-null second argument makes getData() index into the value
        return (string) $this->getData('before_auth_url', $clear ?: null);
    }

    public function getAfterAuthUrl(bool $clear = false): string
    {
        return (string) $this->getData('after_auth_url', $clear ?: null);
    }

    public function setAfterAuthUrl(string $url): static
    {
        return $this->_setAuthUrl('after_auth_url', $url);
    }

    /**
     * Reset core session hosts after resetting session ID
     */
    #[\Override]
    public function renewSession(): self
    {
        parent::renewSession();
        Mage::getSingleton('core/session')->unsSessionHosts();

        return $this;
    }

    public function getAddActionReferer(bool $clear = false): ?string
    {
        $value = $this->getData('add_action_referer', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setAddActionReferer(?string $value): static
    {
        return $this->setData('add_action_referer', $value);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getAddressFormData(bool $clear = false): ?array
    {
        return $this->getData('address_form_data', $clear ?: null);
    }

    /**
     * @param array<string, mixed>|null $value
     */
    public function setAddressFormData(?array $value): static
    {
        return $this->setData('address_form_data', $value);
    }

    public function getBeforeUrl(bool $clear = false): ?string
    {
        $value = $this->getData('before_url', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setBeforeUrl(?string $value): static
    {
        return $this->setData('before_url', $value);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBeforeWishlistRequest(bool $clear = false): ?array
    {
        return $this->getData('before_wishlist_request', $clear ?: null);
    }

    /**
     * @param array<string, mixed>|null $value
     */
    public function setBeforeWishlistRequest(?array $value): static
    {
        return $this->setData('before_wishlist_request', $value);
    }

    public function getBeforeWishlistUrl(bool $clear = false): ?string
    {
        $value = $this->getData('before_wishlist_url', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setBeforeWishlistUrl(?string $value): static
    {
        return $this->setData('before_wishlist_url', $value);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getCustomerFormData(bool $clear = false): ?array
    {
        return $this->getData('customer_form_data', $clear ?: null);
    }

    /**
     * @param array<string, mixed>|null $value
     */
    public function setCustomerFormData(?array $value): static
    {
        return $this->setData('customer_form_data', $value);
    }

    public function getDisplayOutOfStockProducts(bool $clear = false): ?string
    {
        $value = $this->getData('display_out_of_stock_products', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setDisplayOutOfStockProducts(?string $value): static
    {
        return $this->setData('display_out_of_stock_products', $value);
    }

    public function getForgottenEmail(bool $clear = false): ?string
    {
        $value = $this->getData('forgotten_email', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setForgottenEmail(?string $value): static
    {
        return $this->setData('forgotten_email', $value);
    }

    public function getNoReferer(bool $clear = false): ?bool
    {
        $value = $this->getData('no_referer', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function setNoReferer(?bool $value = true): static
    {
        return $this->setData('no_referer', $value);
    }

    public function getRequireTwofa(bool $clear = false): ?bool
    {
        $value = $this->getData('require_twofa', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function setRequireTwofa(?bool $value = true): static
    {
        return $this->setData('require_twofa', $value);
    }

    public function getTwofaPendingCustomerId(bool $clear = false): ?int
    {
        $value = $this->getData('twofa_pending_customer_id', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function setTwofaPendingCustomerId(?int $value): static
    {
        return $this->setData('twofa_pending_customer_id', $value);
    }

    public function getUsername(bool $clear = false): ?string
    {
        $value = $this->getData('username', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setUsername(?string $value): static
    {
        return $this->setData('username', $value);
    }

    public function getWishlistDisplayType(bool $clear = false): ?string
    {
        $value = $this->getData('wishlist_display_type', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setWishlistDisplayType(?string $value): static
    {
        return $this->setData('wishlist_display_type', $value);
    }

    public function getWishlistItemCount(bool $clear = false): ?int
    {
        $value = $this->getData('wishlist_item_count', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function setWishlistItemCount(?int $value): static
    {
        return $this->setData('wishlist_item_count', $value);
    }

    private function getAuthentication(): Mage_Customer_Service_Authentication
    {
        return Mage::getService('customer/authentication');
    }
}
