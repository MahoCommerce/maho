<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * The settings of one tab, with these keys and the other settings of the tab block.
 * - content: the HTML of the tab
 * - url: the URL that gives the HTML of an AJAX tab
 * - after: the ID of the tab that this tab follows
 * - skip_generate_content: true when the tabs do not render the HTML of the tab block
 * @phpstan-type TabData array{label?: string, title?: string, content?: string, url?: string, class?: string, active?: bool, code?: string|null, after?: string, is_hidden?: bool, skip_generate_content?: bool, tab_id?: string}
 */
class Mage_Adminhtml_Block_Widget_Tabs extends Mage_Adminhtml_Block_Widget
{
    /**
     * @var array<string, Mage_Adminhtml_Block_Widget_Tab_Interface|\Maho\DataObject>
     */
    protected array $_tabs = [];

    /**
     * The ID of the tab that each tab ID follows
     *
     * @var array<string, string>
     */
    protected array $_afterTabIds = [];

    /**
     * The sort position of each tab ID
     *
     * @var array<string, int>
     */
    protected array $_tabPositions = [];

    /**
     * For sorting tabs.
     */
    protected int $_tabPosition = 100;

    /**
     * Active tab key
     */
    protected int|string|null $_activeTab = null;

    /**
     * Destination HTML element id
     */
    protected ?string $_destElementId = 'content';

    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('widget/tabs.phtml');
    }

    /**
     * retrieve destination html element id
     */
    public function getDestElementId(): string
    {
        return $this->_destElementId;
    }

    #[\Override]
    public function setDestElementId(?string $value): static
    {
        $this->_destElementId = $value;
        return $this;
    }

    public function getTab(string $tabId): Mage_Adminhtml_Block_Widget_Tab_Interface|\Maho\DataObject|null
    {
        return $this->_tabs[$tabId] ?? null;
    }

    /**
     * Add new tab after another
     *
     * @param string|TabData|\Maho\DataObject $tab
     */
    public function addTabAfter(string $tabId, string|array|\Maho\DataObject $tab, string $afterTabId): void
    {
        $this->addTab($tabId, $tab);
        $this->_afterTabIds[$tabId] = $afterTabId;
    }

    /**
     * Add new tab
     *
     * @param string|TabData|\Maho\DataObject $tab
     */
    public function addTab(string $tabId, string|array|\Maho\DataObject $tab): static
    {
        if (is_array($tab)) {
            $this->_tabs[$tabId] = new \Maho\DataObject($tab);
        } elseif ($tab instanceof \Maho\DataObject) {
            $this->_tabs[$tabId] = $tab;
            if (!$this->_tabs[$tabId]->hasTabId()) {
                $this->_tabs[$tabId]->setTabId($tabId);
            }
        } else {
            $block = strpos($tab, '/') ? $this->getLayout()->createBlock($tab) : $this->getChild($tab);
            if (!$block instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
                throw new Exception(Mage::helper('adminhtml')->__('Wrong tab configuration for %s %s.', $tabId, $tab));
            }
            $this->_tabs[$tabId] = $block;
        }

        if (is_null($this->_tabs[$tabId]->getUrl())) {
            $this->_tabs[$tabId]->setUrl('#');
        }

        if (!$this->_tabs[$tabId]->getTitle()) {
            $this->_tabs[$tabId]->setTitle($this->_tabs[$tabId]->getLabel());
        }

        $this->_tabs[$tabId]->setId($tabId);
        $this->_tabs[$tabId]->setTabId($tabId);

        if ($this->_tabs[$tabId]->getActive() === true) {
            $this->setActiveTab($tabId);
        }

        // For sorting tabs.
        $this->_tabPositions[$tabId] = $this->_tabPosition;
        $this->_tabPosition += 100;
        if ($this->_tabs[$tabId]->getAfter()) {
            $this->_afterTabIds[$tabId] = $this->_tabs[$tabId]->getAfter();
        }

        return $this;
    }

    public function getActiveTabId(): string
    {
        return $this->getTabId($this->_tabs[$this->_activeTab]);
    }

    /**
     * Set Active Tab
     * Tab has to be not hidden and can show
     *
     * @param string|array<mixed> $tabId
     * @return $this
     */
    public function setActiveTab(array|string|null $tabId): static
    {
        if (isset($this->_tabs[$tabId]) && $this->canShowTab($this->_tabs[$tabId])
            && !$this->getTabIsHidden($this->_tabs[$tabId])
        ) {
            $this->_activeTab = $tabId;
        }
        return $this;
    }

    /**
     * Set Active Tab
     *
     * @return $this
     */
    protected function _setActiveTab(string $tabId): static
    {
        foreach ($this->_tabs as $id => $tab) {
            if ($this->getTabId($tab) == $tabId) {
                $this->_activeTab = $id;
                $tab->setActive(true);
                return $this;
            }
        }
        return $this;
    }

    #[\Override]
    protected function _beforeToHtml(): ?static
    {
        Mage::dispatchEvent('adminhtml_block_widget_tabs_html_before', ['block' => $this]);
        if ($activeTab = $this->getRequest()->getParam('active_tab')) {
            $this->setActiveTab($activeTab);
        } elseif ($activeTabId = Mage::getSingleton('admin/session')->getActiveTabId()) {
            $this->_setActiveTab($activeTabId);
        }

        if ($this->_activeTab === null && !empty($this->_tabs)) {
            $this->_activeTab = (reset($this->_tabs))->getId();
        }

        if (!empty($this->_afterTabIds)) {
            $this->_tabs = $this->_reorderTabs();
        }

        $this->assign('tabs', $this->_tabs);
        return parent::_beforeToHtml();
    }

    /**
     * Find the root parent Tab ID recursively.
     *
     * @param int $degree Degrees of separation between child and root parent.
     * @return string The parent tab ID.
     */
    protected function _getRootParentTabId(string $currentAfterTabId, int &$degree): string
    {
        if (array_key_exists($currentAfterTabId, $this->_afterTabIds)) {
            $degree++;
            return $this->_getRootParentTabId($this->_afterTabIds[$currentAfterTabId], $degree);
        }
        return $currentAfterTabId;
    }

    /**
     * @return array<string, Mage_Adminhtml_Block_Widget_Tab_Interface|\Maho\DataObject>
     */
    protected function _reorderTabs(): array
    {
        // Set new position based on $afterTabId.
        foreach ($this->_afterTabIds as $tabId => $afterTabId) {
            if (array_key_exists((string) $afterTabId, $this->_tabs)) {
                $degree = 1; // Initialize to 1 degree of separation.
                $parentAfterTabId = $this->_getRootParentTabId($afterTabId, $degree);
                $this->_tabPositions[$tabId] = $this->_tabPositions[$parentAfterTabId] + $degree;
                $degree++;
            }
        }

        asort($this->_tabPositions);

        $ordered = [];
        foreach (array_keys($this->_tabPositions) as $tabId) {
            if (isset($this->_tabs[$tabId])) {
                $tab = $this->_tabs[$tabId];
                $ordered[$tabId] = $tab;
            }
        }

        return $ordered;
    }

    public function getJsObjectName(): string
    {
        return $this->getId() . 'JsTabs';
    }

    /**
     * @return list<string>
     */
    public function getTabsIds(): array
    {
        if (empty($this->_tabs)) {
            return [];
        }
        return array_keys($this->_tabs);
    }

    /**
     * @param \Maho\DataObject|(Mage_Core_Block_Abstract&Mage_Adminhtml_Block_Widget_Tab_Interface) $tab
     */
    public function getTabId(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab, bool $withPrefix = true): string
    {
        if ($tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            return ($withPrefix ? $this->getId() . '_' : '') . $tab->getTabId();
        }
        return ($withPrefix ? $this->getId() . '_' : '') . $tab->getId();
    }

    /**
     * @param \Maho\DataObject|Mage_Adminhtml_Block_Widget_Tab_Interface $tab
     */
    public function canShowTab(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab): bool
    {
        if ($tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            return $tab->canShowTab();
        }
        return true;
    }

    /**
     * @param \Maho\DataObject|Mage_Adminhtml_Block_Widget_Tab_Interface $tab
     * @return bool
     */
    public function getTabIsHidden(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab): ?bool
    {
        if ($tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            return $tab->isHidden();
        }
        return $tab->getIsHidden();
    }

    /**
     * @param \Maho\DataObject|Mage_Adminhtml_Block_Widget_Tab_Interface $tab
     * @return string
     */
    public function getTabUrl(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab): ?string
    {
        if ($tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            if (method_exists($tab, 'getTabUrl')) {
                return $tab->getTabUrl();
            }
            return '#';
        }
        if (!is_null($tab->getUrl())) {
            return $tab->getUrl();
        }
        return '#';
    }

    /**
     * Return the tab title, escaped for an HTML attribute. Existing entities are not encoded again.
     *
     * @param \Maho\DataObject|Mage_Adminhtml_Block_Widget_Tab_Interface $tab
     */
    public function getTabTitle(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab): string
    {
        $title = $tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface ? $tab->getTabTitle() : $tab->getTitle();
        return (string) $this->quoteEscape((string) $title);
    }

    /**
     * @param \Maho\DataObject|Mage_Adminhtml_Block_Widget_Tab_Interface $tab
     * @return string
     */
    public function getTabClass(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab): ?string
    {
        if ($tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            if (method_exists($tab, 'getTabClass')) {
                return $tab->getTabClass();
            }
            return '';
        }
        return (string) $tab->getClass();
    }

    /**
     * @param \Maho\DataObject|Mage_Adminhtml_Block_Widget_Tab_Interface $tab
     * @return string|array<mixed>
     */
    public function getTabLabel(Mage_Adminhtml_Block_Widget_Tab_Interface|Maho\DataObject|null $tab): array|string|null
    {
        if ($tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            return $this->escapeHtml($tab->getTabLabel());
        }
        return $this->escapeHtml($tab->getLabel());
    }

    /**
     * @param \Maho\DataObject|(Mage_Core_Block_Abstract&Mage_Adminhtml_Block_Widget_Tab_Interface) $tab
     * @return string
     */
    public function getTabContent(?Maho\DataObject $tab): ?string
    {
        if ($tab instanceof Mage_Core_Block_Abstract && $tab instanceof Mage_Adminhtml_Block_Widget_Tab_Interface) {
            if ($tab->getSkipGenerateContent()) {
                return '';
            }
            return $tab->toHtml();
        }
        return $tab->getContent();
    }

    /**
     * Mark tabs as dependent of each other
     * Arbitrary number of tabs can be specified, but at least two
     */
    public function bindShadowTabs(string $tabOneId, string $tabTwoId): void
    {
        $tabs = [];
        $args = func_get_args();
        if ((!empty($args)) && (count($args) > 1)) {
            foreach ($args as $tabId) {
                if (isset($this->_tabs[$tabId])) {
                    $tabs[$tabId] = $tabId;
                }
            }
            $blockId = $this->getId();
            foreach ($tabs as $tabId) {
                foreach ($tabs as $tabToId) {
                    if ($tabId !== $tabToId) {
                        if (!$this->_tabs[$tabToId]->getData('shadow_tabs')) {
                            $this->_tabs[$tabToId]->setData('shadow_tabs', []);
                        }
                        $this->_tabs[$tabToId]->setData('shadow_tabs', array_merge(
                            $this->_tabs[$tabToId]->getData('shadow_tabs'),
                            [$blockId . '_' . $tabId],
                        ));
                    }
                }
            }
        }
    }

    /**
     * Obtain shadow tabs information, as JSON
     */
    public function getAllShadowTabsJson(): string
    {
        return Mage::helper('core')->jsonEncode($this->getAllShadowTabs());
    }

    /**
     * Obtain shadow tabs information
     *
     * @return array<string, list<string>>
     */
    public function getAllShadowTabs(): array
    {
        $result = [];
        if (!empty($this->_tabs)) {
            $blockId = $this->getId();
            foreach (array_keys($this->_tabs) as $tabId) {
                if ($this->_tabs[$tabId]->getData('shadow_tabs')) {
                    $result[$blockId . '_' . $tabId] = $this->_tabs[$tabId]->getData('shadow_tabs');
                }
            }
        }
        return $result;
    }

    /**
     * Set tab property by tab's identifier
     *
     * @return $this
     */
    public function setTabData(string $tab, string $key, mixed $value): static
    {
        if (isset($this->_tabs[$tab]) && $this->_tabs[$tab] instanceof \Maho\DataObject) {
            if ($key == 'url') {
                $value = $this->getUrl($value, ['_current' => true, '_use_rewrite' => true]);
            }
            $this->_tabs[$tab]->setData($key, $value);
        }

        return $this;
    }

    /**
     * Removes tab with passed id from tabs block
     *
     * @return $this
     */
    public function removeTab(string $tabId): static
    {
        if (isset($this->_tabs[$tabId])) {
            unset($this->_tabs[$tabId]);
        }
        return $this;
    }
}
