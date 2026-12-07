<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

class Mage_Page_Helper_Layout extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Page';

    /**
     * Apply page layout handle
     *
     * @return $this
     */
    public function applyHandle(string $pageLayout): static
    {
        $pageLayout = $this->_getConfig()->getPageLayout($pageLayout);

        if (!$pageLayout) {
            return $this;
        }

        $this->getLayout()
            ->getUpdate()
            ->addHandle($pageLayout->getLayoutHandle());

        return $this;
    }

    /**
     * Apply page layout template
     * (for old design packages)
     *
     * @param string $pageLayout
     * @return $this
     */
    public function applyTemplate(?string $pageLayout = null): static
    {
        if ($pageLayout === null) {
            $pageLayout = $this->getCurrentPageLayout();
        } else {
            $pageLayout = $this->_getConfig()->getPageLayout($pageLayout);
        }

        if (!$pageLayout) {
            return $this;
        }

        if ($this->getLayout()->getBlock('root')
            && !$this->getLayout()->getBlock('root')->getIsHandle()
        ) {
            // If not applied handle
            $this->getLayout()
                    ->getBlock('root')
                    ->setTemplate($pageLayout->getTemplate());
        }

        return $this;
    }

    /**
     * Retrieve current applied page layout
     *
     * @return \Maho\DataObject|false
     */
    public function getCurrentPageLayout(): \Maho\DataObject|false
    {
        if ($this->getLayout()->getBlock('root')
            && $this->getLayout()->getBlock('root')->getLayoutCode()
        ) {
            return $this->_getConfig()->getPageLayout((string) $this->getLayout()->getBlock('root')->getLayoutCode());
        }

        // All loaded handles
        $handles = $this->getLayout()->getUpdate()->getHandles();
        // Handles used in page layouts
        $pageLayoutHandles = $this->_getConfig()->getPageLayoutHandles();
        // Applied page layout handles
        $appliedHandles = array_intersect($handles, $pageLayoutHandles);

        if (empty($appliedHandles)) {
            return false;
        }

        $currentHandle = array_pop($appliedHandles);

        $layoutCode = array_search($currentHandle, $pageLayoutHandles, true);

        return $this->_getConfig()->getPageLayout((string) $layoutCode);
    }

    /**
     * Retrieve page config
     */
    protected function _getConfig(): Mage_Page_Model_Config
    {
        return Mage::getSingleton('page/config');
    }
}
