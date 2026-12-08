<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Helper_Form_Image extends \Maho\Data\Form\Element\Image
{
    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->setData('image_entity', Mage_Catalog_Model_Product_Image_Provider::ENTITY);
    }

    #[\Override]
    protected function _getUrl(): ?string
    {
        $url = null;
        if ($this->getValue()) {
            $url = Mage::getBaseUrl('media') . 'catalog/product/' . $this->getValue();
        }
        return $url;
    }

    #[\Override]
    protected function _getDeleteCheckbox(): string
    {
        $html = '';
        if ($attribute = $this->getEntityAttribute()) {
            if (!$attribute->getIsRequired()) {
                $html .= parent::_getDeleteCheckbox();
            } else {
                $html .= '<input value="' . $this->_escape($this->getValue()) . '" id="' . $this->getHtmlId() . '_hidden" type="hidden" class="required-entry">';
                $html .= '<script>
                    syncOnchangeValue(\'' . $this->getHtmlId() . '\', \'' . $this->getHtmlId() . '_hidden\');
                </script>';
            }
        } else {
            $html .= parent::_getDeleteCheckbox();
        }
        return $html;
    }
}
