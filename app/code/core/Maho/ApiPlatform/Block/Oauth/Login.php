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
    protected ?string $_template = 'login.phtml';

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

    #[\Override]
    protected function _beforeToHtml(): static
    {
        $layout = $this->getLayout();

        /** @var Mage_Core_Block_Text $lead */
        $lead = $layout->createBlock('core/text');
        $lead->setText('<p class="consent-lead">'
            . $this->__('%s wants to connect to your store.', '<strong>' . $this->escapeHtml($this->getClientName()) . '</strong>')
            . '</p>');
        $this->setChild('form.lead', $lead);

        /** @var Mage_Core_Block_Text $cancel */
        $cancel = $layout->createBlock('core/text');
        $cancel->setText('<a class="login-link" href="' . $this->escapeHtml($this->getCancelUrl()) . '">' . $this->escapeHtml($this->__('Cancel')) . '</a>');
        $this->setChild('form.bottom', $cancel);

        /** @var Mage_Core_Block_Template $captcha */
        $captcha = $layout->createBlock('core/template');
        $captcha->setTemplate('captcha/captcha.phtml');
        /** @var Mage_Core_Block_Text_List $additional */
        $additional = $layout->createBlock('core/text_list');
        $additional->append($captcha);
        $this->setChild('form.additional.info', $additional);

        return parent::_beforeToHtml();
    }

    /**
     * The login template of the admin shows the error through the messages block.
     */
    #[\Override]
    public function getMessagesBlock(): Mage_Core_Block_Messages
    {
        /** @var Mage_Core_Block_Messages $messages */
        $messages = $this->getLayout()->createBlock('core/messages');
        if ($this->getErrorMessage() !== null) {
            $messages->addError($this->getErrorMessage());
        }

        return $messages;
    }
}
