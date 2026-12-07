<?php

/**
 * An item of an invoice, a shipment or a credit memo: the part of one order item that the document holds.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

interface Mage_Sales_Model_Order_DocumentItemInterface
{
    /**
     * Return the order item that this document item belongs to
     *
     * @return Mage_Sales_Model_Order_Item
     */
    public function getOrderItem(): ?Mage_Sales_Model_Order_Item;

    public function getOrderItemId(): ?int;

    public function getProductId(): ?int;

    public function getQty(): ?float;

    public function getSku(): ?string;

    public function getName(): ?string;
}
