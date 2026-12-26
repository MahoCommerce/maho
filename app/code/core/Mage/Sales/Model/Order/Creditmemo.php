<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @method Mage_Sales_Model_Resource_Order_Creditmemo _getResource()
 * @method Mage_Sales_Model_Resource_Order_Creditmemo getResource()
 * @method Mage_Sales_Model_Resource_Order_Creditmemo_Collection getCollection()
 * @method Mage_Sales_Model_Resource_Order_Creditmemo_Collection getResourceCollection()
 *
 * @method bool hasBaseShippingAmount()
 *
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Sales_Model_Order_Creditmemo extends Mage_Sales_Model_Abstract
{
    public const int STATE_OPEN        = 1;
    public const int STATE_REFUNDED    = 2;
    public const int STATE_CANCELED    = 3;

    public const string XML_PATH_EMAIL_TEMPLATE               = 'sales_email/creditmemo/template';
    public const string XML_PATH_EMAIL_GUEST_TEMPLATE         = 'sales_email/creditmemo/guest_template';
    public const string XML_PATH_EMAIL_IDENTITY               = 'sales_email/creditmemo/identity';
    public const string XML_PATH_EMAIL_COPY_TO                = 'sales_email/creditmemo/copy_to';
    public const string XML_PATH_EMAIL_COPY_METHOD            = 'sales_email/creditmemo/copy_method';
    public const string XML_PATH_EMAIL_ENABLED                = 'sales_email/creditmemo/enabled';
    public const string XML_PATH_EMAIL_ATTACH_PDF             = 'sales_email/creditmemo/attach_pdf';

    public const string XML_PATH_UPDATE_EMAIL_TEMPLATE        = 'sales_email/creditmemo_comment/template';
    public const string XML_PATH_UPDATE_EMAIL_GUEST_TEMPLATE  = 'sales_email/creditmemo_comment/guest_template';
    public const string XML_PATH_UPDATE_EMAIL_IDENTITY        = 'sales_email/creditmemo_comment/identity';
    public const string XML_PATH_UPDATE_EMAIL_COPY_TO         = 'sales_email/creditmemo_comment/copy_to';
    public const string XML_PATH_UPDATE_EMAIL_COPY_METHOD     = 'sales_email/creditmemo_comment/copy_method';
    public const string XML_PATH_UPDATE_EMAIL_ENABLED         = 'sales_email/creditmemo_comment/enabled';

    public const string REPORT_DATE_TYPE_ORDER_CREATED        = 'order_created';
    public const string REPORT_DATE_TYPE_REFUND_CREATED       = 'refund_created';

    /**
     * Identifier for order history item
     */
    public const string HISTORY_ENTITY_NAME = 'creditmemo';

    /**
     * @var array<int, string>|null the label of each credit memo state, by state ID
     */
    protected static ?array $_states = null;

    /**
     * @var Mage_Sales_Model_Resource_Order_Creditmemo_Item_Collection|Mage_Sales_Model_Order_Creditmemo_Item[]|null
     */
    protected ?Mage_Sales_Model_Resource_Order_Creditmemo_Item_Collection $_items = null;

    protected ?Mage_Sales_Model_Order $_order = null;

    /**
     * @var Mage_Sales_Model_Resource_Order_Creditmemo_Comment_Collection|Mage_Sales_Model_Order_Creditmemo_Comment[]|null
     */
    protected ?Mage_Sales_Model_Resource_Order_Creditmemo_Comment_Collection $_comments = null;

    /**
     * @var array<string, float> the rounding delta of each amount type, by type
     * @deprecated since 27.1 Only roundPrice() uses it.
     */
    protected array $_calculators = [];

    #[\Override]
    protected string $_eventPrefix = 'sales_order_creditmemo';
    #[\Override]
    protected string $_eventObject = 'creditmemo';

    private bool $_isCreatedInCurrentSave = false;

    /**
     * True in the save_after observers of the save that creates the credit memo
     */
    public function isCreatedInCurrentSave(): bool
    {
        return $this->_isCreatedInCurrentSave;
    }

    #[\Override]
    public function save(): static
    {
        // An observer can save the credit memo again during the first save, which then needs its own value back
        $previous = $this->_isCreatedInCurrentSave;
        try {
            return parent::save();
        } finally {
            $this->_isCreatedInCurrentSave = $previous;
        }
    }

    /**
     * Initialize creditmemo resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/order_creditmemo');
    }

    /**
     * Retrieve Creditmemo configuration model
     */
    public function getConfig(): Mage_Sales_Model_Order_Creditmemo_Config
    {
        return Mage::getSingleton('sales/order_creditmemo_config');
    }

    /**
     * Retrieve creditmemo store instance
     */
    #[\Override]
    public function getStore(): Mage_Core_Model_Store
    {
        return $this->getOrder()->getStore();
    }

    /**
     * Declare order for creditmemo
     */
    public function setOrder(Mage_Sales_Model_Order $order): static
    {
        $this->_order = $order;
        $this->setOrderId($order->getId())
            ->setStoreId($order->getStoreId());
        return $this;
    }

    /**
     * Retrieve the order the creditmemo for created for
     */
    public function getOrder(): \Mage_Sales_Model_Order
    {
        if (!$this->_order instanceof Mage_Sales_Model_Order) {
            $this->_order = Mage::getModel('sales/order')->load($this->getOrderId());
        }
        return $this->_order->setHistoryEntityName(self::HISTORY_ENTITY_NAME);
    }

    #[\Override]
    public function getBillingAddress(): ?Mage_Sales_Model_Order_Address
    {
        return $this->getOrder()->getBillingAddress();
    }

    #[\Override]
    public function getShippingAddress(): ?Mage_Sales_Model_Order_Address
    {
        return $this->getOrder()->getShippingAddress();
    }

    public function getItemsCollection(): Mage_Sales_Model_Resource_Order_Creditmemo_Item_Collection
    {
        if (empty($this->_items)) {
            $this->_items = Mage::getResourceModel('sales/order_creditmemo_item_collection')
                ->setCreditmemoFilter((int) $this->getId());

            if ($this->getId()) {
                foreach ($this->_items as $item) {
                    $item->setCreditmemo($this);
                }
            }
        }
        return $this->_items;
    }

    /**
     * @return Mage_Sales_Model_Order_Creditmemo_Item[]
     */
    public function getAllItems(): array
    {
        $items = [];
        foreach ($this->getItemsCollection() as $item) {
            if (!$item->isDeleted()) {
                $items[] =  $item;
            }
        }
        return $items;
    }

    public function getItemById(int $itemId): ?Mage_Sales_Model_Order_Creditmemo_Item
    {
        foreach ($this->getItemsCollection() as $item) {
            if ((int) $item->getId() === $itemId) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Returns credit memo item by its order id
     */
    public function getItemByOrderId(int|string|null $orderId): Mage_Sales_Model_Order_Creditmemo_Item|false
    {
        foreach ($this->getItemsCollection() as $item) {
            if ($item->getOrderItemId() == $orderId) {
                return $item;
            }
        }
        return false;
    }

    /**
     * @throws Exception
     */
    public function addItem(Mage_Sales_Model_Order_Creditmemo_Item $item): static
    {
        $item->setCreditmemo($this)
            ->setParentId($this->getId())
            ->setStoreId($this->getStoreId());
        if (!$item->getId()) {
            $this->getItemsCollection()->addItem($item);
        }
        return $this;
    }

    /**
     * Creditmemo totals collecting
     */
    public function collectTotals(): static
    {
        foreach ($this->getConfig()->getTotalModels() as $model) {
            $model->collect($this);
        }
        return $this;
    }

    /**
     * Round price considering delta
     *
     * @param bool $negative Indicates if we perform addition (true) or subtraction (false) of rounded value
     */
    #[\Deprecated(message: 'round the share of each item with Mage_Core_Model_Store::roundPrice(), which keeps no delta between items', since: '27.1')]
    public function roundPrice(float $price, string $type = 'regular', bool $negative = false): float
    {
        if ($price) {
            $delta = ($negative ? -1 : 1) * ($this->_calculators[$type] ?? 0.0);
            $price += $delta;
            $rounded = $this->getStore()->roundPrice($price);
            $this->_calculators[$type] = ($negative ? -1 : 1) * ($price - $rounded);
            $price = $rounded;
        }
        return $price;
    }

    public function canRefund(): bool
    {
        if ($this->getState() != self::STATE_CANCELED
            && $this->getState() != self::STATE_REFUNDED
            && $this->getOrder()->getPayment()->canRefund()
        ) {
            return true;
        }
        return false;
    }

    /**
     * Check creditmemo cancel action availability
     */
    public function canCancel(): bool
    {
        return $this->getState() == self::STATE_OPEN;
    }

    /**
     * Check invice void action availability
     *
     * @return false
     */
    public function canVoid(): bool
    {
        return false;
    }

    /**
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    public function refund(): static
    {
        $store = Mage::app()->getStore();
        // An inflated adjustment must not refund more than the customer paid, or mint store credit
        if ($store->roundPrice($this->getOrder()->getBaseTotalRefunded() + $this->getBaseGrandTotal()) > $store->roundPrice($this->getOrder()->getBaseTotalPaid())) {
            Mage::throwException(Mage::helper('sales')->__('Refund amount exceeds the order\'s refundable balance'));
        }

        Mage::dispatchEvent('sales_order_creditmemo_refund_before', [$this->_eventObject => $this]);

        $this->setState(self::STATE_REFUNDED);
        $orderRefund = $store->roundPrice($this->getOrder()->getTotalRefunded() + $this->getGrandTotal());
        $baseOrderRefund = $store->roundPrice($this->getOrder()->getBaseTotalRefunded() + $this->getBaseGrandTotal());
        $order = $this->getOrder();
        $order->setBaseTotalRefunded($baseOrderRefund);
        $order->setTotalRefunded($orderRefund);

        $order->setBaseSubtotalRefunded($order->getBaseSubtotalRefunded() + $this->getBaseSubtotal());
        $order->setSubtotalRefunded($order->getSubtotalRefunded() + $this->getSubtotal());

        $order->setBaseTaxRefunded($order->getBaseTaxRefunded() + $this->getBaseTaxAmount());
        $order->setTaxRefunded($order->getTaxRefunded() + $this->getTaxAmount());
        $order->setBaseHiddenTaxRefunded($order->getBaseHiddenTaxRefunded() + $this->getBaseHiddenTaxAmount());
        $order->setHiddenTaxRefunded($order->getHiddenTaxRefunded() + $this->getHiddenTaxAmount());

        $order->setBaseShippingRefunded($order->getBaseShippingRefunded() + $this->getBaseShippingAmount());
        $order->setShippingRefunded($order->getShippingRefunded() + $this->getShippingAmount());

        $order->setBaseShippingTaxRefunded($order->getBaseShippingTaxRefunded() + $this->getBaseShippingTaxAmount());
        $order->setShippingTaxRefunded($order->getShippingTaxRefunded() + $this->getShippingTaxAmount());

        $order->setAdjustmentPositive($order->getAdjustmentPositive() + $this->getAdjustmentPositive());
        $order->setBaseAdjustmentPositive($order->getBaseAdjustmentPositive() + $this->getBaseAdjustmentPositive());

        $order->setAdjustmentNegative($order->getAdjustmentNegative() + $this->getAdjustmentNegative());
        $order->setBaseAdjustmentNegative($order->getBaseAdjustmentNegative() + $this->getBaseAdjustmentNegative());

        $order->setDiscountRefunded($order->getDiscountRefunded() + $this->getDiscountAmount());
        $order->setBaseDiscountRefunded($order->getBaseDiscountRefunded() + $this->getBaseDiscountAmount());

        if ($this->getInvoice()) {
            $this->getInvoice()->setIsUsedForRefund();
            $this->getInvoice()->setBaseTotalRefunded(
                $this->getInvoice()->getBaseTotalRefunded() + $this->getBaseGrandTotal(),
            );
            $this->setInvoiceId($this->getInvoice()->getId());
        }

        if (!$this->getPaymentRefundDisallowed()) {
            $order->getPayment()->refund($this);
        }

        Mage::dispatchEvent('sales_order_creditmemo_refund', [$this->_eventObject => $this]);
        return $this;
    }

    /**
     * Cancel Creditmemo action
     */
    public function cancel(): static
    {
        $this->setState(self::STATE_CANCELED);
        foreach ($this->getAllItems() as $item) {
            $item->cancel();
        }
        $this->getOrder()->getPayment()->cancelCreditmemo($this);

        if ($this->getTransactionId()) {
            $this->getOrder()->setTotalOnlineRefunded(
                $this->getOrder()->getTotalOnlineRefunded() - $this->getGrandTotal(),
            );
            $this->getOrder()->setBaseTotalOnlineRefunded(
                $this->getOrder()->getBaseTotalOnlineRefunded() - $this->getBaseGrandTotal(),
            );
        } else {
            $this->getOrder()->setTotalOfflineRefunded(
                $this->getOrder()->getTotalOfflineRefunded() - $this->getGrandTotal(),
            );
            $this->getOrder()->setBaseTotalOfflineRefunded(
                $this->getOrder()->getBaseTotalOfflineRefunded() - $this->getBaseGrandTotal(),
            );
        }

        $this->getOrder()->setBaseSubtotalRefunded(
            $this->getOrder()->getBaseSubtotalRefunded() - $this->getBaseSubtotal(),
        );
        $this->getOrder()->setSubtotalRefunded($this->getOrder()->getSubtotalRefunded() - $this->getSubtotal());

        $this->getOrder()->setBaseTaxRefunded($this->getOrder()->getBaseTaxRefunded() - $this->getBaseTaxAmount());
        $this->getOrder()->setTaxRefunded($this->getOrder()->getTaxRefunded() - $this->getTaxAmount());

        $this->getOrder()->setBaseShippingRefunded(
            $this->getOrder()->getBaseShippingRefunded() - $this->getBaseShippingAmount(),
        );
        $this->getOrder()->setShippingRefunded($this->getOrder()->getShippingRefunded() - $this->getShippingAmount());

        Mage::dispatchEvent('sales_order_creditmemo_cancel', [$this->_eventObject => $this]);
        return $this;
    }

    /**
     * Register creditmemo
     *
     * Apply to order, order items etc.
     */
    public function register(): static
    {
        if ($this->getId()) {
            Mage::throwException(
                Mage::helper('sales')->__('Cannot register an existing credit memo.'),
            );
        }

        if ($this->getData('is_split_shipping_discount_invoice_refund')
            && !$this->getOfflineRequested() && !$this->getPaymentRefundDisallowed()
            && ($invoice = $this->getInvoice()) && $this->getOrder()->getPayment()->canRefund()
        ) {
            $store = Mage::app()->getStore();
            $baseAmount = $store->roundPrice($this->getBaseGrandTotal());
            if ($store->roundPrice($invoice->getBaseTotalRefunded() + $baseAmount) > $store->roundPrice($invoice->getBaseGrandTotal())) {
                Mage::throwException(Mage::helper('sales')->__('The refund amount exceeds the refundable balance of this invoice.'));
            }
        }

        foreach ($this->getAllItems() as $item) {
            if ($item->getQty() > 0) {
                $item->register();
            } else {
                $item->isDeleted(true);
            }
        }

        $this->setDoTransaction();
        if ($this->getOfflineRequested()) {
            $this->setDoTransaction(false);
        }
        $this->refund();

        if ($this->getDoTransaction()) {
            $this->getOrder()->setTotalOnlineRefunded(
                $this->getOrder()->getTotalOnlineRefunded() + $this->getGrandTotal(),
            );
            $this->getOrder()->setBaseTotalOnlineRefunded(
                $this->getOrder()->getBaseTotalOnlineRefunded() + $this->getBaseGrandTotal(),
            );
        } else {
            $this->getOrder()->setTotalOfflineRefunded(
                $this->getOrder()->getTotalOfflineRefunded() + $this->getGrandTotal(),
            );
            $this->getOrder()->setBaseTotalOfflineRefunded(
                $this->getOrder()->getBaseTotalOfflineRefunded() + $this->getBaseGrandTotal(),
            );
        }

        $this->getOrder()->setBaseTotalInvoicedCost(
            $this->getOrder()->getBaseTotalInvoicedCost() - $this->getBaseCost(),
        );

        $state = $this->getState();
        if (is_null($state)) {
            $this->setState(self::STATE_OPEN);
        }
        return $this;
    }

    /**
     * Retrieve Creditmemo states array
     *
     * @return array<int, string> the label of each credit memo state, by state ID
     */
    public static function getStates(): array
    {
        self::$_states ??= [
            self::STATE_OPEN       => Mage::helper('sales')->__('Pending'),
            self::STATE_REFUNDED   => Mage::helper('sales')->__('Refunded'),
            self::STATE_CANCELED   => Mage::helper('sales')->__('Canceled'),
        ];
        return self::$_states;
    }

    /**
     * Retrieve Creditmemo state name by state identifier
     */
    public function getStateName(?int $stateId = null): string
    {
        $stateId ??= $this->getState();

        if (is_null(self::$_states)) {
            self::getStates();
        }
        return self::$_states[$stateId] ?? Mage::helper('sales')->__('Unknown State');
    }

    public function setShippingAmount(float $amount): static
    {
        $this->setData('shipping_amount', $amount);
        return $this;
    }

    /**
     * @param float|string|null $amount A value that ends with % is a percent of the grand total
     */
    public function setAdjustmentPositive(float|string|null $amount): static
    {
        $amount = trim((string) $amount);
        if (str_ends_with($amount, '%')) {
            $amount = (float) substr($amount, 0, -1);
            $amount = $this->getOrder()->getGrandTotal() * $amount / 100;
        }

        $amount = $this->getStore()->roundPrice($amount);
        $converted = $this->_toOrderCurrency($amount);
        $this->setData('base_adjustment_positive', $amount);
        $this->setData('adjustment_positive', $converted);
        return $this;
    }

    /**
     * @param float|string|null $amount A value that ends with % is a percent of the grand total
     */
    public function setAdjustmentNegative(float|string|null $amount): static
    {
        $amount = trim((string) $amount);
        if (str_ends_with($amount, '%')) {
            $amount = (float) substr($amount, 0, -1);
            $amount = $this->getOrder()->getGrandTotal() * $amount / 100;
        }

        $amount = $this->getStore()->roundPrice($amount);
        $converted = $this->_toOrderCurrency($amount);
        $this->setData('base_adjustment_negative', $amount);
        $this->setData('adjustment_negative', $converted);
        return $this;
    }

    /**
     * The adjustment in the order's own currency, or null when the order carries no rate to it.
     */
    protected function _toOrderCurrency(float $amount): ?float
    {
        // Zero needs no rate, and every memo posts both adjustment fields, most as zero
        if ($amount === 0.0) {
            return 0.0;
        }

        $rate = $this->getOrder()->getStoreToOrderRate();
        if ($rate === null) {
            // Refusing would refuse the refund itself: gateway notifications build these
            // adjustments too, and a gateway retries a failure forever
            Mage::helper('directory')->warnMissingRate(
                (string) $this->getOrder()->getBaseCurrencyCode(),
                (string) $this->getOrder()->getOrderCurrencyCode(),
                'a credit memo adjustment',
            );

            return null;
        }

        return $this->getStore()->roundPrice($amount * (float) $rate);
    }

    /**
     * Adds comment to credit memo with additional possibility to send it to customer via email
     * and show it in customer account
     */
    public function addComment(Mage_Sales_Model_Order_Creditmemo_Comment|string $comment, bool $notify = false, bool $visibleOnFront = false): static
    {
        if (!($comment instanceof Mage_Sales_Model_Order_Creditmemo_Comment)) {
            $comment = Mage::getModel('sales/order_creditmemo_comment')
                ->setComment($comment)
                ->setIsCustomerNotified((bool) $notify)
                ->setIsVisibleOnFront($visibleOnFront);
        }
        $comment->setCreditmemo($this)
            ->setParentId($this->getId())
            ->setStoreId($this->getStoreId());
        if (!$comment->getId()) {
            $this->getCommentsCollection()->addItem($comment);
        }
        $this->_hasDataChanges = true;
        return $this;
    }

    public function getCommentsCollection(bool $reload = false): Mage_Sales_Model_Resource_Order_Comment_Collection_Abstract
    {
        if (is_null($this->_comments) || $reload) {
            $this->_comments = Mage::getResourceModel('sales/order_creditmemo_comment_collection')
                ->setCreditmemoFilter((int) $this->getId())
                ->setCreatedAtOrder();
            /**
             * When credit memo created with adding comment,
             * comments collection must be loaded before we added this comment.
             */
            $this->_comments->load();

            if ($this->getId()) {
                foreach ($this->_comments as $comment) {
                    $comment->setCreditmemo($this);
                }
            }
        }
        return $this->_comments;
    }

    /**
     * Send email with creditmemo data
     */
    public function sendEmail(bool $notifyCustomer = true, string $comment = ''): static
    {
        $order = $this->getOrder();
        $storeId = $order->getStore()->getId();

        if (!Mage::helper('sales')->canSendNewCreditmemoEmail($storeId)) {
            return $this;
        }
        // Get the destination email addresses to send copies to
        $copyTo = $this->_getEmails(self::XML_PATH_EMAIL_COPY_TO);
        $copyMethod = Mage::getStoreConfig(self::XML_PATH_EMAIL_COPY_METHOD, $storeId);
        // Check if at least one recipient is found
        if (!$notifyCustomer && !$copyTo) {
            return $this;
        }

        $paymentBlockHtml = Mage::helper('payment')->getInfoBlockHtmlForStore($order->getPayment(), (int) $storeId);

        // Retrieve corresponding email template id and customer name
        if ($order->getCustomerIsGuest()) {
            $templateId = Mage::getStoreConfig(self::XML_PATH_EMAIL_GUEST_TEMPLATE, $storeId);
            $customerName = $order->getBillingAddress()->getName();
        } else {
            $templateId = Mage::getStoreConfig(self::XML_PATH_EMAIL_TEMPLATE, $storeId);
            $customerName = $order->getCustomerName();
        }

        $attachPdf = Mage::getStoreConfigFlag(self::XML_PATH_EMAIL_ATTACH_PDF, $storeId);

        $mailer = Mage::getModel('core/email_template_mailer');
        if ($notifyCustomer) {
            $emailInfo = Mage::getModel('core/email_info');
            $emailInfo->addTo($order->getCurrentCustomerEmail(), $customerName);
            if ($copyTo && $copyMethod === 'bcc') {
                // Add bcc to customer email
                foreach ($copyTo as $email) {
                    $emailInfo->addBcc($email);
                }
            }
            if ($attachPdf) {
                $this->_addPdfAttachment($emailInfo);
            }
            $mailer->addEmailInfo($emailInfo);
        }

        // Email copies are sent as separated emails if their copy method is 'copy' or a customer should not be notified
        if ($copyTo && ($copyMethod === 'copy' || !$notifyCustomer)) {
            foreach ($copyTo as $email) {
                $emailInfo = Mage::getModel('core/email_info');
                $emailInfo->addTo($email);
                if ($attachPdf) {
                    $this->_addPdfAttachment($emailInfo);
                }
                $mailer->addEmailInfo($emailInfo);
            }
        }

        // Set all required params and send emails
        $mailer->setSender(Mage::getStoreConfig(self::XML_PATH_EMAIL_IDENTITY, $storeId));
        $mailer->setStoreId($storeId);
        $mailer->setTemplateId($templateId);
        $mailer->setTemplateParams([
            'order'        => $order,
            'creditmemo'   => $this,
            'comment'      => $comment,
            'billing'      => $order->getBillingAddress(),
            'payment_html' => $paymentBlockHtml,
        ]);
        $mailer->send();

        if ($notifyCustomer) {
            $this->setEmailSent();
            $this->_getResource()->saveAttribute($this, 'email_sent');
        }

        return $this;
    }

    #[\Override]
    protected function _getPdfAttachmentInfo(): array
    {
        return [
            'source_model'    => 'sales/order_pdf_creditmemo',
            'entity_model'    => 'sales/order_creditmemo',
            'filename_prefix' => 'creditmemo',
        ];
    }

    /**
     * Send email with creditmemo update information
     */
    public function sendUpdateEmail(bool $notifyCustomer = true, string $comment = ''): static
    {
        $order = $this->getOrder();
        $storeId = $order->getStore()->getId();

        if (!Mage::helper('sales')->canSendCreditmemoCommentEmail($storeId)) {
            return $this;
        }
        // Get the destination email addresses to send copies to
        $copyTo = $this->_getEmails(self::XML_PATH_UPDATE_EMAIL_COPY_TO);
        $copyMethod = Mage::getStoreConfig(self::XML_PATH_UPDATE_EMAIL_COPY_METHOD, $storeId);
        // Check if at least one recipient is found
        if (!$notifyCustomer && !$copyTo) {
            return $this;
        }

        // Retrieve corresponding email template id and customer name
        if ($order->getCustomerIsGuest()) {
            $templateId = Mage::getStoreConfig(self::XML_PATH_UPDATE_EMAIL_GUEST_TEMPLATE, $storeId);
            $customerName = $order->getBillingAddress()->getName();
        } else {
            $templateId = Mage::getStoreConfig(self::XML_PATH_UPDATE_EMAIL_TEMPLATE, $storeId);
            $customerName = $order->getCustomerName();
        }

        $mailer = Mage::getModel('core/email_template_mailer');
        if ($notifyCustomer) {
            $emailInfo = Mage::getModel('core/email_info');
            $emailInfo->addTo($order->getCurrentCustomerEmail(), $customerName);
            if ($copyTo && $copyMethod === 'bcc') {
                // Add bcc to customer email
                foreach ($copyTo as $email) {
                    $emailInfo->addBcc($email);
                }
            }
            $mailer->addEmailInfo($emailInfo);
        }

        // Email copies are sent as separated emails if their copy method is 'copy' or a customer should not be notified
        if ($copyTo && ($copyMethod === 'copy' || !$notifyCustomer)) {
            foreach ($copyTo as $email) {
                $emailInfo = Mage::getModel('core/email_info');
                $emailInfo->addTo($email);
                $mailer->addEmailInfo($emailInfo);
            }
        }

        // Set all required params and send emails
        $mailer->setSender(Mage::getStoreConfig(self::XML_PATH_UPDATE_EMAIL_IDENTITY, $storeId));
        $mailer->setStoreId($storeId);
        $mailer->setTemplateId($templateId);
        $mailer->setTemplateParams([
            'order'      => $order,
            'creditmemo' => $this,
            'comment'    => $comment,
            'billing'    => $order->getBillingAddress(),
        ]);
        $mailer->send();

        return $this;
    }

    /**
     * @return list<string>
     */
    protected function _getEmails(string $configPath): array
    {
        $data = Mage::getStoreConfig($configPath, $this->getStoreId());
        if (!empty($data)) {
            return explode(',', $data);
        }
        return [];
    }

    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeDelete(): static
    {
        $this->_protectFromNonAdmin();
        return parent::_beforeDelete();
    }

    #[\Override]
    protected function _afterSave(): static
    {
        if ($this->_items != null) {
            foreach ($this->_items as $item) {
                $item->save();
            }
        }

        if ($this->_comments != null) {
            foreach ($this->_comments as $comment) {
                $comment->save();
            }
        }

        return parent::_afterSave();
    }

    /**
     * Before object save manipulations
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();
        // The resource model clears isObjectNew() before the save_after event
        $this->_isCreatedInCurrentSave = $this->isObjectNew();

        if (!$this->getOrderId()) {
            $this->setOrderId($this->getOrder()->getId());
            $this->setBillingAddressId($this->getOrder()->getBillingAddress()->getId());
        }

        return $this;
    }

    /**
     * Get creditmemos collection filtered by $filter
     *
     * @param array<string, int|string|SqlCondition|null>|null $filter the filter of each field, by field name, as the API sends it
     */
    public function getFilteredCollectionItems(?array $filter = null): Mage_Sales_Model_Resource_Order_Creditmemo_Collection
    {
        return $this->getResourceCollection()->getFiltered($filter);
    }

    /**
     * Checking if the credit memo is last
     */
    public function isLast(): bool
    {
        return array_all($this->getAllItems(), fn(\Mage_Sales_Model_Order_Creditmemo_Item $item): bool => $item->isLast());
    }

    public function getAdjustment(): ?float
    {
        $value = $this->getData('adjustment');
        return $value === null ? null : (float) $value;
    }

    public function setAdjustment(?float $value): static
    {
        return $this->setData('adjustment', $value);
    }

    public function getAdjustmentNegative(): ?float
    {
        $value = $this->getData('adjustment_negative');
        return $value === null ? null : (float) $value;
    }

    public function getAdjustmentPositive(): ?float
    {
        $value = $this->getData('adjustment_positive');
        return $value === null ? null : (float) $value;
    }

    public function setAutomaticallyCreated(?bool $value = true): static
    {
        return $this->setData('automatically_created', $value);
    }

    public function getBaseAdjustment(): ?float
    {
        $value = $this->getData('base_adjustment');
        return $value === null ? null : (float) $value;
    }

    public function setBaseAdjustment(?float $value): static
    {
        return $this->setData('base_adjustment', $value);
    }

    public function getBaseAdjustmentNegative(): ?float
    {
        $value = $this->getData('base_adjustment_negative');
        return $value === null ? null : (float) $value;
    }

    public function setBaseAdjustmentNegative(?float $value): static
    {
        return $this->setData('base_adjustment_negative', $value);
    }

    public function getBaseAdjustmentPositive(): ?float
    {
        $value = $this->getData('base_adjustment_positive');
        return $value === null ? null : (float) $value;
    }

    public function setBaseAdjustmentPositive(?float $value): static
    {
        return $this->setData('base_adjustment_positive', $value);
    }

    public function getBaseCost(): ?float
    {
        $value = $this->getData('base_cost');
        return $value === null ? null : (float) $value;
    }

    public function setBaseCost(?float $value): static
    {
        return $this->setData('base_cost', $value);
    }

    public function getBaseCurrencyCode(): ?string
    {
        $value = $this->getData('base_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setBaseCurrencyCode(?string $value): static
    {
        return $this->setData('base_currency_code', $value);
    }

    public function getBaseDiscountAmount(): ?float
    {
        $value = $this->getData('base_discount_amount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseDiscountAmount(?float $value): static
    {
        return $this->setData('base_discount_amount', $value);
    }

    public function getBaseGrandTotal(): ?float
    {
        $value = $this->getData('base_grand_total');
        return $value === null ? null : (float) $value;
    }

    public function setBaseGrandTotal(?float $value): static
    {
        return $this->setData('base_grand_total', $value);
    }

    public function getBaseHiddenTaxAmount(): ?float
    {
        $value = $this->getData('base_hidden_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseHiddenTaxAmount(?float $value): static
    {
        return $this->setData('base_hidden_tax_amount', $value);
    }

    public function getBaseShippingAmount(): ?float
    {
        $value = $this->getData('base_shipping_amount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseShippingAmount(?float $value): static
    {
        return $this->setData('base_shipping_amount', $value);
    }

    public function getBaseShippingHiddenTaxAmount(): ?float
    {
        $value = $this->getData('base_shipping_hidden_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseShippingHiddenTaxAmount(?float $value): static
    {
        return $this->setData('base_shipping_hidden_tax_amount', $value);
    }

    public function getBaseShippingInclTax(): ?float
    {
        $value = $this->getData('base_shipping_incl_tax');
        return $value === null ? null : (float) $value;
    }

    public function setBaseShippingInclTax(?float $value): static
    {
        return $this->setData('base_shipping_incl_tax', $value);
    }

    public function getBaseShippingTaxAmount(): ?float
    {
        $value = $this->getData('base_shipping_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseShippingTaxAmount(?float $value): static
    {
        return $this->setData('base_shipping_tax_amount', $value);
    }

    public function getBaseSubtotal(): ?float
    {
        $value = $this->getData('base_subtotal');
        return $value === null ? null : (float) $value;
    }

    public function setBaseSubtotal(?float $value): static
    {
        return $this->setData('base_subtotal', $value);
    }

    public function getBaseSubtotalInclTax(): ?float
    {
        $value = $this->getData('base_subtotal_incl_tax');
        return $value === null ? null : (float) $value;
    }

    public function setBaseSubtotalInclTax(?float $value): static
    {
        return $this->setData('base_subtotal_incl_tax', $value);
    }

    public function getBaseTaxAmount(): ?float
    {
        $value = $this->getData('base_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setBaseTaxAmount(?float $value): static
    {
        return $this->setData('base_tax_amount', $value);
    }

    public function getBaseToGlobalRate(): ?float
    {
        $value = $this->getData('base_to_global_rate');
        return $value === null ? null : (float) $value;
    }

    public function setBaseToGlobalRate(?float $value): static
    {
        return $this->setData('base_to_global_rate', $value);
    }

    public function getBaseToOrderRate(): ?float
    {
        $value = $this->getData('base_to_order_rate');
        return $value === null ? null : (float) $value;
    }

    public function setBaseToOrderRate(?float $value): static
    {
        return $this->setData('base_to_order_rate', $value);
    }

    public function getBillingAddressId(): ?int
    {
        $value = $this->getData('billing_address_id');
        return $value === null ? null : (int) $value;
    }

    public function setBillingAddressId(?int $value): static
    {
        return $this->setData('billing_address_id', $value);
    }

    public function getCanVoidFlag(): ?bool
    {
        $value = $this->getData('can_void_flag');
        return $value === null ? null : (bool) $value;
    }

    public function setCanVoidFlag(?bool $value = true): static
    {
        return $this->setData('can_void_flag', $value);
    }

    public function setCommentText(?string $value): static
    {
        return $this->setData('comment_text', $value);
    }

    public function getCreditmemoStatus(): ?int
    {
        $value = $this->getData('creditmemo_status');
        return $value === null ? null : (int) $value;
    }

    public function setCreditmemoStatus(?int $value): static
    {
        return $this->setData('creditmemo_status', $value);
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getCybersourceToken(): ?string
    {
        $value = $this->getData('cybersource_token');
        return $value === null ? null : (string) $value;
    }

    public function setCybersourceToken(?string $value): static
    {
        return $this->setData('cybersource_token', $value);
    }

    public function getDiscountAmount(): ?float
    {
        $value = $this->getData('discount_amount');
        return $value === null ? null : (float) $value;
    }

    public function setDiscountAmount(?float $value): static
    {
        return $this->setData('discount_amount', $value);
    }

    public function getDoTransaction(): ?bool
    {
        $value = $this->getData('do_transaction');
        return $value === null ? null : (bool) $value;
    }

    public function setDoTransaction(?bool $value = true): static
    {
        return $this->setData('do_transaction', $value);
    }

    public function getEmailSent(): ?bool
    {
        $value = $this->getData('email_sent');
        return $value === null ? null : (bool) $value;
    }

    public function setEmailSent(?bool $value = true): static
    {
        return $this->setData('email_sent', $value);
    }

    public function getGlobalCurrencyCode(): ?string
    {
        $value = $this->getData('global_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setGlobalCurrencyCode(?string $value): static
    {
        return $this->setData('global_currency_code', $value);
    }

    public function getGrandTotal(): ?float
    {
        $value = $this->getData('grand_total');
        return $value === null ? null : (float) $value;
    }

    public function setGrandTotal(?float $value): static
    {
        return $this->setData('grand_total', $value);
    }

    public function getHiddenTaxAmount(): ?float
    {
        $value = $this->getData('hidden_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setHiddenTaxAmount(?float $value): static
    {
        return $this->setData('hidden_tax_amount', $value);
    }

    public function getIncrementId(): ?string
    {
        $value = $this->getData('increment_id');
        return $value === null ? null : (string) $value;
    }

    public function setIncrementId(?string $value): static
    {
        return $this->setData('increment_id', $value);
    }

    public function getInvoice(): ?Mage_Sales_Model_Order_Invoice
    {
        return $this->getData('invoice');
    }

    public function setInvoice(?Mage_Sales_Model_Order_Invoice $value): static
    {
        return $this->setData('invoice', $value);
    }

    public function getInvoiceId(): ?int
    {
        $value = $this->getData('invoice_id');
        return $value === null ? null : (int) $value;
    }

    public function setInvoiceId(?int $value): static
    {
        return $this->setData('invoice_id', $value);
    }

    public function getOfflineRequested(): ?bool
    {
        $value = $this->getData('offline_requested');
        return $value === null ? null : (bool) $value;
    }

    public function getOrderCurrencyCode(): ?string
    {
        $value = $this->getData('order_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setOrderCurrencyCode(?string $value): static
    {
        return $this->setData('order_currency_code', $value);
    }

    public function getOrderId(): ?int
    {
        $value = $this->getData('order_id');
        return $value === null ? null : (int) $value;
    }

    public function setOrderId(?int $value): static
    {
        return $this->setData('order_id', $value);
    }

    public function getPaymentRefundDisallowed(): bool|float|null
    {
        return $this->getData('payment_refund_disallowed');
    }

    public function setPaymentRefundDisallowed(bool|float|null $value): static
    {
        return $this->setData('payment_refund_disallowed', $value);
    }

    public function getShippingAddressId(): ?int
    {
        $value = $this->getData('shipping_address_id');
        return $value === null ? null : (int) $value;
    }

    public function setShippingAddressId(?int $value): static
    {
        return $this->setData('shipping_address_id', $value);
    }

    public function getShippingAmount(): ?float
    {
        $value = $this->getData('shipping_amount');
        return $value === null ? null : (float) $value;
    }

    public function getShippingHiddenTaxAmount(): ?float
    {
        $value = $this->getData('shipping_hidden_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setShippingHiddenTaxAmount(?float $value): static
    {
        return $this->setData('shipping_hidden_tax_amount', $value);
    }

    public function getShippingInclTax(): ?float
    {
        $value = $this->getData('shipping_incl_tax');
        return $value === null ? null : (float) $value;
    }

    public function setShippingInclTax(?float $value): static
    {
        return $this->setData('shipping_incl_tax', $value);
    }

    public function getShippingTaxAmount(): ?float
    {
        $value = $this->getData('shipping_tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setShippingTaxAmount(?float $value): static
    {
        return $this->setData('shipping_tax_amount', $value);
    }

    public function getState(): ?int
    {
        $value = $this->getData('state');
        return $value === null ? null : (int) $value;
    }

    public function setState(?int $value): static
    {
        return $this->setData('state', $value);
    }

    public function getStoreCurrencyCode(): ?string
    {
        $value = $this->getData('store_currency_code');
        return $value === null ? null : (string) $value;
    }

    public function setStoreCurrencyCode(?string $value): static
    {
        return $this->setData('store_currency_code', $value);
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getStoreToBaseRate(): ?float
    {
        $value = $this->getData('store_to_base_rate');
        return $value === null ? null : (float) $value;
    }

    public function setStoreToBaseRate(?float $value): static
    {
        return $this->setData('store_to_base_rate', $value);
    }

    public function getStoreToOrderRate(): ?float
    {
        $value = $this->getData('store_to_order_rate');
        return $value === null ? null : (float) $value;
    }

    public function setStoreToOrderRate(?float $value): static
    {
        return $this->setData('store_to_order_rate', $value);
    }

    public function getSubtotal(): ?float
    {
        $value = $this->getData('subtotal');
        return $value === null ? null : (float) $value;
    }

    public function setSubtotal(?float $value): static
    {
        return $this->setData('subtotal', $value);
    }

    public function getSubtotalInclTax(): ?float
    {
        $value = $this->getData('subtotal_incl_tax');
        return $value === null ? null : (float) $value;
    }

    public function setSubtotalInclTax(?float $value): static
    {
        return $this->setData('subtotal_incl_tax', $value);
    }

    public function getTaxAmount(): ?float
    {
        $value = $this->getData('tax_amount');
        return $value === null ? null : (float) $value;
    }

    public function setTaxAmount(?float $value): static
    {
        return $this->setData('tax_amount', $value);
    }

    public function setTotalQty(?float $value): static
    {
        return $this->setData('total_qty', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

}
