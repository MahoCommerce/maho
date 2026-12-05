<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

/**
 * A bundle option of an order item, as Mage_Bundle_Model_Product_Type::getOrderOptions() stores it in the product
 * options, with these keys. The order keeps the values in the type that they had when the customer placed it.
 * - option_id: the ID of the bundle option
 * - label: the title of the option
 * - value: the selections of the option, each with its name, its quantity and its price
 * @phpstan-type BundleOptionInfo array{option_id: int|string, label: ?string, value: list<array{title: ?string, qty: float|string, price: float}>}

 * @phpstan-import-type SelectionAttributes from Mage_Bundle_Model_Product_Type
 */
abstract class Mage_Bundle_Model_Sales_Order_Pdf_Items_Abstract extends Mage_Sales_Model_Order_Pdf_Items_Abstract
{
    /**
     * Return the items of the invoice, the shipment or the credit memo of $item that belong to the same bundle as
     * $item, by order item ID.
     *
     * @return array<int, Mage_Sales_Model_Order_Invoice_Item|Mage_Sales_Model_Order_Shipment_Item|Mage_Sales_Model_Order_Creditmemo_Item>|null
     */
    public function getChilds(\Maho\DataObject $item): ?array
    {
        $orderItems = [];
        $itemsArray = [];

        if ($item instanceof Mage_Sales_Model_Order_Invoice_Item) {
            $orderItems = $item->getInvoice()->getAllItems();
        } elseif ($item instanceof Mage_Sales_Model_Order_Shipment_Item) {
            $orderItems = $item->getShipment()->getAllItems();
        } elseif ($item instanceof Mage_Sales_Model_Order_Creditmemo_Item) {
            $orderItems = $item->getCreditmemo()->getAllItems();
        }

        if ($orderItems) {
            foreach ($orderItems as $orderItem) {
                $parentItem = $orderItem->getOrderItem()->getParentItem();
                if ($parentItem) {
                    $itemsArray[$parentItem->getId()][$orderItem->getOrderItemId()] = $orderItem;
                } else {
                    $itemsArray[$orderItem->getOrderItem()->getId()][$orderItem->getOrderItemId()] = $orderItem;
                }
            }
        }

        return $itemsArray[$item->getOrderItem()->getId()] ?? null;
    }

