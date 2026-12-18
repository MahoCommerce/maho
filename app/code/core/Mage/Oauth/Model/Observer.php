<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Oauth
 */

declare(strict_types=1);

/**
 * @deprecated since 26.9 Use Maho_ApiPlatform instead.
 */
class Mage_Oauth_Model_Observer
{
    /**
     * Retrieve oauth_token param from request
     */
    protected function _getOauthToken(): ?string
    {
        // The OAuth 1 flow continues only on an admin page, and each admin page has a route name.
        // The OAuth 2 login page at /api/oauth/authorize has no route name, because Symfony routes it.
        // Without this check, a posted oauth_token field would send that page to the OAuth 1 authorize page.
        if (Mage::app()->getRequest()->getRouteName() === null) {
            return null;
        }

        return Mage::helper('oauth')->getOauthToken();
    }

    /**
     * Revoke the tokens of an admin user that a save deactivates. Without this, a reactivation
     * of the account brings the old tokens back. The OAuth tokens grid can enable them again.
     */
    #[Maho\Config\Observer('admin_user_save_after')]
    public function revokeTokensOfDeactivatedAdmin(\Maho\Event\Observer $observer): void
    {
        $user = $observer->getEvent()->getObject();
        if (!$user instanceof Mage_Admin_Model_User || !$user->getId() || $user->getIsActive() !== false) {
            return;
        }

        /** @var Mage_Oauth_Model_Resource_Token $resource */
        $resource = Mage::getResourceSingleton('oauth/token');
        $resource->revokeAdminTokens((int) $user->getId());
    }

    /**
     * Redirect admin to authorize controller after login success
     */
    #[Maho\Config\Observer('admin_session_user_login_success')]
    public function afterAdminLogin(\Maho\Event\Observer $observer): void
    {
        if ($this->_getOauthToken() !== null) {
            $url = Mage::helper('oauth')->getAuthorizeUrl();
            Mage::app()->getResponse()
                ->setRedirect($url)
                ->sendResponse();
            exit();
        }
    }

    /**
     * Redirect admin to authorize controller after login fail
     */
    #[Maho\Config\Observer('admin_session_user_login_failed')]
    public function afterAdminLoginFailed(\Maho\Event\Observer $observer): void
    {
        if ($this->_getOauthToken() !== null) {
            /** @var Mage_Admin_Model_Session $session */
            $session = Mage::getSingleton('admin/session');
            $session->addError($observer->getException()->getMessage());

            $url = Mage::helper('oauth')->getAuthorizeUrl();
            Mage::app()->getResponse()
                ->setRedirect($url)
                ->sendResponse();
            exit();
        }
    }
}
