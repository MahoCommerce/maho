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
 * @method Mage_Admin_Model_Resource_User _getResource()
 * @method Mage_Admin_Model_Resource_User getResource()
 * @method Mage_Admin_Model_Resource_User_Collection getResourceCollection()
 *
 * @method bool hasNewPassword()
 * @method $this unsNewPassword()
 * @method bool hasPassword()
 * @method bool hasPasswordConfirmation()
 * @method $this unsPasswordConfirmation()
 *
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * The extra data of an administrator, with these keys and the keys that extensions add.
 * - configState: the open or closed state of each fieldset of the configuration pages, by fieldset ID
 * - indirect_login: true when the administrator logged in once through the HTTP authentication of an RSS feed
 * @phpstan-type UserExtra array{configState?: array<string, string|int>, indirect_login?: bool, ...<string, mixed>}
 */
class Mage_Admin_Model_User extends Mage_Core_Model_Abstract
{
    /**
     * Configuration paths for email templates and identities
     */
    public const string XML_PATH_FORGOT_EMAIL_TEMPLATE    = 'admin/emails/forgot_email_template';
    public const string XML_PATH_FORGOT_EMAIL_IDENTITY    = 'admin/emails/forgot_email_identity';
    public const string XML_PATH_STARTUP_PAGE             = 'admin/startup/page';

    /** Configuration paths for notifications */
    public const string XML_PATH_ADDITIONAL_EMAILS             = 'general/additional_notification_emails/admin_user_create';
    public const string XML_PATH_NOTIFICATION_EMAILS_TEMPLATE  = 'admin/emails/admin_notification_email_template';

    /**
     * Configuration path for minimum length of admin password
     */
    public const string XML_PATH_MIN_ADMIN_PASSWORD_LENGTH = 'admin/security/min_admin_password_length';

    /**
     * Authentication error codes
     */
    public const int AUTH_ERR_ACCOUNT_INACTIVE = 1;
    public const int AUTH_ERR_ACCESS_DENIED = 2;
    public const int AUTH_ERR_2FA_INVALID = 3;

    /**
     * Model event prefix
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'admin_user';

    /**
     * Admin role
     *
     * @var Mage_Admin_Model_Roles
     */
    protected $_role;

    /**
     * Available resources flag
     *
     * @var bool
     */
    protected $_hasAvailableResources = true;

    /**
     * The reset password link token that this instance issued. The store keeps only its hash in rp_token, so this
     * instance keeps the token for the email that carries the link.
     */
    protected ?string $_resetPasswordLinkToken = null;

    /**
     * Initialize user model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('admin/user');
    }

    #[\Override]
    protected function _beforeSave()
    {
        $data = [
            'firstname' => $this->getFirstname(),
            'lastname'  => $this->getLastname(),
            'email'     => $this->getEmail(),
            'modified'  => Mage::app()->getLocale()->formatDateForDb('now'),
            'extra'     => is_string($extra = $this->getData('extra')) ? $extra : Mage::helper('core')->jsonEncode($extra),
        ];

        if ($this->getId() > 0) {
            $data['user_id'] = $this->getId();
        }

        if ($this->getUsername()) {
            $data['username'] = $this->getUsername();
        }

        if ($this->getNewPassword()) {
            // Change user password
            $data['password'] = $this->_getEncodedPassword($this->getNewPassword());
            $data['new_password'] = $data['password'];
            // A new password ends the password reset link that the user asked for before
            $data['rp_token'] = null;
            $data['rp_token_created_at'] = null;
            $sessionUser = $this->getSession()->getUser();
            if ($sessionUser && $sessionUser->getId() == $this->getId()) {
                $this->getSession()->setUserPasswordChanged();
            }
        } elseif ($this->getPassword() && $this->getPassword() != $this->getOrigData('password')) {
            // New user password
            $data['password'] = $this->_getEncodedPassword($this->getPassword());
        } elseif (!$this->getPassword() && $this->getOrigData('password') // Change user data
            || $this->getPassword() == $this->getOrigData('password')     // Retrieve user password
        ) {
            $data['password'] = $this->getOrigData('password');
        }

        $this->cleanPasswordsValidationData();

        if (!is_null($this->getIsActive())) {
            $data['is_active'] = (int) $this->getIsActive();
        }

        $this->addData($data);

        return parent::_beforeSave();
    }

    /**
     * @return Mage_Admin_Model_Session
     */
    protected function getSession()
    {
        return  Mage::getSingleton('admin/session');
    }

