<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Tests\Helpers\AdminRoleFixture;

uses(Tests\MahoBackendTestCase::class);

function saveAccountWithFontSize(Mage_Admin_Model_User $user, ?string $fontSize): void
{
    $params = [
        'username' => $user->getUsername(),
        'firstname' => $user->getFirstname(),
        'lastname' => $user->getLastname(),
        'email' => $user->getEmail(),
        'current_password' => 'pest-role-password-1234',
    ];
    if ($fontSize !== null) {
        $params['backend_font_size'] = $fontSize;
    }
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/index.php/admin/system_account/save', 'POST', $params),
    );
    $request->setRouteName('adminhtml')
        ->setControllerName('system_account')
        ->setActionName('save')
        ->setDispatched(true);
    Mage::app()->setRequest($request);

    $controller = new Mage_Adminhtml_System_AccountController($request, new Mage_Core_Controller_Response_Http());
    try {
        $controller->saveAction();
    } catch (Throwable) {
        // The trailing redirect builds an admin url that needs no assertion here
    }
}

beforeEach(function (): void {
    $this->user = AdminRoleFixture::login(['admin/system/myaccount']);
});

afterEach(function (): void {
    AdminRoleFixture::delete($this->user);
});

it('stores the backend font size that the account form posts', function (): void {
    saveAccountWithFontSize($this->user, '110');

    expect(Mage::getModel('admin/user')->load($this->user->getId())->getBackendFontSize())->toBe(110);
});

it('clears the backend font size when the account form posts an empty value', function (): void {
    saveAccountWithFontSize($this->user, '120');
    saveAccountWithFontSize(Mage::getModel('admin/user')->load($this->user->getId()), '');

    expect(Mage::getModel('admin/user')->load($this->user->getId())->getBackendFontSize())->toBeNull();
});

it('keeps the backend font size when the account form posts no value or a malformed value for it', function (?string $posted): void {
    saveAccountWithFontSize($this->user, '120');
    saveAccountWithFontSize(Mage::getModel('admin/user')->load($this->user->getId()), $posted);

    expect(Mage::getModel('admin/user')->load($this->user->getId())->getBackendFontSize())->toBe(120);
})->with([[null], ['110abc'], ['1.1e2']]);

it('refuses a backend font size that is not allowed and keeps the stored one', function (): void {
    saveAccountWithFontSize($this->user, '110');
    Mage::getSingleton('adminhtml/session')->getMessages(true);
    saveAccountWithFontSize(Mage::getModel('admin/user')->load($this->user->getId()), '95');

    $errors = array_map(
        fn($message) => $message->getText(),
        Mage::getSingleton('adminhtml/session')->getMessages(true)->getErrors(),
    );
    expect($errors)->toBe(['Choose a valid backend font size.'])
        ->and(Mage::getModel('admin/user')->load($this->user->getId())->getBackendFontSize())->toBe(110);
});

it('shows the stored backend font size in the account form, and 100 when none is stored', function (?int $stored, int $expected): void {
    $this->user->setBackendFontSize($stored)->save();
    $block = new Mage_Adminhtml_Block_System_Account_Edit_Form();
    $block->setLayout(Mage::app()->getLayout());
    (new ReflectionMethod($block, '_prepareForm'))->invoke($block);

    expect($block->getForm()->getElement('backend_font_size')->getValue())->toBe($expected);
})->with([
    [null, 100],
    [110, 110],
]);
