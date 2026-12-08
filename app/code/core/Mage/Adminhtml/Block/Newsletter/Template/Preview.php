<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Newsletter_Template_Preview extends Mage_Adminhtml_Block_Widget
{
    #[\Override]
    protected function _toHtml(): string
    {
        /** @var Mage_Newsletter_Model_Template $template */
        $template = Mage::getModel('newsletter/template');

        if ($id = (int) $this->getRequest()->getParam('id')) {
            $template->load($id);
        } else {
            $type = $this->getRequest()->getParam('type');
            $template->setTemplateType($type === null ? null : (int) $type);
            $template->setTemplateText($this->getRequest()->getParam('text'));
            $template->setTemplateStyles($this->getRequest()->getParam('styles'));
        }
        $storeId = (int) $this->getRequest()->getParam('store_id');
        if (!$storeId) {
            $storeId = Mage::app()->getAnyStoreView()->getId();
        }

        \Maho\Profiler::start('newsletter_template_proccessing');
        $vars = [];

        $vars['subscriber'] = Mage::getModel('newsletter/subscriber');
        // The request can hold the text of the template, so only a role that can see subscribers gets their data
        $subscriberId = (int) $this->getRequest()->getParam('subscriber');
        if ($subscriberId > 0 && Mage::getSingleton('admin/session')->isAllowed('newsletter/subscriber')) {
            $vars['subscriber']->load($subscriberId);
        }

        $templateProcessed = Mage::app()->emulate((int) $storeId, fn(): string => $template->getProcessedTemplate($vars, true));

        if ($template->isPlain()) {
            $templateProcessed = '<pre>' . htmlspecialchars($templateProcessed) . '</pre>';
        }

        // Sanitize the resolved output (directives are now real URLs/values), then
        // decorate links. Sanitizing before directive resolution would mangle
        // {{...}} directives and leave their content unsanitized.
        $templateProcessed = $this->maliciousCodeFilter($templateProcessed);
        $templateProcessed = Mage::getSingleton('core/input_filter_maliciousCode')
            ->linkFilter($templateProcessed);

        \Maho\Profiler::stop('newsletter_template_proccessing');

        return $templateProcessed;
    }
}
