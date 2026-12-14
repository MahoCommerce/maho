<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoFrontendTestCase::class);

/**
 * A store in the No Password mode of magic link login accepts no password: not at login and not in a password
 * reset, also for an account that has a password from before.
 */
const PASSWORDLESS_STORE_PASSWORD = 'Password123!';
const PASSWORDLESS_STORE_REFUSAL = 'This store does not use passwords. Log in with the link that we send to your email.';

/**
 * Run the action $action of the storefront account controller with $params, and return the errors that it shows.
 *
 * @param array<string, mixed> $params
 * @return array{errors: list<string>, body: string}
 */
function passwordlessStoreDispatch(string $method, string $action, array $params = []): array
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/customer/account/' . $action, $method, $params));
    $request->setRouteName('customer')
        ->setControllerName('account')
        ->setActionName($action)
        ->setControllerModule('Mage_Customer')
        ->setDispatched(true);
    Mage::app()->setRequest($request);
    $response = new Mage_Core_Controller_Response_Http();
    // Earlier tests can leave messages in the session
    Mage::getSingleton('customer/session')->getMessages(true);

    new Mage_Customer_AccountController($request, $response)->{$action . 'Action'}();

    $errors = array_map(
        fn($message) => $message->getText(),
        Mage::getSingleton('customer/session')->getMessages(true)->getErrors(),
    );
    return ['errors' => array_values($errors), 'body' => (string) $response->getBody()];
}

beforeEach(function () {
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);
    Mage::getSingleton('customer/session')->logout();

    $store = Mage::app()->getStore();
    $store->setConfig('customer/account/enabled_in_frontend', '1');
    $store->setConfig('customer/login/magic_link_enabled', '1');
    $store->setConfig('customer/login/magic_link_registration_mode', Mage_Customer_Model_Config_Registrationmode::MODE_NO_PASSWORD);
    $store->setConfig('customer/password/allow_2fa', '1');
    $store->setConfig('system/smtp/enabled', '');

    $this->customer = Mage::getModel('customer/customer')
        ->setForceConfirmed()
        ->setWebsiteId((int) $store->getWebsiteId())
        ->setEmail('passwordless-' . bin2hex(random_bytes(4)) . '@example.com')
        ->setFirstname('Passwordless')
        ->setLastname('Store')
        ->setPassword(PASSWORDLESS_STORE_PASSWORD)
        ->save();
});

afterEach(function () {
    Mage::getSingleton('customer/session')
        ->unsetData(Mage_Customer_AccountController::TOKEN_SESSION_NAME)
        ->unsetData(Mage_Customer_AccountController::CUSTOMER_ID_SESSION_NAME)
        ->logout();
    Mage::register('isSecureArea', true, true);
    $this->customer->delete();
    Mage::unregister('isSecureArea');
});

it('refuses the password of an existing account at login, right or wrong, with the same message', function () {
    $email = (string) $this->customer->getEmail();

    $right = passwordlessStoreDispatch('POST', 'loginPost', ['login' => ['username' => $email, 'password' => PASSWORDLESS_STORE_PASSWORD]]);
    $loggedIn = Mage::getSingleton('customer/session')->isLoggedIn();
    $wrong = passwordlessStoreDispatch('POST', 'loginPost', ['login' => ['username' => $email, 'password' => 'WrongPassword1!']]);

    expect($right['errors'])->toBe([PASSWORDLESS_STORE_REFUSAL])
        ->and($loggedIn)->toBeFalse()
        ->and($wrong['errors'])->toBe($right['errors']);
});

it('still accepts the password when the store requires a password', function () {
    Mage::app()->getStore()->setConfig('customer/login/magic_link_registration_mode', Mage_Customer_Model_Config_Registrationmode::MODE_REQUIRE_PASSWORD);

    passwordlessStoreDispatch('POST', 'loginPost', ['login' => ['username' => (string) $this->customer->getEmail(), 'password' => PASSWORDLESS_STORE_PASSWORD]]);

    expect(Mage::getSingleton('customer/session')->isLoggedIn())->toBeTrue();
});

it('refuses the password on the prelogin check, so the answer does not tell that the password is right', function () {
    $this->customer->setTwofaSecret(Mage::helper('core/security')->generateTotpSecret())->setTwofaEnabled()->save();

    $result = passwordlessStoreDispatch('POST', 'prelogin', [
        'login' => ['username' => (string) $this->customer->getEmail(), 'password' => PASSWORDLESS_STORE_PASSWORD],
    ]);

    expect(json_decode($result['body'], true)['require_twofa'] ?? false)->toBeFalse();
});

it('sends no password reset email', function () {
    $result = passwordlessStoreDispatch('POST', 'forgotPasswordPost', ['email' => (string) $this->customer->getEmail()]);

    expect($result['errors'])->toBe([PASSWORDLESS_STORE_REFUSAL])
        ->and(Mage::getModel('customer/customer')->load($this->customer->getId())->getRpToken())->toBeEmpty();
});

it('refuses a reset link that the store sent before, and keeps the password', function () {
    $helper = Mage::helper('customer');
    $token = $helper->generateResetPasswordLinkToken();
    $this->customer->changeResetPasswordLinkCustomerId($helper->generateResetPasswordLinkCustomerId($this->customer->getId()));
    $this->customer->changeResetPasswordLinkToken($token);

    $link = passwordlessStoreDispatch('GET', 'resetPassword', ['id' => $this->customer->getId(), 'token' => $token]);
    Mage::getSingleton('customer/session')
        ->setData(Mage_Customer_AccountController::CUSTOMER_ID_SESSION_NAME, (int) $this->customer->getId())
        ->setData(Mage_Customer_AccountController::TOKEN_SESSION_NAME, $token);
    $post = passwordlessStoreDispatch('POST', 'resetPasswordPost', ['password' => 'NewPassword456!', 'confirmation' => 'NewPassword456!']);

    $reloaded = Mage::getModel('customer/customer')->load($this->customer->getId());
    expect($link['errors'])->toBe([PASSWORDLESS_STORE_REFUSAL])
        ->and($post['errors'])->toBe([PASSWORDLESS_STORE_REFUSAL])
        ->and($reloaded->validatePassword('NewPassword456!'))->toBeFalse();
});

it('refuses a password reset through the service', function () {
    $token = Mage::helper('customer')->generateResetPasswordLinkToken();
    $this->customer->changeResetPasswordLinkToken($token);

    expect(fn() => Mage::getService('customer/customer')->resetPassword((string) $this->customer->getEmail(), $token, 'NewPassword456!'))
        ->toThrow(Mage_Core_Exception::class, PASSWORDLESS_STORE_REFUSAL)
        ->and(Mage::getModel('customer/customer')->load($this->customer->getId())->validatePassword('NewPassword456!'))->toBeFalse();
});

it('hides the forgot password dialog of the login page', function () {
    $html = Mage::app()->getLayout()->createBlock('customer/form_login')->setTemplate('customer/form/login.phtml')->toHtml();

    expect($html)->toContain('id="login-form"')
        ->and($html)->not->toContain('id="forgot-password-dialog"');
});
