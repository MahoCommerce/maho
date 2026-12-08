<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Oauth
 */

declare(strict_types=1);

/**
 * @deprecated since 26.9 Use Maho_ApiPlatform instead.
 */
class Mage_Oauth_TokenController extends Mage_Core_Controller_Front_Action
{
    /**
     * An OAuth client posts here with its own signature, not with a form key.
     *
     * @var string[]
     */
    #[\Override]
    protected ?array $_publicActions = ['index'];

    /**
     * Dispatch event before action
     */
    #[\Override]
    public function preDispatch(): static
    {
        $this->setFlag('', self::FLAG_NO_START_SESSION, true);
        $this->setFlag('', self::FLAG_NO_CHECK_INSTALLATION, true);
        $this->setFlag('', self::FLAG_NO_PRE_DISPATCH, true);
        $this->setFlag('', self::FLAG_NO_POST_DISPATCH, true);

        return parent::preDispatch();
    }

    /**
     * Index action. Process request and response permanent token
     */
    #[Maho\Config\Route('/oauth/token', name: 'oauth.token', methods: ['POST'])]
    public function indexAction(): void
    {
        /** @var Mage_Oauth_Model_Server $server */
        $server = Mage::getModel('oauth/server');

        $server->accessToken();
    }
}
