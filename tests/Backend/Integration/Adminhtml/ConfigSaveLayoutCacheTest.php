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

function configSaveMinimalLayout(string $value): void
{
    $params = [
        'section' => 'checkout',
        'groups' => ['options' => ['fields' => ['minimal_layout' => ['value' => $value]]]],
    ];
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/index.php/admin/system_config/save/section/checkout', 'POST', $params),
    );
    $request->setRouteName('adminhtml')
        ->setControllerName('system_config')
        ->setActionName('save')
        ->setParam('section', 'checkout')
        ->setDispatched(true);
    Mage::app()->setRequest($request);

    $controller = new Mage_Adminhtml_System_ConfigController($request, new Mage_Core_Controller_Response_Http());
    try {
        $controller->saveAction();
    } catch (Throwable) {
        // The trailing redirect builds an admin url that needs no assertion here
    }
    Mage::getSingleton('adminhtml/session')->getMessages(true);
}

beforeEach(function () {
    $this->user = AdminRoleFixture::login(['admin/system/config', 'admin/system/config/checkout']);
});

afterEach(function () {
    AdminRoleFixture::delete($this->user);
    Mage::getConfig()->deleteConfig('checkout/options/minimal_layout');
    Mage::getConfig()->reinit();
    Mage::app()->reinitStores();
    Mage::app()->cleanCache([Mage_Core_Model_Layout_Update::LAYOUT_GENERAL_CACHE_TAG]);
});

it('shows a change of Use Minimal Checkout Layout on a checkout layout that is in the cache', function () {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
    Mage::app()->getCache()->unbanUse('layout');
    $checkoutLayoutXml = fn(): string => Mage::getModel('core/layout_update')
        ->load(['default', 'checkout_onepage_index'])->asString();

    configSaveMinimalLayout('1');
    expect($checkoutLayoutXml())->toContain('header_minimal.phtml');

    configSaveMinimalLayout('0');
    expect($checkoutLayoutXml())->not->toContain('header_minimal.phtml');
});
