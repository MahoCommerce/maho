<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Email_Template_Grid_Renderer_Action extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Action
{
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $actions = [];

        $actions[] = [
            'url'       =>  $this->getUrl('*/*/preview', ['id' => $row->getId()]),
            'popup'     =>  true,
            'caption'   =>  $this->__('Preview'),
        ];

        $this->getColumn()->setActions($actions);

        return parent::render($row);
    }

    protected function _getEscapedValue(string $value): string
    {
        return addcslashes(htmlspecialchars($value), '\\\'');
    }

    /**
     * @param list<array{'@': array<string, string>, '#': string}> $actions
     */
    protected function _actionsToHtml(array $actions): string
    {
        $html = [];
        $attributesObject = new \Maho\DataObject();
        foreach ($actions as $action) {
            $attributesObject->setData($action['@']);
            $html[] = '<a ' . $attributesObject->serialize() . '>' . $action['#'] . '</a>';
        }
        return implode(' <span class="separator">&nbsp;|&nbsp;</span> ', $html);
    }
}
