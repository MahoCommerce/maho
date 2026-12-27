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
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Adminhtml_Block_Api_Buttons extends Mage_Adminhtml_Block_Template
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('api/userinfo.phtml');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'backButton',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Back'),
                    'onclick'   => 'window.location.href=\'' . $this->getUrl('*/*/') . '\'',
                    'class' => 'back',
                ]),
        );

        $this->setChild(
            'resetButton',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Reset'),
                    'onclick'   => 'window.location.reload()',
                ]),
        );

        $this->setChild(
            'saveButton',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Save'),
                    'onclick'   => 'roleForm.submit();return false;',
                    'class' => 'save',
                ]),
        );

        $this->setChild(
            'deleteButton',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Delete'),
                    'onclick'   => 'if(confirm(\'' . Mage::helper('core')->jsQuoteEscape(
                        Mage::helper('adminhtml')->__('Are you sure you want to do this?'),
                    ) . '\')) roleForm.submit(\'' . $this->getUrl('*/*/delete') . '\'); return false;',
                    'class' => 'delete',
                ]),
        );
        return parent::_prepareLayout();
    }

    public function getBackButtonHtml(): string
    {
        return $this->getChildHtml('backButton');
    }

    public function getResetButtonHtml(): string
    {
        return $this->getChildHtml('resetButton');
    }

    public function getSaveButtonHtml(): string
    {
        return $this->getChildHtml('saveButton');
    }

    public function getDeleteButtonHtml(): ?string
    {
        if ((int) $this->getRequest()->getParam('rid') === 0) {
            return null;
        }
        return $this->getChildHtml('deleteButton');
    }

    public function getUser(): ?Mage_Api_Model_User
    {
        return Mage::registry('user_data');
    }
}
