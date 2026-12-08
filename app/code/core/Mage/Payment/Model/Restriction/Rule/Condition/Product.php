<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

/**
 * Payment restriction rule product condition
 */
class Mage_Payment_Model_Restriction_Rule_Condition_Product extends Mage_Rule_Model_Condition_Product_Abstract
{
    /**
     * Fallback form instance
     */
    protected ?\Maho\Data\Form $_form = null;

    /**
     * Associated rule instance
     */
    protected ?Mage_Payment_Model_Restriction_Rule $_rule = null;

    public function __construct()
    {
        parent::__construct();
        $this->setType('payment/restriction_rule_condition_product');
        $this->loadAttributeOptions();
        $this->loadOperatorOptions();
    }

    public function getRule(): ?Mage_Payment_Model_Restriction_Rule
    {
        return $this->_rule;
    }

    /**
     * Validate Product Rule Condition
     */
    #[\Override]
    public function validate(\Maho\DataObject $object): bool
    {
        if ($object->getProduct() instanceof Mage_Catalog_Model_Product) {
            $product = $object->getProduct();
        } else {
            $product = Mage::getModel('catalog/product')->load($object->getProductId());
        }

        if (!$product instanceof Mage_Catalog_Model_Product) {
            return false;
        }

        $qty = $object->getQty();
        $price = $object->getPrice();
        $rowTotal = $object->getBaseRowTotal();
        $product->setQuoteItemQty($qty === null ? null : (int) $qty)
            ->setQuoteItemPrice($price === null ? null : (float) $price)
            ->setQuoteItemRowTotal($rowTotal === null ? null : (float) $rowTotal);


        return $this->validateAttribute($product->getData($this->getAttribute()));
    }

    /**
     * Override getForm to provide fallback when rule is not available
     */
    #[\Override]
    public function getForm(): Maho\Data\Form
    {
        if ($this->getRule()) {
            return $this->getRule()->getForm();
        }

        // Fallback: create a basic form if rule is not available
        if (!$this->_form) {
            $this->_form = new \Maho\Data\Form();
        }
        return $this->_form;
    }
}
