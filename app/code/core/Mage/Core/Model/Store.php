<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @method Mage_Core_Model_Resource_Store _getResource()
 * @method Mage_Core_Model_Resource_Store getResource()
 * @method Mage_Core_Model_Resource_Store_Collection getCollection()
 * @method Mage_Core_Model_Resource_Store_Collection getResourceCollection()
 */
class Mage_Core_Model_Store extends Mage_Core_Model_Abstract
{
    public const string ENTITY = 'core_store';

    /**
     * Configuration paths
     */
    public const string XML_PATH_STORE_STORE_NAME          = 'general/store_information/name';
    public const string XML_PATH_STORE_STORE_PHONE         = 'general/store_information/phone';
    public const string XML_PATH_STORE_STORE_HOURS         = 'general/store_information/hours';
    public const string XML_PATH_STORE_IN_URL              = 'web/url/use_store';
    public const string XML_PATH_UNSECURE_BASE_URL         = 'web/unsecure/base_url';
    public const string XML_PATH_UNSECURE_BASE_JS_URL      = 'web/unsecure/base_js_url';
    public const string XML_PATH_UNSECURE_BASE_LINK_URL    = 'web/unsecure/base_link_url';
    public const string XML_PATH_UNSECURE_BASE_MEDIA_URL   = 'web/unsecure/base_media_url';
    public const string XML_PATH_UNSECURE_BASE_SKIN_URL    = 'web/unsecure/base_skin_url';
    public const string XML_PATH_SECURE_BASE_URL           = 'web/secure/base_url';
    public const string XML_PATH_SECURE_BASE_JS_URL        = 'web/secure/base_js_url';
    public const string XML_PATH_SECURE_BASE_LINK_URL      = 'web/secure/base_link_url';
    public const string XML_PATH_SECURE_BASE_MEDIA_URL     = 'web/secure/base_media_url';
    public const string XML_PATH_SECURE_BASE_SKIN_URL      = 'web/secure/base_skin_url';
    public const string XML_PATH_SECURE_IN_FRONTEND        = 'web/secure/use_in_frontend';
    public const string XML_PATH_SECURE_IN_ADMINHTML       = 'web/secure/use_in_adminhtml';
    public const string XML_PATH_OFFLOADER_HEADER          = 'web/secure/offloader_header';
    public const string XML_PATH_PRICE_SCOPE               = 'catalog/price/scope';

    /**
     * Price scope constants
     */
    public const int PRICE_SCOPE_GLOBAL              = 0;
    public const int PRICE_SCOPE_WEBSITE             = 1;

    /**
     * Possible URL types
     */
    public const string URL_TYPE_LINK                   = 'link';
    public const string URL_TYPE_DIRECT_LINK            = 'direct_link';
    public const string URL_TYPE_WEB                    = 'web';
    public const string URL_TYPE_SKIN                   = 'skin';
    public const string URL_TYPE_JS                     = 'js';
    public const string URL_TYPE_MEDIA                  = 'media';

    /**
     * Code constants
     */
    public const string DEFAULT_CODE                    = 'default';
    public const string ADMIN_CODE                      = 'admin';

    /** A store view code: letters (a-z), digits (0-9), underscores and dashes, starting with a letter. */
    public const string CODE_PATTERN                    = '/^[a-z]+[a-z0-9_\-]*$/';

    public const string CACHE_TAG                       = 'store';

    public const string COOKIE_NAME                     = 'store';

    /**
     * Cookie currency key
     */
    #[\Deprecated(message: 'No currency cookie is written or read any more. Kept so a module referencing the constant does not fatal.')]
    public const string COOKIE_CURRENCY                 = 'currency';

    /**
     * Script name, which returns all the images
     */
    public const string MEDIA_REWRITE_SCRIPT            = 'get.php/';

    /**
     * Cache flag
     *
     * @var string|bool|list<string>
     */
    #[\Override]
    protected string|bool|array $_cacheTag    = true;

    /**
     * Event prefix for model events
     */
    #[\Override]
    protected string $_eventPrefix = 'store';

    #[\Override]
    protected string $_eventObject = 'store';

    /**
     * Price filter
     */
    protected Mage_Directory_Model_Currency_Filter|\Maho\Filter\Sprintf|null $_priceFilter = null;

    /**
     * Website model
     */
    protected ?Mage_Core_Model_Website $_website = null;

    /**
     * Group model
     */
    protected ?Mage_Core_Model_Store_Group $_group = null;

    /**
     * Store configuration cache
     *
     * @var array<string, mixed>|null the configuration values, by configuration path
     */
    protected ?array $_configCache = null;

