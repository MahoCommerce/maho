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
    // Another test can leave an order with no address as the latest one
    $hasAddress = $order->getBillingAddress() !== null;
    $realName = (string) $order->getBillingAddress()?->getLastname();
    $realEmail = (string) $order->getCustomerEmail();

    // The sanitizer writes the @ of an email as an entity
    $html = html_entity_decode(emailPreviewRender('<p>{{var order.getCustomerName()}} {{var order.customer_email}}</p><p>{{var order.getBillingAddress().format(\'html\')}}</p>'));

    expect($html)->toContain('Alex Sample')
        ->toContain('alex.sample@example.com')
        ->and(!$hasAddress || str_contains($html, '1 Sample Street'))->toBeTrue()
        ->and($realName === '' || !str_contains($html, $realName))->toBeTrue()
        ->and($realEmail === '' || !str_contains($html, $realEmail))->toBeTrue();
});

it('removes the gift messages and the tracking numbers of the sample order', function () {
    $provider = new class extends Mage_Adminhtml_Model_Email_Template_Preview {
        public function replace(Mage_Sales_Model_Order $order, Mage_Sales_Model_Order_Shipment $shipment): void
        {
            $this->replaceCustomerData($order);
            $this->replaceTrackNumbers($order, $shipment);
        }
    };
    $item = Mage::getModel('sales/order_item')->setData('gift_message_id', 6);
    $order = Mage::getModel('sales/order')->setData('gift_message_id', 5)->addItem($item);
    $track = Mage::getModel('sales/order_shipment_track')->setData('track_number', 'REAL-NUMBER-1');
    $shipment = Mage::getModel('sales/order_shipment')->setOrder($order)->addTrack($track);

    $provider->replace($order, $shipment);

    expect($order->getGiftMessageId())->toBeNull()
        ->and($item->getGiftMessageId())->toBeNull()
        ->and($shipment->getAllTracks()[0]->getNumber())->toBe(Mage_Adminhtml_Model_Email_Template_Preview::SAMPLE_TRACK_NUMBER);
});

it('shows the latest invoice when the template names one', function () {
    $invoice = emailPreviewLatest('sales/order_invoice_collection');
    if (!$invoice->getId()) {
        $this->markTestSkipped('The store view has no invoice.');
    }

    $html = emailPreviewRender('<p>Invoice {{var invoice.increment_id}} of order {{var order.increment_id}}</p>');

    expect($html)->toContain('Invoice ' . $invoice->getIncrementId() . ' of order ' . $invoice->getOrder()->getIncrementId());
});
