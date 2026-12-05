<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * A node of the ACL tree below the second level, for the tree script, with these keys.
 * - text: the title of the ACL resource
 * - id: the path of the ACL resource, such as admin/sales/order
 * - checked: true when the role has the resource
 * - children: the nodes below it
 * @phpstan-type AclChild array{text: string, sort_order: int|string, id: string, checked?: true, children?: list<array<string, mixed>>}
 * A node of the first two levels of the ACL tree, with the keys of AclChild
 * @phpstan-type AclNode array{text: string, sort_order: int|string, id: string, checked?: true, children?: list<AclChild>}
 */
class Mage_Adminhtml_Block_Permissions_Tab_Rolesedit extends Mage_Adminhtml_Block_Widget_Form implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    /**
     * Get tab label
     *
     * @return string
     */
    #[\Override]
    public function getTabLabel()
    {
        return Mage::helper('adminhtml')->__('Role Resources');
    }

    /**
     * Get tab title
     *
     * @return string
     */
    #[\Override]
    public function getTabTitle()
    {
        return $this->getTabLabel();
    }

    /**
     * Whether tab is available
     *
     * @return bool
     */
    #[\Override]
    public function canShowTab()
    {
        return true;
    }

    /**
     * Whether tab is visible
     *
     * @return bool
     */
    #[\Override]
    public function isHidden()
    {
        return false;
    }

    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();

        $rid = Mage::app()->getRequest()->getParam('rid', false);

        $resources = Mage::getModel('admin/roles')->getResourcesList();

        $rules = Mage::getResourceModel('admin/rules_collection')->getByRoles($rid)->load();

        $selrids = [];

        /** @var Mage_Admin_Model_Rules $item */
        foreach ($rules->getItems() as $item) {
            $itemResourceId = $item->getResource_id();
            if (array_key_exists(strtolower($itemResourceId), $resources)) {
                if ($item->isAllowed()) {
                    $resources[$itemResourceId]['checked'] = true;
                    $selrids[] = $itemResourceId;
                }
            }
        }

        $this->setSelectedResources($selrids);

        $this->setTemplate('permissions/rolesedit.phtml');
    }

    /**
     * Check if everything is allowed
     *
     * @return bool
     */
    public function getEverythingAllowed()
    {
        return in_array('all', $this->getSelectedResources());
    }

    /**
     * Get Json Representation of Resource Tree
     *
     * @return string
     */
    public function getResTreeJson()
    {
        $resources = Mage::getModel('admin/roles')->getResourcesTree();

        $rootArray = $this->_getNodeJson($resources->admin, 1);

        return Mage::helper('core')->jsonEncode($rootArray['children'] ?? []);
    }

    /**
     * Compare two nodes of the Resource Tree
     *
     * @param AclChild $a
     * @param AclChild $b
     */
    protected function _sortTree(array $a, array $b): int
    {
        return $a['sort_order'] <=> $b['sort_order'];
    }

    /**
     * Get Node Json
     *
     * @param int<0, max> $level
     * @return ($level is 0 ? AclNode|array{} : AclNode)
     */
    protected function _getNodeJson(\Maho\Simplexml\Element $node, int $level = 0): array
    {
        $item = [];
        $selres = $this->getSelectedResources();

        if ($level != 0) {
            $item['text'] = Mage::helper('adminhtml')->__((string) $node->title);
            $item['sort_order'] = isset($node->sort_order) ? (string) $node->sort_order : 0;
            $item['id'] = (string) $node->attributes()->aclpath;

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
            if ($child->getName() != 'title' && $child->getName() != 'sort_order') {
                if (!(string) $child->title) {
                    continue;
                }
                if ($level != 0) {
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