    /**
     * Config paths that this store read, whose value is or contains a value with an encrypted backend model.
     * The cache keeps these values decrypted.
     *
     * @var array<string, true>
     */
    protected array $encryptedConfigPaths = [];

    /**
     * Base nodes of store configuration cache
     *
     * @var list<string>
     */
    protected array $_configCacheBaseNodes = [];

    /**
     * Directory cache
     *
     * @var array<string, string>
     */
    protected array $_dirCache = [];

    /**
     * URL cache
     *
     * @var array<string, string>
     */
    protected array $_urlCache = [];

    /**
     * Base URL cache
     *
     * @var array<string, string>
     */
    protected array $_baseUrlCache = [];

    /**
     * Session entity
     */
    protected ?Mage_Core_Model_Session $_session = null;

    private bool $keepBaseUrlPlaceholder = false;

    /**
     * Flag that shows that backend URLs are secure
     */
    protected ?bool $_isAdminSecure = null;

    /**
     * Flag that shows that frontend URLs are secure
     */
    protected ?bool $_isFrontSecure = null;

    /**
     * Store frontend name
     */
    protected ?string $_frontendName = null;

    /**
     * Readonly flag
     */
    private bool $_isReadOnly = false;

    /**
     * Initialize object
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/store');
        $this->_configCacheBaseNodes = [
            self::XML_PATH_PRICE_SCOPE,
            self::XML_PATH_SECURE_BASE_URL,
            self::XML_PATH_SECURE_IN_ADMINHTML,
            self::XML_PATH_SECURE_IN_FRONTEND,
            self::XML_PATH_STORE_IN_URL,
            self::XML_PATH_UNSECURE_BASE_URL,
            self::XML_PATH_UNSECURE_BASE_LINK_URL,
            self::XML_PATH_SECURE_BASE_LINK_URL,
            'general/locale/code',
            // The language switcher builds a URL of each store view
            'web/url/trailing_slash_behavior',
            // Each session start reads the lifetimes of every store view
            Mage_Core_Model_Session_Abstract::XML_PATH_COOKIE_LIFETIME,
            Mage_Core_Model_Session_Abstract::XML_PATH_REMEMBER_ENABLED,
            Mage_Core_Model_Session_Abstract::XML_PATH_REMEMBER_LIFETIME,
            Mage_Core_Model_Session_Abstract::XML_PATH_ADMIN_LIFETIME,
        ];
    }

    /**
     * Retrieve store session object
     */
    protected function _getSession(): Mage_Core_Model_Session
    {
        if (!$this->_session) {
            $this->_session = Mage::getModel('core/session');
            $this->_session->init('store_' . $this->getCode());
        }
        return $this->_session;
    }

    #[\Override]
    public function load(int|string|null $id, ?string $field = null): static
    {
        if (is_string($id) && !is_numeric($id) && is_null($field)) {
            $this->_getResource()->load($this, $id, 'code');
            return $this;
        }
        return parent::load($id, $field);
    }

    /**
     * Loading store configuration data
     */
    public function loadConfig(string $code): static
    {
        if (is_numeric($code)) {
            foreach (Mage::getConfig()->getNode()->stores->children() as $storeCode => $store) {
                if ((int) $store->system->store->id == $code) {
                    $code = $storeCode;
                    break;
                }
            }
        } else {
            $store = Mage::getConfig()->getNode()->stores->{$code};
        }
        if (!empty($store)) {
            $this->setCode($code);
            $id = (int) $store->system->store->id;
            $this->setId($id)->setStoreId($id);
            $this->setWebsiteId((int) $store->system->website->id);
        }
        return $this;
    }

    /**
     * Retrieve Store code
     */
    public function getCode(): ?string
    {
        $value = $this->_getData('code');
        return $value === null ? null : (string) $value;
    }

    /**
     * Retrieve store configuration data
     *
     * @return  string|null|array<mixed>
     */
    public function getConfig(string $path): array|false|string|null
    {
        if (isset($this->_configCache[$path]) && !$this->isConfigValueHidden((string) $path)) {
            return $this->_configCache[$path];
        }

        $config = Mage::getConfig();

        $fullPath = 'stores/' . $this->getCode() . '/' . $path;
        $data = $config->getNode($fullPath);
        if (!$data && !Mage::isInstalled()) {
            $data = $config->getNode('default/' . $path);
        }
        if (!$data) {
            return null;
        }
        return $this->_processConfigValue($fullPath, $path, $data);
    }

