<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * An entry of the admin menu, with these keys.
 * - url: the route of the page, or an empty string for an entry that only opens its children
 * - level: the depth of the entry, 0 for the top level
 * - path: the menu path of the entry, such as catalog/products
 * - children: the child entries, by menu node name
 * - last: true on the last entry of its level
 * @phpstan-type MenuNode array{label: string, sort_order: int, url: string, level: int, path: string, children?: array<string, array<string, mixed>>, last?: true}
 *
 * An option of the start page select. The value is the menu path of the page, or the list of the options
 * of the child entries for an entry that has no page.
 * @phpstan-type PageOption array{label: string, value: mixed}
 */
class Mage_Adminhtml_Model_System_Config_Source_Admin_Page
{
    protected ?Mage_Adminhtml_Model_Url $_url = null;

    /**
     * @return list<PageOption>
     */
    public function toOptionArray(): array
    {
        $options = [];
        $menu    = $this->_buildMenuArray();

        $this->_createOptions($options, $menu);

        return $options;
    }

    /**
     * @param list<PageOption> $optionArray
     * @param array<string, array<string, mixed>> $menuNode the menu entries, by menu node name
     */
    protected function _createOptions(array &$optionArray, array $menuNode): void
    {
        $nonEscapableNbspChar = html_entity_decode('&#160;', ENT_NOQUOTES, 'UTF-8');

        foreach ($menuNode as $menu) {
            if (!empty($menu['url'])) {
                $optionArray[] = [
                    'label' => str_repeat($nonEscapableNbspChar, ($menu['level'] * 4)) . $menu['label'],
                    'value' => $menu['path'],
                ];

                if (isset($menu['children'])) {
                    $this->_createOptions($optionArray, $menu['children']);
                }
            } else {
                $children = [];

                if (isset($menu['children'])) {
                    $this->_createOptions($children, $menu['children']);
                }

                $optionArray[] = [
                    'label' => str_repeat($nonEscapableNbspChar, ($menu['level'] * 4)) . $menu['label'],
                    'value' => $children,
                ];
            }
        }
    }

    protected function _getUrlModel(): Mage_Adminhtml_Model_Url
    {
        $this->_url ??= Mage::getModel('adminhtml/url');
        return $this->_url;
    }

    /**
     * @return array<string, MenuNode> the menu entries, by menu node name
     */
    protected function _buildMenuArray(?\Maho\Simplexml\Element $parent = null, string $path = '', int $level = 0): array
    {
        $parent ??= Mage::getSingleton('admin/config')->getAdminhtmlConfig()->getNode('menu');

        $parentArr = [];
        $sortOrder = 0;
        foreach ($parent->children() as $childName => $child) {
            if (((string) $child->disabled === '1')
                || ($child->depends && !$this->_checkDepends($child->depends))
            ) {
                continue;
            }

            $menuArr = [];
            $menuArr['label'] = $this->_getHelperValue($child);

            $menuArr['sort_order'] = $child->sort_order ? (int) $child->sort_order : $sortOrder;

            if ($child->action) {
                $menuArr['url'] = (string) $child->action;
            } else {
                $menuArr['url'] = '';
            }

            $menuArr['level'] = $level;
            $menuArr['path'] = $path . $childName;

            if ($child->children) {
                $menuArr['children'] = $this->_buildMenuArray($child->children, $path . $childName . '/', $level + 1);
            }
            $parentArr[$childName] = $menuArr;

            $sortOrder++;
        }

        uasort($parentArr, $this->_sortMenu(...));

        $last = array_key_last($parentArr);
        if (!is_null($last)) {
            $parentArr[$last]['last'] = true;
        }

        return $parentArr;
    }

    /**
     * @param MenuNode $a
     * @param MenuNode $b
     */
    protected function _sortMenu(array $a, array $b): int
    {
        return $a['sort_order'] <=> $b['sort_order'];
    }

    protected function _checkDepends(\Maho\Simplexml\Element $depends): bool
    {
        if ($depends->module) {
            $modulesConfig = Mage::getConfig()->getNode('modules');
            foreach ($depends->module as $module) {
                if (!$modulesConfig->$module || !$modulesConfig->$module->is('active')) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function _getHelperValue(\Maho\Simplexml\Element $child): string
    {
        $helperName         = 'adminhtml';
        $titleNodeName      = 'title';
        $childAttributes    = $child->attributes();
        if (isset($childAttributes['module'])) {
            $helperName     = (string) $childAttributes['module'];
        }

        return Mage::helper($helperName)->__((string) $child->$titleNodeName);
    }
}
