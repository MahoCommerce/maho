<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Weee
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Weee_Block_Renderer_Weee_Tax extends Mage_Adminhtml_Block_Widget implements \Maho\Data\Form\Element\Renderer\RendererInterface
{
    /**
     * Object being rendered
     */
    protected ?\Maho\Data\Form\Element\AbstractElement $_element = null;

    /**
     * List of countries
     *
     * @var list<array{value: string, label: string, title?: ?string}>|null
     */
    protected ?array $_countries = null;

    /**
     * List of websites
     *
     * @var array<int, array{name: ?string, currency: string}>|null
     */
    protected ?array $_websites = null;

    /**
     * Public constructor
     *
     * @param array<string, mixed> $args
     */
    public function __construct(array $args = [])
    {
        parent::__construct($args);
        $this->setTemplate('weee/renderer/tax.phtml');
    }

    /**
     * Retrieve product in question
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return Mage::registry('product');
    }

    /**
     * Renders html of block
     */
    #[\Override]
    public function render(\Maho\Data\Form\Element\AbstractElement $element): string
    {
        $this->setElement($element);
        $this->_setAddButton();
        return $this->toHtml();
    }

    /**
     * Sets internal reference to element
     *
     * @return $this
     */
    public function setElement(\Maho\Data\Form\Element\AbstractElement $element): static
    {
        $this->_element = $element;
        return $this;
    }

    /**
     * Retrieves element
     *
     * @return \Maho\Data\Form\Element\AbstractElement
     */
    public function getElement(): ?Maho\Data\Form\Element\AbstractElement
    {
        return $this->_element;
    }

    /**
     * Retrieves list of values
     *
     * @return list<array<string, DbValue>>
     */
    public function getValues(): array
    {
        $values = [];
        $data = $this->getElement()->getValue();

        if (is_array($data) && count($data)) {
            usort($data, $this->_sortWeeeTaxes(...));
            $values = $data;
        }
        return $values;
    }

    /**
     * Sorts Weee Taxes
     *
     * @param array<string, DbValue> $a
     * @param array<string, DbValue> $b
     */
    protected function _sortWeeeTaxes(array $a, array $b): int
    {
        if ($a['website_id'] != $b['website_id']) {
            return $a['website_id'] < $b['website_id'] ? -1 : 1;
        }
        if ($a['country'] != $b['country']) {
            return $a['country'] < $b['country'] ? -1 : 1;
        }
        return 0;
    }

    /**
     * Retrieves number of websites
     */
    public function getWebsiteCount(): int
    {
        return count($this->getWebsites());
    }

    /**
     * Is multi websites?
     */
    public function isMultiWebsites(): bool
    {
        return !Mage::app()->isSingleStoreMode();
    }

    /**
     * Get list of countries
     *
     * @return list<array{value: string, label: string, title?: ?string}>
     */
    public function getCountries(): array
    {
        $this->_countries ??= Mage::getModel('adminhtml/system_config_source_country')
            ->toOptionArray();

        return $this->_countries;
    }

    /**
     * Get list of websites
     *
     * @return array<int, array{name: ?string, currency: string}>
     */
    public function getWebsites(): array
    {
        if (!is_null($this->_websites)) {
            return $this->_websites;
        }
        $websites = [];
        $websites[0] = [
            'name' => $this->__('All Websites'),
            'currency' => Mage::app()->getBaseCurrencyCode(),
        ];

        if (!Mage::app()->isSingleStoreMode() && !$this->getElement()->getEntityAttribute()->isScopeGlobal()) {
            if ($storeId = $this->getProduct()->getStoreId()) {
                $website = Mage::app()->getStore($storeId)->getWebsite();
                $websites[$website->getId()] = [
                    'name' => $website->getName(),
                    'currency' => (string) $website->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE),
                ];
            } else {
                foreach (Mage::app()->getWebsites() as $website) {
                    if (!in_array($website->getId(), $this->getProduct()->getWebsiteIds())) {
                        continue;
                    }
                    $websites[$website->getId()] = [
                        'name' => $website->getName(),
                        'currency' => (string) $website->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE),
                    ];
                }
            }
        }
        $this->_websites = $websites;
        return $this->_websites;
    }

    /**
     * Set add button and its properties
     */
    protected function _setAddButton(): void
    {
        $this->setChild(
            'add_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(['id' => 'add_tax_' . $this->getElement()->getHtmlId(),
                    'label' => Mage::helper('catalog')->__('Add'),
                    'onclick' => "weeeTaxControl.addItem('" . $this->getElement()->getHtmlId() . "')",
                    'class' => 'add',
                ]),
        );
    }

    /**
     * Retrieve add button html
     */
    public function getAddButtonHtml(): string
    {
        $this->getChild('add_button')->setData('aria_labelledby', $this->getElement()->getHtmlId() . '-label');
        return $this->getChildHtml('add_button');
    }
}
