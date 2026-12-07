<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Model_Config extends \Maho\Simplexml\Config
{
    public const string ENCRYPTED_BACKEND_MODEL = 'adminhtml/system_config_backend_encrypted';

    #[\Override]
    protected ?string $_cacheId = 'mage_adminhtml_config_system_xml';

    protected ?\Maho\Simplexml\Config $_config = null;

    protected false|Maho\Simplexml\Element|null $_sections = null;

    /**
     * Tabs
     */
    protected false|Maho\Simplexml\Element|null $_tabs = null;

    /**
     * @var list<string>|null
     */
    protected ?array $_encryptedPaths = null;

    /**
     * @param string $sectionCode
     * @param string $websiteCode
     * @param string $storeCode
     */
    public function getSections(?string $sectionCode = null, ?string $websiteCode = null, ?string $storeCode = null): Maho\Simplexml\Element
    {
        if (empty($this->_sections)) {
            $this->_initSectionsAndTabs();
        }

        return $this->_sections;
    }

    /**
     * Retrieve tabs
     */
    public function getTabs(): Maho\Simplexml\Element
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
     * @param list<string>|null $tags
     */
    #[\Override]
    public function saveCache(?array $tags = null): static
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

    #[\Override]
    public function loadCache(): bool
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
    public function getSection(?string $sectionCode = null, ?string $websiteCode = null, ?string $storeCode = null): mixed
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
        return null;
    }

    /**
     * @param \Maho\Simplexml\Element $node
     * @param string $websiteCode
     * @param string $storeCode
     */
    public function hasChildren(?Maho\Simplexml\Element $node, ?string $websiteCode = null, ?string $storeCode = null, bool $isField = false): bool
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
     * @param \Maho\Simplexml\Element|false|null|array<mixed> $sectionNode
     * @param \Maho\Simplexml\Element|false|array<Maho\Simplexml\Element>|null $groupNode
     * @param \Maho\Simplexml\Element|false|array<Maho\Simplexml\Element>|null $fieldNode
     */
    public function getAttributeModule(array|false|Maho\Simplexml\Element|null $sectionNode = null, \Maho\Simplexml\Element|false|array|null $groupNode = null, \Maho\Simplexml\Element|false|array|null $fieldNode = null): string
    {
        $moduleName = 'adminhtml';
        if ($sectionNode instanceof \Maho\Simplexml\Element) {
            $sectionAttributes = $sectionNode->attributes();
            $moduleName = isset($sectionAttributes['module']) ? (string) $sectionAttributes['module'] : $moduleName;
        }
        if ($groupNode instanceof \Maho\Simplexml\Element) {
            $groupAttributes = $groupNode->attributes();
            $moduleName = isset($groupAttributes['module']) ? (string) $groupAttributes['module'] : $moduleName;
        }
        if ($fieldNode instanceof \Maho\Simplexml\Element) {
            $fieldAttributes = $fieldNode->attributes();
            $moduleName = isset($fieldAttributes['module']) ? (string) $fieldAttributes['module'] : $moduleName;
        }

        return $moduleName;
    }

    /**
     * System configuration section, fieldset or field label getter
     */
    public function getSystemConfigNodeLabel(string $sectionName, ?string $groupName = null, ?string $fieldName = null): string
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
     *
     * @return list<string>
     */
    public function getEncryptedNodeEntriesPaths(): array
    {
        return $this->_encryptedPaths ??= array_values(array_unique(array_merge(
            $this->_collectEncryptedSystemXmlPaths(),
            $this->_collectEncryptedConfigTreePaths(),
        )));
    }

    /**
     * Return the section, the group and the field of each path of getEncryptedNodeEntriesPaths() that has
     * these three parts.
     *
     * @return list<array{section: string, group: string, field: string}>
     */
    public function getEncryptedNodeEntries(): array
    {
        $entries = [];
        foreach ($this->getEncryptedNodeEntriesPaths() as $path) {
            $parts = explode('/', $path);
            if (count($parts) === 3) {
                $entries[] = ['section' => $parts[0], 'group' => $parts[1], 'field' => $parts[2]];
            }
        }
        return $entries;
    }

    /**
     * @return list<string>
     */
    protected function _collectEncryptedSystemXmlPaths(): array
    {
        $paths = [];
        $configSections = $this->getSections();
        if (!$configSections) {
            return $paths;
        }
        foreach ($configSections->xpath('//sections/*/groups/*/fields/*/backend_model') ?: [] as $node) {
            if (!Mage_Core_Model_Store::isEncryptedBackendModel((string) $node)) {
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
     * @return list<string>
     */
    protected function _collectEncryptedConfigTreePaths(): array
    {
        $paths = [];
        foreach (Mage::getConfig()->getXpath('//*[@backend_model]') ?: [] as $node) {
            if (!Mage_Core_Model_Store::isEncryptedBackendModel((string) $node['backend_model'])) {
                continue;
            }
            $names = array_map(static fn(mixed $ancestor) => $ancestor->getName(), $node->xpath('ancestor-or-self::*'));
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
}
