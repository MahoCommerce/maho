<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Model_Config extends \Maho\Simplexml\Config
{
    public const string ENCRYPTED_BACKEND_MODEL = 'adminhtml/system_config_backend_encrypted';

    /**
     * @var string
     */
    #[\Override]
    protected $_cacheId = 'mage_adminhtml_config_system_xml';

    protected ?\Maho\Simplexml\Config $_config = null;

    /**
     * @var \Maho\Simplexml\Element
     */
    protected $_sections;

    /**
     * Tabs
     *
     * @var \Maho\Simplexml\Element
     */
    protected $_tabs;

    /**
     * @var string[]|null
     */
    protected $_encryptedPaths;

    /**
     * @param string $sectionCode
     * @param string $websiteCode
     * @param string $storeCode
     * @return \Maho\Simplexml\Element
     */
    public function getSections($sectionCode = null, $websiteCode = null, $storeCode = null)
    {
        if (empty($this->_sections)) {
            $this->_initSectionsAndTabs();
        }

        return $this->_sections;
    }

    /**
     * Retrieve tabs
     *
     * @return \Maho\Simplexml\Element
     */
    public function getTabs()
    {
        if (empty($this->_tabs)) {
            $this->_initSectionsAndTabs();
        }

        return $this->_tabs;
    }

    public function __construct()
    {
        parent::__construct();
        $this->_cacheChecksum = null;
        $this->setCache(Mage::app()->getCache());
        $this->setCacheTags([Mage_Core_Model_Config::CACHE_TAG]);
        $usesCache = Mage::app()->useCache('config');
        if (!$usesCache || !$this->loadCache()) {
            $this->_config = Mage::getConfig()->loadModulesConfiguration('system.xml')
                ->applyExtends();
            if ($usesCache) {
                $this->saveCache();
            }
        }
    }

    /**
     * @param array|null $tags
     * @return $this
     */
    #[\Override]
    public function saveCache($tags = null)
    {
        if ($this->getCacheSaved()) {
            return $this;
        }
        $tags ??= $this->_cacheTags;
        $xmlString = $this->_config->getXmlString();
        $this->_saveCache($xmlString, $this->getCacheId(), $tags, $this->getCacheLifetime());
        $this->setCacheSaved(true);
        return $this;
    }

    /**
     * @return bool
     */
    #[\Override]
    public function loadCache()
    {
        $xmlString = $this->_loadCache($this->getCacheId());
        $class = Mage::getConfig()->getModelClassName('core/config_base');
        $this->_config = new $class();
        libxml_use_internal_errors(true);
        if (!empty($xmlString) && $this->_config->loadString($xmlString)) {
            return true;
        }
        libxml_clear_errors();
        return false;
    }

    /**
     * Init modules configuration
     */
    protected function _initSectionsAndTabs(): void
    {
        $config = $this->_config;
        Mage::dispatchEvent('adminhtml_init_system_config', ['config' => $config]);
        $this->_sections = $config->getNode('sections');
        $this->_tabs = $config->getNode('tabs');
    }

    /**
     * @param string $sectionCode
     * @param string $websiteCode
     * @param string $storeCode
     * @return \Maho\Simplexml\Element|void
     */
    public function getSection($sectionCode = null, $websiteCode = null, $storeCode = null)
    {
        if ($sectionCode) {
            return  $this->getSections()->$sectionCode;
        }
        if ($websiteCode) {
            return  $this->getSections()->$websiteCode;
        }
        if ($storeCode) {
            return  $this->getSections()->$storeCode;
        }
    }

    /**
     * @param \Maho\Simplexml\Element $node
     * @param string $websiteCode
     * @param string $storeCode
     * @param bool $isField
     * @return bool
     */
    public function hasChildren($node, $websiteCode = null, $storeCode = null, $isField = false)
    {
        $showTab = false;
        if ($storeCode) {
            if (isset($node->show_in_store)) {
                if ((int) $node->show_in_store) {
                    $showTab = true;
                }
            }
        } elseif ($websiteCode) {
            if (isset($node->show_in_website)) {
                if ((int) $node->show_in_website) {
                    $showTab = true;
                }
            }
        } elseif (isset($node->show_in_default)) {
            if ((int) $node->show_in_default) {
                $showTab = true;
            }
        }
        if ($showTab) {
            if (isset($node->groups)) {
                foreach ($node->groups->children() as $children) {
                    if ($this->hasChildren($children, $websiteCode, $storeCode)) {
                        return true;
                    }
                }
            } elseif (isset($node->fields)) {
                foreach ($node->fields->children() as $children) {
                    if ($this->hasChildren($children, $websiteCode, $storeCode, true)) {
                        return true;
                    }
                }
            } else {
                return true;
            }
        }
        return false;
    }

    /**
     * Get translate module name
     *
     * @param \Maho\Simplexml\Element|false|null $sectionNode
     * @param \Maho\Simplexml\Element|false|null $groupNode
     * @param \Maho\Simplexml\Element|false|null $fieldNode
     * @return string
     */
    public function getAttributeModule($sectionNode = null, $groupNode = null, $fieldNode = null)
    {
        $moduleName = 'adminhtml';
        if (is_object($sectionNode) && method_exists($sectionNode, 'attributes')) {
            $sectionAttributes = $sectionNode->attributes();
            $moduleName = isset($sectionAttributes['module']) ? (string) $sectionAttributes['module'] : $moduleName;
        }
        if (is_object($groupNode) && method_exists($groupNode, 'attributes')) {
            $groupAttributes = $groupNode->attributes();
            $moduleName = isset($groupAttributes['module']) ? (string) $groupAttributes['module'] : $moduleName;
        }
        if (is_object($fieldNode) && method_exists($fieldNode, 'attributes')) {
            $fieldAttributes = $fieldNode->attributes();
            $moduleName = isset($fieldAttributes['module']) ? (string) $fieldAttributes['module'] : $moduleName;
        }

        return $moduleName;
    }

    /**
     * System configuration section, fieldset or field label getter
     *
     * @param string $sectionName
     * @param string $groupName
     * @param string $fieldName
     * @return string
     */
    public function getSystemConfigNodeLabel($sectionName, $groupName = null, $fieldName = null)
    {
        $sectionName = trim($sectionName, '/');
        $path = '//sections/' . $sectionName;
        $groupNode = $fieldNode = null;
        $sectionNode = $this->_sections->xpath($path);
        if (!empty($groupName)) {
            $path .= '/groups/' . trim($groupName, '/');
            $groupNode = $this->_sections->xpath($path);
        }
        if (!empty($fieldName)) {
            if (!empty($groupName)) {
                $path .= '/fields/' . trim($fieldName, '/');
                $fieldNode = $this->_sections->xpath($path);
            } else {
                Mage::throwException(Mage::helper('adminhtml')->__('The group node name must be specified with field node name.'));
            }
        }
        $moduleName = $this->getAttributeModule($sectionNode, $groupNode, $fieldNode);
        $systemNode = $this->_sections->xpath($path);
        foreach ($systemNode as $node) {
            return Mage::helper($moduleName)->__((string) $node->label);
        }
        return '';
    }

    /**
     * Config paths whose values are stored encrypted: every system.xml field with the encrypted
     * backend (resolved through config_path) plus every node in the merged default, website and
     * store config trees that declares that backend.
     */
    public function getEncryptedNodeEntriesPaths(bool $explodePathToEntities = false): array
    {
        $this->_encryptedPaths ??= array_values(array_unique(array_merge(
            $this->_collectEncryptedSystemXmlPaths(),
            $this->_collectEncryptedConfigTreePaths(),
        )));
        if (!$explodePathToEntities) {
            return $this->_encryptedPaths;
        }
        $paths = [];
        foreach ($this->_encryptedPaths as $path) {
            $parts = explode('/', $path);
            if (count($parts) === 3) {
                $paths[] = ['section' => $parts[0], 'group' => $parts[1], 'field' => $parts[2]];
            }
        }
        return $paths;
    }

    /**
     * @return string[]
     */
    protected function _collectEncryptedSystemXmlPaths(): array
    {
        $paths = [];
        $configSections = $this->getSections();
        if (!$configSections) {
            return $paths;
        }
        foreach ($configSections->xpath('//sections/*/groups/*/fields/*/backend_model') ?: [] as $node) {
            if (!$this->isEncryptedBackendModel((string) $node)) {
                continue;
            }
            $field = $node->getParent();
            $path = trim((string) $field->config_path);
            if ($path === '') {
                $group = $field->getParent()->getParent();
                $section = $group->getParent()->getParent();
                $path = $section->getName() . '/' . $group->getName() . '/' . $field->getName();
            }
            $paths[] = $path;
        }
        return $paths;
    }

    /**
     * @return string[]
     */
    protected function _collectEncryptedConfigTreePaths(): array
    {
        $paths = [];
        foreach (Mage::getConfig()->getXpath('//*[@backend_model]') ?: [] as $node) {
            if (!$this->isEncryptedBackendModel((string) $node['backend_model'])) {
                continue;
            }
            $names = array_map(static fn($ancestor) => $ancestor->getName(), $node->xpath('ancestor-or-self::*'));
            array_shift($names);
            $scope = array_shift($names);
            if ($scope === 'websites' || $scope === 'stores') {
                array_shift($names);
            } elseif ($scope !== 'default') {
                continue;
            }
            if ($names !== []) {
                $paths[] = implode('/', $names);
            }
        }
        return $paths;
    }

    /**
     * Return true when the backend model $backendModel, an alias or a class name, stores the value encrypted.
     */
    protected function isEncryptedBackendModel(string $backendModel): bool
    {
        return is_a(
            Mage::getConfig()->getModelClassName(trim($backendModel)),
            Mage_Adminhtml_Model_System_Config_Backend_Encrypted::class,
            true,
        );
    }
}
