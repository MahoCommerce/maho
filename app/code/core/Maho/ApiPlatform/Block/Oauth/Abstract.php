<?php

/**
 * A page of the OAuth authorization endpoint. The page posts back to the URL of the
 * authorization request, so the request needs no storage between the steps.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

abstract class Maho_ApiPlatform_Block_Oauth_Abstract extends Mage_Core_Block_Template
{
    /**
     * @param array{client: Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $request
     */
    public function setAuthorizationRequest(array $request): static
    {
        return $this->setData('authorization_request', $request);
    }

    public function getClient(): ?Maho_ApiPlatform_Model_Oauth_Client
    {
        $request = $this->getData('authorization_request');

        return is_array($request) ? $request['client'] : null;
    }

    public function getClientName(): string
    {
        return (string) $this->getClient()?->getData('client_name');
    }

    public function getRedirectUri(): string
    {
        return (string) ($this->getData('authorization_request')['redirect_uri'] ?? '');
    }

    public function getFormActionUrl(): string
    {
        return (string) $this->getData('form_action_url');
    }

    public function setFormActionUrl(string $value): static
    {
        return $this->setData('form_action_url', $value);
    }

    public function getErrorMessage(): ?string
    {
        $value = $this->getData('error_message');
        return $value === null ? null : (string) $value;
    }

    public function setErrorMessage(?string $value): static
    {
        return $this->setData('error_message', $value);
    }
}
