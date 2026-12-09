<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

abstract class Mage_ImportExport_Model_Export_Entity_Product_Type_Abstract
{
    /**
     * Overridden attributes parameters.
     *
     * @var array<string, array<string, string>>
     */
    protected array $_attributeOverrides = [];

    /**
     * Array of attributes codes which are disabled for export.
     *
     * @var list<string>
     */
    protected array $_disabledAttrs = [];

    /**
     * Attributes with index (not label) value.
     *
     * @var list<string>
     */
    protected array $_indexValueAttributes = [];

    /**
     * Return disabled attributes codes.
     *
     * @return list<string>
     */
    public function getDisabledAttrs(): array
    {
        return $this->_disabledAttrs;
    }

    /**
     * Get attribute codes with index (not label) value.
     *
     * @return list<string>
     */
    public function getIndexValueAttributes(): array
    {
        return $this->_indexValueAttributes;
    }

    /**
     * Additional check for model availability. If method returns FALSE - model is not suitable for data processing.
     */
    public function isSuitable(): bool
    {
        return true;
    }

    /**
     * Add additional data to attribute.
     */
    public function overrideAttribute(Mage_Eav_Model_Entity_Attribute_Abstract $attribute): bool
    {
        if (!empty($this->_attributeOverrides[$attribute->getAttributeCode()])) {
            $data = $this->_attributeOverrides[$attribute->getAttributeCode()];

            if (isset($data['options_method']) && method_exists($this, $data['options_method'])) {
                $data['filter_options'] = $this->{$data['options_method']}();
            }
            $attribute->addData($data);

            return true;
        }
        return false;
    }
}
