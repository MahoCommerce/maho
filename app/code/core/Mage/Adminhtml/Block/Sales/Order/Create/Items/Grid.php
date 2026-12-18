<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Create_Items_Grid extends Mage_Adminhtml_Block_Sales_Order_Create_Abstract
{
    /**
     * Flag to check can items be move to customer storage
     */
    protected bool $_moveToCustomerStorage = true;

    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->setId('sales_order_create_search_grid');
    }

    /**
     * @return list<Mage_Sales_Model_Quote_Item>
     */
    public function getItems(): array
    {
        $items = $this->getParentBlock()->getItems();
        $oldSuperMode = $this->getQuote()->getIsSuperMode();
        $this->getQuote()->setIsSuperMode(false);
        foreach ($items as $item) {
            // To dispatch inventory event sales_quote_item_qty_set_after, set item qty
            $item->setQty($item->getQty());
            $stockItem = $item->getProduct()->getStockItem();
            if ($stockItem instanceof Mage_CatalogInventory_Model_Stock_Item) {
                // This check has been performed properly in Inventory observer, so it has no sense
                /*
                $check = $stockItem->checkQuoteItemQty($item->getQty(), $item->getQty(), $item->getQty());
                $item->setMessage($check->getMessage());
                $item->setHasError($check->getHasError());
                */
                if ($item->getProduct()->getStatus() == Mage_Catalog_Model_Product_Status::STATUS_DISABLED) {
                    $item->setMessage(Mage::helper('adminhtml')->__('This product is currently disabled.'));
                    $item->setHasError(true);
                }
            }
        }
        $this->getQuote()->setIsSuperMode($oldSuperMode);
        return $items;
    }

    /**
     * Returns the item's calculation price
     */
    public function getItemEditablePrice(Mage_Sales_Model_Quote_Item $item): float
    {
        return (float) $item->getCalculationPrice();
    }

    /**
     * Returns the item's original editable price
     */
    public function getOriginalEditablePrice(Mage_Sales_Model_Quote_Item $item): float
    {
        if ($item->hasOriginalCustomPrice()) {
            return (float) $item->getOriginalCustomPrice();
        }
        if ($item->hasCustomPrice()) {
            return (float) $item->getCustomPrice();
        }
        if (Mage::helper('tax')->priceIncludesTax($this->getStore())) {
            return (float) $item->getPriceInclTax();
        }
        return (float) $item->getOriginalPrice();
    }

    /**
     * Return the price of $item before its custom price, in the currency of the quote.
     * Return null when the item has no custom price, or when the custom price is equal to this price.
     * The price includes the fixed product tax, as the Price column does.
     */
    public function getPriceBeforeCustomPrice(Mage_Sales_Model_Quote_Item $item, bool $inclTax): ?float
    {
        if (!$this->usedCustomPriceForItem($item) || $item->getBaseOriginalPrice() === null) {
            return null;
        }

        $store = $item->getStore();
        $taxHelper = Mage::helper('tax');
        $calculator = Mage::getSingleton('tax/calculation');
        $rate = (float) $item->getTaxPercent();
        $priceIncludesTax = $taxHelper->priceIncludesTax($store);

        $price = (float) $item->getOriginalPrice();
        if ($priceIncludesTax) {
            // The catalog price holds the tax of the store origin: get the price that the customer sees
            $address = $this->getQuoteAddress();
            $quote = $address->getQuote();
            $price = $taxHelper->getPrice(
                $item->getProduct(),
                $price,
                true,
                $address,
                $quote->getBillingAddress(),
                $quote->getCustomerTaxClassId(),
                $store,
            );
        }
        // When the tax applies to the original price, the customer pays the custom price as typed
        $pricePaid = $priceIncludesTax && $taxHelper->applyTaxOnCustomPrice($store)
            ? (float) Mage::helper('checkout')->getPriceInclTax($item)
            : $calculator->round($this->getOriginalEditablePrice($item));
        if (abs($price - $pricePaid) < 0.005) {
            return null;
        }

        if ($priceIncludesTax) {
            $price = $inclTax ? $price : $price - $calculator->calcTaxAmount($price, $rate, true);
        } else {
            $price = $inclTax ? $price + $calculator->calcTaxAmount($price, $rate) : $price;
        }

        $weeeHelper = Mage::helper('weee');
        if ($weeeHelper->typeOfDisplay($item, [0, 1, 4], 'sales')) {
            return $price + ($inclTax
                ? $weeeHelper->getWeeeTaxInclTax($item)
                : $item->getWeeeTaxAppliedAmount() + $item->getWeeeTaxDisposition());
        }
        return $inclTax ? $price - $item->getWeeeTaxDisposition() : $price;
    }

    /**
     * Returns the item's original price
     *
     * @return double
     */
    public function getItemOrigPrice(Mage_Sales_Model_Quote_Item $item): float|string
    {
        return $this->convertPrice($item->getPrice());
    }

    /**
     * Returns whether the item's gift message is available
     */
    public function isGiftMessagesAvailable(?Mage_Sales_Model_Quote_Item $item = null): bool
    {
        if (!$this->isModuleOutputEnabled('Mage_GiftMessage')) {
            return false;
        }
        /** @var Mage_GiftMessage_Helper_Message $helper */
        $helper = $this->helper('giftmessage/message');

        if (is_null($item)) {
            return $helper->getIsMessagesAvailable($helper::TYPE_ITEMS, $this->getQuote(), $this->getStore());
        }

        return $helper->getIsMessagesAvailable($helper::TYPE_ITEM, $item, $this->getStore());
    }

    /**
     * Returns whether the item is allowed for the gift message
     */
    public function isAllowedForGiftMessage(Mage_Sales_Model_Quote_Item $item): bool
    {
        if (!$this->isModuleOutputEnabled('Mage_GiftMessage')) {
            return false;
        }
        return Mage::getSingleton('adminhtml/giftmessage_save')->getIsAllowedQuoteItem($item);
    }

    /**
     * Check if we need display grid totals include tax
     */
    public function displayTotalsIncludeTax(): bool
    {
        return Mage::getSingleton('tax/config')->displayCartSubtotalInclTax($this->getStore())
            || Mage::getSingleton('tax/config')->displayCartSubtotalBoth($this->getStore());
    }

    public function getSubtotal(): float|int|null
    {
        $address = $this->getQuoteAddress();
        if ($this->displayTotalsIncludeTax()) {
            if ($address->getSubtotalInclTax()) {
                return $address->getSubtotalInclTax();
            }
            return $address->getSubtotal() + $address->getTaxAmount();
        }

        return $address->getSubtotal();
    }

    /**
     * Returns the subtotal with any discount removed
     */
    public function getSubtotalWithDiscount(): float
    {
        $address = $this->getQuoteAddress();
        if ($this->displayTotalsIncludeTax()) {
            return $address->getSubtotal() + $address->getTaxAmount()
                    + $address->getHiddenTaxAmount() + $this->getDiscountAmount();
        }

        return $address->getSubtotal() + $this->getDiscountAmount();
    }

    /**
     * Return whether the catalog prices include tax
     */
    public function getIsPriceInclTax(): bool
    {
        return Mage::getSingleton('tax/config')->priceIncludesTax($this->getStore());
    }

    public function getDiscountAmount(): ?float
    {
        return $this->getQuote()->getShippingAddress()->getDiscountAmount();
    }

    public function getQuoteAddress(): \Mage_Sales_Model_Quote_Address
    {
        if ($this->getQuote()->isVirtual()) {
            return $this->getQuote()->getBillingAddress();
        }

        return $this->getQuote()->getShippingAddress();
    }

    /**
     * Define if specified item has already applied custom price
     */
    public function usedCustomPriceForItem(Mage_Sales_Model_Quote_Item $item): bool
    {
        // The custom price of a custom line is its own price, not an override
        return $item->hasCustomPrice() && !$item->isCustomItem();
    }

    /**
     * Define if custom price can be applied for specified item
     */
    public function canApplyCustomPrice(Mage_Sales_Model_Quote_Item $item): bool
    {
        return !$item->isChildrenCalculated();
    }

    /**
     * Returns the string that contains the 'quantity' title
     */
    public function getQtyTitle(Mage_Sales_Model_Quote_Item $item): string
    {
        $prices = $item->getProduct()->getTierPrice();
        if ($prices) {
            $info = [];
            foreach ($prices as $data) {
                $qty    = $data['price_qty'] * 1;
                $price  = $this->convertPrice((float) $data['price']);
                $info[] = $this->helper('sales')->__('Buy %s for price %s', $qty, $price);
            }
            return implode(', ', $info);
        }

        return $this->helper('sales')->__('Item ordered qty');
    }

    /**
     * Returns the HTML string for the tiered pricing
     */
    public function getTierHtml(Mage_Sales_Model_Quote_Item $item): string
    {
        $html = '';
        $prices = $item->getProduct()->getTierPrice();
        if ($prices) {
            $info = [];
            foreach ($prices as $data) {
                $qty    = $data['price_qty'] * 1;
                $price  = $this->convertPrice((float) $data['price']);
                $info[] = $this->helper('sales')->__('%s for %s', $qty, $price);
            }
            $html = implode('<br>', $info);
        }
        return $html;
    }

    /**
     * Get Custom Options of item
     */
    public function getCustomOptions(Mage_Sales_Model_Quote_Item $item): string
    {
        $optionStr = '';
        $this->_moveToCustomerStorage = true;
        $optionIds = $item->getOptionByCode('option_ids');
        if ($optionIds) {
            foreach (explode(',', (string) $optionIds->getValue()) as $optionId) {
                $option = $item->getProduct()->getOptionById($optionId);
                if ($option) {
                    $optionStr .= $option->getTitle() . ':';

                    $quoteItemOption = $item->getOptionByCode('option_' . $option->getId());
                    $group = $option->groupFactory($option->getType())
                        ->setOption($option)
                        ->setQuoteItemOption($quoteItemOption);

                    $optionStr .= $group->getEditableOptionValue($quoteItemOption->getValue());
                    $optionStr .= "\n";
                }
            }
        }
        return $optionStr;
    }

    /**
     * Get flag for rights to move items to customer storage
     */
    public function getMoveToCustomerStorage(): bool
    {
        return $this->_moveToCustomerStorage;
    }

    /**
     * Returns the item's subtotal that includes tax
     */
    public function displaySubtotalInclTax(Mage_Sales_Model_Quote_Item $item): string
    {
        if ($item->getTaxBeforeDiscount()) {
            $tax = $item->getTaxBeforeDiscount();
        } else {
            $tax = $item->getTaxAmount() ?: 0;
        }
        return $this->formatPrice($item->getRowTotal() + $tax);
    }

    /**
     * Returns the item's original price that includes tax
     *
     * @return double
     */
    public function displayOriginalPriceInclTax(Mage_Sales_Model_Quote_Item $item): float|string
    {
        $tax = 0;
        if ($item->getTaxPercent()) {
            $tax = $item->getPrice() * ($item->getTaxPercent() / 100);
        }
        return $this->convertPrice($item->getPrice() + ($tax / $item->getQty()));
    }

    /**
     * Returns the item's row total with any discount and also with any tax
     */
    public function displayRowTotalWithDiscountInclTax(Mage_Sales_Model_Quote_Item $item): string
    {
        $tax = ($item->getTaxAmount() ?: 0);
        return $this->formatPrice($item->getRowTotal() - $item->getDiscountAmount() + $tax);
    }

    /**
     * Returns the text for the custom price (whether it includes or excludes tax)
     */
    public function getInclExclTaxMessage(): string
    {
        if (Mage::helper('tax')->priceIncludesTax($this->getStore())) {
            return Mage::helper('sales')->__('* Enter custom price including tax');
        }

        return Mage::helper('sales')->__('* Enter custom price excluding tax');
    }

    #[\Override]
    public function getStore(): Mage_Core_Model_Store
    {
        return $this->getQuote()->getStore();
    }

    /**
     * Return html button which calls configure window
     */
    public function getConfigureButtonHtml(Mage_Sales_Model_Quote_Item $item): string
    {
        $product = $item->getProduct();

        $options = ['label' => Mage::helper('sales')->__('Configure')];
        if ($product->canConfigure()) {
            $options['onclick'] = sprintf('order.showQuoteItemConfiguration(%s)', $item->getId());
        } else {
            $options['class'] = ' disabled';
            $options['title'] = Mage::helper('sales')->__('This product does not have any configurable options');
        }

        return $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData($options)
            ->toHtml();
    }

    /**
     * Get order item extra info block
     */
    public function getItemExtraInfo(Mage_Sales_Model_Quote_Item $item): Mage_Core_Block_Abstract
    {
        return $this->getLayout()
            ->getBlock('order_item_extra_info')
            ->setItem($item);
    }

    /**
     * Returns whether moving to wishlist is allowed for this item
     */
    public function isMoveToWishlistAllowed(Mage_Sales_Model_Quote_Item $item): bool
    {
        return Mage::helper('wishlist')->isAllow() && $item->getProduct()->isVisibleInSiteVisibility();
    }

    /**
     * Retrieve collection of customer wishlists
     *
     * @throws Mage_Core_Exception
     */
    public function getCustomerWishlists(): Mage_Wishlist_Model_Resource_Wishlist_Collection
    {
        return Mage::getModel('wishlist/wishlist')->getCollection()
            ->filterByCustomerId((int) $this->getCustomerId());
    }
}
