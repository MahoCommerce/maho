<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

afterEach(function (): void {
    unset($_SERVER['HTTP_REFERER']);
});

it('offers the newsletter variables on a newsletter page', function (string $referer): void {
    // getServer() reads $_SERVER, not the server bag of the request
    $_SERVER['HTTP_REFERER'] = $referer;
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/index.php/admin/system_variable/wysiwygPlugin'));
    $response = new Mage_Core_Controller_Response_Http();

    new Mage_Adminhtml_System_VariableController($request, $response)->wysiwygPluginAction();

    expect($response->getBody())->toContain('subscriber.getUnsubscriptionLink()');
})->with([
    'the queue editor' => 'http://localhost/admin/newsletter_queue/edit/id/1/',
    'the source view of a template' => 'http://localhost/admin/newsletter_template/edit/id/1/',
]);

it('gives a custom variable name with no escape, because the dialog escapes it', function (): void {
    $variable = Mage::getModel('core/variable')->setCode('rd_' . uniqid())->setName('R&D')->save();

    try {
        expect(array_column(Mage::getModel('core/variable')->getVariablesOptionArray(), 'label'))->toContain('R&D');
    } finally {
        $variable->delete();
    }
});

it('clears the variables of the last default template when the next one declares none', function (): void {
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create(
        '/index.php/admin/system_email_template/defaultTemplate',
        'POST',
        ['code' => 'feedmanager_feed_failure'],
    ));
    $response = new Mage_Core_Controller_Response_Http();

    new Mage_Adminhtml_System_Email_TemplateController($request, $response)->defaultTemplateAction();

    expect(Mage::helper('core')->jsonDecode($response->getBody()))
        ->toMatchArray(['orig_template_variables' => '', 'template_variables' => '[]']);
});
