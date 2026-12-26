<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Adminhtml_Model_Email_Template_Preview script elements', function () {
    beforeEach(function () {
        $this->markup = '<script type="application/ld+json">'
            . '{"@context":"http://schema.org","@type":"EmailMessage","description":"Tracking number SAMPLE-TRACK-1234"}'
            . '</script>';
        $this->email = '<html><head><title>New Shipment</title><style>p{color:red}</style>' . $this->markup . '</head>'
            . '<body><p>Your shipment is on the way</p></body></html>';
        $this->preview = new class extends Mage_Adminhtml_Model_Email_Template_Preview {
            public function document(string $html, string $subject): string
            {
                return $this->toPreviewDocument($html, $subject);
            }
        };
    });

    it('removes a script element with its content and keeps the rest of the document', function () {
        $result = Mage_Adminhtml_Model_Email_Template_Preview::stripScriptElements($this->email);

        expect($result)->not->toContain('application/ld+json')
            ->and($result)->not->toContain('schema.org')
            ->and($result)->toContain('<style>p{color:red}</style>')
            ->and($result)->toContain('<p>Your shipment is on the way</p>');
    });

    it('removes a script element of the body', function () {
        $result = Mage_Adminhtml_Model_Email_Template_Preview::stripScriptElements(
            '<p>a</p><script>window.trackIt();</script><p>b</p>',
        );

        expect($result)->toBe('<p>a</p><p>b</p>');
    });

    it('leaves a document without a script element alone', function () {
        $html = '<p>Your shipment is on the way</p>';

        expect(Mage_Adminhtml_Model_Email_Template_Preview::stripScriptElements($html))->toBe($html);
    });

    it('shows no JSON-LD text in the preview document', function () {
        // Regression: the preview prints the Gmail Actions markup of the email as text, because a
        // sanitizer that strips only the tags of a script element leaves its JSON-LD payload in
        // the document, in front of the email content.
        $document = $this->preview->document($this->email, 'Your shipment');

        expect($document)->not->toContain('schema.org')
            ->and($document)->not->toContain('SAMPLE-TRACK-1234')
            ->and($document)->not->toContain('application/ld+json')
            ->and($document)->toContain('Subject: Your shipment')
            ->and($document)->toContain('<style>p{color:red}</style>')
            ->and($document)->toContain('<p>Your shipment is on the way</p>');
    });

    it('drops the Gmail Actions markup of a shipment email from the preview only', function () {
        $order = Mage::getModel('sales/order')
            ->setId(4242)
            ->setStoreId((int) Mage::app()->getDefaultStoreView()->getId())
            ->setIncrementId('900000042')
            ->setProtectCode('a1b2c3');
        $shipment = new class extends Mage_Sales_Model_Order_Shipment {
            /** @var list<Mage_Sales_Model_Order_Shipment_Track> */
            public array $fakeTracks = [];

            #[\Override]
            public function getAllTracks($reload = false): array
            {
                return $this->fakeTracks;
            }
        };
        $shipment->setId(77)->setOrder($order);
        $shipment->fakeTracks = [
            Mage::getModel('sales/order_shipment_track')->setNumber('1Z999AA10123456784'),
        ];

        $template = Mage::getModel('core/email_template')
            ->setTemplateType(Mage_Core_Model_Template::TYPE_HTML)
            ->setTemplateText('<html><head></head><body><p>Your shipment</p></body></html>');

        // The markup is metadata of the sent email: the email keeps it, the preview does not show it.
        $email = $template->getProcessedTemplate(['order' => $order, 'shipment' => $shipment]);
        expect($email)->toContain('<script type="application/ld+json">');

        $document = $this->preview->document($email, 'Your shipment');
        expect($document)->not->toContain('application/ld+json')
            ->and($document)->not->toContain('schema.org')
            ->and($document)->toContain('<p>Your shipment</p>');
    });
});
