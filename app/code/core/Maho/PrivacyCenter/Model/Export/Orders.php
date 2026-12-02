<?php

/**
 * The orders of the customer and the guest orders of the email, with their invoices, shipments, credit memos,
 * comments and gift messages.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Orders extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    /** The number of orders that one page reads. Each page costs one query per table, and only one page is in memory. */
    protected const int PAGE_SIZE = 100;

    /** The fields of an order that tell the customer what the store keeps. */
    private const array ORDER_FIELDS = [
        'increment_id', 'created_at', 'status', 'state', 'order_currency_code', 'grand_total', 'subtotal',
        'shipping_amount', 'tax_amount', 'discount_amount', 'coupon_code', 'customer_email', 'customer_prefix',
        'customer_firstname', 'customer_middlename', 'customer_lastname', 'customer_suffix', 'customer_dob',
        'customer_taxvat', 'customer_gender', 'customer_note', 'remote_ip', 'x_forwarded_for', 'shipping_description',
    ];

    private const array INVOICE_FIELDS = [
        'increment_id', 'created_at', 'state', 'order_currency_code', 'grand_total', 'subtotal', 'shipping_amount',
        'tax_amount', 'discount_amount',
    ];

    private const array SHIPMENT_FIELDS = ['increment_id', 'created_at', 'total_qty'];

    private const array CREDITMEMO_FIELDS = [
        'increment_id', 'created_at', 'state', 'order_currency_code', 'grand_total', 'subtotal', 'shipping_amount',
        'tax_amount', 'discount_amount', 'adjustment_positive', 'adjustment_negative',
    ];

    private const array COMMENT_FIELDS = ['comment', 'created_at', 'is_visible_on_front', 'is_customer_notified'];

    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Orders');
    }

    /**
     * @return Generator<int, array<array-key, mixed>>
     */
    #[\Override]
    public function export(Subject $subject): Generator
    {
        $adapter = $this->getConnection();
        $orderIds = array_map(intval(...), $adapter->fetchCol(
            $adapter->select()
                ->from($this->getTable('sales/order'), ['entity_id'])
                ->where($subject->getRowsCondition($adapter, 'customer_id', 'customer_email'), $subject->email)
                ->order(['created_at', 'entity_id']),
        ));
        foreach (array_chunk($orderIds, static::PAGE_SIZE) as $pageIds) {
            yield from $this->exportPage($pageIds);
        }
    }

    /**
     * The records of the orders $orderIds, in the order of $orderIds.
     *
     * @param list<int> $orderIds
     * @return list<array<array-key, mixed>>
     */
    protected function exportPage(array $orderIds): array
    {
        $adapter = $this->getConnection();
        $orders = $adapter->fetchAssoc(
            $adapter->select()
                ->from($this->getTable('sales/order'), ['entity_id', 'gift_message_id', ...self::ORDER_FIELDS])
                ->where('entity_id IN (?)', $orderIds),
        );
        $addresses = $this->fetchGrouped('sales/order_address', 'parent_id', $orderIds, ['address_type', ...self::ADDRESS_FIELDS]);
        $payments = $this->fetchGrouped('sales/order_payment', 'parent_id', $orderIds, ['method']);
        $items = $this->fetchGrouped(
            'sales/order_item',
            'order_id',
            $orderIds,
            ['item_id', 'sku', 'name', 'qty_ordered', 'price', 'row_total', 'gift_message_id'],
            'item_id',
            'parent_item_id IS NULL',
        );
        $comments = $this->fetchGrouped('sales/order_status_history', 'parent_id', $orderIds, self::COMMENT_FIELDS);
        $invoices = $this->fetchDocuments('sales/invoice', $orderIds, self::INVOICE_FIELDS);
        $shipments = $this->fetchDocuments('sales/shipment', $orderIds, self::SHIPMENT_FIELDS);
        $creditmemos = $this->fetchDocuments('sales/creditmemo', $orderIds, self::CREDITMEMO_FIELDS);

        $giftMessageIds = array_column($orders, 'gift_message_id');
        foreach ($items as $orderItems) {
            array_push($giftMessageIds, ...array_column($orderItems, 'gift_message_id'));
        }
        $giftMessages = $this->fetchGiftMessages($giftMessageIds);

        $data = [];
        foreach ($orderIds as $orderId) {
            if (!isset($orders[$orderId])) {
                continue;
            }
            $order = $orders[$orderId];
            $row = array_intersect_key($order, array_flip(self::ORDER_FIELDS));
            $row['payment_method'] = $payments[$orderId][0]['method'] ?? null;
            foreach (['billing', 'shipping'] as $type) {
                $address = array_values(array_filter($addresses[$orderId] ?? [], fn(array $row): bool => $row['address_type'] === $type));
                $row["{$type}_address"] = $address === [] ? null : array_intersect_key($address[0], array_flip(self::ADDRESS_FIELDS));
            }
            $row['gift_message'] = $giftMessages[(int) $order['gift_message_id']] ?? null;
            $row['items'] = [];
            $visibleItemIds = [];
            foreach ($items[$orderId] ?? [] as $item) {
                $visibleItemIds[(int) $item['item_id']] = true;
                $row['items'][] = [
                    'sku' => $item['sku'],
                    'name' => $item['name'],
                    'qty_ordered' => (float) $item['qty_ordered'],
                    'price' => (float) $item['price'],
                    'row_total' => (float) $item['row_total'],
                    'gift_message' => $giftMessages[(int) $item['gift_message_id']] ?? null,
                ];
            }
            $row['comments'] = $this->filterComments($comments[$orderId] ?? []);
            $row['invoices'] = $this->buildDocuments($invoices, $orderId, $visibleItemIds);
            $row['shipments'] = $this->buildDocuments($shipments, $orderId, $visibleItemIds);
            $row['credit_memos'] = $this->buildDocuments($creditmemos, $orderId, $visibleItemIds);
            $data[] = $this->clean($row);
        }
        return $data;
    }

    /**
     * The invoices, the shipments or the credit memos of the orders $orderIds, with their items, their comments and,
     * for a shipment, its tracking numbers.
     *
     * @param list<int> $orderIds
     * @param list<string> $fields
     * @return array{documents: array<int, list<array<string, mixed>>>, items: array<int, list<array<string, mixed>>>, comments: array<int, list<array<string, mixed>>>, tracks: array<int, list<array<string, mixed>>>|null}
     */
    protected function fetchDocuments(string $alias, array $orderIds, array $fields): array
    {
        $documents = $this->fetchGrouped($alias, 'order_id', $orderIds, ['entity_id', ...$fields]);
        $documentIds = [];
        foreach ($documents as $orderDocuments) {
            array_push($documentIds, ...array_map(intval(...), array_column($orderDocuments, 'entity_id')));
        }
        $itemFields = ['order_item_id', 'sku', 'name', 'qty'];
        if ($alias !== 'sales/shipment') {
            $itemFields[] = 'row_total';
        }
        return [
            'documents' => $documents,
            'items' => $this->fetchGrouped("{$alias}_item", 'parent_id', $documentIds, $itemFields),
            'comments' => $this->fetchGrouped("{$alias}_comment", 'parent_id', $documentIds, self::COMMENT_FIELDS),
            'tracks' => $alias === 'sales/shipment'
                ? $this->fetchGrouped('sales/shipment_track', 'parent_id', $documentIds, ['title', 'track_number', 'created_at'])
                : null,
        ];
    }

    /**
     * The records of the documents of the order $orderId. A document holds only the items whose order item is in
     * $visibleItemIds: the child item of a configurable or a bundle product repeats its parent.
     *
     * @param array{documents: array<int, list<array<string, mixed>>>, items: array<int, list<array<string, mixed>>>, comments: array<int, list<array<string, mixed>>>, tracks: array<int, list<array<string, mixed>>>|null} $documents
     * @param array<int, true> $visibleItemIds
     * @return list<array<string, mixed>>
     */
    protected function buildDocuments(array $documents, int $orderId, array $visibleItemIds): array
    {
        $data = [];
        foreach ($documents['documents'][$orderId] ?? [] as $document) {
            $documentId = (int) $document['entity_id'];
            unset($document['entity_id']);
            if ($documents['tracks'] !== null) {
                $document['tracking'] = array_map(fn(array $track): array => [
                    'carrier' => $track['title'],
                    'track_number' => $track['track_number'],
                    'created_at' => $track['created_at'],
                ], $documents['tracks'][$documentId] ?? []);
            }
            $document['items'] = [];
            foreach ($documents['items'][$documentId] ?? [] as $item) {
                if (!isset($visibleItemIds[(int) $item['order_item_id']])) {
                    continue;
                }
                $row = ['sku' => $item['sku'], 'name' => $item['name'], 'qty' => (float) $item['qty']];
                if (array_key_exists('row_total', $item)) {
                    $row['row_total'] = $item['row_total'] === null ? null : (float) $item['row_total'];
                }
                $document['items'][] = $row;
            }
            $document['comments'] = $this->filterComments($documents['comments'][$documentId] ?? []);
            $data[] = $document;
        }
        return $data;
    }

    /**
     * The comments of $comments that the customer saw: on the storefront, or in an email. A comment that only the
     * staff saw is an internal note, and an export never holds it.
     *
     * @param list<array<string, mixed>> $comments
     * @return list<array{created_at: mixed, comment: mixed}>
     */
    protected function filterComments(array $comments): array
    {
        $data = [];
        foreach ($comments as $comment) {
            $shown = (int) $comment['is_visible_on_front'] === 1 || (int) $comment['is_customer_notified'] === 1;
            if ($shown && trim((string) $comment['comment']) !== '') {
                $data[] = ['created_at' => $comment['created_at'], 'comment' => $comment['comment']];
            }
        }
        return $data;
    }

    /**
     * The gift messages $giftMessageIds, by ID.
     *
     * @param list<mixed> $giftMessageIds
     * @return array<int, array{sender: mixed, recipient: mixed, message: mixed}>
     */
    protected function fetchGiftMessages(array $giftMessageIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(intval(...), $giftMessageIds), fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $adapter = $this->getConnection();
        $messages = [];
        $rows = $adapter->fetchAll(
            $adapter->select()
                ->from($this->getTable('giftmessage/message'), ['gift_message_id', 'sender', 'recipient', 'message'])
                ->where('gift_message_id IN (?)', $ids),
        );
        foreach ($rows as $row) {
            $messages[(int) $row['gift_message_id']] = ['sender' => $row['sender'], 'recipient' => $row['recipient'], 'message' => $row['message']];
        }
        return $messages;
    }

    /**
     * The rows of the table $alias whose $column is in $ids, grouped by $column, in the order of $orderBy.
     *
     * @param list<int> $ids
     * @param list<string> $fields
     * @return array<int, list<array<string, mixed>>>
     */
    protected function fetchGrouped(
        string $alias,
        string $column,
        array $ids,
        array $fields,
        string $orderBy = 'entity_id',
        ?string $condition = null,
    ): array {
        if ($ids === []) {
            return [];
        }
        $adapter = $this->getConnection();
        $select = $adapter->select()
            ->from($this->getTable($alias), [$column, ...$fields])
            ->where("{$column} IN (?)", $ids)
            ->order($orderBy);
        if ($condition !== null) {
            $select->where($condition);
        }
        $grouped = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $key = (int) $row[$column];
            if (!in_array($column, $fields, true)) {
                unset($row[$column]);
            }
            $grouped[$key][] = $row;
        }
        return $grouped;
    }
}
