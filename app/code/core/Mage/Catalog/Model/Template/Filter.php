<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog Template Filter Model
 *
 * @package    Mage_Catalog
 */
class Mage_Catalog_Model_Template_Filter extends \Maho\Filter\Template
{
    /**
     * Use absolute links flag
     */
    protected bool $_useAbsoluteLinks = false;

    /**
     * Set use absolute links flag
     */
    public function setUseAbsoluteLinks(bool $flag): static
    {
        $this->_useAbsoluteLinks = $flag;
        return $this;
    }

    /**
     * Generate widget
     *
     * @param array<int, string> $construction
     */
    public function widgetDirective(array $construction): string
    {
        $filter = Mage::getSingleton('widget/template_filter');
        assert($filter instanceof Mage_Widget_Model_Template_Filter);
        return $filter->widgetDirective($construction);
    }

    /**
     * Retrieve Skin URL directive
     *
     * @param array<int, string> $construction
     * @see Mage_Core_Model_Email_Template_Filter::skinDirective() method has been copypasted
     */
    public function skinDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        $params['_absolute'] = $this->_useAbsoluteLinks;

        return Mage::getDesign()->getSkinUrl(isset($params['url']) ? (string) $params['url'] : null, $params);
    }

    /**
     * Breakpoint directive: {{breakpoint code=mobile}}
     *
     * @param array<int, string> $construction
     * @see Mage_Core_Model_Email_Template_Filter::breakpointDirective()
     */
    public function breakpointDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        return Mage::getSingleton('core/design_breakpoints')->getMediaQuery((string) ($params['code'] ?? ''));
    }

    /**
     * Retrieve media file URL directive
     *
     * @param array<int, string> $construction
     * @see Mage_Core_Model_Email_Template_Filter::mediaDirective() method has been copypasted
     */
    public function mediaDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        return Mage::getBaseUrl('media') . $params['url'];
    }

    /**
     * Retrieve store URL directive
     * Support url and direct_url properties
     *
     * @param array<int, string> $construction
     * @see Mage_Core_Model_Email_Template_Filter::storeDirective() method has been copypasted
     */
    public function storeDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        $params['_query'] ??= [];
        foreach ($params as $k => $v) {
            if (str_starts_with($k, '_query_')) {
                $params['_query'][substr($k, 7)] = $v;
                unset($params[$k]);
            }
        }
        $params['_absolute'] = $this->_useAbsoluteLinks;

        if (isset($params['direct_url'])) {
            $path = '';
            $params['_direct'] = $params['direct_url'];
            unset($params['direct_url']);
        } else {
            $path = $params['url'] ?? '';
            unset($params['url']);
        }

        return Mage::app()->getStore(Mage::getDesign()->getStore())->getUrl((string) $path, $params);
    }
}
