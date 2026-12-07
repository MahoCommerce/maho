<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Design extends Mage_Core_Model_Abstract
{
    public const int APPLY_FOR_PRODUCT     = 1;
    public const int APPLY_FOR_CATEGORY    = 2;

    /**
     * Apply package and theme
     */
    protected function _apply(string $package, string $theme): void
    {
        Mage::getSingleton('core/design_package')
            ->setPackageName($package)
            ->setTheme($theme);
    }

    /**
     * Apply custom design
     *
     * @param string $design
     * @return null|false
     */
    public function applyCustomDesign(?string $design): ?false
    {
        $designInfo = explode('/', $design);
        if (count($designInfo) != 2) {
            return false;
        }
        $package = $designInfo[0];
        $theme   = $designInfo[1];
        $this->_apply($package, $theme);
        return null;
    }

    /**
     * Get custom layout settings
     */
    public function getDesignSettings(Mage_Catalog_Model_Category|Mage_Catalog_Model_Product $object): \Maho\DataObject
    {
        if ($object instanceof Mage_Catalog_Model_Product) {
            $currentCategory = $object->getCategory();
        } else {
            $currentCategory = $object;
        }

        $category = null;
        if ($currentCategory) {
            $category = $currentCategory->getParentDesignCategory();
        }

        if ($object instanceof Mage_Catalog_Model_Product) {
            if ($category && $category->getCustomApplyToProducts()) {
                return $this->_mergeSettings($this->_extractSettings($category), $this->_extractSettings($object));
            }
            return $this->_extractSettings($object);
        }
        return $this->_extractSettings($category);
    }

    /**
     * Extract custom layout settings from category or product object
     *
     * @param Mage_Catalog_Model_Category|Mage_Catalog_Model_Product $object
     */
    protected function _extractSettings(\Mage_Catalog_Model_Category|Mage_Catalog_Model_Product|null $object): \Maho\DataObject
    {
        $settings = new \Maho\DataObject();
        if (!$object) {
            return $settings;
        }
        $date = $object->getCustomDesignDate();
        if (array_key_exists('from', $date) && array_key_exists('to', $date)
            && Mage::app()->getLocale()->isStoreDateInInterval(null, $date['from'], $date['to'])
        ) {
            $customLayout = $object->getCustomLayoutUpdate();
            if ($customLayout) {
                $customLayout = Mage::getModel('core/layout_validator')->getValidLayoutUpdate((string) $customLayout);
            }
            $settings->setCustomDesign($object->getCustomDesign())
                ->setPageLayout($object->getPageLayout())
                ->setLayoutUpdates((array) $customLayout);
        }
        return $settings;
    }

    /**
     * Merge custom design settings
     */
    protected function _mergeSettings(Maho\DataObject $categorySettings, Maho\DataObject $productSettings): \Maho\DataObject
    {
        if ($productSettings->getCustomDesign()) {
            $categorySettings->setCustomDesign($productSettings->getCustomDesign());
        }
        if ($productSettings->getPageLayout()) {
            $categorySettings->setPageLayout($productSettings->getPageLayout());
        }
        if ($productSettings->getLayoutUpdates()) {
            $update = array_merge($categorySettings->getLayoutUpdates(), $productSettings->getLayoutUpdates());
            $categorySettings->setLayoutUpdates($update);
        }
        return $categorySettings;
    }
}