    /**
     * Get the basic configuration nodes for this store view
     *
     * @return array<string, mixed> the configuration values, by configuration path
     */
    public function getConfigCache(): array
    {
        $data = [];

        // All hosts share these values, so {{base_url}} stays until setConfigCache()
        $this->_configCache = [];
        $this->keepBaseUrlPlaceholder = true;
        foreach ($this->_configCacheBaseNodes as $node) {
            $data[$node] = $this->getConfig($node);
        }
        $this->keepBaseUrlPlaceholder = false;
        $this->_configCache = [];

        return $data;
    }

    /**
     * Sets the internal configuration cache for this store view
     *
     * @param array<string, mixed> $data
     */
    public function setConfigCache(array $data): static
    {
        $this->_configCache = array_map(
            fn(mixed $value): mixed => is_string($value) && str_contains($value, '{{base_url}}')
                ? Mage::getConfig()->substDistroServerVars($value)
                : $value,
            $data,
        );
        return $this;
    }

    /**
     * Set config value for CURRENT model
     *
     * This value don't save in config
     */
    public function setConfig(string $path, string|int|float|false|null $value): static
    {
        if (isset($this->_configCache[$path])) {
            $this->_configCache[$path] = is_int($value) || is_float($value) ? (string) $value : $value;
        }
        $fullPath = 'stores/' . $this->getCode() . '/' . $path;
        Mage::getConfig()->setNode($fullPath, $value);

        return $this;
    }

    /**
     * Set website model
     */
    public function setWebsite(Mage_Core_Model_Website $website): void
    {
        $this->_website = $website;
    }

    /**
     * Retrieve store website
     */
    public function getWebsite(): ?Mage_Core_Model_Website
    {
        $this->_website ??= Mage::app()->getWebsite($this->getWebsiteId());
        return $this->_website;
    }

    /**
     * @return array<string, mixed>|string|false An array of the child values for a node with children. False when a
     *     serialized value is not valid.
     */
    protected function _processConfigValue(string $fullPath, string $path, \Maho\Simplexml\Element $node): array|string|false
    {
        $isHidden = $this->isConfigValueHidden($path);
        if (isset($this->_configCache[$path]) && !$isHidden) {
            return $this->_configCache[$path];
        }

        // While a template expression runs, decrypt() returns an empty string, so do not cache what this call reads
        $isCacheable = !\Maho\Filter\Template::isProcessingVariable();
        if ($node->hasChildren()) {
            $aValue = [];
            foreach ($node->children() as $k => $v) {
                $childPath = $path . '/' . $k;
                $aValue[$k] = $this->_processConfigValue($fullPath . '/' . $k, $childPath, $v);
                if (isset($this->encryptedConfigPaths[$childPath])) {
                    $this->encryptedConfigPaths[$path] = true;
                }
            }
            if ($isCacheable) {
                $this->_configCache[$path] = $aValue;
            }
            return $aValue;
        }

        if ($isHidden) {
            return '';
        }

        $sValue = (string) $node;
        if (!empty($node['backend_model']) && !empty($sValue)) {
            $backendModel = (string) $node['backend_model'];
            if (self::isEncryptedBackendModel($backendModel)) {
                $this->encryptedConfigPaths[$path] = true;
                if (!$isCacheable) {
                    return '';
                }
            }
            /** @var Mage_Core_Model_Config_Data $backend */
            $backend = Mage::getModel($backendModel);
            $backend->setPath($path)->setValue($sValue)->afterLoad();
            $sValue = $backend->getValue();
        }

        if (is_string($sValue) && str_contains($sValue, '{{')) {
            if (str_contains($sValue, '{{unsecure_base_url}}')) {
                $unsecureBaseUrl = $this->getConfig(self::XML_PATH_UNSECURE_BASE_URL);
                $sValue = str_replace('{{unsecure_base_url}}', $unsecureBaseUrl, $sValue);
            } elseif (str_contains($sValue, '{{secure_base_url}}')) {
                $secureBaseUrl = $this->getConfig(self::XML_PATH_SECURE_BASE_URL);
                $sValue = str_replace('{{secure_base_url}}', $secureBaseUrl, $sValue);
            } elseif (!$this->keepBaseUrlPlaceholder && str_contains($sValue, '{{base_url}}')) {
                $sValue = Mage::getConfig()->substDistroServerVars($sValue);
            }
        }

        if ($isCacheable) {
            $this->_configCache[$path] = $sValue;
        }

        return $sValue;
    }

