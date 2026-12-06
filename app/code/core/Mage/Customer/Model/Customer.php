<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Customer model
 *
 * @package    Mage_Customer
 *
 * @method Mage_Customer_Model_Resource_Customer getResource()
 * @method Mage_Customer_Model_Resource_Customer _getResource()
 * @method Mage_Customer_Model_Resource_Customer_Collection getCollection()
 *
 * @method $this unsetDefaultBilling()
 * @method $this unsetDefaultShipping()
 * @method bool hasIsSubscribed()
 * @method bool hasSkipConfirmationIfEmail()
 * @method bool hasStoreId()
 */
class Mage_Customer_Model_Customer extends Mage_Core_Model_Abstract
{
    /**
     * Configuration paths for email templates and identities
     */
    public const string XML_PATH_REGISTER_EMAIL_TEMPLATE = 'customer/create_account/email_template';
    public const string XML_PATH_REGISTER_EMAIL_IDENTITY = 'customer/create_account/email_identity';
    public const string XML_PATH_REMIND_EMAIL_TEMPLATE = 'customer/password/remind_email_template';
    public const string XML_PATH_FORGOT_EMAIL_TEMPLATE = 'customer/password/forgot_email_template';
    public const string XML_PATH_FORGOT_EMAIL_IDENTITY = 'customer/password/forgot_email_identity';
    public const string XML_PATH_DEFAULT_EMAIL_DOMAIN         = 'customer/create_account/email_domain';
    public const string XML_PATH_IS_CONFIRM                   = 'customer/create_account/confirm';
    public const string XML_PATH_CONFIRM_EMAIL_TEMPLATE       = 'customer/create_account/email_confirmation_template';
    public const string XML_PATH_CONFIRMED_EMAIL_TEMPLATE     = 'customer/create_account/email_confirmed_template';
    public const string XML_PATH_GENERATE_HUMAN_FRIENDLY_ID   = 'customer/create_account/generate_human_friendly_id';
    public const string XML_PATH_CHANGED_PASSWORD_OR_EMAIL_TEMPLATE = 'customer/changed_account/password_or_email_template';
    public const string XML_PATH_CHANGED_PASSWORD_OR_EMAIL_IDENTITY = 'customer/changed_account/password_or_email_identity';
    public const string XML_PATH_EMAIL_CHANGE_TEMPLATE = 'customer/changed_account/email_change_template';
    public const string XML_PATH_PASSWORD_LINK_ACCOUNT_NEW_EMAIL_TEMPLATE = 'customer/password_link/account_new_email_template';
    public const string XML_PATH_PASSWORD_LINK_EMAIL_TEMPLATE = 'customer/password_link/email_template';
    public const string XML_PATH_PASSWORD_LINK_EMAIL_IDENTITY = 'customer/password_link/email_identity';
    public const string XML_PATH_MAGIC_LINK_EMAIL_TEMPLATE = 'customer/login/magic_link_email_template';
    public const string XML_PATH_MAGIC_LINK_EMAIL_IDENTITY = 'customer/login/magic_link_email_identity';
    /**
     * Codes of exceptions related to customer model
     */
    public const int EXCEPTION_EMAIL_NOT_CONFIRMED       = 1;
    public const int EXCEPTION_INVALID_EMAIL_OR_PASSWORD = 2;
    public const int EXCEPTION_EMAIL_EXISTS              = 3;
    public const int EXCEPTION_INVALID_RESET_PASSWORD_LINK_TOKEN = 4;
    public const int EXCEPTION_INVALID_RESET_PASSWORD_LINK_CUSTOMER_ID = 5;
    public const int EXCEPTION_2FA_INVALID = 6;

    /**
     * Subscriptions
     */
    public const string SUBSCRIBED_YES = 'yes';
    public const string SUBSCRIBED_NO  = 'no';

    public const string CACHE_TAG = 'customer';

    /**
     * Configuration path for minimum length of password
     */
    public const string XML_PATH_MIN_PASSWORD_LENGTH = 'customer/password/min_password_length';

    public const int MAXIMUM_PASSWORD_LENGTH = 256;

    /**
     * Model event prefix
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'customer';

    /**
     * Name of the event object
     *
     * @var string
     */
    #[\Override]
    protected $_eventObject = 'customer';

    /**
     * List of errors
     *
     * @var list<string>
     */
    protected array $_errors = [];

    /**
     * Assoc array of customer attributes
     *
     * @var array<string, Mage_Eav_Model_Entity_Attribute_Abstract>|null
     */
    protected ?array $_attributes = null;

    /**
     * Customer addresses array
     *
     * @var Mage_Customer_Model_Address[]|null
     */
    protected $_addresses = null;

    /**
     * Customer addresses collection
     *
     * @var Mage_Customer_Model_Resource_Address_Collection|null
     */
    protected $_addressesCollection;

    /**
     * Customer subscription status
     *
     * @var bool|null
     */
    protected $_isSubscribed;

    /**
     * Is model deleteable
     *
     * @var bool
     */
    protected $_isDeleteable = true;

    /**
     * Is model readonly
     *
     * @var bool
     */
    protected $_isReadonly = false;

    /**
     * Model cache tag for clear cache in after save and after delete
     *
     * @var string|bool|list<string>
     */
    #[\Override]
    protected $_cacheTag = self::CACHE_TAG;

    /**
     * The reset password link token that this instance issued. The store keeps only its hash in rp_token, so this
     * instance keeps the token for the email that carries the link.
     */
    protected ?string $_resetPasswordLinkToken = null;

    /**
     * Initialize customer model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('customer/customer');
    }

    /**
     * Retrieve customer sharing configuration model
     *
     * @return Mage_Customer_Model_Config_Share
     */
    public function getSharingConfig()
    {
        return Mage::getSingleton('customer/config_share');
    }

