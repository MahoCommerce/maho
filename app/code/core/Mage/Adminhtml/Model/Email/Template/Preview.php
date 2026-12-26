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
    public const array FIELDS = ['template_subject', 'template_text', 'orig_template_code'];

    /** The items of the sample order: a SKU, a quantity and a price. */
    public const array SAMPLE_ITEMS = [
        ['SAMPLE-1', 2, 30.0],
        ['SAMPLE-2', 1, 50.0],
    ];

    public const float SAMPLE_SHIPPING_AMOUNT = 10.0;

    public const string SAMPLE_INCREMENT_ID = '100000001';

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

    /**
     * A complete script element and its content, as the malicious-code filter of the core reads it.
     *
     * The Gmail Actions markup is a script element in the head of the email, and its JSON-LD
     * payload is metadata of the sent email, not content. A sanitizer that knows only the tags of
     * the element leaves the JSON text behind in the document, where the browser shows it in
     * front of the email content.
     */
    private const string SCRIPT_ELEMENT_PATTERN = '/<script\b(?:[^<]++|<(?!\/script\b))*+<\/script\b[^>]*+>/i';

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
            ->setOrigTemplateCode($draft['data']['orig_template_code'] ?? null)
            ->setDesignConfig(['area' => Mage_Core_Model_App_Area::AREA_FRONTEND, 'store' => (int) $store->getId()]);

        $variables = $this->getSampleVariables($store);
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
     * The variables of the preview. A template uses the ones that it needs. No value comes from a
     * record of the store: the preview page has no login, so it must never show real data.
     *
     * @return array<string, mixed>
     */
    public function getSampleVariables(Mage_Core_Model_Store $store): array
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
            'order_reference' => self::SAMPLE_INCREMENT_ID,
            'scheduled_date' => $today,
            'processed_date' => $today,
            'received_utc' => Mage_Core_Model_Locale::nowUtc(),
            'received_store' => $today,
        ];

        $order = $this->createSampleOrder($store);
        return [
            ...$variables,
            'order' => $order,
            'billing' => $order->getBillingAddress(),
            'payment_html' => Mage::helper('core')->escapeHtml($helper->__('Sample Payment Method')),
            'invoice' => $this->createSampleDocument(Mage::getModel('sales/order_invoice'), $order),
            'shipment' => $this->createSampleDocument(Mage::getModel('sales/order_shipment'), $order)
                ->addTrack(Mage::getModel('sales/order_shipment_track')->setData([
                    'track_number' => self::SAMPLE_TRACK_NUMBER,
                    'title' => $helper->__('Sample Carrier'),
                    'carrier_code' => 'custom',
                ])),
            'creditmemo' => $this->createSampleDocument(Mage::getModel('sales/order_creditmemo'), $order),
        ];
    }

    /**
     * An order of $store that exists only in memory, with the sample customer, the sample items and
     * one address of each type.
     */
    protected function createSampleOrder(Mage_Core_Model_Store $store): Mage_Sales_Model_Order
    {
        $helper = Mage::helper('adminhtml');
        $currency = $store->getBaseCurrencyCode();
        $subtotal = 0.0;

        $order = Mage::getModel('sales/order')->setData([
            'increment_id' => self::SAMPLE_INCREMENT_ID,
            'store_id' => (int) $store->getId(),
            'created_at' => Mage_Core_Model_Locale::nowUtc(),
            'customer_firstname' => self::SAMPLE_CUSTOMER['firstname'],
            'customer_lastname' => self::SAMPLE_CUSTOMER['lastname'],
            'customer_email' => self::SAMPLE_CUSTOMER['email'],
            'customer_is_guest' => 0,
            'is_virtual' => 0,
            'base_currency_code' => $currency,
            'order_currency_code' => $currency,
            'store_currency_code' => $currency,
            'global_currency_code' => $currency,
            'shipping_description' => $helper->__('Sample Shipping Method'),
        ]);
        $names = [$helper->__('Sample Product One'), $helper->__('Sample Product Two')];
        foreach (self::SAMPLE_ITEMS as $index => [$sku, $qty, $price]) {
            $rowTotal = $qty * $price;
            $subtotal += $rowTotal;
            $order->addItem(Mage::getModel('sales/order_item')->setData([
                'store_id' => (int) $store->getId(),
                'name' => $names[$index],
                'sku' => $sku,
                'product_type' => Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
                'qty_ordered' => $qty,
                'price' => $price,
                'base_price' => $price,
                'price_incl_tax' => $price,
                'row_total' => $rowTotal,
                'base_row_total' => $rowTotal,
                'row_total_incl_tax' => $rowTotal,
            ]));
        }
        $order->addData($this->getSampleTotals($subtotal));

        foreach ([Mage_Sales_Model_Order_Address::TYPE_BILLING, Mage_Sales_Model_Order_Address::TYPE_SHIPPING] as $type) {
            $order->addAddress(Mage::getModel('sales/order_address')->setData([
                ...self::SAMPLE_ADDRESS,
                'address_type' => $type,
                'country_id' => (string) Mage::getStoreConfig(Mage_Core_Helper_Data::XML_PATH_DEFAULT_COUNTRY, $store),
            ]));
        }
        return $order;
    }

    /**
     * Fill $document, such as an invoice, with all the items and the totals of $order.
     *
     * @template TDocument of Mage_Sales_Model_Order_Invoice|Mage_Sales_Model_Order_Shipment|Mage_Sales_Model_Order_Creditmemo
     * @param TDocument $document
     * @return TDocument
     */
    protected function createSampleDocument(
        Mage_Sales_Model_Order_Invoice|Mage_Sales_Model_Order_Shipment|Mage_Sales_Model_Order_Creditmemo $document,
        Mage_Sales_Model_Order $order,
    ): Mage_Sales_Model_Order_Invoice|Mage_Sales_Model_Order_Shipment|Mage_Sales_Model_Order_Creditmemo {
        $document->setData([
            'increment_id' => self::SAMPLE_INCREMENT_ID,
            'store_id' => $order->getStoreId(),
            'created_at' => $order->getCreatedAt(),
            'base_currency_code' => $order->getBaseCurrencyCode(),
            'order_currency_code' => $order->getOrderCurrencyCode(),
            ...$this->getSampleTotals((float) $order->getSubtotal()),
        ]);
        $document->setOrder($order);
        foreach ($order->getAllItems() as $orderItem) {
            $data = [
                'name' => $orderItem->getName(),
                'sku' => $orderItem->getSku(),
                'qty' => $orderItem->getQtyOrdered(),
                'price' => $orderItem->getPrice(),
                'price_incl_tax' => $orderItem->getPriceInclTax(),
                'row_total' => $orderItem->getRowTotal(),
                'row_total_incl_tax' => $orderItem->getRowTotalInclTax(),
            ];
            if ($document instanceof Mage_Sales_Model_Order_Invoice) {
                $document->addItem(Mage::getModel('sales/order_invoice_item')->setData($data)->setOrderItem($orderItem));
            } elseif ($document instanceof Mage_Sales_Model_Order_Shipment) {
                $document->addItem(Mage::getModel('sales/order_shipment_item')->setData($data)->setOrderItem($orderItem));
            } else {
                $document->addItem(Mage::getModel('sales/order_creditmemo_item')->setData($data)->setOrderItem($orderItem));
            }
        }
        return $document;
    }

    /**
     * @return array<string, float>
     */
    protected function getSampleTotals(float $subtotal): array
    {
        $grandTotal = $subtotal + self::SAMPLE_SHIPPING_AMOUNT;
        return [
            'subtotal' => $subtotal,
            'base_subtotal' => $subtotal,
            'shipping_amount' => self::SAMPLE_SHIPPING_AMOUNT,
            'base_shipping_amount' => self::SAMPLE_SHIPPING_AMOUNT,
            'tax_amount' => 0.0,
            'base_tax_amount' => 0.0,
            'discount_amount' => 0.0,
            'base_discount_amount' => 0.0,
            'grand_total' => $grandTotal,
            'base_grand_total' => $grandTotal,
        ];
    }

    /**
     * Remove every complete script element of $html, with its content.
     */
    public static function stripScriptElements(string $html): string
    {
        return (string) preg_replace(self::SCRIPT_ELEMENT_PATTERN, '', $html);
    }

    /**
     * Sanitize the body of $html, and add the subject, the markers of the content and the script
     * that keeps the scroll position of the editor and of the preview together.
     */
    protected function toPreviewDocument(string $html, string $subject): string
    {
        // The script payloads of the email are not content: drop them whole, while they are still
        // script elements, so no JSON-LD text of the Gmail Actions markup shows in the preview.
        $html = self::stripScriptElements($html);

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
