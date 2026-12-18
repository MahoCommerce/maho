<?php

/**
 * The approval screen an admin sees before a client is allowed to connect.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

class Maho_ApiPlatform_Block_Oauth_Consent extends Maho_ApiPlatform_Block_Oauth_Abstract
{
    #[\Override]
    protected ?string $_template = 'apiplatform/oauth/consent.phtml';

    public function getResource(): string
    {
        return (string) ($this->getData('authorization_request')['resource'] ?? '');
    }

    public function getRedirectHost(): string
    {
        return (string) parse_url($this->getRedirectUri(), PHP_URL_HOST);
    }

    public function isUnverified(): bool
    {
        if ($this->getClient()?->isTrusted() === true
            || Maho_ApiPlatform_Model_Oauth_Client::isLoopbackRedirectUri($this->getRedirectUri())) {
            return false;
        }

        /** @var Maho_ApiPlatform_Helper_Data $helper */
        $helper = Mage::helper('apiplatform');
        return !in_array(strtolower($this->getRedirectHost()), $helper->getAllowedRedirectHosts(), true);
    }

    /**
     * What the admin is being asked to hand over, in plain words. The token
     * carries the approving admin's own permissions, so that is what it says.
     *
     * @return array<string>
     */
    public function getGrantSummary(): array
    {
        return [
            (string) $this->__('Read and change store data through the API, using your own admin permissions.'),
            (string) $this->__('Act as you until you revoke this application, or your admin account is disabled.'),
        ];
    }

    /**
     * The approval binds the connection to this account, so the admin must see which one it is.
     */
    public function getAdminUsername(): string
    {
        return (string) Mage::getSingleton('admin/session')->getUser()?->getUsername();
    }
}
