<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

class Mage_Tax_Block_Checkout_Subtotal extends Mage_Checkout_Block_Total_Default
{
    /**
     *  Template for the block
     */
    #[\Override]
    protected ?string $_template = 'tax/checkout/subtotal.phtml';

    /**
     * The factory instance to get helper
     */
    #[\Override]
    protected ?Mage_Core_Model_Factory $_factory = null;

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

    public function displayBoth(): bool
    {
        return Mage::getSingleton('tax/config')->displayCartSubtotalBoth($this->getStore());
    }
}
