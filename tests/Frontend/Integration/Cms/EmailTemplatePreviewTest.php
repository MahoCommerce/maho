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

beforeEach(function (): void {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
});

afterEach(function (): void {
    Mage::unregister(Mage_Cms_Model_Preview::REGISTRY_KEY);
});

it('renders the draft as a whole email, with the subject, the content markers and the frame script', function (): void {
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

it('removes a script from the content of the draft', function (): void {
    $html = emailPreviewRender('<p>Safe</p><script>alert("draft")</script><p><img src="x" onerror="alert(1)"></p>');

    expect($html)->toContain('Safe')
        ->not->toContain('alert("draft")')
        ->not->toContain('onerror');
});

it('shows a sample order with its items, addresses and documents, and reads no order of the store', function (): void {
    $latest = Mage::getResourceModel('sales/order_collection')->setOrder('entity_id', 'DESC')->setPageSize(1)->getFirstItem();
    $realNumber = (string) $latest->getIncrementId();

    $html = html_entity_decode(emailPreviewRender(
        '<p>Order {{var order.increment_id}} of {{var order.getCustomerName()}}</p>'
        . '<p>{{layout handle="sales_email_order_items" order=$order}}</p>'
        . '<p>{{var order.getBillingAddress().format(\'html\')}}</p>'
        . '<p>Invoice {{var invoice.increment_id}}, credit memo {{var creditmemo.increment_id}}</p>'
        . '<p>{{block type=\'core/template\' area=\'frontend\' template=\'email/order/shipment/track.phtml\' shipment=$shipment order=$order}}</p>',
    ));
    $sample = Mage_Adminhtml_Model_Email_Template_Preview::SAMPLE_INCREMENT_ID;

    expect($html)->toContain('Order ' . $sample . ' of Alex Sample')
        ->toContain('Sample Product One')
        ->toContain('SAMPLE-2')
        ->toContain('1 Sample Street')
        ->toContain('Invoice ' . $sample . ', credit memo ' . $sample)
        ->toContain(Mage_Adminhtml_Model_Email_Template_Preview::SAMPLE_TRACK_NUMBER)
        ->and($realNumber === '' || $realNumber === $sample || !str_contains($html, $realNumber))->toBeTrue();
});
