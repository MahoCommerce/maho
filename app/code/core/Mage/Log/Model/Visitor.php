<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

/**
 * @method Mage_Log_Model_Resource_Visitor getResource()
 */
class Mage_Log_Model_Visitor extends Mage_Core_Model_Abstract
{
    public const int DEFAULT_ONLINE_MINUTES_INTERVAL = 15;
    public const string VISITOR_TYPE_CUSTOMER = 'c';
    public const string VISITOR_TYPE_VISITOR  = 'v';

    protected bool $_skipRequestLogging = false;

    /**
     * @var Mage_Log_Helper_Data
     */
    protected $_logCondition;

    /**
     * @var Mage_Core_Helper_Http
     */
    protected $_httpHelper;

    /**
     * @var Mage_Core_Model_Config
     */
    protected $_config;

    /**
     * @var Mage_Core_Model_Session
     */
    protected $_session;

    /**
     * @param array{http_helper?: Mage_Core_Helper_Http, config?: Mage_Core_Model_Config, log_condition?: Mage_Log_Helper_Data, session?: Mage_Core_Model_Session, ...<string, mixed>} $data
     */
    public function __construct(array $data = [])
    {
        $this->_httpHelper = empty($data['http_helper']) ? Mage::helper('core/http') : $data['http_helper'];
        $this->_config = empty($data['config']) ? Mage::getConfig() : $data['config'];
        $this->_logCondition = empty($data['log_condition'])
            ? Mage::helper('log') : $data['log_condition'];
        $this->_session = empty($data['session']) ? Mage::getSingleton('core/session') : $data['session'];
        parent::__construct($data);
    }

    /**
     * Object initialization
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('log/visitor');
        if ($this->_logCondition->isVisitorLoggingDisabled()) {
            $this->_skipRequestLogging = true;
            return;
        }

        $ignoreAgents = $this->_config->getNode('global/ignore_user_agents');
        if ($ignoreAgents) {
            $ignoreAgents = $ignoreAgents->asArray();
            $userAgent = $this->_httpHelper->getHttpUserAgent();
            foreach ($ignoreAgents as $ignoreAgent) {
                if (stripos($userAgent, (string) $ignoreAgent) !== false) {
                    $this->_skipRequestLogging = true;
                    break;
                }
            }
        }
    }

    /**
     * Retrieve session object
     *
     * @return Mage_Core_Model_Session_Abstract
     */
    protected function _getSession()
    {
        return $this->_session;
    }

    /**
     * Initialize visitor information from server data
     *
     * @return $this
     */
    public function initServerData(): static
    {
        $this->addData([
            'server_addr'           => $this->_httpHelper->getServerAddr(true),
            'remote_addr'           => $this->_httpHelper->getRemoteAddr(true),
            'http_secure'           => Mage::app()->isCurrentlySecure(),
            'http_host'             => $this->_httpHelper->getHttpHost(true),
            'http_user_agent'       => $this->_httpHelper->getHttpUserAgent(true),
            'http_accept_language'  => $this->_httpHelper->getHttpAcceptLanguage(true),
            'http_accept_charset'   => $this->_httpHelper->getHttpAcceptCharset(true),
            'request_uri'           => $this->_httpHelper->getRequestUri(true),
            'session_id'            => $this->_session->getSessionId(),
            'http_referer'          => $this->_httpHelper->getHttpReferer(true),
        ]);

        return $this;
    }

    /**
     * Return Online Minutes Interval
     *
     * @return int Minutes Interval
     */
    public static function getOnlineMinutesInterval(): int
    {
        $configValue = Mage::getStoreConfig('customer/online_customers/online_minutes_interval');
        return (int) $configValue > 0
            ? (int) $configValue
            : self::DEFAULT_ONLINE_MINUTES_INTERVAL;
    }

    /**
     * Retrieve url from model data
     *
     * Uses the original (friendly) URL before rewriting, not the internal rewritten URL
     */
    public function getUrl(): string
    {
        $url = 'http' . ($this->getHttpSecure() ? 's' : '') . '://';
        $url .= $this->getHttpHost();

        // Use original path info (before URL rewrite) for friendlier URLs in analytics
        $request = Mage::app()->getRequest();
        $originalPath = $request->getOriginalPathInfo();

        if (!empty($originalPath)) {
            $url .= $originalPath;
        } else {
            $url .= $this->getRequestUri();
        }

        return $url;
    }

    /**
     * @return mixed
     */
    public function getFirstVisitAt()
    {
        if (!$this->hasData('first_visit_at')) {
            $this->setData('first_visit_at', Mage::app()->getLocale()->formatDateForDb('now'));
        }
        return $this->getData('first_visit_at');
    }

    /**
     * @return mixed
     */
    public function getLastVisitAt()
    {
        if (!$this->hasData('last_visit_at')) {
            $this->setData('last_visit_at', Mage::app()->getLocale()->formatDateForDb('now'));
        }
        return $this->getData('last_visit_at');
    }

