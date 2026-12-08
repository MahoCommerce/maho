<?php

/**
 * The OAuth consent screen, the grid of every registered client, and the
 * revocation of an admin's own connections.
 *
 * Consent lives in the admin area so it inherits admin login, two-factor
 * authentication, lockout and login logging. Building a second login form for
 * OAuth would bypass all four.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

class Maho_ApiPlatform_Adminhtml_Apiplatform_OauthController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'system/api/oauth_clients';

    /**
     * The ACL resource that lets an admin approve a connection to their own account.
     * ADMIN_RESOURCE manages the connections of all admins.
     */
    public const string CONNECT_RESOURCE = 'api_connect';

    /**
     * The consent screen is reached from an external client, which cannot know
     * the per-action secret key. The approval itself is a POST and is protected
     * by the admin form key.
     *
     * @var string[]
     */
    #[\Override]
    protected array $_publicActions = ['authorize'];

    #[\Override]
    protected function _isAllowed(): bool
    {
        return match (strtolower((string) $this->getRequest()->getActionName())) {
            // The action checks CONNECT_RESOURCE itself, so that a refusal reaches the
            // application instead of ending on an admin page.
            'authorize' => true,
            // It revokes only the connections of the admin who asks.
            'disconnect' => true,
            default => parent::_isAllowed(),
        };
    }

    /**
     * Render the approval screen, or complete an approval.
     *
     * The request itself arrives in the session, parked by
     * OAuthController::authorize. It is not in the URL on purpose:
     * Mage_Admin_Model_Redirectpolicy sends a visitor to the dashboard when the
     * URL they logged in at carries any parameter, so a parameter-free consent
     * URL is what survives the login round trip.
     */
    #[Maho\Config\Route('/admin/apiplatform_oauth/authorize', methods: ['GET', 'POST'])]
    public function authorizeAction(): void
    {
        if (!$this->helper()->isAuthorizationServerEnabled()) {
            $this->_forward('noRoute');
            return;
        }

        $decision = (string) $this->getRequest()->getPost('decision', '');
        $secret = (string) $this->getRequest()->getCookie(Maho_ApiPlatform_Model_Oauth_Server::PENDING_REQUEST_COOKIE, '');

        // Consume once the decision is in: an approval or a denial ends the request.
        $request = $this->server()->readPendingRequest($secret, consume: $decision !== '');
        if ($request === null) {
            $this->renderExpiredRequestError();
            return;
        }

        // An admin who may not approve connections must not be able to mint a
        // token, even one limited to their own ACL.
        if (!Mage::getSingleton('admin/session')->isAllowed(self::CONNECT_RESOURCE)) {
            $this->denyAuthorization($request['redirect_uri'], $request['state'], (string) $this->__('Your admin role may not approve API connections.'));
            return;
        }

        $adminId = (int) Mage::getSingleton('admin/session')->getUser()->getId();

        if ($decision !== '') {
            if (!$this->_validateFormKey()) {
                $this->renderConsentError(
                    new Maho_ApiPlatform_Model_Oauth_Exception(
                        Maho_ApiPlatform_Model_Oauth_Exception::ERROR_INVALID_REQUEST,
                        (string) $this->__('Invalid Form Key. Please refresh the page.'),
                        redirectable: false,
                    ),
                    $request['redirect_uri'],
                    $request['state'],
                );
                return;
            }

            if ($decision === 'approve') {
                $this->approve($request, $adminId);
                return;
            }

            $this->denyAuthorization($request['redirect_uri'], $request['state'], (string) $this->__('You denied the connection.'));
            return;
        }

        // A client the admin already approved for this exact scope and resource
        // does not ask again. A change in either brings the screen back.
        $consentId = $this->server()->findExistingConsentId(
            (string) $request['client']->getData('client_id'),
            $adminId,
            $request['scope'],
            $request['resource'],
        );

        if ($consentId !== null) {
            // A parallel request with the same cookie can consume the request first.
            if ($this->server()->readPendingRequest($secret, consume: true) === null) {
                $this->renderExpiredRequestError();
                return;
            }

            $this->approve($request, $adminId);
            return;
        }

        $this->_title($this->__('Authorize Application'));
        $this->loadLayout();

        /** @var Maho_ApiPlatform_Block_Adminhtml_Apiplatform_Oauth_Consent $block */
        $block = $this->getLayout()->getBlock('apiplatform.oauth.consent');
        $block?->setAuthorizationRequest($request);

        $this->renderLayout();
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

    /**
     * @param array{client: Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $request
     */
    protected function approve(array $request, int $adminId): void
    {
        try {
            $code = $this->server()->issueAuthorizationCode($request, $adminId);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->renderConsentError(
                new Maho_ApiPlatform_Model_Oauth_Exception(
                    Maho_ApiPlatform_Model_Oauth_Exception::ERROR_SERVER_ERROR,
                    (string) $this->__('The authorization could not be completed.'),
                ),
                $request['redirect_uri'],
                $request['state'],
            );
            return;
        }

        $query = ['code' => $code->getPlainToken()];
        if ($request['state'] !== '') {
            $query['state'] = $request['state'];
        }

        $this->redirectToClient($request['redirect_uri'], $query);
    }

    protected function denyAuthorization(string $redirectUri, string $state, string $message): void
    {
        $query = [
            'error' => Maho_ApiPlatform_Model_Oauth_Exception::ERROR_ACCESS_DENIED,
            'error_description' => $message,
        ];
        if ($state !== '') {
            $query['state'] = $state;
        }

        $this->redirectToClient($redirectUri, $query);
    }

    protected function renderExpiredRequestError(): void
    {
        $this->renderConsentError(
            new Maho_ApiPlatform_Model_Oauth_Exception(
                Maho_ApiPlatform_Model_Oauth_Exception::ERROR_INVALID_REQUEST,
                (string) $this->__('This authorization request expired or is no longer valid. Start again from the application.'),
                redirectable: false,
            ),
            '',
            '',
        );
    }

    /**
     * An error only travels to a redirect URI that already matched the client's
     * registered list. Before that it is rendered, because sending anything to
     * an unverified URI is an open redirect.
     */
    protected function renderConsentError(Maho_ApiPlatform_Model_Oauth_Exception $e, string $redirectUri, string $state): void
    {
        if ($e->isRedirectable() && $redirectUri !== '') {
            $this->denyAuthorization($redirectUri, $state, $e->getDescription());
            return;
        }

        $this->loadLayout();
        $consent = $this->getLayout()->getBlock('apiplatform.oauth.consent');
        if ($consent) {
            $consent->setErrorMessage($e->getDescription());
        }
        $this->renderLayout();
        $this->getResponse()->setHttpResponseCode($e->getHttpStatus());
    }

    /**
     * @param array<string, string> $query
     */
    protected function redirectToClient(string $redirectUri, array $query): void
    {
        // The hand-off is over either way, so the cookie must not outlive it.
        Mage::getSingleton('core/cookie')->delete(Maho_ApiPlatform_Model_Oauth_Server::PENDING_REQUEST_COOKIE);

        $separator = str_contains($redirectUri, '?') ? '&' : '?';
        $this->getResponse()->setRedirect($redirectUri . $separator . http_build_query($query));
    }

    protected function server(): Maho_ApiPlatform_Model_Oauth_Server
    {
        /** @var Maho_ApiPlatform_Model_Oauth_Server $server */
        $server = Mage::getSingleton('apiplatform/oauth_server');
        return $server;
    }

    protected function tokenResource(): Maho_ApiPlatform_Model_Resource_Oauth_Token
    {
        /** @var Maho_ApiPlatform_Model_Resource_Oauth_Token $resource */
        $resource = Mage::getResourceSingleton('apiplatform/oauth_token');
        return $resource;
    }

    protected function helper(): Maho_ApiPlatform_Helper_Data
    {
        /** @var Maho_ApiPlatform_Helper_Data $helper */
        $helper = Mage::helper('apiplatform');
        return $helper;
    }
}