    /**
     * Retrieve is Shipment Separately flag for Item
     *
     * @param Mage_Sales_Model_Order_Item|Mage_Sales_Model_Order_DocumentItemInterface|null $item
     */
    public function isShipmentSeparately($item = null): bool
    {
        if ($item) {
            if ($item->getOrderItem()) {
                $item = $item->getOrderItem();
            }

            $parentItem = $item->getParentItem();
            if ($parentItem) {
                $options = $parentItem->getProductOptions();
                if ($options) {
                    if (isset($options['shipment_type'])
                        && $options['shipment_type'] == Mage_Catalog_Model_Product_Type_Abstract::SHIPMENT_SEPARATELY
                    ) {
                        return true;
                    }
                    return false;
                }
            } else {
                $options = $item->getProductOptions();
                if ($options) {
                    if (isset($options['shipment_type'])
                        && $options['shipment_type'] == Mage_Catalog_Model_Product_Type_Abstract::SHIPMENT_SEPARATELY
                    ) {
                        return false;
                    }
                    return true;
                }
            }
        }

        $options = $this->getOrderItem()->getProductOptions();
        if ($options) {
            if (isset($options['shipment_type'])
                && $options['shipment_type'] == Mage_Catalog_Model_Product_Type_Abstract::SHIPMENT_SEPARATELY
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Retrieve is Child Calculated
     *
     * @param Mage_Sales_Model_Order_Item|Mage_Sales_Model_Order_DocumentItemInterface|null $item
     */
    public function isChildCalculated($item = null): bool
    {
        if ($item) {
            if ($item->getOrderItem()) {
                $item = $item->getOrderItem();
            }

            $parentItem = $item->getParentItem();
            if ($parentItem) {
                $options = $parentItem->getProductOptions();
                if ($options) {
                    if (isset($options['product_calculations'])
                        && $options['product_calculations'] == Mage_Catalog_Model_Product_Type_Abstract::CALCULATE_CHILD
                    ) {
                        return true;
                    }
                    return false;
                }
            } else {
                $options = $item->getProductOptions();
                if ($options) {
                    if (isset($options['product_calculations'])
                        && $options['product_calculations'] == Mage_Catalog_Model_Product_Type_Abstract::CALCULATE_CHILD
                    ) {
                        return false;
                    }
                    return true;
                }
            }
        }

        $options = $this->getOrderItem()->getProductOptions();
        if ($options) {
            if (isset($options['product_calculations'])
                && $options['product_calculations'] == Mage_Catalog_Model_Product_Type_Abstract::CALCULATE_CHILD
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Retrieve Bundle Options
     *
     * @param \Maho\DataObject $item
     * @return array<int, BundleOptionInfo> the bundle options of the order item by option ID
     */
    public function getBundleOptions($item = null): array
    {
        return $this->getOrderItem()->getProductOptions()['bundle_options'] ?? [];
    }

    /**
     * Return the attributes of the bundle selection of $item, or null when its order item has none
     *
     * @return SelectionAttributes|null
     */
    public function getSelectionAttributes(Mage_Sales_Model_Order_DocumentItemInterface $item): ?array
    {
        $options = $item->getOrderItem()->getProductOptions();
        if (!isset($options['bundle_selection_attributes'])) {
            return null;
        }
        $attributes = Mage::helper('core/string')->unserialize($options['bundle_selection_attributes']);
        return is_array($attributes) ? $attributes : null;
    }

    /**
     * Retrieve Order options
     *
     * @param \Maho\DataObject $item
     * @return list<array<string, mixed>> the custom options, the additional options and the configurable attributes of the order item, each with its label and its value
     */
    public function getOrderOptions($item = null): array
    {
        $result = [];

        $options = $this->getOrderItem()->getProductOptions();
        if ($options) {
            if (isset($options['options'])) {
                $result = array_merge($result, $options['options']);
            }
            $result = array_merge($result, $this->getOrderItem()->getProductAdditionalOptions());
            if (!empty($options['attributes_info'])) {
                $result = array_merge($options['attributes_info'], $result);
            }
        }
        return $result;
    }

    /**
     * Retrieve Order Item
     *
     * @return Mage_Sales_Model_Order_Item
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function getOrderItem()
    {
        return $this->getItem()->getOrderItem();
    }

    /**
     * Return the name of the bundle child $item, with its quantity when the bundle ships its children together, and
     * with its price when the bundle calculates its price
     */
    public function getValueHtml(Mage_Sales_Model_Order_DocumentItemInterface $item): string
    {
        $result = strip_tags($item->getName());
        if (!$this->isShipmentSeparately($item)) {
            $attributes = $this->getSelectionAttributes($item);
            if ($attributes) {
                $result =  sprintf('%d', $attributes['qty']) . ' x ' . $result;
            }
        }
        if (!$this->isChildCalculated($item)) {
            $attributes = $this->getSelectionAttributes($item);
            if ($attributes) {
                $result .= ' ' . strip_tags($this->getOrderItem()->getOrder()->formatPrice($attributes['price']));
            }
        }
        return $result;
    }

    /**
     * Can show price info for item
     *
     * @param Mage_Sales_Model_Order_Invoice_Item $item
     */
    public function canShowPriceInfo($item): bool
    {
        if (($item->getOrderItem()->getParentItem() && $this->isChildCalculated())
            || (!$item->getOrderItem()->getParentItem() && !$this->isChildCalculated())
        ) {
            return true;
        }
        return false;
    }
}
