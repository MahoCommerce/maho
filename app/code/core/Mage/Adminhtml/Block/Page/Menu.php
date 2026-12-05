<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * Adminhtml menu block
 *
 * @package    Mage_Adminhtml
 *
 * An entry of the admin menu, with these keys.
 * - id: the ACL resource of the entry, with dashes for slashes
 * - url: the URL of the page, or '#' for an entry that only opens its children
 * - click: the onclick script of an entry that has no page
 * - active: true when the current page is the entry or one of its children
 * - level: the depth of the entry, 0 for the top level
 * - target: the target attribute of the link
 * - children: the child entries, by menu node name
 * - last: true on the last entry of its level
 * @phpstan-type MenuItem array{id: string, label: string, sort_order: int, url: string, click?: string, active: bool, level: int, target?: string, children?: array<string, array<string, mixed>>, last?: true}
 */
class Mage_Adminhtml_Block_Page_Menu extends Mage_Adminhtml_Block_Template
{
    public const string CACHE_TAGS = 'BACKEND_MAINMENU';

    /**
     * Adminhtml URL instance
     *
     * @var Mage_Adminhtml_Model_Url
     */
    protected $_url;

    /**
     * Initialize template and cache settings
     */
    #[\Override]
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('page/menu.phtml');
        $this->_url = Mage::getModel('adminhtml/url');
        $this->setCacheTags([self::CACHE_TAGS]);
    }

    /**
     * Retrieve cache lifetime
     *
     * @return int
     */
    #[\Override]
    public function getCacheLifetime()
    {
        return 86400;
    }

    /**
     * Get Key pieces for caching block content
     *
     * @return list<int|string|null>
     */
    #[\Override]
    public function getCacheKeyInfo(): array
    {
        $cacheKeyInfo = [
            'admin_top_nav',
            $this->getActive(),
            Mage::getSingleton('admin/session')->getUser()->getId(),
            Mage::app()->getLocale()->getLocaleCode(),
        ];
        // Add additional key parameters if needed
        $additionalCacheKeyInfo = $this->getAdditionalCacheKeyInfo();
        if (!empty($additionalCacheKeyInfo)) {
            $cacheKeyInfo = array_merge($cacheKeyInfo, $additionalCacheKeyInfo);
        }
        return $cacheKeyInfo;
    }

    /**
     * Retrieve Adminhtml Menu array
     *
     * @return array<string, MenuItem> the menu entries, by menu node name
     */
    public function getMenuArray(): array
    {
        $parent = Mage::getSingleton('admin/config')->getAdminhtmlConfig()->getNode('menu');

        return $this->_buildMenuArray($parent);
    }

    /**
     * Retrieve Title value for menu node
     *
     * @return string
     */
    protected function _getHelperValue(\Maho\Simplexml\Element $child)
    {
        $helperName         = 'adminhtml';
        $titleNodeName      = 'title';
        $childAttributes    = $child->attributes();
        if (isset($childAttributes['module'])) {
            $helperName     = (string) $childAttributes['module'];
        }

        return Mage::helper($helperName)->__((string) $child->$titleNodeName);
    }

    /**
     * Recursive Build Menu array
     *
     * @return array<string, MenuItem> the menu entries, by menu node name
     */
    protected function _buildMenuArray(\Maho\Simplexml\Element $parent, string $path = '', int $level = 0): array
    {
        $parentArr = [];
        $sortOrder = 0;
        foreach ($parent->children() as $childName => $child) {
            $aclResource = $this->getItemAclResource($child, $path . $childName);
            if (!$this->isItemVisible($child, $aclResource)) {
                continue;
            }

            $menuArr = [];

            $menuArr['id'] = str_replace(['/'], ['-'], $aclResource);

            $menuArr['label'] = $this->_getHelperValue($child);

            $menuArr['sort_order'] = $child->sort_order ? (int) $child->sort_order : $sortOrder;

            if ($child->action) {
                $menuArr['url'] = $this->_url->getUrl((string) $child->action, ['_cache_secret_key' => true]);
            } else {
                $menuArr['url'] = '#';
                $menuArr['click'] = 'return false';
            }

            $menuArr['active'] = ($this->getActive() == $path . $childName)
                || (str_starts_with((string) $this->getActive(), $path . $childName . '/'));

            $menuArr['level'] = $level;

            if ($child->target) {
                $menuArr['target'] = (string) $child->target;
            }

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
     * The ACL resource of the menu entry $child at the menu path $path, with the admin/ prefix.
     */
    public function getItemAclResource(\Maho\Simplexml\Element $child, string $path): string
    {
        return 'admin/' . ($child->resource ? (string) $child->resource : $path);
    }

    /**
     * Tell whether the current administrator sees the menu entry $child.
     */
    public function isItemVisible(\Maho\Simplexml\Element $child, string $aclResource): bool
    {
        return (string) $child->disabled !== '1'
            && $this->_checkAcl($aclResource)
            && $this->_isEnabledModuleOutput($child)
            && (!$child->depends || $this->_checkDepends($child->depends));
    }

    /**
     * Sort menu comparison function
     *
     * @param MenuItem $a
     * @param MenuItem $b
     */
    protected function _sortMenu(array $a, array $b): int
    {
        return $a['sort_order'] <=> $b['sort_order'];
    }

    /**
     * Check Depends
     *
     * @return bool
     */
    protected function _checkDepends(\Maho\Simplexml\Element $depends)
    {
        if ($depends->module) {
            $modulesConfig = Mage::getConfig()->getNode('modules');
            foreach ($depends->module as $module) {
                if (!$modulesConfig->$module || !$modulesConfig->$module->is('active')) {
                    return false;
                }
            }
        }

        if ($depends->config) {
            foreach ($depends->config as $path) {
                if (!Mage::getStoreConfigFlag((string) $path)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Check is Allow menu item for admin user
     *
     * @param string $resource
     * @return bool
     */
    protected function _checkAcl($resource)
    {
        try {
            $res =  Mage::getSingleton('admin/session')->isAllowed($resource);
        } catch (Exception) {
            return false;
        }
        return $res;
    }

    /**
     * Processing block html after rendering
     *
     * @param   string $html
     * @return  string
     */
    #[\Override]
    protected function _afterToHtml($html)
    {
        $html = preg_replace_callback('#' . Mage_Adminhtml_Model_Url::SECRET_KEY_PARAM_NAME . '/\$([^\/].*)/([^\$].*)\$#', $this->_callbackSecretKey(...), $html);

        return $html;
    }

    /**
     * Replace Callback Secret Key
     *
     * @param array<int, string> $match
     */
    protected function _callbackSecretKey(array $match): string
    {
        return Mage_Adminhtml_Model_Url::SECRET_KEY_PARAM_NAME . '/'
            . $this->_url->getSecretKey($match[1], $match[2]);
    }

    /**
     * Get menu level HTML code
     *
     * @param array<string, array<string, mixed>> $menu the menu entries, by menu node name
     */
    public function getMenuLevel(array $menu, int $level = 0): string
    {
        $html = '<ul ' . ($level ? 'class="d-menu"' : 'id="nav" class="d-menu d-menu-horizontal"') . '>' . PHP_EOL;
        foreach ($menu as $item) {
            if ((empty($item['url']) || ($item['url'] == '#')) && empty($item['children'])) {
                continue; // for example hide System/Tools when empty
            }
            $html .= '<li class="'
                . (!$level && !empty($item['active']) ? ' active' : '') . ' '
                . (empty($item['children']) ? '' : ' parent')
                . (!empty($level) && !empty($item['last']) ? ' last' : '')
                . ' level' . $level . '"> <a href="' . $item['url'] . '" '
                . (empty($item['id']) ? '' : 'id="nav-' . $item['id'] . '"') . ' '
                . (empty($item['target']) ? '' : 'target="' . $item['target'] . '"') . ' '
                . (empty($item['click']) ? '' : 'onclick="' . $item['click'] . '"') . ' class="'
                . (empty($item['active']) ? '' : 'active') . '"><span>'
                . $this->escapeHtml($item['label']) . '</span></a>' . PHP_EOL;
            if (!empty($item['children'])) {
                $html .= $this->getMenuLevel($item['children'], $level + 1);
            }
            $html .= '</li>' . PHP_EOL;
        }
        $html .= '</ul>' . PHP_EOL;

        return $html;
    }

    /**
     * Check is module output enabled
     *
     * @return bool
     */
    protected function _isEnabledModuleOutput(\Maho\Simplexml\Element $child)
    {
        $helperName      = 'adminhtml';
        $childAttributes = $child->attributes();
        if (isset($childAttributes['module'])) {
            $helperName  = (string) $childAttributes['module'];
        }

        return Mage::helper($helperName)->isModuleOutputEnabled();
    }

    /**
     * @param list<?string>|null $value
     */
    public function setAdditionalCacheKeyInfo(?array $value): static
    {
        return $this->setData('additional_cache_key_info', $value);
    }

    /**
     * @return list<?string>|null
     */
    public function getAdditionalCacheKeyInfo(): ?array
    {
        return $this->getData('additional_cache_key_info');
    }
}