    #[\Override]
    public function save()
    {
        if (!$this->getPasswordEnabled() && !($this->getPasskeyPublicKey() || $this->getPasskeyCredentialIdHash())) {
            // Forcing password-enabled if there's no passkey
            $this->setPasswordEnabled();
        }
        return parent::save();
    }

    /**
     * Save admin user extra data (like configuration sections state)
     *
     * @param UserExtra $data
     */
    public function saveExtra(array $data): static
    {
        $this->_getResource()->saveExtra($this, Mage::helper('core')->jsonEncode($data));
        return $this;
    }

    /**
     * Save user roles
     *
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function saveRelations()
    {
        $this->_getResource()->_saveRelations($this);
        return $this;
    }

    /**
     * Retrieve user roles
     *
     * @return list<int>
     */
    public function getRoles(): array
    {
        return $this->_getResource()->getRoles($this);
    }

    /**
     * Get admin role model
     *
     * @return Mage_Admin_Model_Roles
     */
    public function getRole()
    {
        if ($this->_role === null) {
            $this->_role = Mage::getModel('admin/roles');
            $roles = $this->getRoles();
            if ($roles && isset($roles[0]) && $roles[0]) {
                $this->_role->load($roles[0]);
            }
        }
        return $this->_role;
    }

    /**
     * Unassign user from his current role
     *
     * @return $this
     */
    public function deleteFromRole()
    {
        $this->_getResource()->deleteFromRole($this);
        return $this;
    }

    /**
     * Check if such combination role/user exists
     */
    public function roleUserExists(): bool
    {
        return $this->_getResource()->roleUserExists($this) !== [];
    }

    /**
     * Assign user to role
     *
     * @return $this
     */
    public function add()
    {
        $this->_getResource()->add($this);
        return $this;
    }

    /**
     * Check if user exists based on its id, username and email
     */
    public function userExists(): bool
    {
        return $this->_getResource()->userExists($this) !== false;
    }

    #[\Override]
    public function getCollection(): Mage_Admin_Model_Resource_User_Collection
    {
        return Mage::getResourceModel('admin/user_collection');
    }

    /**
     * Send email with reset password confirmation link
     *
     * The link carries the token that changeResetPasswordLinkToken() issued on this instance. The store keeps only
     * its hash, so issue the token on the same instance before you send the email.
     *
     * @return $this
     */
    public function sendPasswordResetConfirmationEmail()
    {
        /** @var Mage_Core_Model_Email_Template_Mailer $mailer */
        $mailer = Mage::getModel('core/email_template_mailer');
        $emailInfo = Mage::getModel('core/email_info');
        $emailInfo->addTo($this->getEmail(), $this->getName());
        $mailer->addEmailInfo($emailInfo);

        // Set all required params and send emails
        $mailer->setSender(Mage::getStoreConfig(self::XML_PATH_FORGOT_EMAIL_IDENTITY));
        $mailer->setStoreId(0);
        $mailer->setTemplateId(Mage::getStoreConfig(self::XML_PATH_FORGOT_EMAIL_TEMPLATE));
        $mailer->setTemplateParams([
            'user' => $this->_getResetPasswordLinkEmailUser(),
        ]);
        $mailer->send();

        return $this;
    }

    /**
     * Return a copy of the user for the email template, with the token in rp_token in place of its hash.
     */
    protected function _getResetPasswordLinkEmailUser(): self
    {
        return (clone $this)->setRpToken($this->_resetPasswordLinkToken);
    }

    /**
     * Retrieve user name
     *
     * @param string $separator
     * @return string
     */
    public function getName($separator = ' ')
    {
        return $this->getFirstname() . $separator . $this->getLastname();
    }

    #[\Override]
    public function getId(): ?int
    {
        return $this->getUserId();
    }

    /**
     * Get user ACL role
     *
     * @return string
     */
    public function getAclRole()
    {
        return 'U' . $this->getUserId();
    }

