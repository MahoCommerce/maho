<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * @phpstan-import-type PriceRow from Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Group_Abstract
 */
class Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Tier extends Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Price_Group_Abstract
{
    /**
     * @param array<string, mixed> $args
     */
    public function __construct(array $args = [])
    {
        parent::__construct($args);
        $this->setTemplate('catalog/product/edit/price/tier.phtml');
    }

    /**
     * Retrieve list of initial customer groups
     *
     * @return array<int, string> the groups that the form offers before the customer groups, such as all groups, by group ID
     */
    #[\Override]
    protected function _getInitialCustomerGroups(): array
    {
        return [Mage_Customer_Model_Group::CUST_GROUP_ALL => Mage::helper('catalog')->__('ALL GROUPS')];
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
        usort($data, $this->_sortTierPrices(...));
        return $data;
    }

    /**
     * Sort tier price values callback method
     *
     * @param PriceRow $a
     * @param PriceRow $b
     */
    protected function _sortTierPrices(array $a, array $b): int
    {
        if ($a['website_id'] != $b['website_id']) {
            return $a['website_id'] < $b['website_id'] ? -1 : 1;
        }
        if ($a['cust_group'] != $b['cust_group']) {
            return $this->getCustomerGroupCode((int) $a['cust_group']) < $this->getCustomerGroupCode((int) $b['cust_group']) ? -1 : 1;
        }
        if ($a['price_qty'] != $b['price_qty']) {
            return $a['price_qty'] < $b['price_qty'] ? -1 : 1;
        }

        return 0;
    }

    /**
     * Prepare global layout
     * Add "Add tier" button to layout
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $button = $this->getLayout()->createBlock('adminhtml/widget_button')
            ->setData([
                'label' => Mage::helper('catalog')->__('Add'),
                'onclick' => 'return tierPriceControl.addItem()',
                'class' => 'add',
            ]);
        $button->setName('add_tier_price_item_button');

        $this->setChild('add_button', $button);
        return parent::_prepareLayout();
    }
}
