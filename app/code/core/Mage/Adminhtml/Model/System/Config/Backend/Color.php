<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Backend_Color extends Mage_Core_Model_Config_Data
{
    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        /** @var Mage_Core_Model_Config_Element $config */
        $config = $this->getFieldConfig();

        $validate = [];
        if (isset($config->validate)) {
            $validate = array_map(trim(...), explode(' ', (string) $config->validate));
        }

        if (!(string) $this->getValue() && !in_array('required-entry', $validate)) {
            return $this;
        }

        $withHash = true;
        if (isset($config->with_hash)) {
            $withHash = $config->is('with_hash', true);
        }

        if ($withHash) {
            $regex = \Maho\Data\Form\Element\Color::VALIDATION_REGEX_WITH_HASH;
            $errorMessage = 'Color must be in hexadecimal format with the hash character';
        } else {
            $regex = \Maho\Data\Form\Element\Color::VALIDATION_REGEX_WITHOUT_HASH;
            $errorMessage = 'Color must be in hexadecimal format without the hash character';
        }

        if (!(bool) preg_match($regex, (string) $this->getValue())) {
            Mage::throwException(Mage::helper('adminhtml')->__($errorMessage));
        }

        return $this;
    }
}