    /**
     * Return true when a template filter evaluates an expression and the value of $path is or contains a secret.
     *
     * An admin role that can edit a template cannot always see the configuration, and a template has no use
     * for a secret. So a secret reads as empty, through any method that the template calls. A path that is
     * not plain, such as a path with a `node@attribute=value` selector, is a secret too.
     */
    protected function isConfigValueHidden(string $path): bool
    {
        if (!\Maho\Filter\Template::isProcessingVariable()) {
            return false;
        }

        return isset($this->encryptedConfigPaths[$path])
            || Mage::getSingleton('adminhtml/email_pathValidator')->isValid($path);
    }

    /**
     * Return true when the backend model $backendModel, an alias or a class name, stores the value encrypted.
     */
    public static function isEncryptedBackendModel(string $backendModel): bool
    {
        return is_a(
            Mage::getConfig()->getModelClassName($backendModel),
            Mage_Adminhtml_Model_System_Config_Backend_Encrypted::class,
            true,
        );
    }

    public function getDefaultBasePath(): string
    {
        if (!isset($_SERVER['SCRIPT_NAME'])) {
            return '/';
        }
        return rtrim(Mage::app()->getRequest()->getBasePath() . '/') . '/';
    }

    /**
     * Retrieve url using store configuration specific
     *
     * @param array<string, mixed> $params
     */
    public function getUrl(?string $route = '', array $params = []): string
    {
        /** @var Mage_Core_Model_Url $url */
        $url = Mage::getModel('core/url')
            ->setStore($this);
        if (Mage::app()->getStore()->getId() != $this->getId()) {
            $params['_store_to_url'] = true;
        }

        return $url->getUrl($route, $params);
    }

    /**
     * @param self::URL_TYPE_* $type
     */
    public function getBaseUrl(string $type = self::URL_TYPE_LINK, ?bool $secure = null): string
    {
        $cacheKey = $type . '/' . (is_null($secure) ? 'null' : ($secure ? 'true' : 'false'));
        if (!isset($this->_baseUrlCache[$cacheKey])) {
            switch ($type) {
                case self::URL_TYPE_WEB:
                    $secure = is_null($secure) ? Mage::app()->isCurrentlySecure() : (bool) $secure;
                    $url = $this->getConfig('web/' . ($secure ? 'secure' : 'unsecure') . '/base_url');
                    break;

                case self::URL_TYPE_LINK:
                    $secure = (bool) $secure;
                    $url = $this->getConfig('web/' . ($secure ? 'secure' : 'unsecure') . '/base_link_url');
                    $url = $this->_updatePathUseStoreView($url);
                    break;

                case self::URL_TYPE_DIRECT_LINK:
                    $secure = (bool) $secure;
                    $url = $this->getConfig('web/' . ($secure ? 'secure' : 'unsecure') . '/base_link_url');
                    break;

                case self::URL_TYPE_SKIN:
                case self::URL_TYPE_JS:
                case self::URL_TYPE_MEDIA:
                    $secure = is_null($secure) ? Mage::app()->isCurrentlySecure() : (bool) $secure;
                    $url = $this->getConfig('web/' . ($secure ? 'secure' : 'unsecure') . '/base_' . $type . '_url');
                    break;

                default:
                    throw Mage::exception('Mage_Core', Mage::helper('core')->__('Invalid base url type'));
            }

            $url ??= '';

            if (str_contains($url, '{{base_url}}')) {
                $baseUrl = Mage::getConfig()->substDistroServerVars('{{base_url}}');
                $url = str_replace('{{base_url}}', $baseUrl, $url);
            }

            $this->_baseUrlCache[$cacheKey] = rtrim($url, '/') . '/';
        }

        if (!Mage::isInstalled()) {
            $this->_baseUrlCache[$cacheKey] = str_replace(['http://', 'https://'], '//', $this->_baseUrlCache[$cacheKey]);
        }

        return $this->_baseUrlCache[$cacheKey];
    }

    /**
     * Add store code to url in case if it is enabled in configuration
     */
    protected function _updatePathUseStoreView(?string $url): string
    {
        if ($this->getStoreInUrl()) {
            $url .= $this->getCode() . '/';
        }
        return (string) $url;
    }

    /**
     * Returns whether url forming scheme prepends url path with store view code.
     *
     * The admin store is always exempt: admin URLs are prefixed with the admin
     * frontName (configured via admin/base_path or use_custom_admin_path) at the
     * routing layer, not with the store code. Adding the admin store's code on
     * top would produce doubled URLs like /admin/admin/index/index/.
     */
    public function getStoreInUrl(): bool
    {
        if (!Mage::isInstalled() || $this->isAdmin()) {
            return false;
        }
        return (bool) $this->getConfig(self::XML_PATH_STORE_IN_URL);
    }

