<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Config_Form_Field_Select_Allowspecific extends \Maho\Data\Form\Element\Select
{
    #[\Override]
    public function getAfterElementHtml(): string
    {
        $javaScript = "
            <script>
                document.getElementById('{$this->getHtmlId()}').addEventListener('change', function(){
                    specific=document.getElementById('{$this->getHtmlId()}').value;
                    document.getElementById('{$this->_getSpecificCountryElementId()}').disabled = (!specific || specific!=1);
                });
            </script>";
        return $javaScript . parent::getAfterElementHtml();
    }

    #[\Override]
    public function getHtml(): string
    {
        if (!$this->getValue() || $this->getValue() != 1) {
            $this->getForm()->getElement($this->_getSpecificCountryElementId())->setDisabled(true);
        }
        return parent::getHtml();
    }

    protected function _getSpecificCountryElementId(): string
    {
        $id = (string) $this->getId();
        return substr($id, 0, (int) strrpos($id, 'allowspecific')) . 'specificcountry';
    }
}
