<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

/**
 * A crumb as a layout or a block adds it, with these keys. A missing key is null.
 * - label: the text of the crumb, title: the title attribute of its link
 * - link: the URL of the crumb, null for a crumb with no link
 * - first, last: true for the first and the last crumb. getCrumbs() sets them.
 * - readonly: true when a later addCrumb() with the same name must not replace the crumb
 * @phpstan-type CrumbInfo array{label?: ?string, title?: ?string, link?: ?string, first?: ?bool, last?: ?bool, readonly?: ?bool}
 * A crumb with all the keys of CrumbInfo.
 * @phpstan-type Crumb array{label: ?string, title: ?string, link: ?string, first: ?bool, last: ?bool, readonly: ?bool}
 */
class Mage_Page_Block_Html_Breadcrumbs extends Mage_Core_Block_Template
{
    protected const array EMPTY_CRUMB = ['label' => null, 'title' => null, 'link' => null, 'first' => null, 'last' => null, 'readonly' => null];

    /**
     * @var array<string, Crumb>|null
     */
    protected ?array $_crumbs = null;

    /**
     * @var array<int|string, scalar|null>|null
     */
    protected ?array $_cacheKeyInfo = null;

    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('page/html/breadcrumbs.phtml');
    }

    /**
     * @param CrumbInfo $crumbInfo
     */
    public function addCrumb(string $crumbName, array $crumbInfo, string|false $after = false): static
    {
        $crumbInfo += self::EMPTY_CRUMB;
        if ((!isset($this->_crumbs[$crumbName])) || (!$this->_crumbs[$crumbName]['readonly'])) {
            if ($after && isset($this->_crumbs[$after])) {
                $offset = array_search($after, array_keys($this->_crumbs), true) + 1;
                $this->_crumbs = array_slice($this->_crumbs, 0, $offset, true) + [$crumbName => $crumbInfo] + array_slice($this->_crumbs, $offset, null, true);
            } else {
                $this->_crumbs[$crumbName] = $crumbInfo;
            }
        }
        return $this;
    }

    /**
     * @param CrumbInfo $crumbInfo
     */
    public function addCrumbBefore(string $crumbName, array $crumbInfo, string|false $before = false): void
    {
        if ($before && isset($this->_crumbs[$before])) {
            $keys   = array_keys($this->_crumbs);
            $offset = array_search($before, $keys, true);
            # add before first
            if (!$offset) {
                $crumbInfo += self::EMPTY_CRUMB;
                $this->_crumbs = [$crumbName => $crumbInfo] + $this->_crumbs;
            } else {
                $this->addCrumb($crumbName, $crumbInfo, $keys[$offset - 1]);
            }
        } else {
            $this->addCrumb($crumbName, $crumbInfo);
        }
    }

    /**
     * @param string $crumbName
     */
    public function removeCrumb($crumbName): void
    {
        if (isset($this->_crumbs[$crumbName])) {
            unset($this->_crumbs[$crumbName]);
        }
    }

    /**
     * Get the collected breadcrumbs in display order.
     *
     * @return array<string, Crumb>
     */
    public function getCrumbs(): array
    {
        return is_array($this->_crumbs) ? $this->_crumbs : [];
    }

    /**
     * The crumbs the trail shows. It shows the path, not the current position, because
     * every page announces itself with its own title: the unlinked current-page leaf goes,
     * and a trail that would only say "Home" is empty. One rule for the template and for
     * the structured data, so the markup matches what the visitor sees.
     *
     * @return array<string, Crumb>
     */
    public function getVisibleCrumbs(): array
    {
        $crumbs = $this->getCrumbs();
        if ($crumbs === []) {
            return [];
        }
        $lastKey = array_key_last($crumbs);
        if (empty($crumbs[$lastKey]['link'])) {
            unset($crumbs[$lastKey]);
        }
        if (count($crumbs) < 2) {
            return [];
        }
        $crumbs[array_key_first($crumbs)]['first'] = true;
        $crumbs[array_key_last($crumbs)]['last'] = true;
        return $crumbs;
    }

    /**
     * Get cache key informative items
     *
     * @return array<int|string, scalar|null>
     */
    #[\Override]
    public function getCacheKeyInfo(): array
    {
        $this->_cacheKeyInfo ??= parent::getCacheKeyInfo() + [
            'crumbs' => base64_encode(serialize($this->_crumbs)),
            'name'   => $this->getNameInLayout(),
        ];

        return $this->_cacheKeyInfo;
    }

    /**
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        $this->assign('crumbs', $this->getVisibleCrumbs());
        return parent::_toHtml();
    }
}
