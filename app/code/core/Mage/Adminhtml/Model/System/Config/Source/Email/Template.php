<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * Adminhtml config system template source
 *
 * @package    Mage_Adminhtml
 */
class Mage_Adminhtml_Model_System_Config_Source_Email_Template extends \Maho\DataObject
{
    /**
     * Config xpath to email template node
     */
    public const string XML_PATH_TEMPLATE_EMAIL = 'global/template/email/';

    /**
     * The default template of the field, then the saved templates. A template of a part of the builder frame, such
     * as a header, shows only in the field of that part: sent as a whole email, it has no content of its own.
     *
     * @return list<array{value: int|string, label: string}>
     */
    public function toOptionArray(): array
    {
        if (!$collection = Mage::registry('config_system_email_template')) {
            $collection = Mage::getResourceModel('core/email_template_collection')
                ->load();

            Mage::register('config_system_email_template', $collection);
        }
        $nodeName = str_replace('/', '_', (string) $this->getPath());
        $partCodes = array_map(
            static fn(string $part): string => sprintf(Mage_Core_Model_Email_Template_Abstract::BUILDER_PART_TEMPLATE_CODE, $part),
            Mage_Core_Model_Email_Template_Abstract::BUILDER_PARTS,
        );
        $isPartField = in_array($nodeName, $partCodes, true);
        $options = [];
        foreach ($collection as $template) {
            $origCode = (string) $template->getOrigTemplateCode();
            if ($isPartField ? $origCode === $nodeName : !in_array($origCode, $partCodes, true)) {
                $options[] = ['value' => $template->getId(), 'label' => (string) $template->getTemplateCode()];
            }
        }
        $templateName = Mage::helper('adminhtml')->__('Default Template from Locale');
        $templateLabelNode = Mage::app()->getConfig()->getNode(self::XML_PATH_TEMPLATE_EMAIL . $nodeName . '/label');
        if ($templateLabelNode) {
            $templateName = Mage::helper('adminhtml')->__((string) $templateLabelNode);
            $templateName = Mage::helper('adminhtml')->__('%s (Default Template from Locale)', $templateName);
        }
        array_unshift(
            $options,
            [
                'value' => $nodeName,
                'label' => $templateName,
            ],
        );
        return $options;
    }

    public function getPath(): ?string
    {
        $value = $this->getData('path');
        return $value === null ? null : (string) $value;
    }

}
