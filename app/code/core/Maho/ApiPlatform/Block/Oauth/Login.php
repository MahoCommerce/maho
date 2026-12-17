<?php

/**
 * The login page of the OAuth authorization endpoint. It has the same steps as the
 * admin login (password, 2FA code, passkey), but it shows no link to the admin area.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

class Maho_ApiPlatform_Block_Oauth_Login extends Maho_ApiPlatform_Block_Oauth_Abstract
{
    #[\Override]
    protected ?string $_template = 'apiplatform/oauth/login.phtml';

    public function getPreloginUrl(): string
    {
        return (string) $this->getData('prelogin_url');
    }

    public function setPreloginUrl(string $value): static
    {
        return $this->setData('prelogin_url', $value);
    }

    public function getPasskeyUrl(): string
    {
        return (string) $this->getData('passkey_url');
    }

    public function setPasskeyUrl(string $value): static
    {
        return $this->setData('passkey_url', $value);
    }

    /**
     * The URL that tells the client that the admin canceled the connection.
     */
    public function getCancelUrl(): string
    {
        return (string) $this->getData('cancel_url');
    }

    public function setCancelUrl(string $value): static
    {
        return $this->setData('cancel_url', $value);
    }

    /**
     * The captcha widget of the admin login, when the store turns captcha on.
     */
    public function getCaptchaHtml(): string
    {
        /** @var Mage_Core_Block_Template $captcha */
        $captcha = $this->getLayout()->createBlock('core/template');

        return $captcha->setTemplate('captcha/captcha.phtml')->toHtml();
    }
}
