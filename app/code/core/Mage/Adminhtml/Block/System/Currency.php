<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Currency extends Mage_Adminhtml_Block_Template
{
    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('system/currency/rates.phtml');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'save_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Save'),
                    'onclick'   => 'currencyForm.submit();',
                    'class'     => 'save',
                ]),
        );

        $this->setChild(
            'reset_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Reset'),
                    'onclick'   => 'document.location.reload()',
                    'class'     => 'reset',
                ]),
        );

        $this->setChild(
            'import_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Import'),
                    'class'     => 'add',
                    'type'      => 'submit',
                ]),
        );

        $this->setChild(
            'rates_matrix',
            $this->getLayout()->createBlock('adminhtml/system_currency_rate_matrix'),
        );

        $this->setChild(
            'import_services',
            $this->getLayout()->createBlock('adminhtml/system_currency_rate_services'),
        );

        return parent::_prepareLayout();
    }

    protected function getHeader(): string
    {
        return Mage::helper('adminhtml')->__('Manage Currency Rates');
    }

    protected function getSaveButtonHtml(): string
    {
        return $this->getChildHtml('save_button');
    }

    protected function getResetButtonHtml(): string
    {
        return $this->getChildHtml('reset_button');
    }

    protected function getImportButtonHtml(): string
    {
        return $this->getChildHtml('import_button');
    }

    protected function getServicesHtml(): string
    {
        return $this->getChildHtml('import_services');
    }

    protected function getRatesMatrixHtml(): string
    {
        return $this->getChildHtml('rates_matrix');
    }

    protected function getImportFormAction(): string
    {
        return $this->getUrl('*/*/fetchRates');
    }
}
