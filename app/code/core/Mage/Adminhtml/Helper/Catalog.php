<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Helper_Catalog extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Adminhtml';

    /**
     * Attribute Tab block name for product edit
     */
    protected ?string $_attributeTabBlock = null;

    /**
     * Attribute Tab block name for category edit
     */
    protected ?string $_categoryAttributeTabBlock = null;

    /**
     * Retrieve Attribute Tab Block Name for Product Edit
     */
    public function getAttributeTabBlock(): ?string
    {
        return $this->_attributeTabBlock;
    }

    /**
     * Set Custom Attribute Tab Block Name for Product Edit
     *
     * @return $this
     */
    public function setAttributeTabBlock(string $attributeTabBlock): static
    {
        $this->_attributeTabBlock = $attributeTabBlock;
        return $this;
    }

    /**
     * Retrieve Attribute Tab Block Name for Category Edit
     *
     * @return string
     */
    public function getCategoryAttributeTabBlock(): ?string
    {
        return $this->_categoryAttributeTabBlock;
    }

    /**
     * Set Custom Attribute Tab Block Name for Category Edit
     *
     * @return $this
     */
    public function setCategoryAttributeTabBlock(string $attributeTabBlock): static
    {
        $this->_categoryAttributeTabBlock = $attributeTabBlock;
        return $this;
    }
}
