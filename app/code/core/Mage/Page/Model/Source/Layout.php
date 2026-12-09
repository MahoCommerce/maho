<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

declare(strict_types=1);

class Mage_Page_Model_Source_Layout
{
    /**
     * Page layout options
     *
     * @var array<string, string>|null
     */
    protected ?array $_options = null;

    /**
     * Default option
     */
    protected ?string $_defaultValue = null;

    /**
     * Retrieve page layout options
     *
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        if ($this->_options === null) {
            $this->_options = [];
            foreach (Mage::getSingleton('page/config')->getPageLayouts() as $layout) {
                $this->_options[$layout->getCode()] = $layout->getLabel();
                if ($layout->getIsDefault()) {
                    $this->_defaultValue = $layout->getCode();
                }
            }
        }

        return $this->_options;
    }

    /**
     * Retrieve page layout options array
     *
     * @return list<array{label: string, value: string}>
     */
    public function toOptionArray(bool $withEmpty = false): array
    {
        $options = [];

        foreach ($this->getOptions() as $value => $label) {
            $options[] = [
                'label' => $label,
                'value' => $value,
            ];
        }

        if ($withEmpty) {
            array_unshift($options, ['value' => '', 'label' => Mage::helper('page')->__('-- Please Select --')]);
        }

        return $options;
    }

    /**
     * Default options value getter
     */
    public function getDefaultValue(): string
    {
        $this->getOptions();
        return $this->_defaultValue;
    }
}
