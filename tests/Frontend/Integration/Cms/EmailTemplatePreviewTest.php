<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoFrontendTestCase::class);

/**
 * The Preview pane of the email builder shows the email of the draft with sample data, and never
 * the real customer of the sample order: the preview page has no login.
 */
function emailPreviewRender(string $text, string $subject = 'Hello'): string
{
    /** @var Mage_Cms_Model_Preview $preview */
    $preview = Mage::getSingleton('cms/preview');
    $prepared = $preview->getProvider('email_template')->prepare([
        'template_subject' => $subject,
        'template_text' => $text,
        'template_code' => 'Not part of the draft',
    ]);
    $draftId = $preview->saveDraft([
        'entity' => 'email_template',
        'entity_id' => null,
        'store_id' => (int) Mage::app()->getStore()->getId(),
        'admin_user_id' => 1,
        'admin_origin' => 'https://admin.example.com',
        'context_page_id' => null,
        'data' => $prepared['data'],
    ]);

    Mage::unregister(Mage_Cms_Model_Preview::REGISTRY_KEY);
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('http://localhost/cms/preview/view/' . $draftId));
    $request->setRouteName('cms')
        ->setControllerName('preview')
        ->setActionName('view')
        ->setParam('draft', $draftId)
        ->setDispatched(true);
    Mage::app()->setRequest($request);
    $response = new Mage_Core_Controller_Response_Http();
    new Mage_Cms_PreviewController($request, $response)->viewAction();

    return (string) $response->getBody();
}

/**
 * The latest record of $collection in the current store view, as the preview picks it.
 */
function emailPreviewLatest(string $collection): Mage_Core_Model_Abstract
{
    return Mage::getResourceModel($collection)
        ->addFieldToFilter('store_id', (int) Mage::app()->getStore()->getId())
        ->setOrder('entity_id', 'DESC')
        ->setPageSize(1)
        ->getFirstItem();
}

beforeEach(function () {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
});

afterEach(function () {
    Mage::unregister(Mage_Cms_Model_Preview::REGISTRY_KEY);
});

it('keeps only the subject and the text of the posted form', function () {
    $prepared = Mage::getSingleton('cms/preview')->getProvider('email_template')->prepare([
        'template_subject' => 'Subject', 'template_text' => '<p>Text</p>', 'template_code' => 'Code', 'template_styles' => 'p{}',
    ]);

    expect($prepared)->toBe(['data' => ['template_subject' => 'Subject', 'template_text' => '<p>Text</p>'], 'warnings' => []]);
});

it('renders the draft as a whole email, with the subject, the content markers and the frame script', function () {
    $html = emailPreviewRender('<h1>Draft heading</h1><p>Draft text for {{var customer.name}}</p>', 'Hi {{var customer.name}}');

    expect($html)->toContain('<!DOCTYPE html>')
        ->toContain('@media')
        ->toContain('Subject: Hi Alex Sample')
        ->toContain('Draft heading')
        ->toContain('Draft text for Alex Sample')
        ->toContain('mage/cms/preview-frame.js')
        ->and(strpos($html, Mage_Cms_Model_Preview::MARKER_START))->toBeLessThan(strpos($html, 'Draft heading'))
        ->and(strpos($html, Mage_Cms_Model_Preview::MARKER_END))->toBeGreaterThan(strpos($html, 'Draft text for'));
});

it('removes a script from the content of the draft', function () {
    $html = emailPreviewRender('<p>Safe</p><script>alert("draft")</script><p><img src="x" onerror="alert(1)"></p>');

    expect($html)->toContain('Safe')
        ->not->toContain('alert("draft")')
        ->not->toContain('onerror');
});

it('shows the latest order with a sample customer in place of the real one', function () {
    $order = emailPreviewLatest('sales/order_collection');
    if (!$order->getId()) {
        $this->markTestSkipped('The store view has no order.');
    }
    $realName = (string) $order->getBillingAddress()?->getLastname();
    $realEmail = (string) $order->getCustomerEmail();

    // The sanitizer writes the @ of an email as an entity
    $html = html_entity_decode(emailPreviewRender('<p>{{var order.getCustomerName()}} {{var order.customer_email}}</p><p>{{var order.getBillingAddress().format(\'html\')}}</p>'));

    expect($html)->toContain('Alex Sample')
        ->toContain('alex.sample@example.com')
        ->toContain('1 Sample Street')
        ->and($realName === '' || !str_contains($html, $realName))->toBeTrue()
        ->and($realEmail === '' || !str_contains($html, $realEmail))->toBeTrue();
});

it('shows the latest invoice when the template names one', function () {
    $invoice = emailPreviewLatest('sales/order_invoice_collection');
    if (!$invoice->getId()) {
        $this->markTestSkipped('The store view has no invoice.');
    }

    $html = emailPreviewRender('<p>Invoice {{var invoice.increment_id}} of order {{var order.increment_id}}</p>');

    expect($html)->toContain('Invoice ' . $invoice->getIncrementId() . ' of order ' . $invoice->getOrder()->getIncrementId());
});
