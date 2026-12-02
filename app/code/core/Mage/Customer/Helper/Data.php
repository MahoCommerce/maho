<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

class Mage_Customer_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Query param name for last url visited
     */
    public const string REFERER_QUERY_PARAM_NAME = 'referer';

    /**
     * Route for customer account login page
     */
    public const string ROUTE_ACCOUNT_LOGIN = 'customer/account/login';

    /**
     * Config name for Redirect Customer to Account Dashboard after Logging in setting
     */
    public const string XML_PATH_CUSTOMER_LOGIN_REDIRECT_TO_DASHBOARD = 'customer/login/redirect_dashboard';

    #[\Deprecated(message: 'Since 26.1.0. Use XML_PATH_CUSTOMER_LOGIN_REDIRECT_TO_DASHBOARD instead')]
    public const string XML_PATH_CUSTOMER_STARTUP_REDIRECT_TO_DASHBOARD = self::XML_PATH_CUSTOMER_LOGIN_REDIRECT_TO_DASHBOARD;

    /**
     * Config paths to VAT related customer groups
     */
    public const string XML_PATH_CUSTOMER_VIV_INTRA_UNION_GROUP = 'customer/create_account/viv_intra_union_group';
    public const string XML_PATH_CUSTOMER_VIV_DOMESTIC_GROUP = 'customer/create_account/viv_domestic_group';
    public const string XML_PATH_CUSTOMER_VIV_INVALID_GROUP = 'customer/create_account/viv_invalid_group';
    public const string XML_PATH_CUSTOMER_VIV_ERROR_GROUP = 'customer/create_account/viv_error_group';

    /**
     * Config path to option that enables/disables automatic group assignment based on VAT
     */
    public const string XML_PATH_CUSTOMER_VIV_GROUP_AUTO_ASSIGN = 'customer/create_account/viv_disable_auto_group_assign_default';

    public const string XML_PATH_SUPPORT_EMAIL = 'trans_email/ident_support/email';

    /**
     * WSDL of VAT validation service
     */
    public const string VAT_VALIDATION_WSDL_URL = 'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl';

    /**
     * Configuration path to expiration period of reset password link
     */
    public const string XML_PATH_CUSTOMER_RESET_PASSWORD_LINK_EXPIRATION_PERIOD
        = 'default/customer/password/reset_link_expiration_period';

    /**
     * Configuration path to require admin password on customer password change
     */
    public const string XML_PATH_CUSTOMER_REQUIRE_ADMIN_USER_TO_CHANGE_USER_PASSWORD
        = 'customer/password/require_admin_user_to_change_user_password';

    /**
     * Configuration path to password forgotten flow change
     */
    public const string XML_PATH_CUSTOMER_FORGOT_PASSWORD_FLOW_SECURE = 'admin/security/forgot_password_flow_secure';
    public const string XML_PATH_CUSTOMER_FORGOT_PASSWORD_EMAIL_TIMES = 'admin/security/forgot_password_email_times';
    public const string XML_PATH_CUSTOMER_FORGOT_PASSWORD_IP_TIMES    = 'admin/security/forgot_password_ip_times';

    /**
     * VAT class constants
     */
    public const string VAT_CLASS_DOMESTIC    = 'domestic';
    public const string VAT_CLASS_INTRA_UNION = 'intra_union';
    public const string VAT_CLASS_INVALID     = 'invalid';
    public const string VAT_CLASS_ERROR       = 'error';

    /**
     * VAT validation cache tag
     */
    public const string VAT_CACHE_TAG = 'vat_validation';

    /**
     * Default VAT cache lifetime in seconds (24 hours)
     */
    public const int VAT_DEFAULT_CACHE_LIFETIME = 86400;

    /**
     * Config paths for VAT validation
     */
    public const string XML_PATH_VAT_VALIDATION_ENABLED = 'customer/vat_validation/enabled';
    public const string XML_PATH_VAT_CACHE_LIFETIME = 'customer/vat_validation/cache_lifetime';
    public const string XML_PATH_VAT_OFFLINE_FALLBACK = 'customer/vat_validation/offline_fallback';

    #[\Override]
    protected $_moduleName = 'Mage_Customer';

    /**
     * VAT format regex patterns by country
     *
     * @see https://en.wikipedia.org/wiki/VAT_identification_number
     * @see https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/vat-identification-numbers_en
     *
     * @var array<string, string>
     */
    protected array $_vatPatterns = [
        'AT' => '/^ATU[A-Z\d]{8}$/',
        'BE' => '/^BE[01]\d{9}$/',
        'BG' => '/^BG\d{9,10}$/',
        'CH' => '/^CHE\d{9}(MWST|TVA|IVA)?$/',
        'CY' => '/^CY\d{8}[A-Z]$/',
        'CZ' => '/^CZ\d{8,10}$/',
        'DE' => '/^DE\d{9}$/',
        'DK' => '/^DK\d{8}$/',
        'EE' => '/^EE\d{9}$/',
        'EL' => '/^EL\d{9}$/',
        'ES' => '/^ES([A-Z]\d{7}[A-Z]|\d{8}[A-Z]|[A-Z]\d{8})$/',
        'FI' => '/^FI\d{8}$/',
        'FR' => '/^FR[A-Z0-9]{2}\d{9}$/',
        'GB' => '/^GB(\d{9,12}|(GD|HA)\d{3})$/',
        'HR' => '/^HR\d{11}$/',
        'HU' => '/^HU\d{8}$/',
        'IE' => '/^IE([A-Z\d]{8}|[A-Z\d]{9})$/',
        'IT' => '/^IT\d{11}$/',
        'LT' => '/^LT(\d{9}|\d{12})$/',
        'LU' => '/^LU\d{8}$/',
        'LV' => '/^LV\d{11}$/',
        'MT' => '/^MT\d{8}$/',
        'NL' => '/^NL\d{9}B\d{2}$/',
        'NO' => '/^NO\d{9}(MVA)?$/',
        'PL' => '/^PL\d{10}$/',
        'PT' => '/^PT\d{9}$/',
        'RO' => '/^RO\d{2,10}$/',
        'SE' => '/^SE\d{12}$/',
        'SI' => '/^SI\d{8}$/',
        'SK' => '/^SK\d{10}$/',
        'XI' => '/^XI(\d{9,12}|(GD|HA)\d{3})$/',
    ];

    /**
     * Countries that can be validated via VIES
     * @var array<string>
     */
    protected array $_viesCountries = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES',
        'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT',
        'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI',
    ];

    /**
     * @var Mage_Customer_Model_Customer|null
     */
    protected $_customer;

    /**
     * Customer groups collection
     */
    protected ?Mage_Customer_Model_Resource_Group_Collection $_groups = null;

    private ?int $currentGroupId = null;

    /**
     * Check customer is logged in
     *
     * @return bool
     */
    public function isLoggedIn()
    {
        return Mage::getSingleton('customer/session')->isLoggedIn();
    }

    /**
     * Retrieve logged in customer
     *
     * @return Mage_Customer_Model_Customer
     */
    public function getCustomer()
    {
        if (empty($this->_customer)) {
            $this->_customer = Mage::getSingleton('customer/session')->getCustomer();
        }
        return $this->_customer;
    }

    /**
     * Return the group that setCurrentGroupId() set for this request.
     *
     * Without one, return the group of the customer session.
     */
    public function getCurrentGroupId(): int
    {
        return $this->currentGroupId ?? (int) Mage::getSingleton('customer/session')->getCustomerGroupId();
    }

    /**
     * Set the customer group of the current request, or null to go back to the customer session
     */
    public function setCurrentGroupId(?int $groupId): static
    {
        $this->currentGroupId = $groupId;
        return $this;
    }

    /**
     * Retrieve customer groups collection
     *
     * @return Mage_Customer_Model_Resource_Group_Collection
     */
    public function getGroups()
    {
        if (empty($this->_groups)) {
            $this->_groups = Mage::getModel('customer/group')->getResourceCollection()
                ->setRealGroupsFilter()
                ->load();
        }
        return $this->_groups;
    }

    /**
     * Retrieve current (logged in) customer object
     *
     * @return Mage_Customer_Model_Customer
     */
    public function getCurrentCustomer()
    {
        return $this->getCustomer();
    }

    /**
     * Retrieve full customer name from provided object
     *
     * @param Mage_Newsletter_Model_Subscriber|Mage_Sales_Model_Order|Mage_Sales_Model_Quote $object
     * @return string
     */
    public function getFullCustomerName($object = null)
    {
        $name = '';
        if (is_null($object)) {
            $name = $this->getCustomerName();
        } else {
            $config = Mage::getSingleton('eav/config');

            if ($config->getAttribute('customer', 'prefix')->getIsVisible()
                && ($object->getPrefix() || $object->getCustomerPrefix())
            ) {
                $name .= ($object->getPrefix() ?: $object->getCustomerPrefix()) . ' ';
            }

            $name .= $object->getFirstname() ?: $object->getCustomerFirstname();

            if ($config->getAttribute('customer', 'middlename')->getIsVisible()
                && ($object->getMiddlename() || $object->getCustomerMiddlename())
            ) {
                $name .= ' ' . ($object->getMiddlename() ?: $object->getCustomerMiddlename());
            }

            $name .= ' ' . ($object->getLastname() ?: $object->getCustomerLastname());

            if ($config->getAttribute('customer', 'suffix')->getIsVisible()
                && ($object->getSuffix() || $object->getCustomerSuffix())
            ) {
                $name .= ' ' . ($object->getSuffix() ?: $object->getCustomerSuffix());
            }
        }
        return $name;
    }

    /**
     * Retrieve current customer name
     *
     * @return string
     */
    public function getCustomerName()
    {
        return $this->getCustomer()->getName();
    }

    /**
     * Check customer has address
     *
     * @return bool
     */
    public function customerHasAddresses()
    {
        return count($this->getCustomer()->getAddresses()) > 0;
    }

    /**************************************************************************
     * Customer urls
     */

    /**
     * Retrieve customer login url
     *
     * @return string
     */
    public function getLoginUrl()
    {
        return $this->_getUrl(self::ROUTE_ACCOUNT_LOGIN, $this->getLoginUrlParams());
    }

    /**
     * Retrieve parameters of customer login url
     *
     * @return array
     */
    public function getLoginUrlParams()
    {
        $params = [];

        $referer = $this->_getRequest()->getParam(self::REFERER_QUERY_PARAM_NAME);

        if (!$referer && !Mage::getStoreConfigFlag(self::XML_PATH_CUSTOMER_LOGIN_REDIRECT_TO_DASHBOARD)
            && !Mage::getSingleton('customer/session')->getNoReferer()
        ) {
            $referer = $this->_getRequest()->isGet()
                ? Mage::getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true])
                : $this->getDefaultBeforeAuthUrl();
            $referer = Mage::helper('core')->urlEncode($referer);
        }

        if ($referer) {
            $params = [self::REFERER_QUERY_PARAM_NAME => $referer];
        }

        return $params;
    }

    /**
     * Post-login target for an interrupted request that a redirect cannot replay, i.e. a
     * POST-only action: replayed as a GET it would answer 405 Method Not Allowed.
     *
     * The page that held the form wins over the "redirect to dashboard" setting, as it does
     * for an interrupted GET: the customer logged in to finish that action.
     */
    public function getDefaultBeforeAuthUrl(): string
    {
        $referer = (string) $this->_getRequest()->getServer('HTTP_REFERER');
        if ($referer !== '' && Mage::helper('core/url')->isInternalUrl($referer)) {
            return $referer;
        }

        return $this->getDashboardUrl();
    }

    /**
     * Retrieve customer login POST URL
     *
     * @return string
     */
    public function getLoginPostUrl()
    {
        $params = [];
        if ($this->_getRequest()->getParam(self::REFERER_QUERY_PARAM_NAME)) {
            $params = [
                self::REFERER_QUERY_PARAM_NAME => $this->_getRequest()->getParam(self::REFERER_QUERY_PARAM_NAME),
            ];
        }
        return $this->_getUrl('customer/account/loginPost', $params);
    }

    /**
     * Retrieve customer logout url
     *
     * @return string
     */
    public function getLogoutUrl()
    {
        return $this->_getUrl('customer/account/logout');
    }

    /**
     * Retrieve customer dashboard url
     *
     * @return string
     */
    public function getDashboardUrl()
    {
        return $this->_getUrl('customer/account');
    }

    /**
     * Retrieve customer account page url
     *
     * @return string
     */
    public function getAccountUrl()
    {
        return $this->_getUrl('customer/account');
    }

    /**
     * Retrieve customer register form url
     *
     * @return string
     */
    public function getRegisterUrl()
    {
        return $this->_getUrl('customer/account/create');
    }

    /**
     * Retrieve customer register form post url
     *
     * @return string
     */
    public function getRegisterPostUrl()
    {
        return $this->_getUrl('customer/account/createpost');
    }

    public function getWishlistUrl(): string
    {
        return Mage::getUrl('wishlist', ['_secure' => true]);
    }

    /**
     * Retrieve customer account edit form url
     *
     * @return string
     */
    public function getEditUrl()
    {
        return $this->_getUrl('customer/account/edit');
    }

    /**
     * Retrieve customer edit POST URL
     *
     * @return string
     */
    public function getEditPostUrl()
    {
        return $this->_getUrl('customer/account/editpost');
    }

    /**
     * Retrieve url of forgot password page
     *
     * @return string
     */
    public function getForgotPasswordUrl()
    {
        return $this->_getUrl('customer/account/forgotpassword');
    }

    /**
     * Retrieve magic link login URL with token
     */
    public function getMagicLinkUrl(#[\SensitiveParameter]
        string $token): string
    {
        return $this->_getUrl('customer/account/magiclinklogin', ['token' => $token]);
    }

    /**
     * Check if magic link login is enabled
     */
    public function isMagicLinkEnabled(?int $storeId = null): bool
    {
        return Mage::getStoreConfigFlag('customer/login/magic_link_enabled', $storeId);
    }

    /**
     * Get magic link token expiration period in minutes
     */
    public function getMagicLinkTokenExpiration(): int
    {
        $expiration = (int) Mage::getStoreConfig('customer/login/magic_link_token_expiration');
        return $expiration > 0 ? $expiration : 10; // Default: 10 minutes
    }

    #[\Deprecated(message: 'the limit is the setting system/rate_limit/magic_link_email, which Mage_Customer_Service_Authentication::sendMagicLink() reads', since: '26.11')]
    public function getMagicLinkRateLimitEmail(): int
    {
        return (int) Mage::getStoreConfig(Mage_Customer_Service_Authentication::XML_PATH_MAGIC_LINK_EMAIL_RATE_LIMIT);
    }

    #[\Deprecated(message: 'the limit is the setting system/rate_limit/magic_link_ip, which Mage_Customer_Service_Authentication::sendMagicLink() reads', since: '26.11')]
    public function getMagicLinkRateLimitIp(): int
    {
        return (int) Mage::getStoreConfig(Mage_Customer_Service_Authentication::XML_PATH_MAGIC_LINK_IP_RATE_LIMIT);
    }

    /**
     * Get magic link registration mode
     */
    public function getMagicLinkRegistrationMode(): string
    {
        // If magic link is disabled, always require password regardless of configuration
        if (!$this->isMagicLinkEnabled()) {
            return Mage_Customer_Model_Config_Registrationmode::MODE_REQUIRE_PASSWORD;
        }

        return Mage::getStoreConfig('customer/login/magic_link_registration_mode')
            ?: Mage_Customer_Model_Config_Registrationmode::MODE_REQUIRE_PASSWORD;
    }

    /**
     * Check is confirmation required
     *
     * @return bool
     */
    public function isConfirmationRequired()
    {
        return $this->getCustomer()->isConfirmationRequired();
    }

    /**
     * Retrieve confirmation URL for Email
     *
     * @param string $email
     * @return string
     */
    public function getEmailConfirmationUrl(#[\SensitiveParameter] $email = null)
    {
        return $this->_getUrl('customer/account/confirmation', ['email' => $email]);
    }

    /**
     * Check whether customers registration is allowed
     *
     * @return bool
     */
    public function isRegistrationAllowed()
    {
        $result = new \Maho\DataObject(['is_allowed' => true]);
        Mage::dispatchEvent('customer_registration_is_allowed', ['result' => $result]);
        return $result->getIsAllowed();
    }

    /**
     * Retrieve name prefix dropdown options
     *
     * @param Mage_Core_Model_Store|int|string|null $store
     * @return array|bool
     */
    public function getNamePrefixOptions($store = null)
    {
        return $this->_prepareNamePrefixSuffixOptions(
            Mage::helper('customer/address')->getConfig('prefix_options', $store),
        );
    }

    /**
     * Retrieve name suffix dropdown options
     *
     * @param Mage_Core_Model_Store|int|string|null $store
     * @return array|bool
     */
    public function getNameSuffixOptions($store = null)
    {
        return $this->_prepareNamePrefixSuffixOptions(
            Mage::helper('customer/address')->getConfig('suffix_options', $store),
        );
    }

    /**
     * Unserialize and clear name prefix or suffix options
     *
     * @param string $options
     * @return array|bool
     */
    protected function _prepareNamePrefixSuffixOptions($options)
    {
        $options = trim($options);
        if (empty($options)) {
            return false;
        }
        $result = [];
        $options = explode(';', $options);
        foreach ($options as $value) {
            $value = $this->escapeHtml(trim($value));
            $result[$value] = $value;
        }
        return $result;
    }

    /**
     * Generate unique token for reset password confirmation link
     *
     * @return string
     */
    public function generateResetPasswordLinkToken()
    {
        return Mage::helper('core')->uniqHash();
    }

    /**
     * Generate unique token based on customer Id for reset password confirmation link
     *
     * @param int $customerId
     * @return string
     */
    public function generateResetPasswordLinkCustomerId($customerId)
    {
        return Mage::helper('core')->uniqHash();
    }

    /**
     * Return the value that the store keeps in place of a reset password link token.
     *
     * The store keeps only the hash, so a token that somebody reads from the database cannot reset a password.
     * The magic login link uses the same token and the same hash.
     */
    public function hashResetPasswordLinkToken(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Return whether $value is the hash of a reset password link token.
     *
     * A token that the store kept before it kept the hash is not a hash, and it is no longer valid.
     */
    public function isResetPasswordLinkTokenHash(mixed $value): bool
    {
        return is_string($value) && strlen($value) === 64 && ctype_xdigit($value);
    }

    /**
     * Return the codes of the customer attributes that hold a token or a secret of the account. An export never
     * writes them and never filters on them.
     *
     * The reset password token and the confirmation key let the reader of the file take over the account. The 2FA
     * secret is encrypted with the key of this store. The customer import accepts none of them.
     *
     * @return string[]
     */
    public function getAccountTokenAttributeCodes(): array
    {
        return ['rp_token', 'rp_token_created_at', 'rp_customer_id', 'confirmation', 'twofa_secret'];
    }

    /**
     * Return the codes of the customer attributes that hold a credential. An API read never returns them and never
     * filters on them.
     *
     * The confirmation key is not in the list: an API read returns only whether the confirmation is pending, see
     * prepareApiConfirmationForRead().
     *
     * @return string[]
     */
    public function getApiSecretAttributeCodes(): array
    {
        return ['password_hash', 'rp_token', 'rp_token_created_at', 'rp_customer_id', 'twofa_secret'];
    }

    /**
     * Check whether an API collection filter can apply to a customer attribute.
     *
     * A filter on a secret attribute lets the caller find its value one condition at a time. So a secret attribute
     * accepts no filter, and "confirmation" accepts only a null or notnull condition.
     *
     * @param string[] $attributeCodes lower-case codes of the filtered field
     */
    public function isApiFilterAllowed(array $attributeCodes, mixed $condition): bool
    {
        if (array_intersect($attributeCodes, $this->getApiSecretAttributeCodes()) !== []) {
            return false;
        }

        if (in_array('confirmation', $attributeCodes, true)) {
            return is_array($condition)
                && count($condition) === 1
                && in_array(key($condition), ['null', 'notnull'], true);
        }

        return true;
    }

    /**
     * Return whether the confirmation is pending. The key itself lets the holder confirm the account and log in as
     * the customer, so an API read never returns it.
     */
    public function prepareApiConfirmationForRead(mixed $confirmation): bool
    {
        return (bool) $confirmation;
    }

    /**
     * Return the confirmation value to save for a value that a client wrote through the API.
     *
     * An API read returns whether the confirmation is pending, so a written value is that status and never becomes
     * the key. A pending status keeps the key of the customer, or creates one. A confirmed status clears it. A value
     * that is not a boolean, such as a key, means pending.
     */
    public function prepareApiConfirmationForWrite(Mage_Customer_Model_Customer $customer, mixed $value): ?string
    {
        $isPending = is_bool($value)
            ? $value
            : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        if (!$isPending) {
            return null;
        }

        $key = (string) $customer->getConfirmation();
        return $key !== '' ? $key : $customer->getRandomConfirmationKey();
    }

    /**
     * Retrieve customer reset password link expiration period in days
     *
     * @return int
     */
    public function getResetPasswordLinkExpirationPeriod()
    {
        return (int) Mage::getConfig()->getNode(self::XML_PATH_CUSTOMER_RESET_PASSWORD_LINK_EXPIRATION_PERIOD);
    }

    /**
     * Retrieve is require admin password on customer password change
     *
     * @return bool
     */
    public function getIsRequireAdminUserToChangeUserPassword()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_CUSTOMER_REQUIRE_ADMIN_USER_TO_CHANGE_USER_PASSWORD);
    }

    /**
     * Get default customer group id
     *
     * @param Mage_Core_Model_Store|string|int $store
     * @return int
     */
    public function getDefaultCustomerGroupId($store = null)
    {
        return Mage::getStoreConfigAsInt(Mage_Customer_Model_Group::XML_PATH_DEFAULT_ID, $store);
    }

    /**
     * Return the attribute set of a customer group for the customer or customer_address entity type.
     * A group without a set uses the default set of the entity type.
     */
    public function getGroupAttributeSetId(int $groupId, string $entityTypeCode): int
    {
        try {
            /** @var Mage_Customer_Service_Group $service */
            $service = Mage::getService('customer/group');
            $group = $service->getById($groupId);
        } catch (Mage_Core_Exception_NoSuchEntity) {
            $group = Mage::getModel('customer/group');
        }
        $setId = match ($entityTypeCode) {
            'customer' => $group->getCustomerAttributeSetId(),
            'customer_address' => $group->getCustomerAddressAttributeSetId(),
            default => null,
        };
        return $setId ?: (int) Mage::getSingleton('eav/config')->getEntityType($entityTypeCode)->getDefaultAttributeSetId();
    }

    /**
     * Return how the store limits the requests for a password reset email: a FLOW_* constant of
     * Mage_Customer_Model_Config_Forgotpassword.
     */
    public function getCustomerForgotPasswordFlowSecure(): int
    {
        return Mage::getStoreConfigAsInt(self::XML_PATH_CUSTOMER_FORGOT_PASSWORD_FLOW_SECURE);
    }

    /**
     * Return how many password reset emails one email address can ask for in 24 hours.
     */
    public function getCustomerForgotPasswordEmailTimes(): int
    {
        return Mage::getStoreConfigAsInt(self::XML_PATH_CUSTOMER_FORGOT_PASSWORD_EMAIL_TIMES);
    }

    /**
     * Return how many password reset emails one IP address can ask for in one hour.
     */
    public function getCustomerForgotPasswordIpTimes(): int
    {
        return Mage::getStoreConfigAsInt(self::XML_PATH_CUSTOMER_FORGOT_PASSWORD_IP_TIMES);
    }

    /**
     * Retrieve customer group ID based on his VAT number
     *
     * @param string $customerCountryCode
     * @param \Maho\DataObject $vatValidationResult
     * @param Mage_Core_Model_Store|string|int $store
     * @return null|int
     */
    public function getCustomerGroupIdBasedOnVatNumber($customerCountryCode, $vatValidationResult, $store = null)
    {
        $groupId = null;

        $vatClass = $this->getCustomerVatClass($customerCountryCode, $vatValidationResult, $store);

        $vatClassToGroupXmlPathMap = [
            self::VAT_CLASS_DOMESTIC => self::XML_PATH_CUSTOMER_VIV_DOMESTIC_GROUP,
            self::VAT_CLASS_INTRA_UNION => self::XML_PATH_CUSTOMER_VIV_INTRA_UNION_GROUP,
            self::VAT_CLASS_INVALID => self::XML_PATH_CUSTOMER_VIV_INVALID_GROUP,
            self::VAT_CLASS_ERROR => self::XML_PATH_CUSTOMER_VIV_ERROR_GROUP,
        ];

        if (isset($vatClassToGroupXmlPathMap[$vatClass])) {
            $groupId = Mage::getStoreConfigAsInt($vatClassToGroupXmlPathMap[$vatClass], $store);
        }

        return $groupId;
    }

    /**
     * Validate a VAT number with format pre-check, caching, and VIES service call
     *
     * @param string $countryCode
     * @param string $vatNumber
     * @param string $requesterCountryCode
     * @param string $requesterVatNumber
     *
     * @return \Maho\DataObject
     */
    public function checkVatNumber($countryCode, $vatNumber, $requesterCountryCode = '', $requesterVatNumber = '')
    {
        $vatCountryCode = $this->_getCountryCodeForVatNumber($countryCode);
        $normalizedVat = $this->normalizeVatNumber($vatNumber);

        $vatNumberWithoutPrefix = $normalizedVat;
        if (str_starts_with($normalizedVat, $vatCountryCode)) {
            $vatNumberWithoutPrefix = substr($normalizedVat, strlen($vatCountryCode));
        }

        // Check if country is supported
        if (!$this->hasVatFormatPattern($countryCode)) {
            return new \Maho\DataObject([
                'is_valid' => false,
                'request_success' => false,
                'country_supported' => false,
            ]);
        }

        // Check format
        $formatResult = $this->validateVatFormat($countryCode, $vatNumber);
        if (!$formatResult['valid']) {
            return new \Maho\DataObject([
                'is_valid' => false,
                'request_success' => true,
                'request_date' => Mage::app()->getLocale()->nowUtc(),
                'request_identifier' => '',
                'format_valid' => false,
                'format_only' => true,
                'cached' => false,
                'message' => $formatResult['message'],
            ]);
        }

        // For non-VIES countries, return format-only validation
        if (!$this->isViesCountry($countryCode)) {
            return new \Maho\DataObject([
                'is_valid' => true,
                'request_success' => true,
                'request_date' => Mage::app()->getLocale()->nowUtc(),
                'request_identifier' => '',
                'format_valid' => true,
                'format_only' => true,
                'cached' => false,
                'message' => $this->__('VAT number format is valid. VIES validation is not available for this country.'),
            ]);
        }

        // Check cache
        $cacheKey = 'vat_validation_' . md5($vatCountryCode . '_' . $vatNumberWithoutPrefix);
        $cachedResult = Mage::app()->getCache()->load($cacheKey);

        if ($cachedResult !== false) {
            $result = new \Maho\DataObject(Mage::helper('core')->jsonDecode($cachedResult));
            $result->setCached(true);
            return $result;
        }

        // Call VIES service
        try {
            $viesResult = $this->_callViesService(
                $vatCountryCode,
                $vatNumberWithoutPrefix,
                $requesterCountryCode,
                $requesterVatNumber,
            );

            $result = new \Maho\DataObject([
                'is_valid' => (bool) $viesResult->getIsValid(),
                'request_success' => (bool) $viesResult->getRequestSuccess(),
                'request_date' => $viesResult->getRequestDate() ?: Mage::app()->getLocale()->nowUtc(),
                'request_identifier' => $viesResult->getRequestIdentifier() ?: '',
                'format_valid' => true,
                'format_only' => false,
                'cached' => false,
                'message' => $viesResult->getIsValid()
                    ? $this->__('VAT number is valid.')
                    : $this->__('VAT number is not valid.'),
            ]);

            // Cache the result
            $cacheLifetime = (int) Mage::getStoreConfig(self::XML_PATH_VAT_CACHE_LIFETIME);
            $cacheLifetime = $cacheLifetime > 0 ? $cacheLifetime * 3600 : self::VAT_DEFAULT_CACHE_LIFETIME;

            Mage::app()->getCache()->save(
                Mage::helper('core')->jsonEncode($result->getData()),
                $cacheKey,
                [self::VAT_CACHE_TAG],
                $cacheLifetime,
            );

            return $result;
        } catch (Exception $e) {
            Mage::log('VIES validation error: ' . $e->getMessage(), Mage::LOG_ERROR);

            // Offline fallback
            if (Mage::getStoreConfigFlag(self::XML_PATH_VAT_OFFLINE_FALLBACK)) {
                return new \Maho\DataObject([
                    'is_valid' => true,
                    'request_success' => false,
                    'request_date' => Mage::app()->getLocale()->nowUtc(),
                    'request_identifier' => '',
                    'format_valid' => true,
                    'format_only' => true,
                    'cached' => false,
                    'message' => $this->__('VIES service is unavailable. VAT format is valid.'),
                ]);
            }

            return new \Maho\DataObject([
                'is_valid' => false,
                'request_success' => false,
                'request_date' => Mage::app()->getLocale()->nowUtc(),
                'request_identifier' => '',
                'format_valid' => true,
                'format_only' => false,
                'cached' => false,
                'message' => $this->__('Unable to validate VAT number. Please try again later.'),
            ]);
        }
    }

    /**
     * Send raw SOAP request to VIES validation service
     */
    protected function _callViesService(
        string $countryCode,
        string $vatNumber,
        string $requesterCountryCode = '',
        string $requesterVatNumber = '',
    ): \Maho\DataObject {
        $gatewayResponse = new \Maho\DataObject([
            'is_valid' => false,
            'request_date' => '',
            'request_identifier' => '',
            'request_success' => false,
        ]);

        if (!extension_loaded('soap')) {
            Mage::logException(Mage::exception(
                'Mage_Core',
                Mage::helper('core')->__('PHP SOAP extension is required.'),
            ));
            return $gatewayResponse;
        }

        if (!$this->canCheckVatNumber($countryCode, $vatNumber, $requesterCountryCode, $requesterVatNumber)) {
            return $gatewayResponse;
        }

        $requesterCountryCodeForVatNumber = $this->_getCountryCodeForVatNumber($requesterCountryCode);

        $soapClient = $this->_createVatNumberValidationSoapClient();

        $requestParams = [];
        $requestParams['countryCode'] = $countryCode;
        $requestParams['vatNumber'] = str_replace([' ', '-'], ['', ''], $vatNumber);
        $requestParams['requesterCountryCode'] = $requesterCountryCodeForVatNumber;
        $requestParams['requesterVatNumber'] = str_replace([' ', '-'], ['', ''], $requesterVatNumber);

        // Send request to service
        $result = $soapClient->checkVatApprox($requestParams);

        $gatewayResponse->setIsValid((bool) $result->valid);
        $gatewayResponse->setRequestDate((string) $result->requestDate);
        $gatewayResponse->setRequestIdentifier((string) $result->requestIdentifier);
        $gatewayResponse->setRequestSuccess(true);

        return $gatewayResponse;
    }

    /**
     * Check if parameters are valid to send to VAT validation service
     *
     * @param string $countryCode
     * @param string $vatNumber
     * @param string $requesterCountryCode
     * @param string $requesterVatNumber
     *
     * @return bool
     */
    public function canCheckVatNumber($countryCode, $vatNumber, $requesterCountryCode, $requesterVatNumber)
    {
        $result = true;
        /** @var Mage_Core_Helper_Data $coreHelper */
        $coreHelper = Mage::helper('core');

        if (!is_string($countryCode)
            || !is_string($vatNumber)
            || !is_string($requesterCountryCode)
            || !is_string($requesterVatNumber)
            || empty($countryCode)
            || !$coreHelper->isCountryInEU($countryCode)
            || empty($vatNumber)
            || (empty($requesterCountryCode) && !empty($requesterVatNumber))
            || (!empty($requesterCountryCode) && empty($requesterVatNumber))
            || (!empty($requesterCountryCode) && !$coreHelper->isCountryInEU($requesterCountryCode))
        ) {
            $result = false;
        }

        return $result;
    }

    /**
     * Get VAT class
     *
     * @param string $customerCountryCode
     * @param \Maho\DataObject $vatValidationResult
     * @param Mage_Core_Model_Store|string|int|null $store
     * @return null|string
     */
    public function getCustomerVatClass($customerCountryCode, $vatValidationResult, $store = null)
    {
        $isVatNumberValid = $vatValidationResult->getIsValid();

        if (is_string($customerCountryCode)
            && !empty($customerCountryCode)
            && $customerCountryCode === Mage::helper('core')->getMerchantCountryCode($store)
            && $isVatNumberValid
        ) {
            $vatClass = self::VAT_CLASS_DOMESTIC;
        } elseif ($isVatNumberValid) {
            $vatClass = self::VAT_CLASS_INTRA_UNION;
        } else {
            $vatClass = self::VAT_CLASS_INVALID;
        }

        if (!$vatValidationResult->getRequestSuccess()) {
            $vatClass = self::VAT_CLASS_ERROR;
        }

        return $vatClass;
    }

    /**
     * Get validation message that will be displayed to user by VAT validation result object
     *
     * @param Mage_Customer_Model_Address $customerAddress
     * @param bool $customerGroupAutoAssignDisabled
     * @param \Maho\DataObject $validationResult
     * @return \Maho\DataObject
     */
    public function getVatValidationUserMessage($customerAddress, $customerGroupAutoAssignDisabled, $validationResult)
    {
        $isError = true;
        $customerVatClass = $this->getCustomerVatClass($customerAddress->getCountryId(), $validationResult);
        $groupAutoAssignDisabled = Mage::getStoreConfigFlag(self::XML_PATH_CUSTOMER_VIV_GROUP_AUTO_ASSIGN);

        $willChargeTaxMessage    = $this->__('You will be charged tax.');
        $willNotChargeTaxMessage = $this->__('You will not be charged tax.');

        if ($validationResult->getIsValid()) {
            $message = $this->__('Your VAT ID was successfully validated.');
            $isError = false;

            if (!$groupAutoAssignDisabled && !$customerGroupAutoAssignDisabled) {
                $message .= ' ' . ($customerVatClass == self::VAT_CLASS_DOMESTIC
                    ? $willChargeTaxMessage
                    : $willNotChargeTaxMessage);
            }
        } elseif ($validationResult->getRequestSuccess()) {
            $message = sprintf(
                $this->__('The VAT ID entered (%s) is not a valid VAT ID.') . ' ',
                $this->escapeHtml($customerAddress->getVatId()),
            );
            if (!$groupAutoAssignDisabled && !$customerGroupAutoAssignDisabled) {
                $message .= $willChargeTaxMessage;
            }
        } else {
            $contactUsMessage = sprintf(
                $this->__('If you believe this is an error, please contact us at %s'),
                Mage::getStoreConfig(self::XML_PATH_SUPPORT_EMAIL),
            );

            $message = $this->__('Your Tax ID cannot be validated.') . ' '
                . (!$groupAutoAssignDisabled && !$customerGroupAutoAssignDisabled
                    ? $willChargeTaxMessage . ' ' : '')
                . $contactUsMessage;
        }

        $validationMessageEnvelope = new \Maho\DataObject();
        $validationMessageEnvelope->setMessage($message);
        $validationMessageEnvelope->setIsError($isError);

        return $validationMessageEnvelope;
    }

    /**
     * Get customer password creation timestamp or customer account creation timestamp
     *
     * @param int $customerId
     * @return int
     */
    public function getPasswordTimestamp($customerId)
    {
        return Mage::getResourceModel('customer/customer')->getPasswordTimestamp($customerId);
    }

    /**
     * Create SOAP client based on VAT validation service WSDL
     *
     * @param bool $trace
     * @return SoapClient
     */
    protected function _createVatNumberValidationSoapClient($trace = false)
    {
        return new SoapClient(self::VAT_VALIDATION_WSDL_URL, ['trace' => $trace]);
    }

    /**
     * Returns the country code used in VAT number which can be different from the ISO-2 country code.
     */
    protected function _getCountryCodeForVatNumber(string $countryCode): string
    {
        // Greece uses a different code for VAT validation than its ISO-2 country code.
        // See: https://en.wikipedia.org/wiki/VAT_identification_number#European_Union_VAT_identification_numbers

        return $countryCode === 'GR' ? 'EL' : $countryCode;
    }

    /**
     * Check if customer is eligible for guest order association
     */
    public function isCustomerEligibleForGuestOrderAssociation(?Mage_Customer_Model_Customer $customer = null, ?int $storeId = null): bool
    {
        if (!$customer) {
            $customer = Mage::getSingleton('customer/session')->getCustomer();
        }

        if (!$customer || !$customer->getId()) {
            return false;
        }

        $storeId ??= Mage::app()->getStore()->getId();

        // Check if email confirmation is required for this store
        $requireEmailConfirmation = Mage::getStoreConfigFlag('customer/create_account/confirm', $storeId);

        // If confirmation is not required, customer is eligible
        if (!$requireEmailConfirmation) {
            return true;
        }

        // If confirmation is required, check if customer is confirmed
        // Customer is confirmed when confirmation field is null
        return !$customer->getConfirmation();
    }

    /**
     * Check if real-time VAT validation is enabled
     */
    public function isVatValidationEnabled(): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_VAT_VALIDATION_ENABLED);
    }

    /**
     * Normalize VAT number by removing spaces, dashes, and converting to uppercase
     */
    protected function normalizeVatNumber(string $vatNumber): string
    {
        return strtoupper(preg_replace('/[\s\-\.]/', '', $vatNumber));
    }

    /**
     * Check if a country supports VIES validation
     */
    public function isViesCountry(string $countryCode): bool
    {
        $vatCountryCode = $this->_getCountryCodeForVatNumber($countryCode);
        return in_array($vatCountryCode, $this->_viesCountries, true);
    }

    /**
     * Check if we have a format pattern for the country
     */
    protected function hasVatFormatPattern(string $countryCode): bool
    {
        $vatCountryCode = $this->_getCountryCodeForVatNumber($countryCode);
        return isset($this->_vatPatterns[$vatCountryCode]);
    }

    /**
     * Validate VAT number format using regex
     *
     * @return array{valid: bool, message: string}
     */
    protected function validateVatFormat(string $countryCode, string $vatNumber): array
    {
        $vatCountryCode = $this->_getCountryCodeForVatNumber($countryCode);
        $normalizedVat = $this->normalizeVatNumber($vatNumber);

        if (!str_starts_with($normalizedVat, $vatCountryCode)) {
            $normalizedVat = $vatCountryCode . $normalizedVat;
        }

        $pattern = $this->_vatPatterns[$vatCountryCode] ?? null;
        if ($pattern === null) {
            return [
                'valid' => false,
                'message' => $this->__('VAT validation is not available for this country.'),
            ];
        }

        if (preg_match($pattern, $normalizedVat)) {
            return [
                'valid' => true,
                'message' => $this->__('VAT number format is valid.'),
            ];
        }

        return [
            'valid' => false,
            'message' => $this->__('Invalid VAT number format for %s.', Mage::getModel('directory/country')->loadByCode($countryCode)->getName()),
        ];
    }

}
