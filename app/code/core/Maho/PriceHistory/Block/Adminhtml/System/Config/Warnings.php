<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Warn when a store in the EU does not record its prices, when the period is too short, when the notice is a statement of
 * the merchant, and when the price index does not update on save.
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
        return sprintf('<div class="config-row nested" id="row_%s"><ul class="messages">%s</ul></div>', $element->getHtmlId(), $items);
    }

    /**
     * @return list<string>
     */
    public function getWarnings(): array
    {
        $helper = Mage::helper('pricehistory');
        $warnings = [];
        $enabled = (bool) $this->getScopeConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED);

        $country = (string) $this->getScopeConfig(Mage_Core_Helper_Data::XML_PATH_DEFAULT_COUNTRY);
        if (!$enabled && Mage::helper('core')->isCountryInEU($country, (int) $this->getRequest()->getParam('store'))) {
            $warnings[] = $helper->__('The default country of this scope is in the EU. The EU Omnibus Directive requires that a reduced price is compared with the lowest price of the 30 days before the reduction.');
        }

        $periodDays = (int) $this->getScopeConfig(Maho_PriceHistory_Helper_Data::XML_PATH_PERIOD_DAYS);
        if ($enabled && $periodDays > 0 && $periodDays < Maho_PriceHistory_Helper_Data::DEFAULT_PERIOD_DAYS) {
            $warnings[] = $helper->__('The period is shorter than 30 days. The EU Omnibus Directive requires at least 30 days. Some countries allow a shorter period, for example for a new product.');
        }

        if ($enabled && $this->getScopeConfig(Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE) === Maho_PriceHistory_Helper_Data::DISPLAY_MODE_REPORT_ONLY
            && $this->getScopeConfig(Maho_PriceHistory_Helper_Data::XML_PATH_REPORT_ONLY_NOTICE)) {
            $warnings[] = $helper->__('The store shows the lowest price notice next to its own crossed-out price. You are responsible for this statement. Under the EU Omnibus Directive, the notice does not make a higher crossed-out price compliant.');
        }

        $process = Mage::getSingleton('index/indexer')->getProcessByCode('catalog_product_price');
        if ($enabled && $process && $process->getMode() !== Mage_Index_Model_Process::MODE_REAL_TIME) {
            $warnings[] = $helper->__('The product price index is not set to "Update on Save". The history records a price only when the index is updated, so the product page can show a price that the history does not have yet.');
        }

        return $warnings;
    }

    /**
     * The value of $path in the scope that the configuration page shows.
     */
    protected function getScopeConfig(string $path): mixed
    {
        $request = $this->getRequest();
        if ($request->getParam('store')) {
            return Mage::getStoreConfig($path, $request->getParam('store'));
        }
        if ($request->getParam('website')) {
            return Mage::app()->getWebsite($request->getParam('website'))->getConfig($path);
        }
        return Mage::getStoreConfig($path, Mage_Core_Model_App::ADMIN_STORE_ID);
    }
}
