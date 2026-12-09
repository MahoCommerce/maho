<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Text<Mage_Catalog_Model_Product>
 */
class Mage_Adminhtml_Block_Sales_Order_Create_Search_Grid_Renderer_Product extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Text
{
    /**
     * Render product name to add Configure link
     *
     * @param Mage_Catalog_Model_Product $row
     */
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $rendered       =  parent::render($row);
        $isConfigurable = $row->canConfigure();
        $style          = $isConfigurable ? '' : 'style="color: #CCC;"';
        $prodAttributes = $isConfigurable ? sprintf('list_type = "product_to_add" product_id = %s', $row->getId()) : 'disabled="disabled"';
        return sprintf(
            '<div class="product-configure-cell">%s<a href="javascript:void(0)" %s class="product-configure-link" %s>%s</a></div>',
            $rendered,
            $style,
            $prodAttributes,
            Mage::helper('sales')->__('Configure'),
        );
    }
}
