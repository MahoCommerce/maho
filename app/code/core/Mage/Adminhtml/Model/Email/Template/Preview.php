<?php

/**
 * Live preview of an email builder template.
 *
 * The preview fills the template with sample data: the latest order, invoice, shipment or credit memo
 * of the store view, with the name, the email and the addresses of a sample customer. The real
 * customer of that order never shows, because the preview page has no login.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_Email_Template_Preview extends Mage_Cms_Model_Preview_Provider_Abstract
{
    public const array FIELDS = ['template_subject', 'template_text'];

    /** The sales documents that a template can show, in the order that the preview looks for them. */
    public const array SALES_DOCUMENTS = [
        'creditmemo' => 'sales/order_creditmemo_collection',
        'shipment' => 'sales/order_shipment_collection',
        'invoice' => 'sales/order_invoice_collection',
    ];

    public const array SAMPLE_CUSTOMER = [
        'firstname' => 'Alex',
        'lastname' => 'Sample',
        'email' => 'alex.sample@example.com',
    ];

    public const array SAMPLE_ADDRESS = [
        'firstname' => 'Alex',
        'middlename' => null,
        'lastname' => 'Sample',
        'prefix' => null,
        'suffix' => null,
        'company' => null,
        'street' => '1 Sample Street',
        'city' => 'Springfield',
        'postcode' => '12345',
        'telephone' => '555-0100',
        'fax' => null,
        'vat_id' => null,
        'email' => 'alex.sample@example.com',
    ];

    public const string SAMPLE_TRACK_NUMBER = 'SAMPLE-TRACK-1234';

    #[\Override]
    public function prepare(array $post): array
    {
        return ['data' => $this->pick($post, self::FIELDS), 'warnings' => []];
    }

    /**
     * Send the email of the draft as the whole page. The renderer of the email builder makes the head
     * of the document, and the content goes through the sanitizer, as in the Preview Template window.
     */
    #[\Override]
    public function render(Mage_Core_Controller_Front_Action $action, array $draft): bool
    {
        $store = Mage::app()->getStore($draft['store_id']);
        $text = (string) ($draft['data']['template_text'] ?? '');

        $template = $this->createTemplate()
            ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
            ->setTemplateText($text)
            ->setTemplateSubject((string) ($draft['data']['template_subject'] ?? ''))
            ->setDesignConfig(['area' => Mage_Core_Model_App_Area::AREA_FRONTEND, 'store' => (int) $store->getId()]);

        $variables = $this->getSampleVariables($store, $text);
        $html = $template->getProcessedTemplate($variables);
        $subject = $template->getProcessedTemplateSubject($variables);

        $action->getResponse()->setBody($this->toPreviewDocument($html, $subject));
        return true;
    }

    /**
     * The template that renders the draft.
     */
    protected function createTemplate(): Mage_Core_Model_Email_Template
    {
        return Mage::getModel('core/email_template');
    }

    /**
     * The preview sends a document, not a layout, so no block is the target.
     */
    #[\Override]
    public function isTarget(Mage_Core_Block_Abstract $block, array $draft): bool
    {
        return false;
    }

    /**
     * The variables of the preview. A template uses the ones that it needs.
     *
     * @return array<string, mixed>
     */
    public function getSampleVariables(Mage_Core_Model_Store $store, string $text): array
    {
        $helper = Mage::helper('adminhtml');
        $today = Mage::helper('core')->formatDate(null, Mage_Core_Model_Locale::FORMAT_TYPE_LONG);
        $name = self::SAMPLE_CUSTOMER['firstname'] . ' ' . self::SAMPLE_CUSTOMER['lastname'];

        $variables = [
            'customer' => Mage::getModel('customer/customer')->setData([
                ...self::SAMPLE_CUSTOMER,
                'store_id' => (int) $store->getId(),
                'website_id' => (int) $store->getWebsiteId(),
            ]),
            'customer_name' => $name,
            'customer_email' => self::SAMPLE_CUSTOMER['email'],
            'email' => self::SAMPLE_CUSTOMER['email'],
            'new_email' => 'alex.new@example.com',
            'sender_name' => 'Sam Sender',
            'recipient_name' => $name,
            'comment' => $helper->__('This is a sample comment.'),
            'message' => $helper->__('This is a sample message.'),
            'data' => new \Maho\DataObject([
                'name' => $name,
                'email' => self::SAMPLE_CUSTOMER['email'],
                'telephone' => self::SAMPLE_ADDRESS['telephone'],
                'comment' => $helper->__('This is a sample message.'),
            ]),
            'subscriber' => Mage::getModel('newsletter/subscriber')->setData([
                'subscriber_email' => self::SAMPLE_CUSTOMER['email'],
                'store_id' => (int) $store->getId(),
            ]),
            'code' => 'SAMPLE-CODE-1234',
            'formatted_amount' => $store->formatPrice(50, false),
            'expiry_date' => $today,
            'link_hours' => 24,
            'link_url' => $store->getBaseUrl(),
            'account_url' => $store->getUrl('customer/account'),
            'back_url' => $store->getBaseUrl(),
            'request_id' => 1001,
            'request_type' => $helper->__('Data export'),
            'reason' => $helper->__('This is a sample reason.'),
            'order_reference' => '100000001',
            'scheduled_date' => $today,
            'processed_date' => $today,
            'received_utc' => Mage_Core_Model_Locale::nowUtc(),
            'received_store' => $today,
        ];

        [$documentKey, $document] = $this->findSalesDocument($store, $text);
        $order = $document?->getOrder() ?? $this->findLatest('sales/order_collection', $store);
        if (!$order instanceof Mage_Sales_Model_Order || !$order->getId()) {
            return $variables;
        }

        $this->replaceCustomerData($order);
        $this->replaceTrackNumbers($order, $document);
        $variables['order'] = $order;
        $variables['billing'] = $order->getBillingAddress();
        $variables['payment_html'] = $this->getPaymentHtml($order);
        if ($document !== null) {
            $document->setOrder($order);
            $variables[$documentKey] = $document;
        }
        return $variables;
    }

    /**
     * The latest sales document that $text names, such as an invoice for `invoice=$invoice`.
     *
     * @return array{0: string|null, 1: Mage_Sales_Model_Order_Invoice|Mage_Sales_Model_Order_Shipment|Mage_Sales_Model_Order_Creditmemo|null}
     */
    protected function findSalesDocument(Mage_Core_Model_Store $store, string $text): array
    {
        foreach (self::SALES_DOCUMENTS as $key => $collection) {
            if (!preg_match('/\$' . $key . '\b|\b' . $key . '\./', $text)) {
                continue;
            }
            $document = $this->findLatest($collection, $store);
            if ($document instanceof Mage_Sales_Model_Order_Invoice
                || $document instanceof Mage_Sales_Model_Order_Shipment
                || $document instanceof Mage_Sales_Model_Order_Creditmemo
            ) {
                return [$key, $document];
            }
        }
        return [null, null];
    }

    /**
     * The latest record of $collection in $store, else the latest one of any store view.
     */
    protected function findLatest(string $collection, Mage_Core_Model_Store $store): ?Mage_Core_Model_Abstract
    {
        foreach ([(int) $store->getId(), null] as $storeId) {
            $records = Mage::getResourceModel($collection);
            if (!$records instanceof Mage_Core_Model_Resource_Db_Collection_Abstract) {
                return null;
            }
            $records->setOrder('entity_id', 'DESC')->setPageSize(1);
            if ($storeId !== null) {
                $records->addFieldToFilter('store_id', $storeId);
            }
            $record = $records->getFirstItem();
            if ($record->getId()) {
                return $record;
            }
        }
        return null;
    }

    /**
     * Put the sample customer in place of the real one, on the order and on its addresses, and
     * remove the gift messages of the order and of its items. The models stay in memory: the
     * preview never saves them.
     */
    protected function replaceCustomerData(Mage_Sales_Model_Order $order): void
    {
        $order->addData([
            'customer_firstname' => self::SAMPLE_CUSTOMER['firstname'],
            'customer_middlename' => null,
            'customer_lastname' => self::SAMPLE_CUSTOMER['lastname'],
            'customer_prefix' => null,
            'customer_suffix' => null,
            'customer_email' => self::SAMPLE_CUSTOMER['email'],
            'customer_dob' => null,
            'customer_taxvat' => null,
            'customer_note' => null,
            'remote_ip' => null,
            'x_forwarded_for' => null,
            'gift_message_id' => null,
        ]);
        foreach ($order->getAddressesCollection() as $address) {
            $address->addData(self::SAMPLE_ADDRESS);
        }
        foreach ($order->getItemsCollection() as $item) {
            $item->setGiftMessageId(null);
        }
    }

    /**
     * Put a sample number in place of each tracking number of $order and of $document, when
     * $document is a shipment. A carrier shows the address of the customer for a real number.
     */
    protected function replaceTrackNumbers(Mage_Sales_Model_Order $order, ?Mage_Core_Model_Abstract $document): void
    {
        $collections = [$order->getTracksCollection()];
        if ($document instanceof Mage_Sales_Model_Order_Shipment) {
            $collections[] = $document->getTracksCollection();
        }
        foreach ($collections as $tracks) {
            foreach ($tracks as $track) {
                $track->setData('track_number', self::SAMPLE_TRACK_NUMBER);
            }
        }
    }

    /**
     * The title of the payment method. The information block of a payment can show a card number
     * or the email of a payer, so the preview leaves it out.
     */
    protected function getPaymentHtml(Mage_Sales_Model_Order $order): string
    {
        $payment = $order->getPayment();
        if (!$payment) {
            return '';
        }
        try {
            $title = (string) $payment->getMethodInstance()->getTitle();
        } catch (Mage_Core_Exception) {
            $title = (string) $payment->getMethod();
        }
        return Mage::helper('core')->escapeHtml($title);
    }

    /**
     * Sanitize the body of $html, and add the subject, the markers of the content and the script
     * that keeps the scroll position of the editor and of the preview together.
     */
    protected function toPreviewDocument(string $html, string $subject): string
    {
        if (!preg_match('/^(.*?<body\b[^>]*>)(.*)(<\/body>.*)$/is', $html, $parts)) {
            $parts = ['', '', $html, ''];
        }
        $helper = Mage::helper('core');
        $body = Mage::getSingleton('core/input_filter_maliciousCode')->filter($parts[2]);
        $subjectBar = '<div style="padding: 10px 16px; font: 13px/1.4 -apple-system, \'Segoe UI\', Roboto, Arial, sans-serif;'
            . ' color: #374151; background: #f3f4f6; border-bottom: 1px solid #d1d5db;">'
            . $helper->escapeHtml(Mage::helper('adminhtml')->__('Subject: %s', $subject)) . '</div>';
        $script = '<script src="' . $helper->escapeUrl(Mage::getBaseUrl('js') . 'mage/cms/preview-frame.js') . '"></script>';

        return $parts[1] . $subjectBar . Mage_Cms_Model_Preview::MARKER_START . $body
            . Mage_Cms_Model_Preview::MARKER_END . $script . $parts[3];
    }
}
