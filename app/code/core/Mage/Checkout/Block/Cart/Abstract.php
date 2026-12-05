<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

/**
 * @phpstan-type ItemRender array{block: string, template: string, blockInstance: Mage_Checkout_Block_Cart_Item_Renderer|null}
 */
abstract class Mage_Checkout_Block_Cart_Abstract extends Mage_Core_Block_Template
{
    protected ?Mage_Customer_Model_Customer $_customer = null;
    protected ?Mage_Checkout_Model_Session $_checkout = null;
    protected ?Mage_Sales_Model_Quote $_quote = null;

    /** @var array<string, Mage_Sales_Model_Quote_Address_Total>|null */
    protected ?array $_totals = null;

    /** @var array<string, ItemRender> */
    protected array $_itemRenders = [];

    public function __construct()
    {
        parent::__construct();
        $this->addItemRender('default', 'checkout/cart_item_renderer', 'checkout/cart/item/default.phtml');
    }

    /**
     * Add renderer for item product type
     *
     * @param   string $productType
     * @param   string $blockType
     * @param   string $template
     * @return  Mage_Checkout_Block_Cart_Abstract
     */
    public function addItemRender($productType, $blockType, $template)
    {
        $this->_itemRenders[$productType] = [
            'block' => $blockType,
            'template' => $template,
            'blockInstance' => null,
        ];
        return $this;
    }

    /**
     * Get renderer information by product type code
     *
     * @return ItemRender
     */
    public function getItemRendererInfo(string $type): array
    {
        return $this->_itemRenders[$type] ?? $this->_itemRenders['default'];
    }

    /**
     * Get renderer block instance by product type code
     */
    public function getItemRenderer(?string $type): Mage_Checkout_Block_Cart_Item_Renderer
    {
        if (!isset($this->_itemRenders[$type])) {
            $type = 'default';
        }
        return $this->_itemRenders[$type]['blockInstance'] ??= $this->_createItemRenderer($this->_itemRenders[$type]);
    }

    /**
     * @param ItemRender $render
     */
    protected function _createItemRenderer(array $render): Mage_Checkout_Block_Cart_Item_Renderer
    {
        $block = $this->getLayout()->createBlock($render['block']);
        if (!$block instanceof Mage_Checkout_Block_Cart_Item_Renderer) {
            throw new \RuntimeException("Block {$render['block']} is not a cart item renderer block.");
        }
        $block->setTemplate($render['template'])->setRenderedBlock($this);
        return $block;
    }

    /**
     * Get logged in customer
     *
     * @return Mage_Customer_Model_Customer
     */
    public function getCustomer()
    {
        $this->_customer ??= Mage::getSingleton('customer/session')->getCustomer();
        return $this->_customer;
    }

    /**
     * Get checkout session
     *
     * @return Mage_Checkout_Model_Session
     */
    public function getCheckout()
    {
        $this->_checkout ??= Mage::getSingleton('checkout/session');
        return $this->_checkout;
    }

    /**
     * Get active quote
     *
     * @return Mage_Sales_Model_Quote
     */
    public function getQuote()
    {
        $this->_quote ??= $this->getCheckout()->getQuote();
        return $this->_quote;
    }

    /**
     * Get all cart items
     *
     * @return list<Mage_Sales_Model_Quote_Item>
     */
    public function getItems(): array
    {
        return $this->getQuote()->getAllVisibleItems();
    }

    /**
     * Get item row html
     *
     * @return  string
     */
    public function getItemHtml(Mage_Sales_Model_Quote_Item $item)
    {
        $renderer = $this->getItemRenderer($item->getProductType())->setItem($item);
        return $renderer->toHtml();
    }

    /**
     * @return array<string, Mage_Sales_Model_Quote_Address_Total>
     */
    public function getTotals(): array
    {
        return $this->getTotalsCache();
    }

    /**
     * @return array<string, Mage_Sales_Model_Quote_Address_Total>
     */
    public function getTotalsCache(): array
    {
        if (empty($this->_totals)) {
            $this->_totals = $this->getQuote()->getTotals();
        }
        return $this->_totals;
    }

    /**
     * Check if can apply msrp to totals
     *
     * @return bool
     */
    public function canApplyMsrp()
    {
        if (!$this->getQuote()->hasCanApplyMsrp() && Mage::helper('catalog')->isMsrpEnabled()) {
            $this->getQuote()->collectTotals();
        }
        return $this->getQuote()->getCanApplyMsrp();
    }
}
