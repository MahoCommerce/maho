<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

class Mage_Eav_Model_Entity_Attribute_Exception extends Mage_Core_Exception
{
    /**
     * Eav entity attribute
     */
    protected ?string $_attributeCode = null;

    /**
     * Eav entity attribute part
     * attribute|backend|frontend|source
     */
    protected ?string $_part = null;

    /**
     * Set Eav entity attribute
     *
     * @param string $attribute
     * @return $this
     */
    public function setAttributeCode(?string $attribute): static
    {
        $this->_attributeCode = $attribute;
        return $this;
    }

    /**
     * Set Eav entity attribute type
     *
     * @return $this
     */
    public function setPart(string $part): static
    {
        $this->_part = $part;
        return $this;
    }

    /**
     * Retrieve Eav entity attribute
     *
     * @return string
     */
    public function getAttributeCode(): ?string
    {
        return $this->_attributeCode;
    }

    /**
     * Retrieve Eav entity attribute part
     *
     * @return string
     */
    public function getPart(): ?string
    {
        return $this->_part;
    }
}
