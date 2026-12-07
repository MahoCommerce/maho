<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Category_Helper_Image extends \Maho\Data\Form\Element\Image
{
    public function __construct($data)
    {
        parent::__construct($data);
        $this->setData('image_entity', Mage_Catalog_Model_Category_Image::ENTITY);
    }

    #[\Override]
    protected function _getUrl(): false|string
    {
        $url = false;
        if ($this->getValue()) {
            $url = Mage::getBaseUrl('media') . 'catalog/category/' . $this->getValue();
        }
        return $url;
    }
}