    /**
     * Authenticate username and password and save loaded record
     * @throws Mage_Core_Exception
     */
    public function authenticate(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $twofaVerificationCode = null): bool
    {
        try {
            Mage::dispatchEvent('admin_user_authenticate_before', [
                'username' => $username,
                'user'     => $this,
            ]);
            $this->loadByUsername($username);

            if (!$this->getId()) {
                throw new Mage_Core_Exception(
                    Mage::helper('adminhtml')->__('Access denied.'),
                    self::AUTH_ERR_ACCESS_DENIED,
                );
            }

            $useCaseSensitiveLogin = Mage::getStoreConfigFlag('admin/security/use_case_sensitive_login');
            if ($useCaseSensitiveLogin && $this->getUsername() !== $username) {
                throw new Mage_Core_Exception(
                    Mage::helper('adminhtml')->__('Access denied.'),
                    self::AUTH_ERR_ACCESS_DENIED,
                );
            }

            $usedPasskey = false;
            $needsTwofa = true;

            $passkeyEnabled = $this->isPasskeyEnabled();
            if ($passkeyEnabled && json_validate($password)) {
                $passkeyData = json_decode($password);
                $clientDataJSON = base64_decode($passkeyData->clientDataJSON ?? '');
                $authenticatorData = base64_decode($passkeyData->authenticatorData ?? '');
                $signature = base64_decode($passkeyData->signature ?? '');

                $publicKey = $this->getPasskeyPublicKey();
                $challenge = $this->getSession()->getPasskeyChallenge();
                if ($challenge) {
                    $this->getSession()->unsPasskeyChallenge();

                    $webAuthn = Mage::helper('admin/auth')->getWebAuthn();
                    $usedPasskey = $webAuthn->processGet($clientDataJSON, $authenticatorData, $signature, $publicKey, $challenge);

                    $authenticatorObj = Mage::helper('admin/auth')->getWebAuthnAttestationAuthenticatorData($authenticatorData);
                    $needsTwofa = !$authenticatorObj->getUserVerified();
                }
            }

            if (!$usedPasskey) {
                if (!$this->getPasswordEnabled()) {
                    throw new Mage_Core_Exception(
                        Mage::helper('adminhtml')->__('Access denied.'),
                        self::AUTH_ERR_ACCESS_DENIED,
                    );
                }

                if (!$this->validatePasswordHash($password, $this->getPassword())) {
                    throw new Mage_Core_Exception(
                        Mage::helper('adminhtml')->__('Access denied.'),
                        self::AUTH_ERR_ACCESS_DENIED,
                    );
                }

                // Upgrade hash version
                if (!$this->getPasswordUpgraded() && $this->passwordHashNeedsUpgrade()) {
                    $this->setNewPassword($password)
                        ->setForceNewPassword(true)
                        ->setPasswordUpgraded(true)
                        ->save();
                }
            }

            if ($needsTwofa && $this->getTwofaEnabled()) {
                $secret = $this->getTwofaSecret();
                if (!Mage::helper('core/security')->verifyTotpCode($secret, $twofaVerificationCode ?? '')) {
                    throw new Mage_Core_Exception(
                        Mage::helper('adminhtml')->__('2FA verification code is invalid.'),
                        self::AUTH_ERR_2FA_INVALID,
                    );
                }
            }

            if ($this->getIsActive() != '1') {
                throw new Mage_Core_Exception(
                    Mage::helper('adminhtml')->__('This account is inactive.'),
                    self::AUTH_ERR_ACCOUNT_INACTIVE,
                );
            }

            if (!$this->hasAssigned2Role($this->getId())) {
                throw new Mage_Core_Exception(
                    Mage::helper('adminhtml')->__('Access denied.'),
                    self::AUTH_ERR_ACCESS_DENIED,
                );
            }

            Mage::dispatchEvent('admin_user_authenticate_after', [
                'username' => $username,
                'user'     => $this,
                'result'   => true,
            ]);

            return true;

        } catch (Mage_Core_Exception $e) {
            Mage::dispatchEvent('admin_user_authenticate_failed', [
                'username' => $username,
                'user'     => $this,
                'error'    => $e,
            ]);
            $this->unsetData();
            throw $e;
        } catch (Exception $e) {
            $this->unsetData();
            throw $e;
        }
    }

    /**
     * Get Passkey CreateArgs object
     * @throws Mage_Core_Exception
     */
    public function getPasskeyCreateArgs(): stdClass
    {
        $webAuthn = Mage::helper('admin/auth')->getWebAuthn();
        $createArgs = $webAuthn->getCreateArgs(
            decbin($this->getId()), // User ID
            $this->getUsername(),   // User Name
            $this->getName(),       // Display Name
            60000,                  // Timeout
        );
        $this->getSession()->setPasskeyChallenge($webAuthn->getChallenge()->getBinaryString());

        return $createArgs;
    }

