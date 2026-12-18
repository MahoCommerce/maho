<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

declare(strict_types=1);

/**
 * @method $this unsActiveTabId()
 * @method $this unsPasskeyChallenge()
 * @method bool hasSyncProcessStopWatch()
 */
class Mage_Admin_Model_Session extends Mage_Core_Model_Session_Abstract
{
    public const string XML_PATH_LOGIN_RATE_LIMIT = 'system/rate_limit/admin_login';
    public const int LOGIN_RATE_LIMIT_WINDOW = 900;

    /**
     * Whether it is the first page after successful login
     *
     * @var bool|null
     */
    protected $_isFirstPageAfterLogin;

    /**
     * @var Mage_Admin_Model_Redirectpolicy
     */
    protected $_urlPolicy;

    /**
     * @var Mage_Core_Controller_Response_Http
     */
    protected $_response;

    /**
     * @var Mage_Core_Model_Factory
     */
    protected $_factory;

    /**
     * Class constructor
     * @param array $parameters
     */
    public function __construct($parameters = [])
    {
        $this->_urlPolicy = (empty($parameters['redirectPolicy']))
            ? Mage::getModel('admin/redirectpolicy') : $parameters['redirectPolicy'];

        $this->_response = (empty($parameters['response']))
            ? new Mage_Core_Controller_Response_Http() : $parameters['response'];

        $this->_factory = (empty($parameters['factory']))
            ? Mage::getModel('core/factory') : $parameters['factory'];

        $this->init('admin');
        $this->logoutIndirect();
    }

    /**
     * Pull out information from session whether there is currently the first page after log in
     *
     * The idea is to set this value on login(), then redirect happens,
     * after that on next request the value is grabbed once the session is initialized
     * Since the session is used as a singleton, the value will be in $_isFirstPageAfterLogin until the end of request,
     * unless it is reset intentionally from somewhere
     *
     * @see self::login()
     */
    #[\Override]
    public function init(string $namespace, ?string $sessionName = null): self
    {
        parent::init($namespace, $sessionName);
        $this->isFirstPageAfterLogin();
        return $this;
    }

    /**
     * Logout user if was logged not from admin
     */
    protected function logoutIndirect()
    {
        $user = $this->getUser();
        if ($user) {
            $extraData = $user->getExtra();
            if (isset($extraData['indirect_login']) && $this->getIndirectLogin()) {
                $this->unsetData('user');
                $this->setIndirectLogin(false);
            }
        }
    }

    /**
     * Logout user from admin
     */
    public function logout(): void
    {
        $user = $this->getUser();
        if ($user) {
            Mage::dispatchEvent('admin_session_user_logout', ['user' => $user]);
        }

        $this->unsetAll();
        $this->getCookie()->delete($this->getSessionName());
    }

    /**
     * Check if 2fa is required
     */
    public function prelogin(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password, ?Mage_Core_Controller_Request_Http $request = null): void
    {
        // The answer tells if the password is correct, so a rejected password counts in the login limit.
        // Over the limit, the login that follows gives the message.
        $limiter = $this->getLoginRateLimiter();
        if ($limiter->tooManyAttempts()) {
            return;
        }

        // authenticate() uses up the passkey challenge, and the login request that follows needs it
        $passkeyChallenge = $this->getPasskeyChallenge();
        try {
            if (!empty($username) && !empty($password)) {
                /** @var Mage_Admin_Model_User $user */
                $user = $this->_factory->getModel('admin/user');
                $user->authenticate($username, $password);
            }
        } catch (Mage_Core_Exception $e) {
            if ($e->getCode() === Mage_Admin_Model_User::AUTH_ERR_2FA_INVALID) {
                $this->setRequireTwofa(true);
            } else {
                $limiter->hit();
            }
        } catch (Exception $e) {
            Mage::logException($e);
        } finally {
            $this->setPasskeyChallenge($passkeyChallenge);
        }
    }

    /**
     * Tell if the login of $username with $password needs a 2FA code. The login page asks this before it posts the login.
     */
    public function requiresTwofa(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password, ?Mage_Core_Controller_Request_Http $request = null): bool
    {
        $this->prelogin($username, $password, $request);
        $requireTwofa = (bool) $this->getRequireTwofa();
        $this->unsRequireTwofa();
        return $requireTwofa;
    }

