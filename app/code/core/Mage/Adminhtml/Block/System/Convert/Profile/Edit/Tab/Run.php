<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Convert_Profile_Edit_Tab_Run extends Mage_Adminhtml_Block_Template
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('system/convert/profile/run.phtml');
    }

    public function getRunButtonHtml(): string
    {
        $html = $this->getLayout()->createBlock('adminhtml/widget_button')->setType('button')
            ->setClass('save')->setLabel($this->__('Run Profile in Popup'))
            ->setOnclick('runProfile(true)')
            ->toHtml();

        return $html;
    }

    public function getProfileId(): ?int
    {
        $id = Mage::registry('current_convert_profile')->getId();
        return $id === null ? null : (int) $id;
    }

    /**
     * @return list<string>
     */
    public function getImportedFiles(): array
    {
        return Mage::helper('dataflow')->getImportFiles((string) $this->getParseType());
    }

    public function getParseType(): ?string
    {
        $data = Mage::registry('current_convert_profile')->getGuiData();
        if ($data) {
            return ($data['parse']['type'] == 'excel_xml') ? 'xml' : $data['parse']['type'];
        }
        return null;
    }
}
