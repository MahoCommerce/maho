<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * One entry of the order history tab: a status comment, an invoice, a credit memo, a shipment or a tracking number.
 * - title: the label of the entry
 * - notified: the customer notification flag of the entry, null when the entry has none
 * @phpstan-type HistoryItem array{title: string, notified: bool|int|null, comment: ?string, created_at: DateTimeInterface}
 */
class Mage_Adminhtml_Block_Sales_Order_View_Tab_History extends Mage_Adminhtml_Block_Template implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    #[\Override]
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('sales/order/view/tab/history.phtml');
    }

    /**
     * Retrieve order model instance
     *
     * @return Mage_Sales_Model_Order
     */
    public function getOrder()
    {
        return Mage::registry('current_order');
    }

    /**
     * Compose and get order full history.
     * Consists of the status history comments as well as of invoices, shipments and creditmemos creations
     *
     * @return list<HistoryItem>
     */
    public function getFullHistory(): array
    {
        $order = $this->getOrder();

        $history = [];
        foreach ($order->getAllStatusHistory() as $orderComment) {
            $history[] = $this->_prepareHistoryItem(
                $orderComment->getStatusLabel(),
                $orderComment->getIsCustomerNotified(),
                $orderComment->getCreatedAtDate(),
                $orderComment->getComment(),
            );
        }

        foreach ($order->getCreditmemosCollection() as $memo) {
            $history[] = $this->_prepareHistoryItem(
                $this->__('Credit memo #%s created', $memo->getIncrementId()),
                $memo->getEmailSent(),
                $memo->getCreatedAtDate(),
            );

            foreach ($memo->getCommentsCollection() as $comment) {
                $history[] = $this->_prepareHistoryItem(
                    $this->__('Credit memo #%s comment added', $memo->getIncrementId()),
                    $comment->getIsCustomerNotified(),
                    $comment->getCreatedAtDate(),
                    $comment->getComment(),
                );
            }
        }

        foreach ($order->getShipmentsCollection() as $shipment) {
            $history[] = $this->_prepareHistoryItem(
                $this->__('Shipment #%s created', $shipment->getIncrementId()),
                $shipment->getEmailSent(),
                $shipment->getCreatedAtDate(),
            );

            foreach ($shipment->getCommentsCollection() as $comment) {
                $history[] = $this->_prepareHistoryItem(
                    $this->__('Shipment #%s comment added', $shipment->getIncrementId()),
                    $comment->getIsCustomerNotified(),
                    $comment->getCreatedAtDate(),
                    $comment->getComment(),
                );
            }
        }

        foreach ($order->getInvoiceCollection() as $invoice) {
            $history[] = $this->_prepareHistoryItem(
                $this->__('Invoice #%s created', $invoice->getIncrementId()),
                $invoice->getEmailSent(),
                $invoice->getCreatedAtDate(),
            );

            foreach ($invoice->getCommentsCollection() as $comment) {
                $history[] = $this->_prepareHistoryItem(
                    $this->__('Invoice #%s comment added', $invoice->getIncrementId()),
                    $comment->getIsCustomerNotified(),
                    $comment->getCreatedAtDate(),
                    $comment->getComment(),
                );
            }
        }

        foreach ($order->getTracksCollection() as $track) {
            $history[] = $this->_prepareHistoryItem(
                $this->__('Tracking number %s for %s assigned', $track->getNumber(), $track->getTitle()),
                false,
                $track->getCreatedAtDate(),
            );
        }

        usort($history, self::_sortHistoryByTimestamp(...));
        return $history;
    }

    /**
     * Status history date/datetime getter
     *
     * @param HistoryItem $item
     */
    public function getItemCreatedAt(array $item, string $dateType = 'date', string $format = 'medium'): string
    {
        if (!isset($item['created_at'])) {
            return '';
        }
        if ($dateType === 'date') {
            return $this->formatDate($item['created_at'], $format);
        }
        return $this->formatTime($item['created_at'], $format);
    }

    /**
     * Status history item title getter
     *
     * @param HistoryItem $item
     */
    public function getItemTitle(array $item): string
    {
        return (isset($item['title']) ? $this->escapeHtml($item['title']) : '');
    }

    /**
     * Check whether status history comment is with customer notification
     *
     * @param HistoryItem $item
     */
    public function isItemNotified(array $item, bool $isSimpleCheck = true): bool
    {
        if ($isSimpleCheck) {
            return !empty($item['notified']);
        }
        return isset($item['notified']) && $item['notified'] !== false;
    }

    /**
     * Status history item comment getter
     *
     * @param HistoryItem $item
     */
    public function getItemComment(array $item): string
    {
        $strItemComment = '';
        if (isset($item['comment'])) {
            $allowedTags = ['b', 'br', 'strong', 'i', 'u', 'a'];
            /** @var Mage_Adminhtml_Helper_Sales $salesHelper */
            $salesHelper = Mage::helper('adminhtml/sales');
            $strItemComment = $salesHelper->escapeHtmlWithLinks($item['comment'], $allowedTags);
        }
        return $strItemComment;
    }

    /**
     * Map history items as array
     *
     * @return HistoryItem
     */
    protected function _prepareHistoryItem(string $label, bool|int|null $notified, DateTimeInterface $created, ?string $comment = ''): array
    {
        return [
            'title'      => $label,
            'notified'   => $notified,
            'comment'    => $comment,
            'created_at' => $created,
        ];
    }

    /**
     * Get Tab Label
     *
     * @return string
     */
    #[\Override]
    public function getTabLabel()
    {
        return Mage::helper('sales')->__('Comments History');
    }

    /**
     * Get Tab Title
     *
     * @return string
     */
    #[\Override]
    public function getTabTitle()
    {
        return Mage::helper('sales')->__('Comments History');
    }

    /**
     * Get Tab Class
     *
     * @return string
     */
    public function getTabClass()
    {
        return 'ajax only';
    }

    /**
     * Get Class
     *
     * @return string
     */
    public function getClass()
    {
        return $this->getTabClass();
    }

    /**
     * Get Tab Url
     *
     * @return string
     */
    public function getTabUrl()
    {
        return $this->getUrl('*/*/commentsHistory', ['_current' => true]);
    }

    /**
     * Can Show Tab
     *
     * @return bool
     */
    #[\Override]
    public function canShowTab()
    {
        return true;
    }

    /**
     * Is Hidden
     *
     * @return bool
     */
    #[\Override]
    public function isHidden()
    {
        return false;
    }

    /**
     * Customer Notification Applicable check method
     *
     * @param HistoryItem $historyItem
     */
    public function isCustomerNotificationNotApplicable(array $historyItem): bool
    {
        return $historyItem['notified'] === Mage_Sales_Model_Order_Status_History::CUSTOMER_NOTIFICATION_NOT_APPLICABLE;
    }

    /**
     * Comparison For Sorting History By Timestamp
     *
     * @param HistoryItem $a
     * @param HistoryItem $b
     */
    private static function _sortHistoryByTimestamp(array $a, array $b): int
    {
        $createdAtA = $a['created_at'];
        $createdAtB = $b['created_at'];
        return $createdAtA->getTimestamp() <=> $createdAtB->getTimestamp();
    }
}