    /**
     * Initialization visitor information by request
     *
     * Used in event "controller_action_predispatch"
     *
     * @param \Maho\Event\Observer $observer
     * @return  $this
     */
    #[Maho\Config\Observer('controller_action_predispatch', area: 'frontend', type: 'singleton')]
    public function initByRequest($observer): static
    {
        if ($this->_skipRequestLogging || $this->isModuleIgnored($observer)
            || $this->_session->getSessionId() === false
        ) {
            return $this;
        }

        $this->setData($this->_session->getVisitorData());

        $visitorId = $this->getId();
        if (!$visitorId) {
            $this->initServerData();
            $this->setFirstVisitAt(Mage::app()->getLocale()->formatDateForDb('now'));
            $this->setIsNewVisitor();
            $this->save();
        }
        if (!$visitorId || $this->_isVisitorSessionNew()) {
            Mage::dispatchEvent('visitor_init', ['visitor' => $this]);
        }
        return $this;
    }

    /**
     * Check is session new
     */
    protected function _isVisitorSessionNew(): bool
    {
        $visitorData = $this->_session->getVisitorData();
        $visitorSessionId = null;
        if (is_array($visitorData) && isset($visitorData['session_id'])) {
            $visitorSessionId = $visitorData['session_id'];
        }
        return $this->_session->getSessionId() != $visitorSessionId;
    }

    /**
     * Saving visitor information by request
     *
     * Used in event "controller_action_postdispatch"
     *
     * @param \Maho\Event\Observer $observer
     * @return  $this
     */
    #[Maho\Config\Observer('controller_action_postdispatch', area: 'frontend', type: 'singleton')]
    public function saveByRequest($observer): static
    {
        if ($this->_skipRequestLogging || $this->isModuleIgnored($observer)
            || $this->_session->getSessionId() === false
        ) {
            return $this;
        }

        try {
            $this->initServerData();
            $this->setLastVisitAt(Mage::app()->getLocale()->formatDateForDb('now'));
            $this->save();
            $this->_session->setVisitorData($this->getData());
        } catch (Exception $e) {
            Mage::logException($e);
        }
        return $this;
    }

    /**
     * Bind customer data when customer login
     *
     * Used in event "customer_login"
     *
     * @param \Maho\Event\Observer $observer
     * @return  $this
     */
    #[Maho\Config\Observer('customer_login', area: 'frontend', type: 'singleton')]
    public function bindCustomerLogin($observer): static
    {
        /** @var Mage_Customer_Model_Customer $customer */
        $customer = $observer->getEvent()->getCustomer();
        if ($customer) {
            $this->setDoCustomerLogin();
            $this->setCustomerId($customer->getId());

            // Update session_id after session regeneration to prevent duplicate visitor creation
            $newSessionId = $this->_session->getSessionId();
            if ($this->getId() && $this->getSessionId() !== $newSessionId) {
                $this->setSessionId($newSessionId);
                // Update session data with new session_id so next request finds this visitor
                $this->_session->setVisitorData($this->getData());
            }
        }
        return $this;
    }

    /**
     * Bind customer data when customer logout
     *
     * Used in event "customer_logout"
     *
     * @param \Maho\Event\Observer $observer
     * @return  $this
     */
    #[Maho\Config\Observer('customer_logout', area: 'frontend', type: 'singleton')]
    public function bindCustomerLogout($observer): static
    {
        if ($this->getCustomerId() && $observer->getEvent()->getCustomer()) {
            $this->setDoCustomerLogout();
        }
        return $this;
    }