    /**
     * Get Passkey GetArgs object
     * @throws Mage_Core_Exception
     */
    public function getPasskeyGetArgs(): stdClass
    {
        if (!$this->getPasskeyCredentialIdHash() || !$this->getPasskeyPublicKey()) {
            Mage::throwException(Mage::helper('adminhtml')->__('You did not sign in correctly or your account is temporarily disabled.'));
        }

        $webAuthn = Mage::helper('admin/auth')->getWebAuthn();
        $getArgs = $webAuthn->getGetArgs([ base64_decode($this->getPasskeyCredentialIdHash()) ]);
        $this->getSession()->setPasskeyChallenge($webAuthn->getChallenge()->getBinaryString());

        return $getArgs;
    }

    /**
     * Validate and set new passkey data
     *
     * @param array{attestationObject: string, clientDataJSON: string} $data
     * @throws Mage_Core_Exception
     */
    public function setPasskeyData(array $data): void
    {
        $challenge = $this->getSession()->getPasskeyChallenge();
        $attestationObject = base64_decode($data['attestationObject']);
        $clientDataJSON = base64_decode($data['clientDataJSON']);

        if (!$challenge || !$attestationObject || !$clientDataJSON) {
            Mage::throwException(Mage::helper('adminhtml')->__('Missing required fields'));
        }

        $webAuthn = Mage::helper('admin/auth')->getWebAuthn();
        $result = $webAuthn->processCreate(
            $clientDataJSON,
            $attestationObject,
            $challenge,
        );

        $credentialId = base64_encode($result->credentialId);
        $publicKey = $result->credentialPublicKey;

        // Check if another user already has this credential
        $existingUser = Mage::getModel('admin/user')->getCollection()
            ->addFieldToFilter('passkey_credential_id_hash', $credentialId)
            ->getFirstItem();
        if ($existingUser->getId() && $existingUser->getId() != $this->getId()) {
            Mage::throwException(Mage::helper('adminhtml')->__('Passkey credential already registered to another user.'));
        }

        // Store the credential and public key, pending save
        $this->setPasskeyCredentialIdHash($credentialId)
            ->setPasskeyPublicKey($publicKey);
        if ($this->getPasswordEnabled() === null) {
            $this->setPasswordEnabled(false);
        }
    }

    public function isPasskeyEnabled(): bool
    {
        return $this->getPasskeyCredentialIdHash() && $this->getPasskeyPublicKey();
    }

