<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * The settings of one item of an accordion, with these keys and the other settings of the item block.
 * - content: the HTML of the item, or a block that gives it
 * - content_url: the URL that gives the HTML, when ajax is true
 * - open: true when the item is open on load
 * @phpstan-type AccordionItem array{title: string, content?: string|Mage_Core_Block_Abstract, content_url?: string, ajax?: bool, open?: bool, class?: string}
 */
class Mage_Adminhtml_Block_Widget_Accordion extends Mage_Adminhtml_Block_Widget
{
    /**
     * @var array<string, Mage_Adminhtml_Block_Widget_Accordion_Item>
     */
    protected array $_items = [];

    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('widget/accordion.phtml');
    }

    /**
     * @return array<string, Mage_Adminhtml_Block_Widget_Accordion_Item>
     */
    public function getItems(): array
    {
        return $this->_items;
    }

    /**
     * @param AccordionItem $config
     */
    public function addItem(string $itemId, array $config): static
    {
        $this->_items[$itemId] = $this->getLayout()->createBlock('adminhtml/widget_accordion_item')
            ->setData($config)
            ->setAccordion($this)
            ->setId($itemId);
        if (isset($config['content']) && $config['content'] instanceof Mage_Core_Block_Abstract) {
            $this->_items[$itemId]->setChild($itemId . '_content', $config['content']);
        }

        $this->setChild($itemId, $this->_items[$itemId]);
        return $this;
    }
}
