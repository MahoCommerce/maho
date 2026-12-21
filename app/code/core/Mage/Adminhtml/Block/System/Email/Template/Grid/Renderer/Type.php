<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Email_Template_Grid_Renderer_Type extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    /**
     * @return array<int, string> the translated label of each template type, by type ID
     */
    public static function getTypeLabels(): array
    {
        $helper = Mage::helper('adminhtml');
        return [
            Mage_Core_Model_Template::TYPE_BUILDER => $helper->__('Email Builder'),
            Mage_Core_Model_Template::TYPE_HTML => $helper->__('HTML'),
            Mage_Core_Model_Template::TYPE_TEXT => $helper->__('Text'),
        ];
    }

    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        return self::getTypeLabels()[(int) $row->getTemplateType()] ?? Mage::helper('adminhtml')->__('Unknown');
    }
}
