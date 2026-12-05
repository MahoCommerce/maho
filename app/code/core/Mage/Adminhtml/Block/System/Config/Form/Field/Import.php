<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ElementConfig from \Maho\Data\Form\Element\AbstractElement
 */
class Mage_Adminhtml_Block_System_Config_Form_Field_Import extends \Maho\Data\Form\Element\AbstractElement
{
    /**
     * @param ElementConfig $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->setType('file');
    }

    /**
     * @return string
     */
    #[\Override]
    public function getElementHtml()
    {
        $html = '';

        $html .= '<input id="time_condition" type="hidden" name="' . $this->getName() . '" value="' . time() . '">';

        $html .= <<<EndHTML
        <script>
        document.getElementById('carriers_tablerate_condition_name').addEventListener('change', checkConditionName);
        function checkConditionName(event)
        {
            var conditionNameElement = event.target;
            if (conditionNameElement && conditionNameElement.id) {
                document.getElementById('time_condition').value = '_' + conditionNameElement.value + '/' + Math.random();
            }
        }
        </script>
EndHTML;

        $html .= parent::getElementHtml();

        return $html;
    }
}
