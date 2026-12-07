<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Catalog_Category_Checkboxes_Tree extends Mage_Adminhtml_Block_Catalog_Category_Abstract
{
    /** @var list<int> */
    protected array $_selectedIds = [];

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setTemplate('catalog/category/checkboxes/tree.phtml');
        return $this;
    }

    /**
     * @return list<int>
     */
    public function getCategoryIds(): array
    {
        return $this->_selectedIds;
    }

    /**
     * @param array<string> $ids the IDs of the selected categories, as the request gives them
     */
    public function setCategoryIds(array $ids): static
    {
        foreach ($ids as $key => &$id) {
            $id = (int) $id;
            if ($id <= 0) {
                unset($ids[$key]);
            }
        }
        $this->_selectedIds = array_values(array_unique($ids));
        return $this;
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
        if (in_array($node->getId(), $this->getCategoryIds())) {
            $item['checked'] = true;
        }
        return $item;
    }

    #[\Override]
    protected function _isParentSelectedCategory(\Maho\DataObject $node): bool
    {
        $allChildrenIds = array_keys($node->getAllChildNodes());
        $selectedChildren = array_intersect($this->getCategoryIds(), $allChildrenIds);

        return count($selectedChildren) > 0;
    }
}
