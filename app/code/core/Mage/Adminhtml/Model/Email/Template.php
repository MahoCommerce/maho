<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Model_Email_Template extends Mage_Core_Model_Email_Template
{
    /**
     * Xml path to email template nodes
     */
    public const string XML_PATH_TEMPLATE_EMAIL = '//sections/*/groups/*/fields/*[source_model="adminhtml/system_config_source_email_template"]';

    /**
     * Return the paths of the config fields whose default value is the original template code.
     *
     * @return list<array{path: string}>
     */
    public function getSystemConfigPathsWhereUsedAsDefault(): array
    {
        $templateCode = (string) $this->getOrigTemplateCode();
        $default = Mage::getConfig()->getNode('default');
        if ($templateCode === '' || !$default) {
            return [];
        }

        // The caller reads the labels of these paths with getSystemConfigNodeLabel(), which needs the loaded sections
        Mage::getSingleton('adminhtml/config')->getSections();

        $paths = [];
        foreach ($default->children() as $sectionName => $section) {
            foreach ($section->children() as $groupName => $group) {
                foreach ($group->children() as $fieldName => $field) {
                    if ((string) $field === $templateCode) {
                        $paths[] = ['path' => "{$sectionName}/{$groupName}/{$fieldName}"];
                    }
                }
            }
        }
        return $paths;
    }

    /**
     * Collect all system config paths where current template is currently used
     *
     * @return list<array{scope: string, scope_id: int, path: string}> the config values that use the template
     */
    public function getSystemConfigPathsWhereUsedCurrently(): array
    {
        $templateId = $this->getId();
        if (!$templateId) {
            return [];
        }

        $paths = [];
        $configSections = Mage::getSingleton('adminhtml/config')->getSections();

        // look for node entries in all system.xml that use source_model=adminhtml/system_config_source_email_template
        // they are will be templates, what we try find
        $sysCfgNodes = $configSections->xpath(self::XML_PATH_TEMPLATE_EMAIL);
        if (!is_array($sysCfgNodes)) {
            return [];
        }

        foreach ($sysCfgNodes as $fieldNode) {
            $groupNode = $fieldNode->getParent()->getParent();
            $sectionNode = $groupNode->getParent()->getParent();

            // create email template path in system.xml
            $sectionName = $sectionNode->getName();
            $groupName = $groupNode->getName();
            $fieldName = $fieldNode->getName();

            $paths[] = implode('/', [$sectionName, $groupName, $fieldName]);
        }

        $configData = $this->_getResource()->getSystemConfigByPathsAndTemplateId($paths, $templateId);
        if (!$configData) {
            return [];
        }

        return $configData;
    }

    /**
     * Delete current usage
     *
     * @return $this
     */
    #[\Override]
    protected function _afterDelete(): static
    {
        $paths = $this->getSystemConfigPathsWhereUsedCurrently();
        foreach ($paths as $path) {
            $configDataCollection = Mage::getModel('core/config_data')
                ->getCollection()
                ->addFieldToFilter('scope', $path['scope'])
                ->addFieldToFilter('scope_id', $path['scope_id'])
                ->addFieldToFilter('path', $path['path']);
            foreach ($configDataCollection as $configItem) {
                $configItem->delete();
            }
        }
        return parent::_afterDelete();
    }
}
