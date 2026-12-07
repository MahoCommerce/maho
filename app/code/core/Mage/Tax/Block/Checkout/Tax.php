<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

/**
 * Tax Total Row Renderer
 */
class Mage_Tax_Block_Checkout_Tax extends Mage_Checkout_Block_Total_Default
{
    /**
     * Template used in the block
     *
     * @var string
     */
    #[\Override]
    protected $_template = 'tax/checkout/tax.phtml';

    /**
     * The factory instance to get helper
     *
     * @var Mage_Core_Model_Factory|null
     */
    #[\Override]
    protected $_factory;

    /**
     * Initialize factory instance
     *
     * @param array{factory?: Mage_Core_Model_Factory, ...<string, mixed>} $args
     */
    public function __construct(array $args = [])
    {
        parent::__construct();
        $this->_factory = empty($args['factory']) ? Mage::getSingleton('core/factory') : $args['factory'];
    }

    /**
     * Get all FPTs
     *
     * @return array<array-key, float>
     */
    public function getAllWeee(): array
    {
        $address = $this->getTotal()->getAddress();
        /** @var Mage_Weee_Helper_Data $helper */
        $helper = $this->_factory->getHelper('weee');
        return $helper->getDiscountedAmountsByTitle($address->getAllItems(), $address->getQuote()->getStore());
    }
}
