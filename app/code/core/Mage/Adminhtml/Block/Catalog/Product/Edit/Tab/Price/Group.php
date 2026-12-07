<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type PriceRow from Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Group_Abstract
 */
class Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Group extends Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Group_Abstract
{
    /**
     * Initialize block
     *
     * @param array<string, mixed> $args
     */
    public function __construct(array $args = [])
    {
        parent::__construct($args);
        $this->setTemplate('catalog/product/edit/price/group.phtml');
    }

    /**
     * Sort values
     *
     * @param array<array-key, PriceRow> $data
     * @return list<PriceRow>
     */
    #[\Override]
    protected function _sortValues(array $data): array
    {
        usort($data, $this->_sortGroupPrices(...));
        return $data;
    }

    /**
     * Sort group price values callback method
     *
     * @param PriceRow $a
     * @param PriceRow $b
     */
    protected function _sortGroupPrices(array $a, array $b): int
    {
        if ($a['website_id'] != $b['website_id']) {
            return $a['website_id'] < $b['website_id'] ? -1 : 1;
        }
        if ($a['cust_group'] != $b['cust_group']) {
            return $this->getCustomerGroupCode((int) $a['cust_group']) < $this->getCustomerGroupCode((int) $b['cust_group']) ? -1 : 1;
        }
        return 0;
    }

    /**
     * Prepare global layout
     *
     * Add the "Add" button to layout
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $button = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData([
                'label' => Mage::helper('catalog')->__('Add'),
                'onclick' => 'return groupPriceControl.addItem()',
                'class' => 'add',
            ]);
        $button->setName('add_group_price_item_button');

        $this->setChild('add_button', $button);
        return parent::_prepareLayout();
    }

    /**
     *  Get is percent flag
     *
     * @return int
     */
    public function getIsPercent(): ?int
    {
        return $this->getData('is_percent') ?: 0;
    }
}