    /**
     * Authenticate customer
     *
     * @param  string $login
     * @param  string $password
     * @throws Mage_Core_Exception
     * @return true
     */
    public function authenticate($login, #[\SensitiveParameter] $password, #[\SensitiveParameter] ?string $twofaVerificationCode = null): bool
    {
        $this->loadByEmail($login);
        if ($this->getConfirmation() && $this->isConfirmationRequired()) {
            throw Mage::exception(
                'Mage_Core',
                Mage::helper('customer')->__('This account is not confirmed.'),
                self::EXCEPTION_EMAIL_NOT_CONFIRMED,
            );
        }
        if (!$this->validatePassword($password)) {
            throw Mage::exception(
                'Mage_Core',
                Mage::helper('customer')->__('Invalid login or password.'),
                self::EXCEPTION_INVALID_EMAIL_OR_PASSWORD,
            );
        }

        if ($this->isTwofaRequired()) {
            if (!$this->verifyTwofaCode($twofaVerificationCode ?? '')) {
                throw Mage::exception(
                    'Mage_Core',
                    Mage::helper('customer')->__('2FA verification code is invalid.'),
                    self::EXCEPTION_2FA_INVALID,
                );
            }
        }

        Mage::dispatchEvent('customer_customer_authenticated', [
            'model'    => $this,
            'password' => $password,
        ]);

        return true;
    }

    /**
     * Return whether the store asks this customer for a 2FA code at login.
     */
    public function isTwofaRequired(): bool
    {
        return Mage::getStoreConfigFlag('customer/password/allow_2fa') && (bool) $this->getTwofaEnabled();
    }

    public function verifyTwofaCode(#[\SensitiveParameter] string $code): bool
    {
        return Mage::helper('core/security')->verifyTotpCode($this->getTwofaSecret() ?? '', $code);
    }

    /**
     * Return the decrypted TOTP secret, tolerating legacy plaintext values.
     */
    public function getTwofaSecret(): ?string
    {
        $secret = $this->getData('twofa_secret');
        if ($secret === null || $secret === '') {
            return null;
        }
        return Mage::helper('core')->tryDecrypt($secret) ?? $secret;
    }

    /**
     * Store the TOTP secret encrypted at rest.
     */
    public function setTwofaSecret(#[\SensitiveParameter] ?string $secret): self
    {
        if ($secret === null || $secret === '') {
            return $this->setData('twofa_secret');
        }
        return $this->setData('twofa_secret', Mage::helper('core')->encrypt($secret));
    }

    /**
     * Load customer by email
     *
     * @param string $customerEmail
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function loadByEmail($customerEmail): static
    {
        $this->_getResource()->loadByEmail($this, $customerEmail);
        return $this;
    }

    /**
     * Processing object before save data
     *
     * @return $this
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();

        $storeId = $this->getStoreId();
        if ($storeId === null) {
            $this->setStoreId(Mage::app()->getStore()->getId());
        }

        $this->getGroupId();
        return $this;
    }

    /**
     * Change customer password
     *
     * @param   string $newPassword
     * @return  $this
     */
    public function changePassword(#[\SensitiveParameter]
        $newPassword): static
    {
        $this->_getResource()->changePassword($this, $newPassword);
        return $this;
    }

    /**
     * Set time when password was changed to invalidate other sessions
     *
     * @param int $time
     * @return $this
     */
    public function setPasswordCreatedAt($time): static
    {
        $this->setData('password_created_at', $time);
        if (session_status() === PHP_SESSION_ACTIVE) {
            Mage::getSingleton('customer/session')->setValidatorSessionRenewTimestamp($time);
        }
        return $this;
    }

    /**
     * Get full customer name
     */
    public function getName(): string
    {
        $name = '';
        $config = Mage::getSingleton('eav/config');
        if ($config->getAttribute('customer', 'prefix')->getIsVisible() && $this->getPrefix()) {
            $name .= $this->getPrefix() . ' ';
        }
        $name .= $this->getFirstname();
        if ($config->getAttribute('customer', 'middlename')->getIsVisible() && $this->getMiddlename()) {
            $name .= ' ' . $this->getMiddlename();
        }
        $name .=  ' ' . $this->getLastname();
        if ($config->getAttribute('customer', 'suffix')->getIsVisible() && $this->getSuffix()) {
            $name .= ' ' . $this->getSuffix();
        }
        return $name;
    }

    /**
     * Add address to address collection
     *
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function addAddress(Mage_Customer_Model_Address $address): static
    {
        $this->getAddressesCollection()->addItem($address);
        $this->getAddresses();
        $this->_addresses[] = $address;
        return $this;
    }

    /**
     * Retrieve customer address by address id
     *
     * @param   int|null $addressId
     * @return  Mage_Customer_Model_Address
     */
    public function getAddressById($addressId)
    {
        $address = Mage::getModel('customer/address')->load($addressId);
        if ($this->getId() == $address->getParentId()) {
            return $address;
        }
        return Mage::getModel('customer/address');
    }

    /**
     * Getting customer address object from collection by identifier
     *
     * @param int $addressId
     * @return Mage_Customer_Model_Address
     * @throws Mage_Core_Exception
     */
    public function getAddressItemById($addressId): ?\Maho\DataObject
    {
        return $this->getAddressesCollection()->getItemById($addressId);
    }

    /**
     * Retrieve not loaded address collection
     *
     * @return Mage_Customer_Model_Resource_Address_Collection
     */
    public function getAddressCollection()
    {
        return Mage::getResourceModel('customer/address_collection');
    }

    /**
     * Customer addresses collection
     *
     * @return Mage_Customer_Model_Resource_Address_Collection
     * @throws Mage_Core_Exception
     */
    public function getAddressesCollection()
    {
        if ($this->_addressesCollection === null) {
            $this->_addressesCollection = $this->getAddressCollection()
                ->setCustomerFilter($this)
                ->addAttributeToSelect('*')
                ->setOrder('entity_id', 'desc');
            foreach ($this->_addressesCollection as $address) {
                $address->setCustomer($this);
                $address->setDataChanges(false);
            }
        }

        return $this->_addressesCollection;
    }

    /**
     * Retrieve customer address array
     *
     * @return Mage_Customer_Model_Address[]
     * @throws Mage_Core_Exception
     */
    public function getAddresses()
    {
        $this->_addresses = $this->getAddressesCollection()->getItems();
        return $this->_addresses;
    }

    /**
     * Retrieve all customer attributes
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract>
     * @throws Mage_Core_Exception
     */
    public function getAttributes(): array
    {
        $this->_attributes ??= $this->_getResource()
        ->loadAllAttributes($this)
        ->getSortedAttributes();
        return $this->_attributes;
    }

    /**
     * Get customer attribute model object
     *
     * @param string $attributeCode
     * @return Mage_Eav_Model_Entity_Attribute_Abstract|null
     * @throws Mage_Core_Exception
     */
    public function getAttribute($attributeCode)
    {
        $this->getAttributes();
        return $this->_attributes[$attributeCode] ?? null;
    }

    public function getPassword(): string
    {
        return (string) $this->_getData('password');
    }

    /**
     * Set plain and hashed password
     *
     * @param string $password
     * @return $this
     */
    public function setPassword(#[\SensitiveParameter] $password): static
    {
        $this->setData('password', $password);
        $this->setPasswordHash($this->hashPassword($password));
        $this->setPasswordConfirmation(null);
        return $this;
    }

    /**
     * Hash customer password
     */
    public function hashPassword(#[\SensitiveParameter] string $password): string
    {
        return Mage::helper('core')->getHashPassword(trim($password));
    }

    /**
     * Retrieve random password
     *
     * @param   int $length
     * @return  string
     */
    public function generatePassword($length = 8)
    {
        $minPasswordLength = $this->getMinPasswordLength();
        if ($minPasswordLength > $length) {
            $length = $minPasswordLength;
        }
        $chars = Mage_Core_Helper_Data::CHARS_PASSWORD_LOWERS
            . Mage_Core_Helper_Data::CHARS_PASSWORD_UPPERS
            . Mage_Core_Helper_Data::CHARS_PASSWORD_DIGITS
            . Mage_Core_Helper_Data::CHARS_PASSWORD_SPECIALS;
        return Mage::helper('core')->getRandomString($length, $chars);
    }

    /**
     * Validate password with salted hash
     *
     * @param string $password
     * @return bool
     */
    public function validatePassword(#[\SensitiveParameter] $password)
    {
        $hash = $this->getPasswordHash();
        if (!$hash) {
            return false;
        }
        return Mage::helper('core')->validateHash($password, $hash);
    }

    /**
     * Encrypt password
     *
     * @param   string $password
     * @return  string
     */
    public function encryptPassword(#[\SensitiveParameter] $password)
    {
        return Mage::helper('core')->encrypt($password);
    }

    /**
     * Decrypt password
     *
     * @param   string $password
     * @return  string
     */
    public function decryptPassword(#[\SensitiveParameter] $password)
    {
        return Mage::helper('core')->decrypt($password);
    }

    /**
     * Retrieve default address by type(attribute)
     *
     * @param string $attributeCode address type attribute code
     * @return Mage_Customer_Model_Address|false
     * @throws Mage_Core_Exception
     */
    public function getPrimaryAddress($attributeCode)
    {
        $primaryAddress = $this->getAddressesCollection()->getItemById($this->getData($attributeCode));

        return $primaryAddress ?: false;
    }

    /**
     * Get customer default billing address
     *
     * @return Mage_Customer_Model_Address
     * @throws Mage_Core_Exception
     */
    public function getPrimaryBillingAddress()
    {
        return $this->getPrimaryAddress('default_billing');
    }

    /**
     * Get customer default billing address
     *
     * @return Mage_Customer_Model_Address
     * @throws Mage_Core_Exception
     */
    public function getDefaultBillingAddress()
    {
        return $this->getPrimaryBillingAddress();
    }

    /**
     * Get default customer shipping address
     *
     * @return Mage_Customer_Model_Address
     * @throws Mage_Core_Exception
     */
    public function getPrimaryShippingAddress()
    {
        return $this->getPrimaryAddress('default_shipping');
    }

    /**
     * Get default customer shipping address
     *
     * @return Mage_Customer_Model_Address
     * @throws Mage_Core_Exception
     */
    public function getDefaultShippingAddress()
    {
        return $this->getPrimaryShippingAddress();
    }

    /**
     * Retrieve ids of default addresses
     *
     * @return list<int>
     */
    public function getPrimaryAddressIds(): array
    {
        $ids = [];
        if ($this->getDefaultBilling()) {
            $ids[] = $this->getDefaultBilling();
        }
        if ($this->getDefaultShipping()) {
            $ids[] = $this->getDefaultShipping();
        }
        return $ids;
    }

    /**
     * Retrieve all customer default addresses
     *
     * @return Mage_Customer_Model_Address[]
     * @throws Mage_Core_Exception
     */
    public function getPrimaryAddresses(): array
    {
        $addresses = [];
        $primaryBilling = $this->getPrimaryBillingAddress();
        if ($primaryBilling) {
            $addresses[] = $primaryBilling;
            $primaryBilling->setIsPrimaryBilling();
        }

        $primaryShipping = $this->getPrimaryShippingAddress();
        if ($primaryShipping) {
            if ($primaryBilling && $primaryBilling->getId() == $primaryShipping->getId()) {
                $primaryBilling->setIsPrimaryShipping();
            } else {
                $primaryShipping->setIsPrimaryShipping();
                $addresses[] = $primaryShipping;
            }
        }
        return $addresses;
    }

    /**
     * Retrieve not default addresses
     *
     * @return Mage_Customer_Model_Address[]
     * @throws Mage_Core_Exception
     */
    public function getAdditionalAddresses(): array
    {
        $addresses = [];
        $primatyIds = $this->getPrimaryAddressIds();
        foreach ($this->getAddressesCollection() as $address) {
            if (!in_array($address->getId(), $primatyIds)) {
                $addresses[] = $address;
            }
        }
        return $addresses;
    }

    /**
     * Check if address is primary
     */
    public function isAddressPrimary(Mage_Customer_Model_Address $address): bool
    {
        if (!$address->getId()) {
            return false;
        }
        return ($address->getId() == $this->getDefaultBilling()) || ($address->getId() == $this->getDefaultShipping());
    }

    /**
     * Send email with new account related information
     *
     * @param string $type
     * @param string $backUrl
     * @param string|int $storeId
     * @param string $password
     * @throws Mage_Core_Exception
     * @return $this
     */
    public function sendNewAccountEmail($type = 'registered', $backUrl = '', $storeId = '0', #[\SensitiveParameter] $password = null): static
    {
        $types = [
            'registered'   => self::XML_PATH_REGISTER_EMAIL_TEMPLATE, // welcome email, when confirmation is disabled
            'confirmed'    => self::XML_PATH_CONFIRMED_EMAIL_TEMPLATE, // welcome email, when confirmation is enabled
            'confirmation' => self::XML_PATH_CONFIRM_EMAIL_TEMPLATE, // email with confirmation link
        ];
        if (!isset($types[$type])) {
            Mage::throwException(Mage::helper('customer')->__('Wrong transactional account email type'));
        }

        if (!$storeId) {
            $storeId = $this->_getWebsiteStoreId($this->getSendemailStoreId());
        }

        if (!is_null($password)) {
            $this->setPassword($password);
        }

        $this->_sendEmailTemplate(
            $types[$type],
            self::XML_PATH_REGISTER_EMAIL_IDENTITY,
            ['customer' => $this, 'back_url' => $backUrl],
            $storeId,
        );
        $this->cleanPasswordsValidationData();

        return $this;
    }

    /**
     * Check if accounts confirmation is required in config
     */
    public function isConfirmationRequired(): bool
    {
        if ($this->canSkipConfirmation()) {
            return false;
        }
        return Mage::getStoreConfigFlag(self::XML_PATH_IS_CONFIRM, $this->getStoreId() ?: null);
    }

    /**
     * Generate random confirmation key
     *
     * @return string
     */
    public function getRandomConfirmationKey()
    {
        return Mage::helper('core')->uniqHash();
    }

    /**
     * Send email with new customer password
     *
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function sendPasswordReminderEmail(): static
    {
        $storeId = $this->getStoreId();
        if (!$storeId) {
            $storeId = $this->_getWebsiteStoreId();
        }

        $this->_sendEmailTemplate(
            self::XML_PATH_REMIND_EMAIL_TEMPLATE,
            self::XML_PATH_FORGOT_EMAIL_IDENTITY,
            ['customer' => $this],
            $storeId,
        );

        return $this;
    }

    /**
     * Send info email about changed password or email
     *
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function sendChangedPasswordOrEmail(): static
    {
        $storeId = $this->getStoreId();
        if (!$storeId) {
            $storeId = $this->_getWebsiteStoreId();
        }

        $this->_sendEmailTemplate(
            self::XML_PATH_CHANGED_PASSWORD_OR_EMAIL_TEMPLATE,
            self::XML_PATH_CHANGED_PASSWORD_OR_EMAIL_IDENTITY,
            ['customer' => $this],
            $storeId,
            $this->getOldEmail(),
        );

        return $this;
    }

    /**
     * Send the link that confirms the new email $newEmail to $newEmail. $token is the plain token of the link, which
     * works for $hours hours.
     *
     * @return $this
     */
    public function sendEmailChangeConfirmation(
        string $newEmail,
        #[\SensitiveParameter]
        string $token,
        int $hours,
    ): static {
        $storeId = $this->getStoreId() ?: $this->_getWebsiteStoreId();
        $linkUrl = Mage::app()->getStore($storeId)->getUrl('customer/account/confirmEmail', [
            '_secure' => true,
            '_nosid' => true,
            '_query' => ['token' => $token],
        ]);

        $this->_sendEmailTemplate(
            self::XML_PATH_EMAIL_CHANGE_TEMPLATE,
            self::XML_PATH_CHANGED_PASSWORD_OR_EMAIL_IDENTITY,
            ['customer' => $this, 'new_email' => $newEmail, 'link_url' => $linkUrl, 'link_hours' => $hours],
            $storeId,
            $newEmail,
        );

        return $this;
    }

    /**
     * Send corresponding email template
     *
     * @param string $template configuration path of email template
     * @param string $sender configuration path of email identity
     * @param array{customer?: Mage_Customer_Model_Customer, back_url?: string, new_email?: string, link_url?: string, link_hours?: int, token?: string} $templateParams
     * @param int|null $storeId
     * @param string|null $customerEmail
     * @return $this
     */
    protected function _sendEmailTemplate($template, $sender, array $templateParams = [], $storeId = null, $customerEmail = null): static
    {
        $customerEmail = $customerEmail ?: $this->getEmail();
        /** @var Mage_Core_Model_Email_Template_Mailer $mailer */
        $mailer = Mage::getModel('core/email_template_mailer');
        $emailInfo = Mage::getModel('core/email_info');
        $emailInfo->addTo($customerEmail, $this->getName());
        $mailer->addEmailInfo($emailInfo);

        // Set all required params and send emails
        $mailer->setSender(Mage::getStoreConfig($sender, $storeId));
        $mailer->setStoreId($storeId);
        $mailer->setTemplateId(Mage::getStoreConfig($template, $storeId));
        $mailer->setTemplateParams($templateParams);
        $mailer->send();
        return $this;
    }

    /**
     * Send email with reset password confirmation link
     *
     * The link carries the token that changeResetPasswordLinkToken() issued on this instance. The store keeps only
     * its hash, so issue the token on the same instance before you send the email.
     *
     * @return $this
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    public function sendPasswordResetConfirmationEmail(): static
    {
        $storeId = Mage::app()->getStore()->getId();
        if (!$storeId) {
            $storeId = $this->_getWebsiteStoreId();
        }

        $this->_sendEmailTemplate(
            self::XML_PATH_FORGOT_EMAIL_TEMPLATE,
            self::XML_PATH_FORGOT_EMAIL_IDENTITY,
            ['customer' => $this->_getResetPasswordLinkEmailCustomer()],
            $storeId,
        );

        return $this;
    }

    /**
     * Generate a new password reset link and send it in the reset password confirmation email
     *
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    public function sendPasswordResetLinkEmail(): self
    {
        /** @var Mage_Customer_Helper_Data $helper */
        $helper = Mage::helper('customer');
        $this->changeResetPasswordLinkCustomerId($helper->generateResetPasswordLinkCustomerId($this->getId()));
        $this->changeResetPasswordLinkToken($helper->generateResetPasswordLinkToken());

        return $this->sendPasswordResetConfirmationEmail();
    }

    /**
     * Send the email with the link to set a password. With $isNew, send the welcome email of a new account.
     * Without $storeId, send it from the current store. The admin store sends from a store of the website.
     *
     * @return $this
     */
    public function sendPasswordLinkEmail(bool $isNew = false, ?int $storeId = null): static
    {
        $storeId ??= (int) Mage::app()->getStore()->getId();
        if (!$storeId) {
            $storeId = $this->_getWebsiteStoreId();
        }

        /** @var Mage_Customer_Helper_Data $helper */
        $helper = Mage::helper('customer');
        $newResetPasswordLinkToken = $helper->generateResetPasswordLinkToken();
        $newResetPasswordLinkCustomerId = $helper->generateResetPasswordLinkCustomerId($this->getId());
        $this->changeResetPasswordLinkCustomerId($newResetPasswordLinkCustomerId);
        $this->changeResetPasswordLinkToken($newResetPasswordLinkToken);

        $template = $isNew
            ? self::XML_PATH_PASSWORD_LINK_ACCOUNT_NEW_EMAIL_TEMPLATE
            : self::XML_PATH_PASSWORD_LINK_EMAIL_TEMPLATE;

        $this->_sendEmailTemplate(
            $template,
            self::XML_PATH_PASSWORD_LINK_EMAIL_IDENTITY,
            ['customer' => $this->_getResetPasswordLinkEmailCustomer()],
            $storeId,
        );

        return $this;
    }

    /**
     * Generate magic link token (reuses password reset token)
     */
    public function generateMagicLinkToken(): string
    {
        /** @var Mage_Customer_Helper_Data $helper */
        $helper = Mage::helper('customer');
        return $helper->generateResetPasswordLinkToken();
    }

    /**
     * Send email with magic login link
     *
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    public function sendMagicLinkEmail(): self
    {
        $storeId = Mage::app()->getStore()->getId();
        if (!$storeId) {
            $storeId = $this->_getWebsiteStoreId();
        }

        $token = $this->generateMagicLinkToken();
        $this->changeResetPasswordLinkToken($token);

        $this->_sendEmailTemplate(
            self::XML_PATH_MAGIC_LINK_EMAIL_TEMPLATE,
            self::XML_PATH_MAGIC_LINK_EMAIL_IDENTITY,
            ['customer' => $this->_getResetPasswordLinkEmailCustomer(), 'token' => $token],
            $storeId,
        );

        return $this;
    }

    /**
     * Return a copy of the customer for an email template, with the token in rp_token in place of its hash.
     */
    protected function _getResetPasswordLinkEmailCustomer(): self
    {
        // Not a clone: __clone() clears the ID, which a template can show
        return Mage::getModel('customer/customer')->setData($this->getData())->setRpToken($this->_resetPasswordLinkToken);
    }

    /**
     * Return whether $token is the current magic login link token of the customer. Compare the hash of $token with
     * the stored hash. This method does not check the age of the token: see isMagicLinkTokenExpired().
     */
    public function validateMagicLinkToken(#[\SensitiveParameter]
        string $token): bool
    {
        if ($token === '' || empty($this->getRpToken())) {
            return false;
        }

        return hash_equals(
            (string) $this->getRpToken(),
            hash('sha256', $token),
        );
    }

    /**
     * Check if magic link token is expired
     */
    public function isMagicLinkTokenExpired(): bool
    {
        $tokenCreatedAt = $this->getRpTokenCreatedAt();

        if (empty($this->getRpToken()) || empty($tokenCreatedAt)) {
            return true;
        }

        // Get expiration period from config (in minutes)
        $tokenExpirationPeriod = (int) Mage::getStoreConfig('customer/login/magic_link_token_expiration');
        if ($tokenExpirationPeriod <= 0) {
            $tokenExpirationPeriod = 10; // Default to 10 minutes
        }

        $currentDate = Mage::app()->getLocale()->nowUtc();
        $currentTimestamp = strtotime($currentDate);
        $tokenTimestamp = strtotime($tokenCreatedAt);

        if ($tokenTimestamp > $currentTimestamp) {
            return true;
        }

        $minutesDifference = floor(($currentTimestamp - $tokenTimestamp) / 60);
        return $minutesDifference >= $tokenExpirationPeriod;
    }

    /**
     * Clear magic link token (reuses rp_token)
     */
    public function clearMagicLinkToken(): self
    {
        $this->setRpToken('');
        $this->setRpTokenCreatedAt('');
        return $this;
    }

    /**
     * Retrieve customer group identifier
     *
     * @return int
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getGroupId()
    {
        if (!$this->hasData('group_id')) {
            $storeId = $this->getStoreId() ?: Mage::app()->getStore()->getId();
            $groupId = Mage::getStoreConfig(Mage_Customer_Model_Group::XML_PATH_DEFAULT_ID, $storeId);
            $this->setData('group_id', $groupId);
        }
        return $this->getData('group_id');
    }

    /**
     * Retrieve customer tax class identifier
     *
     * @return int
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getTaxClassId()
    {
        if (!$this->getData('tax_class_id')) {
            $this->setTaxClassId(Mage::getModel('customer/group')->getTaxClassId($this->getGroupId()));
        }
        return $this->getData('tax_class_id');
    }

    /**
     * Check store availability for customer
     *
     * @param Mage_Core_Model_Store|int $store
     * @throws Mage_Core_Exception
     */
    public function isInStore($store): bool
    {
        if ($store instanceof Mage_Core_Model_Store) {
            $storeId = $store->getId();
        } else {
            $storeId = $store;
        }

        $availableStores = $this->getSharedStoreIds();
        return in_array($storeId, $availableStores);
    }

    /**
     * Retrieve store where customer was created
     *
     * @return Mage_Core_Model_Store
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getStore()
    {
        return Mage::app()->getStore($this->getStoreId());
    }

    /**
     * Retrieve shared store ids
     *
     * @return array<int, ?int>
     * @throws Mage_Core_Exception
     */
    public function getSharedStoreIds(): array
    {
        $ids = $this->_getData('shared_store_ids');
        if ($ids === null) {
            $ids = [];
            if ((bool) $this->getSharingConfig()->isWebsiteScope()) {
                $ids = Mage::app()->getWebsite($this->getWebsiteId())->getStoreIds();
            } else {
                foreach (Mage::app()->getStores() as $store) {
                    $ids[] = $store->getId();
                }
            }
            $this->setData('shared_store_ids', $ids);
        }

        return $ids;
    }

    /**
     * Retrieve shared website ids
     *
     * @return list<?int>
     */
    public function getSharedWebsiteIds(): array
    {
        $ids = $this->_getData('shared_website_ids');
        if ($ids === null) {
            $ids = [];
            if ((bool) $this->getSharingConfig()->isWebsiteScope()) {
                $ids[] = $this->getWebsiteId();
            } else {
                foreach (Mage::app()->getWebsites() as $website) {
                    $ids[] = $website->getWebsiteId();
                }
            }
            $this->setData('shared_website_ids', $ids);
        }
        return $ids;
    }

    /**
     * Set store to customer
     *
     * @return $this
     */
    public function setStore(Mage_Core_Model_Store $store): static
    {
        $this->setStoreId($store->getId());
        $this->setWebsiteId($store->getWebsite()->getId());
        return $this;
    }

    /**
     * Validate customer attribute values.
     * For existing customer password + confirmation will be validated
     * only when password is set (i.e. its change is requested)
     *
     * @return list<string>|true
     * @throws Mage_Core_Exception
     */
    public function validate(): array|true
    {
        $errors = [];

        // Validate first name
        if (!Mage::helper('core')->isValidNotBlank(trim((string) $this->getFirstname()))) {
            $errors[] = Mage::helper('customer')->__('The first name cannot be empty.');
        }

        // Validate last name
        if (!Mage::helper('core')->isValidNotBlank(trim((string) $this->getLastname()))) {
            $errors[] = Mage::helper('customer')->__('The last name cannot be empty.');
        }

        $fieldErrors = $this->validateFields();
        $fieldErrors = is_array($fieldErrors) ? $fieldErrors : [];
        // A guest of the checkout is a customer of the NOT LOGGED IN group, so only a save checks the group
        unset($fieldErrors['group_id']);
        if (isset($fieldErrors['email'])) {
            $errors[] = $fieldErrors['email'];
            unset($fieldErrors['email']);
        }

        $password = $this->getPassword();
        // Validate password not empty for new customers
        if (!$this->getId()) {
            if (!Mage::helper('core')->isValidNotBlank($password)) {
                $errors[] = Mage::helper('customer')->__('The password cannot be empty.');
            }
        }

        $minPasswordLength = $this->getMinPasswordLength();
        // Validate minimum password length
        if (strlen($password)) {
            if (!Mage::helper('core')->isValidLength($password, $minPasswordLength)) {
                $errors[] = Mage::helper('customer')
                    ->__('The minimum password length is %s', $minPasswordLength);
            }
        }

        // Validate maximum password length
        if (strlen($password)) {
            if (!Mage::helper('core')->isValidLength($password, null, self::MAXIMUM_PASSWORD_LENGTH)) {
                $errors[] = Mage::helper('customer')
                    ->__('Please enter a password with at most %s characters.', self::MAXIMUM_PASSWORD_LENGTH);
            }
        }
        $confirmation = $this->getPasswordConfirmation();
        if ($password != $confirmation) {
            $errors[] = Mage::helper('customer')->__('Please make sure your passwords match.');
        }

        if (!$this->getDeferRequiredProfile()) {
            $entityType = Mage::getSingleton('eav/config')->getEntityType('customer');
            // A field that its condition hides is not required, and a condition can make an optional field required
            $isRequired = fn(Mage_Customer_Model_Attribute $attribute): bool => Mage::helper('eav')->isRequired($this, $attribute);
            $attribute = Mage::getModel('customer/attribute')->loadByCode($entityType, 'dob');
            if ($isRequired($attribute) && trim((string) $this->getDob()) == '') {
                $errors[] = Mage::helper('customer')->__('The Date of Birth is required.');
            }
            $attribute = Mage::getModel('customer/attribute')->loadByCode($entityType, 'taxvat');
            if ($isRequired($attribute) && trim((string) $this->getTaxvat()) == '') {
                $errors[] = Mage::helper('customer')->__('The TAX/VAT number is required.');
            }
            $attribute = Mage::getModel('customer/attribute')->loadByCode($entityType, 'gender');
            if ($isRequired($attribute) && !$this->getGender()) {
                $errors[] = Mage::helper('customer')->__('Gender is required.');
            }
        }
        $errors = [...$errors, ...array_values($fieldErrors)];

        if (empty($errors)) {
            return true;
        }
        return $errors;
    }

    /**
     * Check the fields that have a rule of their own: the email must be valid, the customer group must be a group
     * for customers, the gender must be an option of its attribute and the date of birth must not be in the future.
     * A stored group, gender or date of birth that did not change is accepted. validate() includes these checks,
     * without the check of the customer group. Mage_Customer_Service_Customer checks the group before each save.
     *
     * @return array<string, string>|true the message of each problem, by field
     */
    public function validateFields(): array|bool
    {
        $helper = Mage::helper('customer');
        $errors = [];
        if (!Mage::helper('core')->isValidEmail($this->getEmail())) {
            $errors['email'] = $helper->__('Invalid email address "%s".', $this->getEmail());
        }

        $isNew = !$this->getId();
        if ($isNew || $this->dataHasChangedFor('group_id')) {
            $groupId = (int) $this->getGroupId();
            $groups = Mage::getResourceModel('customer/group_collection')->setRealGroupsFilter()->toOptionHash();
            if (!array_key_exists($groupId, $groups)) {
                $errors['group_id'] = $helper->__('Customer group not found with ID: %s', $groupId);
            }
        }

        $gender = $this->getGender();
        if ($gender && ($isNew || $this->dataHasChangedFor('gender'))) {
            $attribute = Mage::getSingleton('eav/config')->getAttribute('customer', 'gender');
            $options = $attribute && $attribute->usesSource() ? $attribute->getSource()->getAllOptions() : [];
            if (!in_array($gender, array_map(intval(...), array_column($options, 'value')), true)) {
                $errors['gender'] = $helper->__('The gender is not valid.');
            }
        }

        $dob = trim((string) $this->getDob());
        if ($dob !== '' && ($isNew || $this->dataHasChangedFor('dob'))) {
            try {
                $isFuture = new DateTimeImmutable($dob, new DateTimeZone('UTC')) > new DateTimeImmutable('now', new DateTimeZone('UTC'));
            } catch (Exception) {
                $isFuture = false;
            }
            if ($isFuture) {
                $errors['dob'] = $helper->__('The Date of Birth cannot be in the future.');
            }
        }

        return $errors === [] ? true : $errors;
    }

    /**
     * Validate customer password on reset
     *
     * @return list<string>|true
     */
    public function validateResetPassword(): array|true
    {
        $errors   = [];
        $password = $this->getPassword();

        // Validate password not empty
        if (!Mage::helper('core')->isValidNotBlank($password)) {
            $errors[] = Mage::helper('customer')->__('The password cannot be empty.');
        }

        $minPasswordLength = $this->getMinPasswordLength();
        // Validate minimum password length
        if (!Mage::helper('core')->isValidLength($password, $minPasswordLength)) {
            $errors[] = Mage::helper('customer')
                ->__('The minimum password length is %s', $minPasswordLength);
        }

        // Validate maximum password length
        if (!Mage::helper('core')->isValidLength($password, null, self::MAXIMUM_PASSWORD_LENGTH)) {
            $errors[] = Mage::helper('customer')
                ->__('Please enter a password with at most %s characters.', self::MAXIMUM_PASSWORD_LENGTH);
        }
        $confirmation = $this->getPasswordConfirmation();
        if ($password != $confirmation) {
            $errors[] = Mage::helper('customer')->__('Please make sure your passwords match.');
        }

        if (empty($errors)) {
            return true;
        }
        return $errors;
    }

    /**
     * Import customer data from text array
     *
     * @param array{i: int, row: array<string, string>} $row
     * @return $this|null
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    public function importFromTextArray(array $row): ?static
    {
        $this->resetErrors();
        $line = $row['i'];
        $row = $row['row'];

        $regions = Mage::getResourceModel('directory/region_collection');

        $website = Mage::getModel('core/website')->load($row['website_code'], 'code');

        if (!$website->getId()) {
            $this->addError(Mage::helper('customer')->__('Invalid website, skipping the record, line: %s', $line));
        } else {
            $row['website_id'] = $website->getWebsiteId();
            $this->setWebsiteId($row['website_id']);
        }

        // Validate Email
        if (empty($row['email'])) {
            $this->addError(Mage::helper('customer')->__('Missing email, skipping the record, line: %s', $line));
        } else {
            $this->loadByEmail($row['email']);
        }

        if (empty($row['entity_id'])) {
            if ($this->getData('entity_id')) {
                $this->addError(Mage::helper('customer')->__(
                    'The customer email (%s) already exists, skipping the record, line: %s',
                    $row['email'],
                    $line,
                ));
            }
        } elseif ($row['entity_id'] != $this->getData('entity_id')) {
            $this->addError(Mage::helper('customer')->__(
                'The customer ID and email did not match, skipping the record, line: %s',
                $line,
            ));
        } else {
            $this->unsetData();
            $this->load($row['entity_id']);
            if (isset($row['store_view'])) {
                $storeId = Mage::app()->getStore($row['store_view'])->getId();
                if ($storeId) {
                    $this->setStoreId($storeId);
                }
            }
        }

        if (empty($row['website_code'])) {
            $this->addError(Mage::helper('customer')->__('Missing website, skipping the record, line: %s', $line));
        }

        if (empty($row['group'])) {
            $row['group'] = 'General';
        }

        if (empty($row['firstname'])) {
            $this->addError(Mage::helper('customer')->__('Missing first name, skipping the record, line: %s', $line));
        }
        if (empty($row['lastname'])) {
            $this->addError(Mage::helper('customer')->__('Missing last name, skipping the record, line: %s', $line));
        }

        if (!empty($row['password_new'])) {
            $this->setPassword($row['password_new']);
            unset($row['password_new']);
            if (!empty($row['password_hash'])) {
                unset($row['password_hash']);
            }
        }

        $errors = $this->getErrors();
        if ($errors) {
            $this->unsetData();
            $this->printError(implode('<br>', $errors));
            return null;
        }

        foreach ($row as $field => $value) {
            $this->setData($field, $value);
        }

        if (!$this->validateAddress($row, 'billing')) {
            $this->printError(Mage::helper('customer')->__('Invalid billing address for (%s)', $row['email']), $line);
        } else {
            // Handling billing address
            $billingAddress = $this->getPrimaryBillingAddress();
            if (!$billingAddress  instanceof Mage_Customer_Model_Address) {
                $billingAddress = Mage::getModel('customer/address');
            }

            $regions->addRegionNameFilter($row['billing_region'])->load();
            if ($regions) {
                foreach ($regions as $region) {
                    $regionId = (int) $region->getId();
                }
            }

            $billingAddress->setFirstname($row['firstname']);
            $billingAddress->setLastname($row['lastname']);
            $billingAddress->setCity($row['billing_city']);
            $billingAddress->setRegion($row['billing_region']);
            if (isset($regionId)) {
                $billingAddress->setRegionId($regionId);
            }
            $billingAddress->setCountryId($row['billing_country']);
            $billingAddress->setPostcode($row['billing_postcode']);
            if (isset($row['billing_street2'])) {
                $billingAddress->setStreet([$row['billing_street1'], $row['billing_street2']]);
            } else {
                $billingAddress->setStreet([$row['billing_street1']]);
            }
            if (isset($row['billing_telephone'])) {
                $billingAddress->setTelephone($row['billing_telephone']);
            }

            if (!$billingAddress->getId()) {
                $billingAddress->setIsDefaultBilling();
                if ($this->getDefaultBilling()) {
                    $this->setData('default_billing', '');
                }
                $this->addAddress($billingAddress);
            } // End handling billing address
        }

        if (!$this->validateAddress($row, 'shipping')) {
            $this->printError(Mage::helper('customer')->__('Invalid shipping address for (%s)', $row['email']), $line);
        } else {
            // Handling shipping address
            $shippingAddress = $this->getPrimaryShippingAddress();
            if (!$shippingAddress instanceof Mage_Customer_Model_Address) {
                $shippingAddress = Mage::getModel('customer/address');
            }

            $regions->addRegionNameFilter($row['shipping_region'])->load();

            if ($regions) {
                foreach ($regions as $region) {
                    $regionId = (int) $region->getId();
                }
            }

            $shippingAddress->setFirstname($row['firstname']);
            $shippingAddress->setLastname($row['lastname']);
            $shippingAddress->setCity($row['shipping_city']);
            $shippingAddress->setRegion($row['shipping_region']);
            if (isset($regionId)) {
                $shippingAddress->setRegionId($regionId);
            }
            $shippingAddress->setCountryId($row['shipping_country']);
            $shippingAddress->setPostcode($row['shipping_postcode']);
            if (isset($row['shipping_street2'])) {
                $shippingAddress->setStreet([$row['shipping_street1'], $row['shipping_street2']]);
            } else {
                $shippingAddress->setStreet([$row['shipping_street1']]);
            }
            if (!empty($row['shipping_telephone'])) {
                $shippingAddress->setTelephone($row['shipping_telephone']);
            }

            if (!$shippingAddress->getId()) {
                $shippingAddress->setIsDefaultShipping();
                $this->addAddress($shippingAddress);
            }
            // End handling shipping address
        }
        if (!empty($row['is_subscribed'])) {
            $isSubscribed = (bool) strtolower($row['is_subscribed']) == self::SUBSCRIBED_YES;
            $this->setIsSubscribed($isSubscribed);
        }
        unset($row);
        return $this;
    }

    /**
     * Unset subscription
     *
     * @return $this
     */
    public function unsetSubscription(): static
    {
        $this->_isSubscribed = null;
        return $this;
    }

    /**
     * Clean all addresses
     */
    public function cleanAllAddresses(): void
    {
        $this->_addressesCollection = null;
        $this->_addresses           = null;
    }

    /**
     * Add error
     *
     * @param string $error
     * @return $this
     */
    public function addError($error): static
    {
        $this->_errors[] = $error;
        return $this;
    }

    /**
     * Retrieve errors
     *
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->_errors;
    }

    /**
     * Reset errors array
     *
     * @return $this
     */
    public function resetErrors(): static
    {
        $this->_errors = [];
        return $this;
    }

    /**
     * Print error
     *
     * @param null|string $error
     * @param int|null $line
     * @return false|void
     */
    public function printError($error, $line = null)
    {
        if ($error == null) {
            return false;
        }

        $liStyle = 'background-color: #FDD; ';
        echo '<li style="' . $liStyle . '">';
        echo Mage::helper('core')->getIconSvg('alert-circle');
        echo Mage::helper('core')->escapeHtml($error);
        if ($line) {
            echo '<small>, Line: <b>' . Mage::helper('core')->escapeHtml((string) $line) . '</b></small>';
        }
        echo '</li>';
    }

    /**
     * Validate address
     *
     * @param array<string, int|string|null> $data
     * @param string $type
     */
    public function validateAddress(array $data, $type = 'billing'): bool
    {
        $fields = ['city', 'country', 'postcode', 'telephone', 'street1'];
        $usca   = ['US', 'CA'];
        $prefix = $type ? $type . '_' : '';

        if ($data) {
            foreach ($fields as $field) {
                if (!isset($data[$prefix . $field])) {
                    return false;
                }
                if ($field != 'country') {
                    continue;
                }
                $countryId = strtoupper((string) $data[$prefix . $field]);
                if (in_array($countryId, $usca)) {
                    if (!isset($data[$prefix . 'region'])) {
                        return false;
                    }

                    $region = Mage::getModel('directory/region')->loadByCodeOrName((string) $data[$prefix . 'region'], $countryId);
                    if (!$region->getId()) {
                        return false;
                    }
                    unset($region);
                }
            }
            unset($data);
            return true;
        }
        return false;
    }

    /**
     * Prepare customer for delete
     */
    #[\Override]
    protected function _beforeDelete()
    {
        $this->_protectFromNonAdmin();
        return parent::_beforeDelete();
    }

    /**
     * Get customer created at date timestamp
     *
     * @return int|null
     */
    public function getCreatedAtTimestamp(): int|false|null
    {
        $date = $this->getCreatedAt();
        if ($date) {
            return strtotime($date);
        }
        return null;
    }

    /**
     * Reset all model data
     *
     * @return $this
     */
    public function reset(): static
    {
        $this->setData([]);
        $this->setOrigData();
        $this->_attributes = null;

        return $this;
    }

    /**
     * Checks model is deleteable
     *
     * @return bool
     */
    public function isDeleteable()
    {
        return $this->_isDeleteable;
    }

    /**
     * Set is deleteable flag
     *
     * @param bool $value
     * @return $this
     */
    public function setIsDeleteable($value): static
    {
        $this->_isDeleteable = (bool) $value;
        return $this;
    }

    /**
     * Checks model is readonly
     *
     * @return bool
     */
    public function isReadonly()
    {
        return $this->_isReadonly;
    }

    /**
     * Set is readonly flag
     *
     * @param bool $value
     * @return $this
     */
    public function setIsReadonly($value): static
    {
        $this->_isReadonly = (bool) $value;
        return $this;
    }

    /**
     * Check whether confirmation may be skipped when registering using certain email address
     */
    public function canSkipConfirmation(): bool
    {
        return $this->getId() && $this->hasSkipConfirmationIfEmail()
            && strtolower($this->getSkipConfirmationIfEmail()) === strtolower($this->getEmail());
    }

    /**
     * Clone current object
     */
    public function __clone()
    {
        $newAddressCollection = $this->getPrimaryAddresses();
        $newAddressCollection = array_merge($newAddressCollection, $this->getAdditionalAddresses());
        $this->setId(null);
        $this->cleanAllAddresses();
        foreach ($newAddressCollection as $address) {
            $this->addAddress(clone $address);
        }
    }

    /**
     * Return Entity Type instance
     *
     * @return Mage_Eav_Model_Entity_Type
     * @throws Mage_Core_Exception
     */
    public function getEntityType()
    {
        return $this->_getResource()->getEntityType();
    }

    /**
     * Return Entity Type ID
     *
     * @return int
     * @throws Mage_Core_Exception
     */
    public function getEntityTypeId()
    {
        $entityTypeId = $this->getData('entity_type_id');
        if (!$entityTypeId) {
            $entityTypeId = $this->getEntityType()->getId();
            $this->setData('entity_type_id', $entityTypeId);
        }
        return $entityTypeId;
    }

    /**
     * Get either first store ID from a set website or the provided as default
     *
     * @param int|string|null $defaultStoreId
     * @return int
     * @throws Mage_Core_Exception
     */
    protected function _getWebsiteStoreId($defaultStoreId = null)
    {
        if ($this->getWebsiteId() != 0 && empty($defaultStoreId)) {
            $storeIds = Mage::app()->getWebsite($this->getWebsiteId())->getStoreIds();
            reset($storeIds);
            $defaultStoreId = current($storeIds);
        }
        return $defaultStoreId;
    }

    /**
     * Change reset password link token
     *
     * Stores the hash of a new reset password link token. This instance keeps the token itself for the email that
     * carries the link, see sendPasswordResetConfirmationEmail().
     *
     * @param string $newResetPasswordLinkToken
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function changeResetPasswordLinkToken($newResetPasswordLinkToken): static
    {
        if (!is_string($newResetPasswordLinkToken) || empty($newResetPasswordLinkToken)) {
            throw Mage::exception(
                'Mage_Core',
                Mage::helper('customer')->__('Invalid password reset token.'),
                self::EXCEPTION_INVALID_RESET_PASSWORD_LINK_TOKEN,
            );
        }
        $this->_getResource()->changeResetPasswordLinkToken($this, $newResetPasswordLinkToken);
        $this->_resetPasswordLinkToken = $newResetPasswordLinkToken;
        return $this;
    }

    /**
     * Change reset password link customer Id
     *
     * Stores new reset password link customer Id
     *
     * @param string $newResetPasswordLinkCustomerId
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function changeResetPasswordLinkCustomerId($newResetPasswordLinkCustomerId): static
    {
        if (!is_string($newResetPasswordLinkCustomerId) || empty($newResetPasswordLinkCustomerId)) {
            throw Mage::exception(
                'Mage_Core',
                Mage::helper('customer')->__('Invalid password reset customer Id.'),
                self::EXCEPTION_INVALID_RESET_PASSWORD_LINK_CUSTOMER_ID,
            );
        }
        $this->_getResource()->changeResetPasswordLinkCustomerId($this, $newResetPasswordLinkCustomerId);
        return $this;
    }

    /**
     * Return whether $token is the current reset password link token of the customer and is not expired. Compare
     * the hash of $token with the stored hash.
     */
    public function validateResetPasswordLinkToken(#[\SensitiveParameter] mixed $token): bool
    {
        return is_string($token) && !$this->isResetPasswordLinkTokenExpired() && $this->validateMagicLinkToken($token);
    }

    /**
     * Check if current reset password link token is expired
     */
    public function isResetPasswordLinkTokenExpired(): bool
    {
        $resetPasswordLinkToken = $this->getRpToken();
        $resetPasswordLinkTokenCreatedAt = $this->getRpTokenCreatedAt();

        if (empty($resetPasswordLinkToken) || empty($resetPasswordLinkTokenCreatedAt)) {
            return true;
        }

        $tokenExpirationPeriod = Mage::helper('customer')->getResetPasswordLinkExpirationPeriod();

        $currentDate = Mage::app()->getLocale()->nowUtc();
        $currentTimestamp = strtotime($currentDate);
        $tokenTimestamp = strtotime($resetPasswordLinkTokenCreatedAt);
        if ($tokenTimestamp > $currentTimestamp) {
            return true;
        }

        $hoursDifference = floor(($currentTimestamp - $tokenTimestamp) / (60 * 60));

        return $hoursDifference >= $tokenExpirationPeriod;
    }

    /**
     * Clean password's validation data (password, password_confirmation)
     *
     * @return $this
     */
    public function cleanPasswordsValidationData(): static
    {
        $this->setData('password');
        $this->setData('password_confirmation');
        return $this;
    }

    /**
     * Invalidate the password reset link once the new password is set, and mark the email
     * address as confirmed, since the customer received the link there. The caller saves.
     */
    public function completePasswordReset(): self
    {
        $this->setRpToken(null);
        $this->setRpTokenCreatedAt(null);
        $this->setRpCustomerId(null);
        $this->cleanPasswordsValidationData();
        $this->setPasswordCreatedAt(time());
        $this->setConfirmation(null);
        return $this;
    }

    /**
     * Retrieve minimum length of password
     */
    public function getMinPasswordLength(): int
    {
        $minLength = Mage::getStoreConfigAsInt(self::XML_PATH_MIN_PASSWORD_LENGTH);
        $absoluteMinLength = Mage_Core_Model_App::ABSOLUTE_MIN_PASSWORD_LENGTH;
        return ($minLength < $absoluteMinLength) ? $absoluteMinLength : $minLength;
    }

    public function setChangePassword(?int $value): static
    {
        return $this->setData('change_password', $value);
    }

    public function getCompany(): ?string
    {
        $value = $this->getData('company');
        return $value === null ? null : (string) $value;
    }

    public function getConfirmation(): ?string
    {
        $value = $this->getData('confirmation');
        return $value === null ? null : (string) $value;
    }

    public function setConfirmation(?string $value): static
    {
        return $this->setData('confirmation', $value);
    }

    public function getCustomerId(): ?int
    {
        $value = $this->getData('customer_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getDefaultBilling(): ?int
    {
        $value = $this->getData('default_billing');
        return $value === null ? null : (int) $value;
    }

    public function setDefaultBilling(?int $value): static
    {
        return $this->setData('default_billing', $value);
    }

    public function getDefaultShipping(): ?int
    {
        $value = $this->getData('default_shipping');
        return $value === null ? null : (int) $value;
    }

    public function setDefaultShipping(?int $value): static
    {
        return $this->setData('default_shipping', $value);
    }

    public function getDisableAutoGroupChange(): ?bool
    {
        $value = $this->getData('disable_auto_group_change');
        return $value === null ? null : (bool) $value;
    }

    public function getDob(): ?string
    {
        $value = $this->getData('dob');
        return $value === null ? null : (string) $value;
    }

    public function setDob(?string $value): static
    {
        return $this->setData('dob', $value);
    }

    public function getEmail(): ?string
    {
        $value = $this->getData('email');
        return $value === null ? null : (string) $value;
    }

    public function setEmail(?string $value): static
    {
        return $this->setData('email', $value);
    }

    public function getFirstname(): ?string
    {
        $value = $this->getData('firstname');
        return $value === null ? null : (string) $value;
    }

    public function setFirstname(?string $value): static
    {
        return $this->setData('firstname', $value);
    }

    public function getForceConfirmed(): ?bool
    {
        $value = $this->getData('force_confirmed');
        return $value === null ? null : (bool) $value;
    }

    public function setForceConfirmed(?bool $value = true): static
    {
        return $this->setData('force_confirmed', $value);
    }

    /**
     * Whether validate() lets the date of birth, the tax/VAT number and the gender stay empty when the store requires
     * them. A social sign-up sets it: the provider does not give these fields, and the customer fills them later.
     */
    public function getDeferRequiredProfile(): ?bool
    {
        $value = $this->getData('defer_required_profile');
        return $value === null ? null : (bool) $value;
    }

    public function setDeferRequiredProfile(?bool $value = true): static
    {
        return $this->setData('defer_required_profile', $value);
    }

    public function getGender(): ?int
    {
        $value = $this->getData('gender');
        return $value === null ? null : (int) $value;
    }

    public function setGroupId(?int $value): static
    {
        return $this->setData('group_id', $value);
    }

    public function getImportMode(): ?bool
    {
        $value = $this->getData('import_mode');
        return $value === null ? null : (bool) $value;
    }

    public function setImportMode(?bool $value = true): static
    {
        return $this->setData('import_mode', $value);
    }

    public function getIncrementId(): ?string
    {
        $value = $this->getData('increment_id');
        return $value === null ? null : (string) $value;
    }

    public function getIsChangeEmail(): ?bool
    {
        $value = $this->getData('is_change_email');
        return $value === null ? null : (bool) $value;
    }

    public function setIsChangeEmail(?bool $value = true): static
    {
        return $this->setData('is_change_email', $value);
    }

    public function getIsChangePassword(): ?bool
    {
        $value = $this->getData('is_change_password');
        return $value === null ? null : (bool) $value;
    }

    public function setIsChangePassword(?bool $value = true): static
    {
        return $this->setData('is_change_password', $value);
    }

    public function getIsJustConfirmed(): ?bool
    {
        $value = $this->getData('is_just_confirmed');
        return $value === null ? null : (bool) $value;
    }

    public function setIsJustConfirmed(?bool $value = true): static
    {
        return $this->setData('is_just_confirmed', $value);
    }

    public function getIsSubscribed(): ?bool
    {
        $value = $this->getData('is_subscribed');
        return $value === null ? null : (bool) $value;
    }

    public function setIsSubscribed(?bool $value = true): static
    {
        return $this->setData('is_subscribed', $value);
    }

    public function getLastname(): ?string
    {
        $value = $this->getData('lastname');
        return $value === null ? null : (string) $value;
    }

    public function setLastname(?string $value): static
    {
        return $this->setData('lastname', $value);
    }

    public function getMiddlename(): ?string
    {
        $value = $this->getData('middlename');
        return $value === null ? null : (string) $value;
    }

    public function getMode(): ?string
    {
        $value = $this->getData('mode');
        return $value === null ? null : (string) $value;
    }

    public function setMode(?string $value): static
    {
        return $this->setData('mode', $value);
    }

    public function getOldEmail(): ?string
    {
        $value = $this->getData('old_email');
        return $value === null ? null : (string) $value;
    }

    public function setOldEmail(?string $value): static
    {
        return $this->setData('old_email', $value);
    }

    public function getPasswordConfirm(): ?string
    {
        $value = $this->getData('password_confirm');
        return $value === null ? null : (string) $value;
    }

    public function getPasswordConfirmation(): ?string
    {
        $value = $this->getData('password_confirmation');
        return $value === null ? null : (string) $value;
    }

    public function setPasswordConfirmation(?string $value): static
    {
        return $this->setData('password_confirmation', $value);
    }

    public function getPasswordCreatedAt(): ?int
    {
        $value = $this->getData('password_created_at');
        return $value === null ? null : (int) $value;
    }

    public function getPasswordHash(): ?string
    {
        $value = $this->getData('password_hash');
        return $value === null ? null : (string) $value;
    }

    public function setPasswordHash(?string $value): static
    {
        return $this->setData('password_hash', $value);
    }

    public function getPrefix(): ?string
    {
        $value = $this->getData('prefix');
        return $value === null ? null : (string) $value;
    }

    public function setRpCustomerId(?string $value): static
    {
        return $this->setData('rp_customer_id', $value);
    }

    public function getRpToken(): ?string
    {
        $value = $this->getData('rp_token');
        return $value === null ? null : (string) $value;
    }

    public function setRpToken(?string $value): static
    {
        return $this->setData('rp_token', $value);
    }

    public function getRpTokenCreatedAt(): ?string
    {
        $value = $this->getData('rp_token_created_at');
        return $value === null ? null : (string) $value;
    }

    public function setRpTokenCreatedAt(?string $value): static
    {
        return $this->setData('rp_token_created_at', $value);
    }

    public function getSendemailStoreId(): ?int
    {
        $value = $this->getData('sendemail_store_id');
        return $value === null ? null : (int) $value;
    }

    public function setSendemailStoreId(?int $value): static
    {
        return $this->setData('sendemail_store_id', $value);
    }

    public function getSkipConfirmationIfEmail(): ?string
    {
        $value = $this->getData('skip_confirmation_if_email');
        return $value === null ? null : (string) $value;
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getSuffix(): ?string
    {
        $value = $this->getData('suffix');
        return $value === null ? null : (string) $value;
    }

    public function getTagId(): ?int
    {
        $value = $this->getData('tag_id');
        return $value === null ? null : (int) $value;
    }

    public function setTaxClassId(?int $value): static
    {
        return $this->setData('tax_class_id', $value);
    }

    public function getTaxvat(): ?string
    {
        $value = $this->getData('taxvat');
        return $value === null ? null : (string) $value;
    }

    public function getTwofaEnabled(): ?bool
    {
        $value = $this->getData('twofa_enabled');
        return $value === null ? null : (bool) $value;
    }

    public function setTwofaEnabled(?bool $value = true): static
    {
        return $this->setData('twofa_enabled', $value);
    }

    public function getWebsiteId(): ?int
    {
        $value = $this->getData('website_id');
        return $value === null ? null : (int) $value;
    }

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }
}