    /**
     * @param \Maho\Event\Observer $observer
     * @return $this
     */
    #[Maho\Config\Observer('sales_quote_save_after', area: 'frontend', type: 'singleton')]
    public function bindQuoteCreate($observer): static
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getEvent()->getQuote();
        if ($quote) {
            if ($quote->getIsCheckoutCart()) {
                $this->setQuoteId($quote->getId());
                $this->setDoQuoteCreate();
            }
        }
        return $this;
    }

    /**
     * @param \Maho\Event\Observer $observer
     * @return $this
     */
    #[Maho\Config\Observer('checkout_quote_destroy', area: 'frontend', type: 'singleton')]
    public function bindQuoteDestroy($observer): static
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getEvent()->getQuote();
        if ($quote) {
            $this->setDoQuoteDestroy();
        }
        return $this;
    }

    /**
     * Methods for research (depends from customer online admin section)
     * @param \Maho\DataObject $data
     * @return $this
     */
    public function addIpData($data): static
    {
        $ipData = [];
        $data->setIpData($ipData);
        return $this;
    }

    /**
     * @param \Maho\DataObject $data
     * @return $this
     */
    public function addCustomerData($data): static
    {
        $customerId = $data->getCustomerId();
        if ((int) $customerId <= 0) {
            return $this;
        }
        $customerData = Mage::getModel('customer/customer')->load($customerId);
        $newCustomerData = [];
        foreach ($customerData->getData() as $propName => $propValue) {
            $newCustomerData['customer_' . $propName] = $propValue;
        }

        $data->addData($newCustomerData);
        return $this;
    }

    /**
     * @param \Maho\DataObject $data
     * @return $this
     */
    public function addQuoteData($data): static
    {
        $quoteId = $data->getQuoteId();
        if ((int) $quoteId <= 0) {
            return $this;
        }
        $data->setQuoteData(Mage::getModel('sales/quote')->load($quoteId));
        return $this;
    }

    /**
     * @param \Maho\Event\Observer $observer
     */
    public function isModuleIgnored($observer): bool
    {
        $ignores = $this->_config->getNode('global/ignoredModules/entities')->asArray();

        if (is_array($ignores) && $observer) {
            $curModule = $observer->getEvent()->getControllerAction()->getRequest()->getRouteName();
            if (isset($ignores[$curModule])) {
                return true;
            }
        }
        return false;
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

    public function getCustomerLogId(): ?int
    {
        $value = $this->getData('customer_log_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerLogId(?int $value): static
    {
        return $this->setData('customer_log_id', $value);
    }

    public function getDoCustomerLogin(): ?bool
    {
        $value = $this->getData('do_customer_login');
        return $value === null ? null : (bool) $value;
    }

    public function setDoCustomerLogin(?bool $value = true): static
    {
        return $this->setData('do_customer_login', $value);
    }

    public function getDoCustomerLogout(): ?bool
    {
        $value = $this->getData('do_customer_logout');
        return $value === null ? null : (bool) $value;
    }

    public function setDoCustomerLogout(?bool $value = true): static
    {
        return $this->setData('do_customer_logout', $value);
    }

    public function getDoQuoteCreate(): ?bool
    {
        $value = $this->getData('do_quote_create');
        return $value === null ? null : (bool) $value;
    }

    public function setDoQuoteCreate(?bool $value = true): static
    {
        return $this->setData('do_quote_create', $value);
    }

    public function getDoQuoteDestroy(): ?bool
    {
        $value = $this->getData('do_quote_destroy');
        return $value === null ? null : (bool) $value;
    }

    public function setDoQuoteDestroy(?bool $value = true): static
    {
        return $this->setData('do_quote_destroy', $value);
    }

    public function setFirstVisitAt(?string $value): static
    {
        return $this->setData('first_visit_at', $value);
    }

    public function getHttpAcceptCharset(): ?string
    {
        $value = $this->getData('http_accept_charset');
        return $value === null ? null : (string) $value;
    }

    public function getHttpAcceptLanguage(): ?string
    {
        $value = $this->getData('http_accept_language');
        return $value === null ? null : (string) $value;
    }

    public function getHttpHost(): ?string
    {
        $value = $this->getData('http_host');
        return $value === null ? null : (string) $value;
    }

    public function getHttpReferer(): ?string
    {
        $value = $this->getData('http_referer');
        return $value === null ? null : (string) $value;
    }

    public function getHttpSecure(): ?string
    {
        $value = $this->getData('http_secure');
        return $value === null ? null : (string) $value;
    }

    public function getHttpUserAgent(): ?string
    {
        $value = $this->getData('http_user_agent');
        return $value === null ? null : (string) $value;
    }

    public function getIsNewVisitor(): ?bool
    {
        $value = $this->getData('is_new_visitor');
        return $value === null ? null : (bool) $value;
    }

    public function setIsNewVisitor(?bool $value = true): static
    {
        return $this->setData('is_new_visitor', $value);
    }

    public function getLastUrlId(): ?int
    {
        $value = $this->getData('last_url_id');
        return $value === null ? null : (int) $value;
    }

    public function setLastUrlId(?int $value): static
    {
        return $this->setData('last_url_id', $value);
    }

    public function setLastVisitAt(?string $value): static
    {
        return $this->setData('last_visit_at', $value);
    }

    public function getQuoteId(): ?int
    {
        $value = $this->getData('quote_id');
        return $value === null ? null : (int) $value;
    }

    public function setQuoteId(?int $value): static
    {
        return $this->setData('quote_id', $value);
    }

    public function getRemoteAddr(): ?string
    {
        $value = $this->getData('remote_addr');
        return $value === null ? null : (string) $value;
    }

    public function getRequestUri(): ?string
    {
        $value = $this->getData('request_uri');
        return $value === null ? null : (string) $value;
    }

    public function getServerAddr(): ?string
    {
        $value = $this->getData('server_addr');
        return $value === null ? null : (string) $value;
    }

    public function getSessionId(): ?string
    {
        $value = $this->getData('session_id');
        return $value === null ? null : (string) $value;
    }

    public function setSessionId(?string $value): static
    {
        return $this->setData('session_id', $value);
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

    public function getVisitorId(): ?int
    {
        $value = $this->getData('visitor_id');
        return $value === null ? null : (int) $value;
    }

}
