<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

class Mage_Payment_Block_Adminhtml_Payment_Restriction extends Mage_Adminhtml_Block_Widget_Grid_Container
{
    public function __construct()
    {
        $this->_controller = 'adminhtml_payment_restriction';
        $this->_blockGroup = 'payment';
        $this->_headerText = Mage::helper('payment')->__('Payment Restrictions');
        parent::__construct();
    }
}
