<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rss
 */

class Mage_Rss_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Config path to RSS field
     */
    public const string XML_PATH_RSS_ACTIVE                    = 'rss/config/active';
    public const string XML_PATH_RSS_ADMIN_CATALOG_NOTIFYSTOCK = 'rss/admin_catalog/notifystock';
    public const string XML_PATH_RSS_ADMIN_CATALOG_REVIEW      = 'rss/admin_catalog/review';
    public const string XML_PATH_RSS_ADMIN_ORDER_NEW           = 'rss/admin_order/new';
    public const string XML_PATH_RSS_ADMIN_ORDER_NEW_PERIOD    = 'rss/admin_order/new_period';

    #[\Override]
    protected $_moduleName = 'Mage_Rss';

    protected Mage_Rss_Model_Session $_rssSession;

    protected Mage_Admin_Model_Session $_adminSession;

    /**
     * @param array{rss_session?: Mage_Rss_Model_Session, admin_session?: Mage_Admin_Model_Session} $params
     */
    public function __construct(array $params = [])
    {
        $this->_rssSession = $params['rss_session'] ?? Mage::getSingleton('rss/session');
        $this->_adminSession = $params['admin_session'] ?? Mage::getSingleton('admin/session');
    }

    /**
     * Authenticate admin and check ACL
     *
     * @param string $path
     */
    public function authAdmin($path): void
    {
        if (!$this->_rssSession->isAdminLoggedIn() || !$this->_adminSession->isLoggedIn()) {
            [$username, $password] = $this->authValidate();
            Mage::getSingleton('adminhtml/url')->setNoSecret();
            $user = $this->_adminSession->login($username, $password);
        } else {
            $user = $this->_rssSession->getAdmin();
        }
        if ($user && $user->getId() && $user->getIsActive() == '1' && $this->_adminSession->isAllowed($path)) {
            $adminUserExtra = $user->getExtra();
            if ($adminUserExtra && !is_array($adminUserExtra)) {
                $adminUserExtra = Mage::helper('core/unserializeArray')->unserialize($user->getExtra());
            }
            if (!isset($adminUserExtra['indirect_login'])) {
                $adminUserExtra = array_merge($adminUserExtra, ['indirect_login' => true]);
                $user->saveExtra($adminUserExtra);
            }
            $this->_adminSession->setIndirectLogin(true);
            $this->_rssSession->setAdmin($user);
        } else {
            $this->authFailed();
        }
    }

    /**
     * Validate Authenticate
     *
     * @param array<string, string>|null $headers
     * @return array{string, string}
     */
    public function authValidate(?array $headers = null): array
    {
        return Mage::helper('core/http')->authValidate($headers);
    }

    /**
     * Send authenticate failed headers
     */
    public function authFailed(): void
    {
        Mage::helper('core/http')->authFailed();
    }

    /**
     * Check if module was activated in system configurations
     *
     * @return bool
     */
    public function isRssEnabled()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_RSS_ACTIVE);
    }

    public function isRssAdminCatalogNotifyStockEnabled(): bool
    {
        return $this->isRssEnabled() && Mage::getStoreConfigFlag(self::XML_PATH_RSS_ADMIN_CATALOG_NOTIFYSTOCK);
    }

    public function isRssAdminCatalogReviewEnabled(): bool
    {
        return $this->isRssEnabled() && Mage::getStoreConfigFlag(self::XML_PATH_RSS_ADMIN_CATALOG_REVIEW);
    }

    /**
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function isRssAdminOrderNewEnabled($store = null): bool
    {
        return $this->isRssEnabled() && Mage::getStoreConfigFlag(self::XML_PATH_RSS_ADMIN_ORDER_NEW, $store);
    }

    /**
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function getRssAdminOrderNewPeriod($store = null): int
    {
        return (int) Mage::getStoreConfig(self::XML_PATH_RSS_ADMIN_ORDER_NEW_PERIOD, $store);
    }
}
