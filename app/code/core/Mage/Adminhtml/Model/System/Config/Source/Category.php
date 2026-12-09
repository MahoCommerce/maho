<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Category
{
    /**
     * @return list<array{label: string, value: int|''}> the root categories, with the category IDs as values
     */
    public function toOptionArray(bool $addEmpty = true): array
    {
        $collection = Mage::getResourceModel('catalog/category_collection');

        $collection->addAttributeToSelect('name')
            ->addRootLevelFilter()
            ->load();

        $options = [];

        if ($addEmpty) {
            $options[] = [
                'label' => Mage::helper('adminhtml')->__('-- Please Select a Category --'),
                'value' => '',
            ];
        }
        foreach ($collection as $category) {
            $options[] = [
                'label' => $category->getName(),
                'value' => (int) $category->getId(),
            ];
        }

        return $options;
    }
}