    /**
     * Start a passkey login of $username: return the WebAuthn arguments, and keep the challenge in the session.
     *
     * @throws Mage_Core_Exception when the user has no passkey
     */
    public function getPasskeyLoginArgs(#[\SensitiveParameter] string $username): stdClass
    {
        /** @var Mage_Admin_Model_User $user */
        $user = $this->_factory->getModel('admin/user');
        return $user->loadByUsername($username)->getPasskeyGetArgs();
    }

    /**
     * Try to login user in admin
     * @return Mage_Admin_Model_User|null
     */
    public function login(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password, ?Mage_Core_Controller_Request_Http $request = null, #[\SensitiveParameter] ?string $twofaVerificationCode = null)
    {
        if (empty($username) || empty($password)) {
            return null;
        }

        $limiter = $this->getLoginRateLimiter();
        if ($limiter->tooManyAttempts()) {
            $e = new Mage_Core_Exception_TooManyRequests(
                Mage::helper('core')->__('Too many requests. Please try again later.'),
                self::LOGIN_RATE_LIMIT_WINDOW,
            );
            $this->_loginFailed($e, $request, $username, $e->getMessage());
            return null;
        }

        $user = null;

        try {
            /** @var Mage_Admin_Model_User $user */
            $user = $this->_factory->getModel('admin/user');
            $user->login($username, $password, $twofaVerificationCode);
            if ($user->getId()) {
                $this->renewSession();

                // Skip the admin-menu cache flush for keyless (RSS basic-auth) logins, which
                // re-run login() on every poll: they never render the admin menu, so flushing
                // it each poll would rebuild it for every real admin on their next page view.
                if (Mage::getSingleton('adminhtml/url')->useSecretKey()) {
                    Mage::getSingleton('adminhtml/url')->renewSecretUrls();
                }
                $this->setIsFirstPageAfterLogin(true);
                $this->setUser($user);
                $this->setAcl(null);
                $this->refreshAcl($user);
                if ($backendLocale = $user->getBackendLocale()) {
                    Mage::getSingleton('adminhtml/session')->setLocale($backendLocale);
                }

                // The redirect policy bails out on an empty request (RSS basic-auth logins),
                // so do not pay for building the keyed alternative url on that path.
                $redirectUrl = $request
                    ? $this->_urlPolicy->getRedirectUrl($user, $request, $this->_getRequestUri())
                    : null;
                if ($redirectUrl) {
                    Mage::dispatchEvent('admin_session_user_login_success', ['user' => $user]);
                    $this->_response->clearHeaders()
                        ->setRedirect($redirectUrl)
                        ->sendHeadersAndExit();
                }
            } else {
                Mage::throwException(Mage::helper('adminhtml')->__('Invalid User Name or Password.'));
            }
        } catch (Mage_Core_Exception $e) {
            $limiter->hit();
            $e->setMessage(
                Mage::helper('adminhtml')->__('You did not sign in correctly or your account is temporarily disabled.'),
            );
            $this->_loginFailed($e, $request, $username, $e->getMessage());
        } catch (Exception $e) {
            $message = Mage::helper('adminhtml')->__('An error occurred while logging in.');
            $this->_loginFailed($e, $request, $username, $message);
        }

        return $user;
    }

    /**
     * The limit of rejected admin logins of the client. The admin login page and the login page of
     * /api/oauth/authorize call login() and prelogin(), so they share this limit.
     */
    public function getLoginRateLimiter(): \Maho\Security\RateLimiter
    {
        return Mage::helper('core')->rateLimiter(
            'admin_login',
            (int) Mage::getStoreConfig(self::XML_PATH_LOGIN_RATE_LIMIT),
            self::LOGIN_RATE_LIMIT_WINDOW,
        );
    }

    /**
     * Build the ACL of the session again when the acl_version of $user is not the version that the
     * session used for its ACL. Mage_Admin_Model_Resource_User::bumpAclVersion() changes the version,
     * so each session of the user gets the new permissions, not only the first one.
     *
     * @param  Mage_Admin_Model_User $user
     * @return $this
     */
    public function refreshAcl($user = null)
    {
        $user ??= $this->getUser();
        if (!$user) {
            return $this;
        }
        if ($user->getReloadAclFlag() && $user->getId()) {
            // Another session of the user can take the request first, so read the version in all cases
            $resource = $user->getResource();
            $resource->takeReloadAclFlag($user);
            $user->setReloadAclFlag(false)
                ->setOrigData('reload_acl_flag', 0)
                ->setAclVersion($resource->getAclVersion($user));
        }
        $version = $user->getAclVersion() ?? 0;
        // Each user counts its own versions, so a version of another user says nothing about this ACL
        if (!$this->getAcl()
            || $this->getAclVersion() !== $version
            || $this->getData('acl_user_id') !== (int) $user->getId()
        ) {
            $this->setAcl($this->loadAcl());
            $this->setAclVersion($version);
            $this->setData('acl_user_id', (int) $user->getId());
        }
        return $this;
    }

    /**
     * Load the user of the session again, and build its ACL again when its permissions changed.
     * Return false when the user does not exist, or when no role of the ACL holds it: login() refuses such a user.
     */
    public function reloadUser(): bool
    {
        $user = $this->getUser();
        if (!$user?->reload()->getId()) {
            return false;
        }
        $this->refreshAcl($user);
        $acl = $this->getAcl();
        return $acl !== null && $acl->hasRole($user->getAclRole());
    }

    protected function loadAcl(): Mage_Admin_Model_Acl
    {
        return Mage::getResourceModel('admin/acl')->loadAcl();
    }

    /**
     * Check current user permission on resource and privilege
     *
     * Mage::getSingleton('admin/session')->isAllowed('admin/catalog')
     * Mage::getSingleton('admin/session')->isAllowed('catalog')
     *
     * @param   string $resource
     * @param   string $privilege
     * @return bool
     */
    public function isAllowed($resource, $privilege = null)
    {
        $user = $this->getUser();
        $acl = $this->getAcl();

        if ($user && $acl) {
            if (!preg_match('/^admin/', $resource)) {
                $resource = 'admin/' . $resource;
            }

            try {
                return $acl->isAllowed($user->getAclRole(), $resource, $privilege);
            } catch (Exception) {
                try {
                    if (!$acl->hasResource($resource)) {
                        return $acl->isAllowed($user->getAclRole(), null, $privilege);
                    }
                } catch (Exception) {
                }
            }
        }
        return false;
    }

    /**
     * Check if user is logged in
     *
     * @return bool
     */
    public function isLoggedIn()
    {
        return $this->getUser() && $this->getUser()->getId();
    }

    /**
     * Check if it is the first page after successful login
     *
     * @return bool
     */
    public function isFirstPageAfterLogin()
    {
        $this->_isFirstPageAfterLogin ??= $this->getData('is_first_visit', true);
        return $this->_isFirstPageAfterLogin;
    }

    /**
     * Setter whether the current/next page should be treated as first page after login
     *
     * @param bool $value
     * @return static
     */
    public function setIsFirstPageAfterLogin($value)
    {
        $this->_isFirstPageAfterLogin = (bool) $value;
        return $this->setIsFirstVisit($this->_isFirstPageAfterLogin);
    }

    /**
     * The requested url rebuilt with a fresh secret key, for the post-login redirect
     */
    protected function _getRequestUri(): string
    {
        return Mage::getSingleton('adminhtml/url')->getUrl('*/*/*', ['_current' => true]);
    }

    /**
     * Login failed process
     *
     * @param Exception $e
     * @param Mage_Core_Controller_Request_Http|null $request
     * @param string $username
     * @param string $message
     */
    protected function _loginFailed($e, $request, #[\SensitiveParameter] $username, $message)
    {
        try {
            Mage::dispatchEvent('admin_session_user_login_failed', [
                'user_name' => $username,
                'exception' => $e,
            ]);
        } catch (Exception) {
        }

        if ($request && !$request->getParam('messageSent')) {
            Mage::getSingleton('adminhtml/session')->addError($message);
            $request->setParam('messageSent', true);
        }
    }

    public function getAcl(bool $clear = false): ?Mage_Admin_Model_Acl
    {
        return $this->getData('acl', $clear ?: null);
    }

    public function setAcl(?Mage_Admin_Model_Acl $value): static
    {
        return $this->setData('acl', $value);
    }

    public function getAclVersion(bool $clear = false): ?int
    {
        $value = $this->getData('acl_version', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function setAclVersion(?int $value): static
    {
        return $this->setData('acl_version', $value);
    }

    public function getActiveTabId(bool $clear = false): ?int
    {
        $value = $this->getData('active_tab_id', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function setActiveTabId(?int $value): static
    {
        return $this->setData('active_tab_id', $value);
    }

    public function setAttributeData(array|false|null $value): static
    {
        return $this->setData('attribute_data', $value);
    }

    public function getIndirectLogin(bool $clear = false): ?bool
    {
        $value = $this->getData('indirect_login', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function setIndirectLogin(?bool $value = true): static
    {
        return $this->setData('indirect_login', $value);
    }

    public function setIsFirstVisit(?bool $value = true): static
    {
        return $this->setData('is_first_visit', $value);
    }

    public function getPasskeyChallenge(bool $clear = false): ?string
    {
        $value = $this->getData('passkey_challenge', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function setPasskeyChallenge(?string $value): static
    {
        return $this->setData('passkey_challenge', $value);
    }

    public function getShowTwofaVerificationCode(bool $clear = false): ?bool
    {
        $value = $this->getData('show_twofa_verification_code', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function setShowTwofaVerificationCode(?bool $value = true): static
    {
        return $this->setData('show_twofa_verification_code', $value);
    }

    public function getSyncProcessStopWatch(bool $clear = false): ?bool
    {
        $value = $this->getData('sync_process_stop_watch', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function setSyncProcessStopWatch(?bool $value = true): static
    {
        return $this->setData('sync_process_stop_watch', $value);
    }

    public function getUser(bool $clear = false): ?Mage_Admin_Model_User
    {
        return $this->getData('user', $clear ?: null);
    }

    public function setUser(?Mage_Admin_Model_User $value): static
    {
        return $this->setData('user', $value);
    }

    public function getUserPasswordChanged(bool $clear = false): ?bool
    {
        $value = $this->getData('user_password_changed', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function setUserPasswordChanged(?bool $value = true): static
    {
        return $this->setData('user_password_changed', $value);
    }

}
