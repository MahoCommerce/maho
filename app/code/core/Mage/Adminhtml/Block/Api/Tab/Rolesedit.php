<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Adminhtml_Block_Api_Tab_Rolesedit extends Mage_Adminhtml_Block_Widget_Form
{
    public function __construct()
    {
        parent::__construct();

        $rid = Mage::app()->getRequest()->getParam('rid', false);

        $resources = Mage::getModel('api/roles')->getResourcesList();

        $rules = Mage::getResourceModel('api/rules_collection')->getByRoles($rid)->load();

        $selrids = [];

        foreach ($rules->getItems() as $item) {
            if (array_key_exists(strtolower($item->getResource_id()), $resources)
                && $item->getApiPermission() == 'allow'
            ) {
                $resources[$item->getResource_id()]['checked'] = true;
                $selrids[] = $item->getResource_id();
            }
        }

        $this->setSelectedResources($selrids);

        $this->setTemplate('api/rolesedit.phtml');
        //->assign('resources', $resources);
        //->assign('checkedResources', join(',', $selrids));
    }

    public function getEverythingAllowed(): bool
    {
        return in_array('all', $this->getSelectedResources());
    }

    public function getResTreeJson(): string
    {
        $rid = Mage::app()->getRequest()->getParam('rid', false);
        $resources = Mage::getModel('api/roles')->getResourcesTree();

        $rootArray = $this->_getNodeJson($resources, 1);

        return Mage::helper('core')->jsonEncode($rootArray['children'] ?? []);
    }

    /**
     * @param array{sort_order: int|string} $a
     * @param array{sort_order: int|string} $b
     */
    protected function _sortTree(array $a, array $b): int
    {
        return $a['sort_order'] <=> $b['sort_order'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function _getNodeJson(\Maho\Simplexml\Element $node, int $level = 0): array
    {
        $item = [];
        $selres = $this->getSelectedResources();

        if ($level !== 0) {
            $item['text'] = (string) $node->title;
            $item['sort_order'] = isset($node->sort_order) ? (string) $node->sort_order : 0;
            $item['id']  = (string) $node->attributes()->aclpath;

            if (in_array($item['id'], $selres)) {
                $item['checked'] = true;
            }
        }
        if (isset($node->children)) {
            $children = $node->children->children();
        } else {
            $children = $node->children();
        }
        if (empty($children)) {
            return $item;
        }

        $item['children'] = [];
        foreach ($children as $child) {
            if ($child->getName() != 'title' && $child->getName() != 'sort_order' && $child->attributes()->module) {
                if ($level !== 0) {
                    $item['children'][] = $this->_getNodeJson($child, $level + 1);
                } else {
                    $item = $this->_getNodeJson($child, $level + 1);
                }
            }
        }
        if (empty($item['children'])) {
            unset($item['children']);
        } else {
            usort($item['children'], $this->_sortTree(...));
        }
        return $item;
    }
}
