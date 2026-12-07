<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Category_Widget_Chooser extends Mage_Adminhtml_Block_Catalog_Category_Abstract
{
    /**
     * @var array<int, string> the IDs of the selected categories, as the widget parameter gives them
     */
    protected array $_selectedCategories = [];

    /**
     * Block construction
     * Defines tree template and init tree params
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('catalog/category/widget/tree.phtml');
        $this->_withProductCount = false;
    }

    /**
     * @param list<string> $selectedCategories the IDs of the selected categories, as the widget parameter gives them
     */
    public function setSelectedCategories(array $selectedCategories): static
    {
        $this->_selectedCategories = array_filter($selectedCategories, boolval(...));
        return $this;
    }

    /**
     * @return array<int, string> the IDs of the selected categories, as the widget parameter gives them
     */
    public function getSelectedCategories(): array
    {
        return $this->_selectedCategories;
    }

    /**
     * Prepare chooser element HTML
     *
     * @param \Maho\Data\Form\Element\AbstractElement $element Form Element
     */
    public function prepareElementHtml(\Maho\Data\Form\Element\AbstractElement $element): \Maho\Data\Form\Element\AbstractElement
    {
        $uniqId = Mage::helper('core')->uniqHash($element->getId());
        $sourceUrl = $this->getUrl(
            '*/catalog_category_widget/chooser',
            ['uniq_id' => $uniqId, 'use_massaction' => false],
        );

        $chooser = $this->getLayout()->createBlock('widget/adminhtml_widget_chooser')
            ->setElement($element)
            ->setTranslationHelper($this->getTranslationHelper())
            ->setConfig($this->getConfig())
            ->setFieldsetId($this->getFieldsetId())
            ->setSourceUrl($sourceUrl)
            ->setUniqId($uniqId);

        if ($element->getValue()) {
            $value = explode('/', $element->getValue());
            $categoryId = false;
            if (isset($value[0]) && isset($value[1]) && $value[0] == 'category') {
                $categoryId = $value[1];
            }
            if ($categoryId) {
                $label = $this->_getModelAttributeByEntityId('catalog/category', 'name', $categoryId);
                $chooser->setLabel($label);
            }
        }

        $element->setData('after_element_html', $chooser->toHtml());
        return $element;
    }

    /**
     * Retrieve model attribute value
     *
     * @param string $modelType Model Type
     * @param string $attributeName Attribute Name
     * @param string $entityId Form Entity ID
     * @return string
     */
    protected function _getModelAttributeByEntityId(string $modelType, string $attributeName, string $entityId): ?string
    {
        $result = '';
        $model = Mage::getModel($modelType);
        if (!$model instanceof Mage_Catalog_Model_Abstract) {
            return $result;
        }
        $model = $model->getResourceCollection()
            ->addAttributeToSelect($attributeName)
            ->addAttributeToFilter('entity_id', $entityId)
            ->getFirstItem();
        return $model->getData($attributeName);
    }

    /**
     * Category Tree node onClick listener js function
     *
     * @return string
     */
    public function getNodeClickListener(): ?string
    {
        if ($this->getData('node_click_listener')) {
            return $this->getData('node_click_listener');
        }
        if ($this->getUseMassaction()) {
            return <<<JS
                function (selected) {
                    this.dispatchEvent(new CustomEvent('category:changed', {
                        bubbles: true,
                        detail: { selected },
                    }));
                }
            JS;
        }
        $chooserJsObject = $this->getId();
        return <<<JS
                function ([node]) {
                    {$chooserJsObject}.setElementValue("category/" + node.id);
                    {$chooserJsObject}.setElementLabel(node.text);
                    {$chooserJsObject}.close();
                }
            JS;
    }

    /**
     * @param int|Mage_Catalog_Model_Category|string|null $parentNodeCategory
     * @param int|null $recursionLevel
     */
    #[\Override]
    public function getRoot($parentNodeCategory = null, $recursionLevel = null): ?Maho\Data\Tree\Node
    {
        if ($parentNodeCategory === null && $this->getSelectedCategories()) {
            return $this->getRootByIds($this->getSelectedCategories(), $recursionLevel);
        }
        return parent::getRoot($parentNodeCategory, $recursionLevel);
    }

    #[\Override]
    protected function _getNodeJson(\Maho\Data\Tree\Node $node, int $level = 0): array
    {
        $item = parent::_getNodeJson($node, $level);
        if (in_array($node->getId(), $this->getSelectedCategories())) {
            $item['checked'] = true;
        }
        if ($this->getIsAnchorOnly() && !$node->getIsAnchor()) {
            $item['selectable'] = false;
        }
        $item['is_anchor'] = (bool) $node->getIsAnchor();
        $item['url_key'] = $node->getData('url_key');
        return $item;
    }

    #[\Override]
    protected function _isParentSelectedCategory(\Maho\DataObject $node): bool
    {
        $allChildrenIds = array_keys($node->getAllChildNodes());
        $selectedChildren = array_intersect($this->getSelectedCategories(), $allChildrenIds);
        return count($selectedChildren) > 0;
    }

    /**
     * Adds some extra params to categories collection
     */
    #[\Override]
    public function getCategoryCollection(): Mage_Catalog_Model_Resource_Category_Collection
    {
        return parent::getCategoryCollection()->addAttributeToSelect('url_key')->addAttributeToSelect('is_anchor');
    }

    /**
     * Tree JSON source URL
     *
     * @param ?bool $expanded deprecated
     */
    #[\Override]
    public function getLoadTreeUrl($expanded = null): string
    {
        return $this->getUrl('*/catalog_category_widget/categoriesJson', [
            'uniq_id' => $this->getId(),
            'is_anchor_only' => $this->getIsAnchorOnly(),
            'use_massaction' => $this->getUseMassaction(),
        ]);
    }
}
