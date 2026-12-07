<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

class Mage_Page_Model_Config
{
    public const string XML_PATH_PAGE_LAYOUTS = 'global/page/layouts';
    public const string XML_PATH_CMS_LAYOUTS = 'global/cms/layouts';

    /**
     * Available page layouts
     *
     * @var array<string, \Maho\DataObject>|null
     */
    protected ?array $_pageLayouts = null;

    /**
     * Initialize page layouts list
     *
     * @return $this
     */
    protected function _initPageLayouts(): static
    {
        if ($this->_pageLayouts === null) {
            $this->_pageLayouts = [];
            $this->_appendPageLayouts(self::XML_PATH_CMS_LAYOUTS);
            $this->_appendPageLayouts(self::XML_PATH_PAGE_LAYOUTS);
        }
        return $this;
    }

    /**
     * Fill in $_pageLayouts by reading layouts from config
     *
     * @param string $xmlPath XML path to layouts root
     * @return $this
     */
    protected function _appendPageLayouts(string $xmlPath): static
    {
        if (!Mage::getConfig()->getNode($xmlPath)) {
            return $this;
        }
        $this->_pageLayouts ??= [];
        foreach (Mage::getConfig()->getNode($xmlPath)->children() as $layoutCode => $layoutConfig) {
            $this->_pageLayouts[$layoutCode] = new \Maho\DataObject([
                'label'         => Mage::helper('page')->__((string) $layoutConfig->label),
                'code'          => $layoutCode,
                'template'      => (string) $layoutConfig->template,
                'layout_handle' => (string) $layoutConfig->layout_handle,
                'is_default'    => (int) $layoutConfig->is_default,
            ]);
        }
        return $this;
    }

    /**
     * Retrieve available page layouts
     *
     * @return array<string, \Maho\DataObject>
     */
    public function getPageLayouts(): array
    {
        $this->_initPageLayouts();
        return $this->_pageLayouts ?? [];
    }

    /**
     * Retrieve page layout by code
     *
     * @param string $layoutCode
     * @return \Maho\DataObject|false
     */
    public function getPageLayout(false|string|null $layoutCode): Maho\DataObject|false
    {
        $this->_initPageLayouts();

        return $this->_pageLayouts[$layoutCode] ?? false;
    }

    /**
     * Retrieve page layout handles
     *
     * @return array<string, string>
     */
    public function getPageLayoutHandles(): array
    {
        $handles = [];

        foreach ($this->getPageLayouts() as $layout) {
            $handles[$layout->getCode()] = $layout->getLayoutHandle();
        }

        return $handles;
    }
}