    /**
     * Get store identifier
     */
    #[\Override]
    public function getId(): ?int
    {
        $storeId = $this->_getData('store_id');
        return is_null($storeId) ? null : (int) $storeId;
    }

    /**
     * Check if store is admin store
     */
    public function isAdmin(): bool
    {
        return $this->getId() == Mage_Core_Model_App::ADMIN_STORE_ID;
    }

    /**
     * Check if backend URLs should be secure
     */
    public function isAdminUrlSecure(): bool
    {
        $this->_isAdminSecure ??= (bool) (int) (string) Mage::getConfig()
            ->getNode(Mage_Core_Model_Url::XML_PATH_SECURE_IN_ADMIN);
        return $this->_isAdminSecure;
    }

    /**
     * Check if frontend URLs should be secure
     */
    public function isFrontUrlSecure(): bool
    {
        $this->_isFrontSecure ??= Mage::getStoreConfigFlag(
            Mage_Core_Model_Url::XML_PATH_SECURE_IN_FRONT,
            $this->getId(),
        );
        return $this->_isFrontSecure;
    }

    /**
     * Retrieve store base currency code
     */
    public function getBaseCurrencyCode(): string
    {
        $configValue = $this->getConfig(self::XML_PATH_PRICE_SCOPE);
        if ($configValue == self::PRICE_SCOPE_GLOBAL) {
            return Mage::app()->getBaseCurrencyCode();
        }
        return $this->_normalizeCurrencyCode((string) $this->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE));
    }

    /**
     * Configured codes are brought to the one spelling every rate answer is keyed on.
     */
    protected function _normalizeCurrencyCode(string $code): string
    {
        return Mage::helper('directory')->normalizeCurrencyCode($code);
    }

    /**
     * Retrieve store base currency
     */
    public function getBaseCurrency(): ?Mage_Directory_Model_Currency
    {
        $currency = $this->getData('base_currency');
        if (is_null($currency)) {
            $currency = Mage::getModel('directory/currency')->load($this->getBaseCurrencyCode());
            $this->setData('base_currency', $currency);
        }
        return $currency;
    }

    /**
     * Get default store currency code
     */
    public function getDefaultCurrencyCode(): string
    {
        return $this->_normalizeCurrencyCode((string) $this->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_DEFAULT));
    }

    /**
     * Retrieve store default currency
     */
    public function getDefaultCurrency(): ?Mage_Directory_Model_Currency
    {
        $currency = $this->getData('default_currency');
        if (is_null($currency)) {
            $currency = Mage::getModel('directory/currency')->load($this->getDefaultCurrencyCode());
            $this->setData('default_currency', $currency);
        }
        return $currency;
    }

    /**
     * Set current store currency code
     *
     * Records an explicit shopper choice: applied for this request and written
     * to the session. To apply a currency for this request alone, use
     * setRequestedCurrencyCode().
     */
    public function setCurrentCurrencyCode(string $code): static
    {
        $code = $this->_normalizeCurrencyCode((string) $code);
        if (in_array($code, $this->getAvailableCurrencyCodes())) {
            $this->setRequestedCurrencyCode($code);
            $this->_getSession()->setCurrencyCode($code);
        }
        return $this;
    }

    /**
     * Apply a display currency for this request alone: in-memory only, the
     * session is never written, so a choice recorded there survives.
     */
    public function setRequestedCurrencyCode(string $code): static
    {
        $code = $this->_normalizeCurrencyCode($code);
        if (in_array($code, $this->getAvailableCurrencyCodes())) {
            $this->clearCurrentCurrency();
            $this->setData('requested_currency_code', $code);
        }
        return $this;
    }

    /**
     * Drop every memo derived from the display currency, or the next switch
     * lands one request late. The session choice survives, and a store object
     * outliving the request in a worker runtime is undone here.
     */
    public function clearCurrentCurrency(): static
    {
        $this->unsetData('requested_currency_code');
        // The serveable map survives: which currencies the store can serve did not change
        $this->unsetData('current_currency');
        $this->_priceFilter = null;

        return $this;
    }

    /**
     * Drop the memos answered from the rate table, after the table changed.
     */
    public function clearCurrencyRateMemos(): static
    {
        $this->unsetData('serveable_currency_rates');
        $this->unsetData('current_currency');
        $this->_priceFilter = null;

        return $this;
    }

    /**
     * Get current store currency code
     *
     * Resolved through getCurrentCurrency(), so the code and the currency
     * object can never name different currencies.
     */
    public function getCurrentCurrencyCode(): string
    {
        return $this->getCurrentCurrency()->getCode();
    }

    /**
     * The display currency asked for by session or configuration, before the
     * no-rate fallback in getCurrentCurrency() has a say.
     */
    public function getRequestedCurrencyCode(): string
    {
        // In-memory first: a non-persisting caller has nowhere else to put it.
        $code = $this->getData('requested_currency_code') ?: $this->_getSession()->getCurrencyCode();
        if (empty($code)) {
            $code = $this->getDefaultCurrencyCode();
        }
        if (in_array($code, $this->getAvailableCurrencyCodes(true))) {
            return $code;
        }

        // take first one of allowed codes
        $codes = array_values($this->getAvailableCurrencyCodes(true));
        if (empty($codes)) {
            // return default code, if no codes specified at all
            return $this->getDefaultCurrencyCode();
        }
        return array_shift($codes);
    }

    /**
     * The allowed currencies this store can actually serve, mapped to their
     * rate against base. An allowed currency with no usable rate is not one of
     * them: getCurrentCurrency() falls back to base for it, and where base is
     * not serveable either the store cannot sell at all. Base needs no rate row
     * of its own, but it does have to be allowed.
     *
     * The single definition of "serveable", so the API listing, the
     * X-Currency-Code header and the storefront switcher cannot drift apart.
     *
     * @return array<string, float>
     */
    public function getServeableCurrencyRates(): array
    {
        $serveable = $this->getData('serveable_currency_rates');
        if (is_array($serveable)) {
            return $serveable;
        }

        $baseCode = $this->getBaseCurrencyCode();
        $allowed = array_values($this->getAvailableCurrencyCodes(true));
        $needRates = array_values(array_diff($allowed, [$baseCode]));
        $rates = $needRates ? Mage::getModel('directory/currency')->getCurrencyRates($baseCode, $needRates) : [];

        $serveable = [];
        foreach ($allowed as $code) {
            if ($code === $baseCode) {
                $serveable[$code] = 1.0;
                continue;
            }
            // MySQL and PostgreSQL hand back the DECIMAL as a string, and "0.0000"
            // is truthy, so every rate test here has to be numeric.
            $rate = isset($rates[$code]) ? (float) $rates[$code] : 0.0;
            if ($rate > 0) {
                $serveable[$code] = $rate;
            }
        }

        $this->setData('serveable_currency_rates', $serveable);
        return $serveable;
    }

    /**
     * Get allowed store currency codes
     *
     * If base currency is not allowed in current website config scope,
     * then it can be disabled with $skipBaseNotAllowed
     *
     * @return array<int, string>
     */
    public function getAvailableCurrencyCodes(bool $skipBaseNotAllowed = false): array
    {
        $codes = $this->getData('available_currency_codes');
        if (is_null($codes)) {
            $codes = array_values(array_filter(array_map(
                $this->_normalizeCurrencyCode(...),
                explode(',', (string) $this->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_ALLOW)),
            ), boolval(...)));
            // add base currency, if it is not in allowed currencies
            $baseCurrencyCode = $this->getBaseCurrencyCode();
            if (!in_array($baseCurrencyCode, $codes)) {
                $codes[] = $baseCurrencyCode;

                // save base currency code index for further usage
                $disallowedBaseCodeIndex = array_keys($codes);
                $disallowedBaseCodeIndex = array_pop($disallowedBaseCodeIndex);
                $this->setData('disallowed_base_currency_code_index', $disallowedBaseCodeIndex);
            }
            $this->setData('available_currency_codes', $codes);
        }

        // remove base currency code, if it is not allowed by config (optional)
        if ($skipBaseNotAllowed) {
            $disallowedBaseCodeIndex = $this->getData('disallowed_base_currency_code_index');
            if ($disallowedBaseCodeIndex !== null) {
                unset($codes[$disallowedBaseCodeIndex]);
            }
        }
        return $codes;
    }

    /**
     * Retrieve store current currency
     */
    public function getCurrentCurrency(): ?Mage_Directory_Model_Currency
    {
        $currency = $this->getData('current_currency');

        if (is_null($currency)) {
            $rates = $this->getServeableCurrencyRates();
            $code = $this->getRequestedCurrencyCode();

            if (!isset($rates[$code])) {
                // The requested currency has no usable rate. Base needs none, so prefer it.
                $code = $this->getBaseCurrencyCode();
                // Base is serveable only when the merchant put it in the allow list. Where it is
                // not, any currency the store can serve beats refusing to sell at all.
                if (!isset($rates[$code]) && $rates !== []) {
                    $code = array_key_first($rates);
                }
            }
            // Only the storefront refuses: an admin request shows such a store's amounts in base
            if (!isset($rates[$code]) && !$this->isAdmin() && !Mage::app()->getStore()->isAdmin()) {
                Mage::throwException(Mage::helper('directory')->__(
                    'Store %s has no currency it can sell in: none of its allowed currencies has an exchange rate from %s.',
                    $this->getCode(),
                    $this->getBaseCurrencyCode(),
                ));
            }

            $currency = Mage::getModel('directory/currency')->load($code);
            $this->setData('current_currency', $currency);
        }

        return $currency;
    }

    /**
     * The rate the displayed currency was chosen with.
     *
     * @throws Mage_Core_Exception
     */
    public function getCurrentCurrencyRate(): float
    {
        $rates = $this->getServeableCurrencyRates();
        $code = $this->getCurrentCurrencyCode();

        if (isset($rates[$code])) {
            return $rates[$code];
        }

        if ($code === $this->getBaseCurrencyCode()) {
            return 1.0;
        }

        // Unreachable: getCurrentCurrency() takes its code out of this map, or throws
        Mage::throwException(Mage::helper('directory')->__('There is no exchange rate from %s to %s.', $this->getBaseCurrencyCode(), $code));
    }

    /**
     * Convert price from default currency to current currency
     *
     * @param   bool $format             Format price to currency format
     * @param   bool $includeContainer   Enclose into <span class="price"><span>
     * @return  float|string The formatted string when $format is true
     */
    public function convertPrice(float|int|string|null $price, bool $format = false, bool $includeContainer = true): float|string
    {
        $price = $price === null ? null : (float) $price;
        if ($this->getCurrentCurrency() && $this->getBaseCurrency()) {
            $value = (float) $price * $this->getCurrentCurrencyRate();
        } else {
            $value = $price;
        }

        if ($this->getCurrentCurrency() && $format) {
            $value = $this->formatPrice($value, $includeContainer);
        }
        return $value;
    }

    /**
     * Return the number of decimals of a price. roundPrice() and the money allocator use it.
     */
    public function getPricePrecision(): int
    {
        return 2;
    }

    public function roundPrice(float|int|string|null $price): float
    {
        return round((float) $price, $this->getPricePrecision());
    }

    /**
     * Format price with currency filter (taking rate into consideration)
     */
    public function formatPrice(float|int|string|null $price, bool $includeContainer = true): string
    {
        if ($this->getCurrentCurrency()) {
            return $this->getCurrentCurrency()->format($price === null ? null : (float) $price, [], $includeContainer);
        }
        return (string) $price;
    }

    /**
     * Get store price filter
     */
    public function getPriceFilter(): Mage_Directory_Model_Currency_Filter|Maho\Filter\Sprintf
    {
        if (!$this->_priceFilter) {
            if ($this->getBaseCurrency() && $this->getCurrentCurrency()) {
                $this->_priceFilter = $this->getCurrentCurrency()->getFilter();
                $this->_priceFilter->setRate($this->getCurrentCurrencyRate());
            } elseif ($this->getDefaultCurrency()) {
                $this->_priceFilter = $this->getDefaultCurrency()->getFilter();
            } else {
                $this->_priceFilter = new \Maho\Filter\Sprintf('%s', 2);
            }
        }
        return $this->_priceFilter;
    }

    /**
     * Retrieve root category identifier
     */
    public function getRootCategoryId(): int
    {
        if (!$this->getGroup()) {
            return 0;
        }
        return $this->getGroup()->getRootCategoryId();
    }

    /**
     * Set group model for store
     */
    public function setGroup(?Mage_Core_Model_Store_Group $group): void
    {
        $this->_group = $group;
    }

    /**
     * Retrieve group model
     */
    public function getGroup(): Mage_Core_Model_Store_Group|false
    {
        $this->_group ??= Mage::getModel('core/store_group')->load($this->getGroupId());
        return $this->_group;
    }

    /**
     * Retrieve website identifier
     */
    public function getWebsiteId(): int
    {
        return (int) $this->_getData('website_id');
    }

    /**
     * Retrieve group identifier
     */
    public function getGroupId(): int
    {
        return (int) $this->_getData('group_id');
    }

    /**
     * Retrieve default group identifier
     */
    public function getDefaultGroupId(): ?int
    {
        $value = $this->getData('default_group_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * Check if store can be deleted
     */
    public function isCanDelete(): bool
    {
        if (!$this->getId()) {
            return false;
        }

        return $this->getGroup()->getDefaultStoreId() != $this->getId();
    }

    /**
     * Retrieve current url for store
     */
    public function getCurrentUrl(bool|string $fromStore = true): string
    {
        $requestString = Mage::getSingleton('core/url')->escape(
            ltrim(Mage::app()->getRequest()->getRequestString(), '/'),
        );

        $storeUrl = Mage::app()->isCurrentlySecure()
            ? $this->getUrl('', ['_secure' => true])
            : $this->getUrl('');
        $storeParsedUrl = parse_url($storeUrl);

        $storeParsedQuery = [];
        if (isset($storeParsedUrl['query'])) {
            parse_str($storeParsedUrl['query'], $storeParsedQuery);
        }

        $currQuery = Mage::app()->getRequest()->getQuery();
        foreach ($currQuery as $k => $v) {
            $storeParsedQuery[$k] = $v;
        }

        if (!Mage::getStoreConfigFlag(self::XML_PATH_STORE_IN_URL, $this->getCode())) {
            $storeParsedQuery['___store'] = $this->getCode();
        }
        if ($fromStore !== false) {
            $storeParsedQuery['___from_store'] = $fromStore === true ? Mage::app()->getStore()->getCode() : $fromStore;
        }

        return $storeParsedUrl['scheme'] . '://' . $storeParsedUrl['host']
            . (isset($storeParsedUrl['port']) ? ':' . $storeParsedUrl['port'] : '')
            . $storeParsedUrl['path'] . $requestString
            . ($storeParsedQuery ? '?' . http_build_query($storeParsedQuery, '', '&amp;') : '');
    }

    /**
     * Check if store is active
     */
    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    /**
     * Retrieve store name
     */
    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    /**
     * Protect delete from non admin area
     * Register indexing event before delete store
     */
    #[\Override]
    protected function _beforeDelete(): static
    {
        $this->_protectFromNonAdmin();
        Mage::getSingleton('index/indexer')->logEvent($this, self::ENTITY, Mage_Index_Model_Event::TYPE_DELETE);
        return parent::_beforeDelete();
    }

    /**
     * rewrite in order to clear configuration cache
     */
    #[\Override]
    protected function _afterDelete(): static
    {
        parent::_afterDelete();
        Mage::getConfig()->removeCache();
        return $this;
    }

    /**
     * Init indexing process after store delete commit
     */
    #[\Override]
    protected function _afterDeleteCommit(): static
    {
        parent::_afterDeleteCommit();
        Mage::getSingleton('index/indexer')->indexEvents(self::ENTITY, Mage_Index_Model_Event::TYPE_DELETE);
        return $this;
    }

    /**
     * Reinit and reset Config Data
     */
    public function resetConfig(): static
    {
        Mage::getConfig()->reinit();
        $this->_dirCache        = [];
        $this->_configCache     = [];
        $this->_baseUrlCache    = [];
        $this->_urlCache        = [];

        return $this;
    }

    /**
     * Get/Set isReadOnly flag
     */
    public function isReadOnly(?bool $value = null): bool
    {
        if ($value !== null) {
            $this->_isReadOnly = (bool) $value;
        }
        return $this->_isReadOnly;
    }

    /**
     * Retrieve storegroup name
     */
    public function getFrontendName(): ?string
    {
        if (is_null($this->_frontendName)) {
            $storeGroupName = (string) Mage::getStoreConfig(self::XML_PATH_STORE_STORE_NAME, $this);
            $this->_frontendName = (empty($storeGroupName)) ? $this->getGroup()->getName() : $storeGroupName;
        }
        return $this->_frontendName;
    }

    public function setCode(?string $value): static
    {
        return $this->setData('code', $value);
    }

    public function setGroupId(?int $value): static
    {
        return $this->setData('group_id', $value);
    }

    public function getHomeUrl(): ?string
    {
        $value = $this->getData('home_url');
        return $value === null ? null : (string) $value;
    }

    public function setHomeUrl(?string $value): static
    {
        return $this->setData('home_url', $value);
    }

    public function setIsActive(?bool $value = true): static
    {
        return $this->setData('is_active', $value);
    }

    public function getLanguageCode(): ?string
    {
        $value = $this->getData('language_code');
        return $value === null ? null : (string) $value;
    }

    public function getLocaleCode(): ?string
    {
        $value = $this->getData('locale_code');
        return $value === null ? null : (string) $value;
    }

    public function setLocaleCode(?string $value): static
    {
        return $this->setData('locale_code', $value);
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    public function setRootCategory(?\Maho\DataObject $value): static
    {
        return $this->setData('root_category', $value);
    }

    public function getRootCategoryPath(): ?string
    {
        $value = $this->getData('root_category_path');
        return $value === null ? null : (string) $value;
    }

    public function setRootCategoryPath(?string $value): static
    {
        return $this->setData('root_category_path', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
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

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }

}
