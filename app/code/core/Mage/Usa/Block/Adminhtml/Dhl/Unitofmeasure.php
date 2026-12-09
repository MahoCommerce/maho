<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Usa
 */

declare(strict_types=1);

class Mage_Usa_Block_Adminhtml_Dhl_Unitofmeasure extends Mage_Adminhtml_Block_System_Config_Form_Field
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();

        $carrierModel = Mage::getSingleton('usa/shipping_carrier_dhl_international');

        $units = $carrierModel->getCodes('unit_of_dimension_cut');
        $this->setInch($this->jsQuoteEscape($units['I']));
        $this->setCm($this->jsQuoteEscape($units['C']));

        $dimensions = $carrierModel->getCodes('dimensions');
        $this->setHeight($this->jsQuoteEscape($dimensions['HEIGHT']));
        $this->setDepth($this->jsQuoteEscape($dimensions['DEPTH']));
        $this->setWidth($this->jsQuoteEscape($dimensions['WIDTH']));

        $kgWeight = 70;

        $this->setDivideOrderWeightNoteKg(
            $this->jsQuoteEscape($this->__('Allows breaking total order weight into smaller pieces if it exeeds %s %s to ensure accurate calculation of shipping charges.', $kgWeight, 'kg')),
        );

        $weight = round(
            (float) Mage::helper('usa')->convertMeasureWeight(
                $kgWeight,
                Mage_Core_Model_Locale::WEIGHT_KILOGRAM,
                Mage_Core_Model_Locale::WEIGHT_POUND,
            ),
            3,
        );

        $this->setDivideOrderWeightNoteLbp(
            $this->jsQuoteEscape($this->__('Allows breaking total order weight into smaller pieces if it exeeds %s %s to ensure accurate calculation of shipping charges.', $weight, 'pounds')),
        );

        $this->setTemplate('usa/dhl/unitofmeasure.phtml');
    }

    /**
     * Retrieve Element HTML fragment
     */
    #[\Override]
    protected function _getElementHtml(\Maho\Data\Form\Element\AbstractElement $element): string
    {
        return parent::_getElementHtml($element) . $this->renderView();
    }
}
