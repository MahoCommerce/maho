<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * @phpstan-import-type ChildNodeJson from Mage_Adminhtml_Block_Catalog_Category_Abstract
 */
class Mage_Adminhtml_Block_Urlrewrite_Category_Tree extends Mage_Adminhtml_Block_Catalog_Category_Abstract
{
    /**
     * List of allowed category ids
     *
     * @var list<int>|null
     */
    protected ?array $_allowedCategoryIds = null;

    /**
     * Set custom template for the block
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('urlrewrite/categories.phtml');
    }

    /**
     * Return array with category IDs which the product is assigned to
     *
     * @return list<int>|null
     */
    protected function getCategoryIds(): ?array
    {
        $productId = Mage::app()->getRequest()->getParam('product');
        if ($productId && $this->_allowedCategoryIds === null) {
            $this->_allowedCategoryIds = array_values(array_map(intval(...), Mage::getModel('catalog/product')->setId($productId)->getCategoryIds()));
        }
        return $this->_allowedCategoryIds;
    }

    /**
     * Get categories tree as recursive array
     *
     * @return ($asJson is true ? string : list<ChildNodeJson>)
     */
    public function getTreeArray(?int $parentId = null, bool $asJson = false, ?int $recursionLevel = null): string|array
    {
        if ($recursionLevel !== null) {
            $this->setRecursionLevel($recursionLevel);
        }

        $result = $this->getTree($parentId);

        if ($asJson) {
            return Mage::helper('core')->jsonEncode($result);
        }

        return $result;
    }

    /**
     * @param int|Mage_Catalog_Model_Category|string|null $parentNodeCategory
     * @param int|null $recursionLevel
     */
    #[\Override]
    public function getRoot($parentNodeCategory = null, $recursionLevel = null): ?Maho\Data\Tree\Node
    {
        if ($parentNodeCategory === null && $this->getCategoryIds()) {
            return $this->getRootByIds($this->getCategoryIds(), $recursionLevel);
        }
        return parent::getRoot($parentNodeCategory, $recursionLevel);
    }

    #[\Override]
    protected function _getNodeJson(\Maho\Data\Tree\Node $node, int $level = 1): array
    {
        $item = parent::_getNodeJson($node, $level);
        $item['cls'] = str_replace('no-active-category', 'active-category', $item['cls']);

        $categoryIds = $this->getCategoryIds();
        if ($categoryIds !== null && !in_array($item['id'], $categoryIds)) {
            $item['disabled'] = true;
        }
        if ($categoryIds === null && $node->getLevel() < 3) {
            $item['expanded'] = true;
        }

        return $item;
    }

    #[\Override]
    protected function _isParentSelectedCategory(\Maho\DataObject $node): bool
    {
        if ($this->getCategoryIds() !== null) {
            $children = array_keys($node->getAllChildNodes());
            return !empty(array_intersect($children, $this->getCategoryIds()));
        }
        return false;
    }

    /**
     * Returns URL for loading tree
     *
     * @param ?bool $expanded deprecated
     */
    #[\Override]
    public function getLoadTreeUrl($expanded = null): string
    {
        return $this->getUrl('*/*/categoriesJson', ['_current' => ['product']]);
    }
}
