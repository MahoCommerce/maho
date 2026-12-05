<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Widget_Chooser_Container extends Mage_Adminhtml_Block_Template
{
    /**
     * Block construction
     *
     * @param array<string, mixed> $arguments Object data
     */
    public function __construct(array $arguments = [])
    {
        parent::__construct($arguments);
        $this->setTemplate('catalog/product/widget/chooser/container.phtml');
    }
}
