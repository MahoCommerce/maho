<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Config_Form_Field_Notification extends Mage_Adminhtml_Block_System_Config_Form_Field
{
    #[\Override]
    protected function _getElementHtml(\Maho\Data\Form\Element\AbstractElement $element): string
    {
        $element->setValue(Mage::app()->loadCache('admin_notifications_lastcheck'));
        return Mage::helper('core')->formatTimezoneDate(
            Mage::app()->getLocale()->utcToStore(null, (int) $element->getValue()),
            Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM,
            withTime: true,
        );
    }
}