    /**
     * Apply a 2FA on/off change. Turning 2FA on demands a valid code, otherwise the
     * user saves a secret they never scanned and locks themselves out at the next login.
     *
     * @throws Mage_Core_Exception
     */
    public function applyTwofaChange(bool $enabled, #[\SensitiveParameter] string $verificationCode): self
    {
        if ($enabled && !$this->getTwofaEnabled()) {
            $secret = (string) $this->getTwofaSecret();
            if ($secret === '' || !Mage::helper('core/security')->verifyTotpCode($secret, $verificationCode)) {
                Mage::throwException(Mage::helper('adminhtml')->__('Invalid 2FA verification code'));
            }
        }

        return $this->setTwofaEnabled((bool) $enabled);
    }

    public function validatePasswordHash(#[\SensitiveParameter] string $string1, string $string2): bool
    {
        return Mage::helper('core')->validateHash($string1, $string2);
    }

    public function passwordHashNeedsUpgrade(): bool
    {
        return Mage::helper('core')->hashNeedsUpgrade((string) $this->getPassword());
    }

    /**
     * @throws Mage_Core_Exception
     */
    public function login(#[\SensitiveParameter] string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $twofaVerificationCode = null): self
    {
        if ($this->authenticate($username, $password, $twofaVerificationCode)) {
            $this->getResource()->recordLogin($this);
            Mage::getSingleton('core/session')->renewFormKey();
        }
        return $this;
    }

    /**
     * Reload current user
     *
     * @return $this
     */
    public function reload()
    {
        $id = $this->getId();
        $oldPassword = $this->getPassword();
        $this->setId(null);
        $this->load($id);
        $isUserPasswordChanged = $this->getSession()->getUserPasswordChanged();
        if (!$isUserPasswordChanged && $this->getPassword() !== $oldPassword) {
            $this->setId(null);
        } elseif ($isUserPasswordChanged) {
            $this->getSession()->setUserPasswordChanged(false);
        }
        // A disabled user loses the sessions that it opened before
        if (!$this->getIsActive()) {
            $this->setId(null);
        }
        return $this;
    }

    public function loadByUsername(#[\SensitiveParameter] string $username): static
    {
        // MySQL strips NUL bytes from a varchar value and SQLite refuses to quote them,
        // so 'admin\0' must never resolve to 'admin' nor turn into a 500
        if (str_contains($username, "\0")) {
            return $this;
        }
        return $this->load($username, 'username');
    }

    /**
     * Check if user is assigned to any role
     *
     * @param int|Mage_Admin_Model_User $user
     * @return list<array<string, DbValue>>|null
     */
    public function hasAssigned2Role($user): ?array
    {
        return $this->getResource()->hasAssigned2Role($user);
    }

    /**
     * Retrieve encoded password
     *
     * @param string $password
     * @return string
     */
    protected function _getEncodedPassword(#[\SensitiveParameter] $password)
    {
        return Mage::helper('core')->getHashPassword($password);
    }

    /**
     * Find first menu item that user is able to access
     *
     * @param Mage_Core_Model_Config_Element|\Maho\Simplexml\Element $parent
     * @param string $path
     * @param int $level
     * @return string
     */
    public function findFirstAvailableMenu($parent = null, $path = '', $level = 0)
    {
        if ($parent == null) {
            $parent = Mage::getSingleton('admin/config')->getAdminhtmlConfig()->getNode('menu');
        }
        foreach ($parent->children() as $childName => $child) {
            $aclResource = 'admin/' . $path . $childName;
            if (Mage::getSingleton('admin/session')->isAllowed($aclResource)) {
                if (!$child->children) {
                    return (string) $child->action;
                }
                $action = $this->findFirstAvailableMenu($child->children, $path . $childName . '/', $level + 1);
                return $action ?: (string) $child->action;
            }
        }
        $this->_hasAvailableResources = false;
        return '*/*/denied';
    }

    /**
     * Check if user has available resources
     *
     * @return bool
     */
    public function hasAvailableResources()
    {
        return $this->_hasAvailableResources;
    }

    /**
     * Find admin start page url
     *
     * @return string
     */
    public function getStartupPageUrl()
    {
        $startupPage = Mage::getStoreConfig(self::XML_PATH_STARTUP_PAGE);
        $aclResource = 'admin/' . $startupPage;
        if (Mage::getSingleton('admin/session')->isAllowed($aclResource)) {
            $nodePath = 'menu/' . implode('/children/', explode('/', $startupPage)) . '/action';
            $url = (string) Mage::getSingleton('admin/config')->getAdminhtmlConfig()->getNode($nodePath);
            if ($url) {
                return $url;
            }
        }
        return $this->findFirstAvailableMenu();
    }

    /**
     * Validate user attribute values.
     * Returns TRUE or array of errors. An observer of admin_user_validate can add an error with the name of a field as key.
     *
     * @return array<int|string, string>|true the error messages, by field name or by position
     */
    public function validate(): array|true
    {
        $errors = new ArrayObject();

        if (!Mage::helper('core')->isValidNotBlank($this->getUsername())) {
            $errors->append(Mage::helper('adminhtml')->__('User Name is required field.'));
        }

        if (!Mage::helper('core')->isValidNotBlank($this->getFirstname())) {
            $errors->append(Mage::helper('adminhtml')->__('First Name is required field.'));
        }

        if (!Mage::helper('core')->isValidNotBlank($this->getLastname())) {
            $errors->append(Mage::helper('adminhtml')->__('Last Name is required field.'));
        }

        if (!Mage::helper('core')->isValidNotBlank($this->getEmail()) || !Mage::helper('core')->isValidEmail($this->getEmail())) {
            $errors->append(Mage::helper('adminhtml')->__('Please enter a valid email.'));
        }

        if ($this->hasNewPassword()) {
            $password = $this->getNewPassword();
        } elseif ($this->hasPassword()) {
            $password = $this->getPassword();
        }
        if (isset($password)) {
            $minAdminPasswordLength = $this->getMinAdminPasswordLength();
            if (Mage::helper('core/string')->strlen($password) < $minAdminPasswordLength) {
                $errors->append(Mage::helper('adminhtml')
                    ->__('Password must be at least of %d characters.', $minAdminPasswordLength));
            }

            if (!preg_match('/[a-z]/iu', $password) || !preg_match('/[0-9]/u', $password)) {
                $errors->append(Mage::helper('adminhtml')
                    ->__('Password must include both numeric and alphabetic characters.'));
            }

            if ($this->hasPasswordConfirmation() && $password != $this->getPasswordConfirmation()) {
                $errors->append(Mage::helper('adminhtml')->__('Password confirmation must be same as password.'));
            }

            Mage::dispatchEvent('admin_user_validate', [
                'user' => $this,
                'errors' => $errors,
            ]);
        }

        if ($this->userExists()) {
            $errors->append(Mage::helper('adminhtml')->__('A user with the same user name or email already exists.'));
        }

        if (count($errors) === 0) {
            return true;
        }

        return (array) $errors;
    }

    /**
     * Validate password against current user password
     * Returns true or array of errors.
     *
     * @return list<string>|true
     */
    public function validateCurrentPassword(#[\SensitiveParameter] ?string $password): array|true
    {
        $result = [];

        if (!Mage::helper('core')->isValidNotBlank($password)) {
            $result[] = Mage::helper('adminhtml')->__('Current password field cannot be empty.');
        } elseif (is_null($this->getId()) || !Mage::helper('core')->validateHash($password, $this->getPassword())) {
            $result[] = Mage::helper('adminhtml')->__('Invalid current password.');
        }

        if (empty($result)) {
            $result = true;
        }
        return $result;
    }

    /**
     * Change reset password link token
     *
     * Sets the hash of a new reset password link token and its creation time, which save() stores. This instance
     * keeps the token itself for sendPasswordResetConfirmationEmail().
     *
     * @param string $newResetPasswordLinkToken
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function changeResetPasswordLinkToken($newResetPasswordLinkToken)
    {
        if (!is_string($newResetPasswordLinkToken) || empty($newResetPasswordLinkToken)) {
            throw Mage::exception('Mage_Core', Mage::helper('adminhtml')->__('Invalid password reset token.'));
        }
        $this->_resetPasswordLinkToken = $newResetPasswordLinkToken;
        $this->setRpToken(hash('sha256', $newResetPasswordLinkToken));
        $currentDate = Mage::app()->getLocale()->formatDateForDb('now');
        $this->setRpTokenCreatedAt($currentDate);

        return $this;
    }

    /**
     * Return whether $token is the current reset password link token of the user and is not expired. Compare the
     * hash of $token with the stored hash.
     */
    public function validateResetPasswordLinkToken(#[\SensitiveParameter] mixed $token): bool
    {
        if (!is_string($token) || $token === '' || $this->isResetPasswordLinkTokenExpired()) {
            return false;
        }

        return hash_equals(
            (string) $this->getRpToken(),
            hash('sha256', $token),
        );
    }

    /**
     * Check if current reset password link token is expired
     *
     * @return bool
     */
    public function isResetPasswordLinkTokenExpired()
    {
        $resetPasswordLinkToken = $this->getRpToken();
        $resetPasswordLinkTokenCreatedAt = $this->getRpTokenCreatedAt();

        if (empty($resetPasswordLinkToken) || empty($resetPasswordLinkTokenCreatedAt)) {
            return true;
        }

        $tokenExpirationPeriod = Mage::helper('admin')->getResetPasswordLinkExpirationPeriod();

        $currentDate = Mage::app()->getLocale()->nowUtc();
        $currentTimestamp = strtotime($currentDate);
        $tokenTimestamp = strtotime($resetPasswordLinkTokenCreatedAt);
        if ($tokenTimestamp > $currentTimestamp) {
            return true;
        }

        $hoursDifference = floor(($currentTimestamp - $tokenTimestamp) / (60 * 60));
        if ($hoursDifference >= $tokenExpirationPeriod) {
            return true;
        }

        return false;
    }

    /**
     * Clean password's validation data (password, current_password, new_password, password_confirmation)
     *
     * @return $this
     */
    public function cleanPasswordsValidationData()
    {
        $this->setData('password');
        $this->setData('current_password');
        $this->setData('new_password');
        $this->setData('password_confirmation');
        return $this;
    }

    /**
     * Send notification to general Contact and additional emails when new admin user created.
     * You can declare additional emails in Mage_Core general/additional_notification_emails/admin_user_create node.
     *
     * @param Mage_Admin_Model_User $user
     * @return $this
     */
    public function sendAdminNotification($user)
    {
        // define general contact Name and Email
        $generalContactName = Mage::getStoreConfig('trans_email/ident_general/name');
        $generalContactEmail = Mage::getStoreConfig('trans_email/ident_general/email');

        // collect general and additional emails
        $emails = $this->getUserCreateAdditionalEmail();
        $emails[] = $generalContactEmail;

        /** @var Mage_Core_Model_Email_Template_Mailer $mailer */
        $mailer    = Mage::getModel('core/email_template_mailer');
        $emailInfo = Mage::getModel('core/email_info');
        $emailInfo->addTo(array_filter($emails, boolval(...)), $generalContactName);
        $mailer->addEmailInfo($emailInfo);

        // Set all required params and send emails
        $mailer->setSender([
            'name'  => $generalContactName,
            'email' => $generalContactEmail,
        ]);
        $mailer->setStoreId(0);
        $mailer->setTemplateId(Mage::getStoreConfig(self::XML_PATH_NOTIFICATION_EMAILS_TEMPLATE));
        $mailer->setTemplateParams([
            'user' => $user,
        ]);
        $mailer->send();

        return $this;
    }

    /**
     * Get additional emails for notification from config.
     *
     * @return list<string>
     */
    public function getUserCreateAdditionalEmail(): array
    {
        $emails = str_replace(' ', '', Mage::getStoreConfig(self::XML_PATH_ADDITIONAL_EMAILS));
        return explode(',', $emails);
    }

    /**
     * Retrieve minimum length of admin password
     *
     * @return int
     */
    public function getMinAdminPasswordLength()
    {
        $minLength = Mage::getStoreConfigAsInt(self::XML_PATH_MIN_ADMIN_PASSWORD_LENGTH);
        $absoluteMinLength = Mage_Core_Model_App::ABSOLUTE_MIN_PASSWORD_LENGTH;
        return ($minLength < $absoluteMinLength) ? $absoluteMinLength : $minLength;
    }

    /**
     * Retrieve unencrypted value of twofa_secret
     */
    public function getTwofaSecret(): ?string
    {
        if ($this->hasData('twofa_secret')) {
            return Mage::helper('core')->decrypt($this->_getData('twofa_secret'));
        }
        return null;
    }

    /**
     * Store encrypted value of twofa_secret
     */
    public function setTwofaSecret(#[\SensitiveParameter] ?string $secret): self
    {
        if ($secret === null) {
            $this->setData('twofa_secret');
        } else {
            $encrypted = Mage::helper('core')->getEncryptor()->encrypt($secret);
            $this->setData('twofa_secret', $encrypted);
        }
        return $this;
    }

    public function getAclVersion(): ?int
    {
        $value = $this->getData('acl_version');
        return $value === null ? null : (int) $value;
    }

    public function setAclVersion(?int $value): static
    {
        return $this->setData('acl_version', $value);
    }

    public function getCreated(): ?string
    {
        $value = $this->getData('created');
        return $value === null ? null : (string) $value;
    }

    public function setCreated(?string $value): static
    {
        return $this->setData('created', $value);
    }

    public function getEmail(): ?string
    {
        $value = $this->getData('email');
        return $value === null ? null : (string) $value;
    }

    public function setEmail(?string $value): static
    {
        return $this->setData('email', $value);
    }

    /**
     * Return the extra data of the administrator. The resource model decodes the JSON of the extra column when
     * it loads the administrator.
     *
     * @return UserExtra
     */
    public function getExtra(): array
    {
        $value = $this->getData('extra');
        return is_array($value) ? $value : [];
    }

    /**
     * @param UserExtra $value
     */
    public function setExtra(array $value): static
    {
        return $this->setData('extra', $value);
    }

    public function getFirstname(): ?string
    {
        $value = $this->getData('firstname');
        return $value === null ? null : (string) $value;
    }

    public function setFirstname(?string $value): static
    {
        return $this->setData('firstname', $value);
    }

    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(?bool $value = true): static
    {
        return $this->setData('is_active', $value);
    }

    public function getLastname(): ?string
    {
        $value = $this->getData('lastname');
        return $value === null ? null : (string) $value;
    }

    public function setLastname(?string $value): static
    {
        return $this->setData('lastname', $value);
    }

    public function getLogdate(): ?string
    {
        $value = $this->getData('logdate');
        return $value === null ? null : (string) $value;
    }

    public function setLogdate(?string $value): static
    {
        return $this->setData('logdate', $value);
    }

    public function getLognum(): ?int
    {
        $value = $this->getData('lognum');
        return $value === null ? null : (int) $value;
    }

    public function setLognum(?int $value): static
    {
        return $this->setData('lognum', $value);
    }

    public function getModified(): ?string
    {
        $value = $this->getData('modified');
        return $value === null ? null : (string) $value;
    }

    public function setModified(?string $value): static
    {
        return $this->setData('modified', $value);
    }

    public function getNewPassword(): ?string
    {
        $value = $this->getData('new_password');
        return $value === null ? null : (string) $value;
    }

    public function setNewPassword(?string $value): static
    {
        return $this->setData('new_password', $value);
    }

    public function getPasskeyCredentialIdHash(): ?string
    {
        $value = $this->getData('passkey_credential_id_hash');
        return $value === null ? null : (string) $value;
    }

    public function setPasskeyCredentialIdHash(?string $value): static
    {
        return $this->setData('passkey_credential_id_hash', $value);
    }

    public function getPasskeyPublicKey(): ?string
    {
        $value = $this->getData('passkey_public_key');
        return $value === null ? null : (string) $value;
    }

    public function setPasskeyPublicKey(?string $value): static
    {
        return $this->setData('passkey_public_key', $value);
    }

    public function getPassword(): ?string
    {
        $value = $this->getData('password');
        return $value === null ? null : (string) $value;
    }

    public function setPassword(?string $value): static
    {
        return $this->setData('password', $value);
    }

    public function getPasswordConfirmation(): ?string
    {
        $value = $this->getData('password_confirmation');
        return $value === null ? null : (string) $value;
    }

    public function setPasswordConfirmation(?string $value): static
    {
        return $this->setData('password_confirmation', $value);
    }

    public function getPasswordEnabled(): ?bool
    {
        $value = $this->getData('password_enabled');
        return $value === null ? null : (bool) $value;
    }

    public function setPasswordEnabled(?bool $value = true): static
    {
        return $this->setData('password_enabled', $value);
    }

    public function getReloadAclFlag(): ?bool
    {
        $value = $this->getData('reload_acl_flag');
        return $value === null ? null : (bool) $value;
    }

    public function setReloadAclFlag(?bool $value = true): static
    {
        return $this->setData('reload_acl_flag', $value);
    }

    public function getRoleId(): ?int
    {
        $value = $this->getData('role_id');
        return $value === null ? null : (int) $value;
    }

    public function setRoleId(?int $value): static
    {
        return $this->setData('role_id', $value);
    }

    /**
     * @return list<int>|null
     */
    public function getRoleIds(): ?array
    {
        return $this->getData('role_ids');
    }

    /**
     * @param list<int>|null $value
     */
    public function setRoleIds(?array $value): static
    {
        return $this->setData('role_ids', $value);
    }

    public function setRoleUserId(?int $value): static
    {
        return $this->setData('role_user_id', $value);
    }

    public function getRpToken(): ?string
    {
        $value = $this->getData('rp_token');
        return $value === null ? null : (string) $value;
    }

    public function setRpToken(?string $value): static
    {
        return $this->setData('rp_token', $value);
    }

    public function getRpTokenCreatedAt(): ?string
    {
        $value = $this->getData('rp_token_created_at');
        return $value === null ? null : (string) $value;
    }

    public function setRpTokenCreatedAt(?string $value): static
    {
        return $this->setData('rp_token_created_at', $value);
    }

    public function getTwofaEnabled(): ?bool
    {
        $value = $this->getData('twofa_enabled');
        return $value === null ? null : (bool) $value;
    }

    public function setTwofaEnabled(?bool $value = true): static
    {
        return $this->setData('twofa_enabled', $value);
    }

    public function getUserId(): ?int
    {
        $value = $this->getData('user_id');
        return $value === null ? null : (int) $value;
    }

    public function setUserId(?int $value): static
    {
        return $this->setData('user_id', $value);
    }

    public function getUsername(): ?string
    {
        $value = $this->getData('username');
        return $value === null ? null : (string) $value;
    }

    public function setUsername(?string $value): static
    {
        return $this->setData('username', $value);
    }

}
