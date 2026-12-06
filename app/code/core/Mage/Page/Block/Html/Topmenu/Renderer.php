<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

declare(strict_types=1);

/**
 * Top menu block item renderer
 */
class Mage_Page_Block_Html_Topmenu_Renderer extends Mage_Page_Block_Html_Topmenu
{
    protected ?string $_templateFile = null;

    /**
     * Renders block html
     * @return string
     * @throws Exception
     */
    #[\Override]
    protected function _toHtml()
    {
        $this->_addCacheTags();
        $menuTree = $this->getMenuTree();
        $childrenWrapClass = $this->getChildrenWrapClass();
        if (!$this->getTemplate() || is_null($menuTree) || is_null($childrenWrapClass)) {
            throw new Exception("Top-menu renderer isn't fully configured.");
        }

        $includeFilePath = $this->getTemplateFile();
        if (!str_contains($this->getTemplateFile(), '..')) {
            $this->_templateFile = $includeFilePath;
        } else {
            throw new Exception('Not valid template file:' . $this->_templateFile);
        }
        return $this->render($menuTree, $childrenWrapClass);
    }

    /**
     * Add cache tags
     */
    protected function _addCacheTags(): void
    {
        $parentBlock = $this->getParentBlock();
        if ($parentBlock) {
            $this->addCacheTag($parentBlock->getCacheTags());
        }
    }

    /**
     * Fetches template. If template has return statement, than its value is used and direct output otherwise.
     * @param string $childrenWrapClass
     * @return string
     */
    public function render(\Maho\Data\Tree\Node $menuTree, $childrenWrapClass): string|false
    {
        ob_start();
        $html = include $this->_templateFile;
        $directOutput = ob_get_clean();

        if (is_string($html)) {
            return $html;
        }
        return $directOutput;
    }

    public function getMenuTree(): ?\Maho\Data\Tree\Node
    {
        return $this->getData('menu_tree');
    }

    public function getChildrenWrapClass(): ?string
    {
        $value = $this->getData('children_wrap_class');
        return $value === null ? null : (string) $value;
    }
}
