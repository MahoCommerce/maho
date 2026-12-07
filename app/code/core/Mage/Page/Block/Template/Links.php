<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

class Mage_Page_Block_Template_Links extends Mage_Core_Block_Template
{
    /**
     * All links, by position
     *
     * @var array<int, \Maho\DataObject>
     */
    protected array $_links = [];

    /**
     * Cache key info
     *
     * @var array<int|string, scalar|null>|null
     */
    protected ?array $_cacheKeyInfo = null;

    /**
     * Set default template
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('page/template/links.phtml');
    }

    /**
     * Get all links
     *
     * @return array<int, \Maho\DataObject>
     */
    public function getLinks(): array
    {
        return $this->_links;
    }

    /**
     * Add link to the list
     *
     * @param string $label
     * @param bool|Mage_Core_Model_Layout_Element|null $prepare An empty layout node counts as false
     * @param array<string, mixed>|Mage_Core_Model_Layout_Element $urlParams the route parameters for getUrl(), an empty element in layout XML arrives as an object
     * @param int $position
     * @param string|array<string, string>|Mage_Core_Model_Layout_Element|null $liParams
     * @param string|array<string, string>|Mage_Core_Model_Layout_Element|null $aParams
     * @return $this
     */
    public function addLink(
        false|string|null $label,
        string $url = '',
        string $title = '',
        bool|Mage_Core_Model_Layout_Element|null $prepare = false,
        array|Mage_Core_Model_Layout_Element|null $urlParams = [],
        ?int $position = null,
        array|Mage_Core_Model_Layout_Element|string|null $liParams = null,
        array|Mage_Core_Model_Layout_Element|string|null $aParams = null,
        string $beforeText = '',
        string $afterText = '',
    ): static {
        if (is_null($label) || $label === false) {
            return $this;
        }
        $link = new \Maho\DataObject([
            'label'         => $label,
            'url'           => ((bool) $prepare ? $this->getUrl($url, (is_array($urlParams) ? $urlParams : [])) : $url),
            'title'         => $title,
            'li_params'     => $this->_prepareParams($liParams),
            'a_params'      => $this->_prepareParams($aParams),
            'before_text'   => $beforeText,
            'after_text'    => $afterText,
        ]);

        $this->_addIntoPosition($link, $position);

        return $this;
    }

    /**
     * Add link into collection
     *
     * @param int $position
     * @return $this
     */
    protected function _addIntoPosition(\Maho\DataObject $link, ?int $position): static
    {
        $this->_links[$this->_getNewPosition($position)] = $link;

        if ((int) $position > 0) {
            ksort($this->_links);
        }

        return $this;
    }

    /**
     * Add block to link list
     *
     * @return $this
     */
    public function addLinkBlock(string $blockName): static
    {
        $block = $this->getLayout()->getBlock($blockName);
        if ($block) {
            $position = (int) $block->getPosition();
            $this->_addIntoPosition($block, $position);
        }
        return $this;
    }

    /**
     * Remove Link block by blockName
     *
     * @return $this
     */
    public function removeLinkBlock(string $blockName): static
    {
        foreach ($this->_links as $key => $link) {
            if ($link instanceof Mage_Core_Block_Abstract && $link->getNameInLayout() == $blockName) {
                unset($this->_links[$key]);
            }
        }
        return $this;
    }

    /**
     * Removes link by url
     *
     * @return $this
     */
    public function removeLinkByUrl(string $url): static
    {
        foreach ($this->_links as $k => $v) {
            if ($v->getUrl() == $url) {
                unset($this->_links[$k]);
            }
        }

        return $this;
    }

    /**
     * Get cache key informative items
     * Provide string array key to share specific info item with FPC placeholder
     *
     * @return array<int|string, scalar|null>
     */
    #[\Override]
    public function getCacheKeyInfo(): array
    {
        if (is_null($this->_cacheKeyInfo)) {
            $links = [];
            if (!empty($this->_links)) {
                foreach ($this->_links as $position => $link) {
                    if ($link instanceof \Maho\DataObject) {
                        $links[$position] = $link->getData();
                    }
                }
            }
            $this->_cacheKeyInfo = parent::getCacheKeyInfo() + [
                'links' => base64_encode(serialize($links)),
                'name' => $this->getNameInLayout(),
            ];
        }

        return $this->_cacheKeyInfo;
    }

    /**
     * Prepare tag attributes
     *
     * @param string|array<string, string>|Mage_Core_Model_Layout_Element|null $params an empty element in layout XML arrives as an object
     */
    protected function _prepareParams(string|array|Mage_Core_Model_Layout_Element|null $params): string
    {
        if (is_string($params)) {
            return $params;
        }
        if (is_array($params)) {
            $result = '';
            foreach ($params as $key => $value) {
                $result .= ' ' . $key . '="' . addslashes($value) . '"';
            }
            return $result;
        }
        return '';
    }

    /**
     * Set first/last
     */
    #[\Override]
    protected function _beforeToHtml(): ?static
    {
        if (!empty($this->_links)) {
            array_first($this->_links)->setIsFirst(true);
            array_last($this->_links)->setIsLast(true);
        }
        return parent::_beforeToHtml();
    }

    /**
     * Return new link position in list
     *
     * @param int $position
     */
    protected function _getNewPosition(?int $position = 0): int
    {
        if ((int) $position > 0) {
            while (isset($this->_links[$position])) {
                $position++;
            }
        } else {
            $position = 0;
            foreach (array_keys($this->_links) as $k) {
                $position = $k;
            }
            $position += 10;
        }
        return $position;
    }

    /**
     * Get tags array for saving cache
     *
     * @return array<int, string>
     */
    #[\Override]
    public function getCacheTags(): array
    {
        if (Mage::getSingleton('customer/session')->isLoggedIn()) {
            $this->addModelTags(Mage::getSingleton('customer/session')->getCustomer());
        }

        return parent::getCacheTags();
    }
}
