<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Weee
 */

class Mage_Weee_Block_Renderer_Weee_Tax extends Mage_Adminhtml_Block_Widget implements \Maho\Data\Form\Element\Renderer\RendererInterface
{
    /**
     * Object being rendered
     *
     * @var \Maho\Data\Form\Element\AbstractElement
     */
    protected $_element = null;

    /**
     * List of countries
     *
     * @var array|null
     */
    protected $_countries = null;

    /**
     * List of websites
     *
     * @var array|null
     */
    protected $_websites = null;

    /**
     * Public constructor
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
    public function getProduct()
    {
        return Mage::registry('product');
    }

    /**
     * Renders html of block
     *
     * @return string
     */
    #[\Override]
    public function render(\Maho\Data\Form\Element\AbstractElement $element)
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
    public function setElement(\Maho\Data\Form\Element\AbstractElement $element)
    {
        $this->_element = $element;
        return $this;
    }

    /**
     * Retrieves element
     *
     * @return \Maho\Data\Form\Element\AbstractElement
     */
    public function getElement()
    {
        return $this->_element;
    }

    /**
     * Retrieves list of values
     *
     * @return array
     */
    public function getValues()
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
     * Return the arguments of the weeeTaxControl.addItem() call that adds the stored row $item to the editor. Each
     * value is a JavaScript string in single quotes. A row that the backend did not check can hold any string.
     *
     * @param array<string, mixed> $item a row of getValues()
     */
    public function getAddItemArguments(array $item): string
    {
        $arguments = [
            $this->getElement()->getHtmlId(),
            (int) ($item['website_id'] ?? 0),
            $item['country'] ?? '',
            $item['state'] ?? '',
            sprintf('%.2f', is_numeric($item['value'] ?? null) ? $item['value'] : 0),
        ];

        $helper = Mage::helper('core');
        return implode(', ', array_map(
            static fn(mixed $argument): string => "'" . $helper->jsQuoteEscape(is_scalar($argument) ? (string) $argument : '') . "'",
            $arguments,
        ));
    }

    /**
     * Sorts Weee Taxes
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
     *
     * @return int
     */
    public function getWebsiteCount()
    {
        return count($this->getWebsites());
    }

    /**
     * Is multi websites?
     *
     * @return bool
     */
    public function isMultiWebsites()
    {
        return !Mage::app()->isSingleStoreMode();
    }

    /**
     * Get list of countries
     *
     * @return array
     */
    public function getCountries()
    {
        $this->_countries ??= Mage::getModel('adminhtml/system_config_source_country')
            ->toOptionArray();

        return $this->_countries;
    }

    /**
     * Get list of websites
     *
     * @return array
     */
    public function getWebsites()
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
                    'currency' => $website->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE),
                ];
            } else {
                foreach (Mage::app()->getWebsites() as $website) {
                    if (!in_array($website->getId(), $this->getProduct()->getWebsiteIds())) {
                        continue;
                    }
                    $websites[$website->getId()] = [
                        'name' => $website->getName(),
                        'currency' => $website->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE),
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
     *
     * @return string
     */
    public function getAddButtonHtml()
    {
        $this->getChild('add_button')->setData('aria_labelledby', $this->getElement()->getHtmlId() . '-label');
        return $this->getChildHtml('add_button');
    }
}
