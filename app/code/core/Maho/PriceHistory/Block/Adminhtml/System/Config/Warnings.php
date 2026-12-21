<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Warn when a store in the EU does not record its prices, and when the price index does not update on save.
 */
class Maho_PriceHistory_Block_Adminhtml_System_Config_Warnings extends Mage_Adminhtml_Block_Abstract implements \Maho\Data\Form\Element\Renderer\RendererInterface
{
    #[\Override]
    public function render(\Maho\Data\Form\Element\AbstractElement $element): string
    {
        $warnings = $this->getWarnings();
        if ($warnings === []) {
            return '';
        }

        $items = '';
        foreach ($warnings as $warning) {
            $items .= '<li class="warning-msg"><ul><li><span>' . $this->escapeHtml($warning) . '</span></li></ul></li>';
        }
        return sprintf('<div class="config-row" id="row_%s"><ul class="messages">%s</ul></div>', $element->getHtmlId(), $items);
    }

    /**
     * @return list<string>
     */
    public function getWarnings(): array
    {
        $store = $this->getScopeStore();
        $helper = Mage::helper('pricehistory');
        $warnings = [];

        $country = (string) Mage::getStoreConfig(Mage_Core_Helper_Data::XML_PATH_DEFAULT_COUNTRY, $store);
        if (!$helper->isEnabled($store) && Mage::helper('core')->isCountryInEU($country, (int) $store->getId())) {
            $warnings[] = $helper->__('The default country of this scope is in the EU. The EU Omnibus Directive requires that a reduced price is compared with the lowest price of the last 30 days.');
        }

        $process = Mage::getSingleton('index/indexer')->getProcessByCode('catalog_product_price');
        if ($helper->isEnabled($store) && $process && $process->getMode() !== Mage_Index_Model_Process::MODE_REAL_TIME) {
            $warnings[] = $helper->__('The product price index is not set to "Update on Save". The history records a price only when the index is updated, so the product page can show a price that the history does not have yet.');
        }

        return $warnings;
    }

    protected function getScopeStore(): Mage_Core_Model_Store
    {
        $request = $this->getRequest();
        if ($request->getParam('store')) {
            return Mage::app()->getStore($request->getParam('store'));
        }
        if ($request->getParam('website')) {
            return Mage::app()->getWebsite($request->getParam('website'))->getDefaultStore();
        }
        return Mage::app()->getDefaultStoreView();
    }
}
