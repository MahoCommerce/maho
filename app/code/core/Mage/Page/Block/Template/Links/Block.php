<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2015-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

declare(strict_types=1);

class Mage_Page_Block_Template_Links_Block extends Mage_Core_Block_Template
{
    /**
     * First link flag
     */
    protected bool $_isFirst = false;

    /**
     * Last link flag
     */
    protected bool $_isLast = false;

    /**
     * Link label
     */
    protected ?string $_label = null;

    /**
     * Link url
     */
    protected ?string $_url = null;

    /**
     * Link title
     */
    protected ?string $_title = null;

    /**
     * Li element params
     */
    protected ?string $_liParams = null;

    /**
     * A element params
     */
    protected ?string $_aParams = null;

    /**
     * Message before link text
     */
    protected ?string $_beforeText = null;

    /**
     * Message after link text
     */
    protected ?string $_afterText = null;

    /**
     * Position in link list
     */
    protected int $_position = 0;

    /**
     * Set default template
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('page/template/linksblock.phtml');
    }

    /**
     * Return link position in link list
     */
    #[\Override]
    public function getPosition(): int
    {
        return $this->_position;
    }

    /**
     * Return first position flag
     */
    public function getIsFirst(): bool
    {
        return $this->_isFirst;
    }

    /**
     * Set first list flag
     *
     * @param bool $value
     * return Mage_Page_Block_Template_Links_Block
     */
    public function setIsFirst(bool $value): static
    {
        $this->_isFirst = (bool) $value;
        return $this;
    }

    /**
     * Return last position flag
     */
    public function getIsLast(): bool
    {
        return $this->_isLast;
    }

    /**
     * Set last list flag
     *
     * @param bool $value
     * return Mage_Page_Block_Template_Links_Block
     */
    public function setIsLast(bool $value): static
    {
        $this->_isLast = (bool) $value;
        return $this;
    }

    /**
     * Return link label
     *
     * @return string
     */
    public function getLabel(): ?string
    {
        return $this->_label;
    }

    /**
     * Return link title
     *
     * @return string
     */
    public function getTitle(): ?string
    {
        return $this->_title;
    }

    /**
     * Return link url
     *
     * @return string
     */
    public function getLinkUrl(): ?string
    {
        return $this->_url;
    }

    /**
     * Prepare tag attributes
     */
    protected function _prepareParams(?string $params): string
    {
        return $params ?? '';
    }

    /**
     * Return Li Params
     */
    public function getLiParams(): string
    {
        return $this->_prepareParams($this->_liParams);
    }

    /**
     * Return Link Tag Params
     */
    public function getAParams(): string
    {
        return $this->_prepareParams($this->_aParams);
    }
}
