<?php

/**
 * The grid of every registered OAuth client, and the revocation of an admin's
 * own connections. The login and the consent screen are at /api/oauth/authorize.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

class Maho_ApiPlatform_Adminhtml_Apiplatform_OauthController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'system/api/oauth_clients';

    #[\Override]
    protected function _isAllowed(): bool
    {
        return match (strtolower((string) $this->getRequest()->getActionName())) {
            // It revokes only the connections of the admin who asks.
            'disconnect' => true,
            default => parent::_isAllowed(),
        };
    }

    #[Maho\Config\Route('/admin/apiplatform_oauth/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('System'))->_title($this->__('Connected Applications'));
        $this->loadLayout()
            ->_setActiveMenu('system/api/oauth_clients')
            ->_addBreadcrumb($this->__('System'), $this->__('System'))
            ->_addBreadcrumb($this->__('Connected Applications'), $this->__('Connected Applications'));
        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/apiplatform_oauth/grid')]
    public function gridAction(): void
    {
        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * Revoke every grant the selected clients hold. The next call with one of
     * their tokens fails, and the next authorization attempt asks for consent
     * again.
     */
    #[Maho\Config\Route('/admin/apiplatform_oauth/revoke', methods: ['POST'])]
    public function revokeAction(): void
    {
        $clientIds = $this->getRequest()->getPost('client_ids', $this->getRequest()->getPost('client_id', []));
        $clientIds = array_filter(array_map(strval(...), (array) $clientIds), fn(string $id): bool => $id !== '');

        if ($clientIds === []) {
            Mage::getSingleton('adminhtml/session')->addError($this->__('Please select an application.'));
            $this->_redirect('*/*/');
            return;
        }

        $revoked = 0;
        foreach ($clientIds as $clientId) {
            $revoked += $this->tokenResource()->revokeClientGrants($clientId);
        }

        Mage::getSingleton('adminhtml/session')->addSuccess(
            $this->__('Revoked %d grant(s). Access tokens already issued stop working when they expire.', $revoked),
        );

        $this->_redirect('*/*/');
    }

    /**
     * Delete the selected clients that no admin approved. The action keeps a client
     * that has a live consent, because only the revoke action ends a connection.
     */
    #[Maho\Config\Route('/admin/apiplatform_oauth/delete', methods: ['POST'])]
    public function deleteAction(): void
    {
        $clientIds = array_values(array_filter(
            array_map(strval(...), (array) $this->getRequest()->getPost('client_ids', [])),
            fn(string $id): bool => $id !== '',
        ));

        if ($clientIds === []) {
            Mage::getSingleton('adminhtml/session')->addError($this->__('Please select an application.'));
            $this->_redirect('*/*/');
            return;
        }

        /** @var Maho_ApiPlatform_Model_Resource_Oauth_Client $clientResource */
        $clientResource = Mage::getResourceSingleton('apiplatform/oauth_client');
        ['deleted' => $deleted, 'kept' => $kept] = $clientResource->deleteUnusedClients($clientIds);

        if ($deleted > 0) {
            Mage::getSingleton('adminhtml/session')->addSuccess($this->__('Deleted %d application(s).', $deleted));
        }
        if ($kept > 0) {
            Mage::getSingleton('adminhtml/session')->addNotice(
                $this->__('%d application(s) still have approved connections. Revoke their access first.', $kept),
            );
        }

        $this->_redirect('*/*/');
    }

    /**
     * Revoke one connection of the admin who asks, from My Account.
     */
    #[Maho\Config\Route('/admin/apiplatform_oauth/disconnect', methods: ['POST'])]
    public function disconnectAction(): void
    {
        $adminId = (int) Mage::getSingleton('admin/session')->getUser()->getId();
        $consentId = (int) $this->getRequest()->getPost('consent_id', 0);

        if ($this->tokenResource()->revokeAdminConsent($consentId, $adminId)) {
            Mage::getSingleton('adminhtml/session')->addSuccess(
                $this->__('The application is disconnected. Access tokens already issued stop working when they expire.'),
            );
        } else {
            Mage::getSingleton('adminhtml/session')->addError($this->__('This connection does not exist.'));
        }

        $this->_redirect('adminhtml/system_account/index');
    }

    protected function tokenResource(): Maho_ApiPlatform_Model_Resource_Oauth_Token
    {
        /** @var Maho_ApiPlatform_Model_Resource_Oauth_Token $resource */
        $resource = Mage::getResourceSingleton('apiplatform/oauth_token');
        return $resource;
    }
}
