<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

class Mage_Tax_Model_System_Config_Source_Tax_Region
{
    protected ?Mage_Directory_Model_Region $_optionsModel = null;

    /**
     * @param array{region_model?: Mage_Directory_Model_Region} $arguments
     */
    public function __construct(array $arguments = [])
    {
        $this->_optionsModel = empty($arguments['region_model'])
            ? Mage::getModel('directory/region') : $arguments['region_model'];
    }

    /**
     * Return list of country's regions as array
     *
     * @return array<int, array{title?: ?string, value: int|string, label: string}>
     */
    public function toOptionArray(bool $noEmpty = false, ?string $country = null): array
    {
        $options = $this->_optionsModel->getCollection()
            ->addCountryFilter($country)
            ->toOptionArray();

        if ($noEmpty) {
            unset($options[0]);
        } else {
            if ($options) {
                $options[0] = ['value' => '0', 'label' => '*'];
            } else {
                $options = [
                    ['value' => '0', 'label' => '*'],
                ];
            }
        }
        return $options;
    }
}
