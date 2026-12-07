<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

/**
 * Bundle Extended Attributes Block
 */
class Mage_Bundle_Block_Adminhtml_Catalog_Product_Edit_Tab_Attributes_Extend extends Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element
{
    public const int DYNAMIC = 0;
    public const int FIXED = 1;

    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->setCanEditPrice();
        $this->setCanReadPrice();
    }

    /**
     * Get Element Html
     */
    #[\Override]
    public function getElementHtml(): string
    {
        $elementHtml = parent::getElementHtml();

        $switchAttributeCode = $this->getAttribute()->getAttributeCode() . '_type';
        $switchAttributeValue = $this->getProduct()->getData($switchAttributeCode);

        $html = '<select name="product[' . $switchAttributeCode . ']" id="' . $switchAttributeCode
        . '" type="select" class="required-entry select next-toinput"'
        . ($this->getProduct()->getId() && $this->getAttribute()->getAttributeCode() == 'price'
            || $this->getElement()->getReadonly() ? ' disabled="disabled"' : '') . '>
            <option value="">' . $this->__('-- Select --') . '</option>
            <option ' . ($switchAttributeValue == self::DYNAMIC ? 'selected' : '')
            . ' value="' . self::DYNAMIC . '">' . $this->__('Dynamic') . '</option>
            <option ' . ($switchAttributeValue == self::FIXED ? 'selected' : '')
            . ' value="' . self::FIXED . '">' . $this->__('Fixed') . '</option>
        </select>';

        if (!($this->getAttribute()->getAttributeCode() == 'price'
            && $this->getCanReadPrice() === false)
        ) {
            $html .= '<span class="next-toselect">' . $elementHtml . '</span>';
        }
        if ($this->getDisableChild() && !$this->getElement()->getReadonly()) {
            $html .= '<script>
                function ' . $switchAttributeCode . "_change() {
                    if (document.getElementById('" . $switchAttributeCode . "').value == '" . self::DYNAMIC . "') {
                        if (document.getElementById('" . $this->getAttribute()->getAttributeCode() . "')) {
                            document.getElementById('" . $this->getAttribute()->getAttributeCode() . "').disabled = true;
                            document.getElementById('" . $this->getAttribute()->getAttributeCode() . "').value = '';
                            document.getElementById('" . $this->getAttribute()->getAttributeCode() . "').classList.remove('required-entry');
                        }

                        if (document.getElementById('dynamic-price-warrning')) {
                            document.getElementById('dynamic-price-warrning').style.display = '';
                        }
                    } else {
                        if (document.getElementById('" . $this->getAttribute()->getAttributeCode() . "')) {";

            if ($this->getAttribute()->getAttributeCode() == 'price'
                && $this->getCanEditPrice() === false
                && $this->getCanReadPrice() === true
                && $this->getProduct()->isObjectNew()
            ) {
                $defaultProductPrice = $this->getDefaultProductPrice() ?: "''";
                $html .= "document.getElementById('" . $this->getAttribute()->getAttributeCode() . "').value = " . $defaultProductPrice . ';';
            } else {
                $html .= "document.getElementById('" . $this->getAttribute()->getAttributeCode() . "').disabled = false;
                          document.getElementById('" . $this->getAttribute()->getAttributeCode() . "').classList.add('required-entry');";
            }

            $html .= "}

                        if (document.getElementById('dynamic-price-warrning')) {
                            document.getElementById('dynamic-price-warrning').style.display = 'none';
                        }
                    }
                }";

            if (!($this->getAttribute()->getAttributeCode() == 'price'
                && !$this->getCanEditPrice()
                && !$this->getProduct()->isObjectNew())
            ) {
                $html .= "document.getElementById('" . $switchAttributeCode . "').addEventListener('change', " . $switchAttributeCode . '_change);';
            }
            $html .= $switchAttributeCode . '_change();
            </script>';
        }
        return $html;
    }

    /**
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        if (!$this->getData('product')) {
            $this->setData('product', Mage::registry('product'));
        }
        return $this->getData('product');
    }

    public function getCanEditPrice(): ?bool
    {
        $value = $this->getData('can_edit_price');
        return $value === null ? null : (bool) $value;
    }

    public function setCanEditPrice(?bool $value = true): static
    {
        return $this->setData('can_edit_price', $value);
    }

    public function getCanReadPrice(): ?bool
    {
        $value = $this->getData('can_read_price');
        return $value === null ? null : (bool) $value;
    }

    public function setCanReadPrice(?bool $value = true): static
    {
        return $this->setData('can_read_price', $value);
    }

    public function getDefaultProductPrice(): ?string
    {
        $value = $this->getData('default_product_price');
        return $value === null ? null : (string) $value;
    }

    public function getDisableChild(): ?bool
    {
        $value = $this->getData('disable_child');
        return $value === null ? null : (bool) $value;
    }

    public function setDisableChild(?bool $value = true): static
    {
        return $this->setData('disable_child', $value);
    }
}
