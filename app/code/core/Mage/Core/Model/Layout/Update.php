<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2015-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Model_Layout_Update
{
    /**
     * Additional tag for cleaning layout cache convenience
     */
    public const string LAYOUT_GENERAL_CACHE_TAG = 'LAYOUT_GENERAL_CACHE_TAG';

    /**
     * Prefix used for actual XML storage (unprefixed is just the sha1 hash)
     */
    public const string XML_KEY_PREFIX = 'XML_';

    /**
     * Layout Update Simplexml Element Class Name
     *
     * @var string
     */
    protected $_elementClass;

    /**
     * @var SimpleXMLElement
     */
    protected $_packageLayout;

    /**
     * Cache key
     *
     * @var string
     */
    protected $_cacheId;

    /**
     * Cache prefix
     *
     * @var string
     */
    protected $_cachePrefix;

    /**
     * Cumulative array of update XML strings
     *
     * @var list<string>
     */
    protected array $_updates = [];

    /**
     * Handles used in this update
     *
     * @var array<string, 1>
     */
    protected array $_handles = [];

    /**
     * Substitution values in structure ['from'=>[], 'to'=>[]]
     *
     * @var array{from?: list<string>, to?: list<string>}
     */
    protected array $_subst = [];

    public function __construct()
    {
        $subst = Mage::getConfig()->getPathVars();
        foreach ($subst as $k => $v) {
            $this->_subst['from'][] = '{{' . $k . '}}';
            $this->_subst['to'][] = $v;
        }
    }

    /**
     * @return string
     */
    public function getElementClass()
    {
        if (!$this->_elementClass) {
            $this->_elementClass = Mage::getConfig()->getModelClassName('core/layout_element');
        }
        return $this->_elementClass;
    }

    /**
     * @return $this
     */
    public function resetUpdates(): static
    {
        $this->_updates = [];
        return $this;
    }

    /**
     * @param string $update
     * @return $this
     */
    public function addUpdate($update): static
    {
        $this->_updates[] = $update;
        return $this;
    }

    /**
     * @return list<string>
     */
    public function asArray(): array
    {
        return $this->_updates;
    }

    public function asString(): string
    {
        return implode('', $this->_updates);
    }

    /**
     * @return $this
     */
    public function resetHandles(): static
    {
        $this->_handles = [];
        return $this;
    }

    /**
     * @param string|array<string> $handle
     */
    public function addHandle(string|array $handle): static
    {
        if (is_array($handle)) {
            foreach ($handle as $item) {
                $this->_handles[$item] = 1;
            }
        } else {
            $this->_handles[$handle] = 1;
        }
        return $this;
    }

    /**
     * @param string $handle
     * @return $this
     */
    public function removeHandle($handle): static
    {
        unset($this->_handles[$handle]);
        return $this;
    }

    /**
     * @return list<string>
     */
    public function getHandles(): array
    {
        return array_keys($this->_handles);
    }

    /**
     * Get cache id
     *
     * @return string
     */
    public function getCacheId()
    {
        if (!$this->_cacheId) {
            $this->_cacheId = 'LAYOUT_' . Mage::app()->getStore()->getId() . md5(implode('__', $this->getHandles()));
        }
        return $this->_cacheId;
    }

    /**
     * Set cache id
     *
     * @param string $cacheId
     * @return $this
     */
    public function setCacheId($cacheId): static
    {
        $this->_cacheId = $cacheId;
        return $this;
    }

    public function loadCache(): bool
    {
        if (!Mage::app()->useCache('layout')) {
            return false;
        }

        if (!$result = Mage::app()->loadCache($this->getCacheId())) {
            return false;
        }

        // The cache key is just a hash of the real content to de-duplicate the often large XML strings
        if (strlen($result) === 40) { // sha1
            if (!$result = Mage::app()->loadCache(self::XML_KEY_PREFIX . $result)) {
                return false;
            }
        }

        $this->addUpdate($result);

        return true;
    }

    /**
     * @return Mage_Core_Model_App|false
     */
    public function saveCache(): false|\Mage_Core_Model_App
    {
        if (!Mage::app()->useCache('layout')) {
            return false;
        }
        $str = $this->asString();
        $tags = $this->getHandles();

        // Cache key is sha1 hash of actual XML string
        $hash = sha1($str);
        $tags[] = self::LAYOUT_GENERAL_CACHE_TAG;
        $returnValue = Mage::app()->saveCache($hash, $this->getCacheId(), $tags);

        // Only save actual XML to cache if it doesn't already exist
        if (!Mage::app()->testCache(self::XML_KEY_PREFIX . $hash)) {
            $returnValue = Mage::app()->saveCache($str, self::XML_KEY_PREFIX . $hash, $tags);
        }

        return $returnValue;
    }

    /**
     * Load layout updates by handles
     *
     * @param string|array<string> $handles
     */
    public function load(string|array $handles = []): static
    {
        if (is_string($handles)) {
            $handles = [$handles];
        }

        foreach ($handles as $handle) {
            $this->addHandle($handle);
        }

        if ($this->loadCache()) {
            return $this;
        }

        foreach ($this->getHandles() as $handle) {
            $this->merge($handle);
        }

        $this->saveCache();
        return $this;
    }

    /**
     * @return SimpleXMLElement
     */
    public function asSimplexml(): \SimpleXMLElement|false
    {
        $updates = trim($this->asString());
        $updates = '<' . '?xml version="1.0"?' . '><layout>' . $updates . '</layout>';
        return simplexml_load_string($updates, $this->getElementClass());
    }

    /**
     * Merge layout update by handle
     *
     * @param string $handle
     * @return $this
     */
    public function merge($handle): static
    {
        $this->fetchPackageLayoutUpdates($handle);
        if (Mage::isInstalled()) {
            $this->fetchDbLayoutUpdates($handle);
        }
        return $this;
    }

    /**
     * @return $this
     * @throws Mage_Core_Model_Store_Exception
     */
    public function fetchFileLayoutUpdates(): static
    {
        $storeId = Mage::app()->getStore()->getId();
        $elementClass = $this->getElementClass();
        $design = Mage::getSingleton('core/design_package');
        $cacheKey = 'LAYOUT_' . $design->getArea() . '_STORE' . $storeId . '_' . $design->getPackageName() . '_'
            . $design->getTheme('layout');

        $cacheTags = [self::LAYOUT_GENERAL_CACHE_TAG];
        if (Mage::app()->useCache('layout') && ($layoutStr = Mage::app()->loadCache($cacheKey))) {
            $this->_packageLayout = simplexml_load_string($layoutStr, $elementClass);
        }
        if (empty($layoutStr)) {
            $this->_packageLayout = $this->getFileLayoutUpdatesXml(
                $design->getArea(),
                $design->getPackageName(),
                $design->getTheme('layout'),
                $storeId,
            );
            if (Mage::app()->useCache('layout')) {
                Mage::app()->saveCache($this->_packageLayout->asXML(), $cacheKey, $cacheTags);
            }
        }

        return $this;
    }

    /**
     * @param string $handle
     * @throws Mage_Core_Model_Store_Exception
     */
    public function fetchPackageLayoutUpdates($handle): bool
    {
        $profilerKey = 'layout/package_update: ' . $handle;
        \Maho\Profiler::start($profilerKey);
        if (empty($this->_packageLayout)) {
            $this->fetchFileLayoutUpdates();
        }
        /** @var \Maho\Simplexml\Element $updateXml */
        foreach ($this->_packageLayout->$handle as $updateXml) {
            $this->fetchRecursiveUpdates($updateXml);
            $this->addUpdate($updateXml->innerXml());
        }
        \Maho\Profiler::stop($profilerKey);

        return true;
    }

    /**
     * @param string $handle
     */
    public function fetchDbLayoutUpdates($handle): bool
    {
        $profilerKey = 'layout/db_update: ' . $handle;
        \Maho\Profiler::start($profilerKey);
        $updateStr = $this->_getUpdateString($handle);
        if (!$updateStr) {
            \Maho\Profiler::stop($profilerKey);
            return false;
        }
        $updateStr = '<update_xml>' . $updateStr . '</update_xml>';
        $updateStr = str_replace($this->_subst['from'], $this->_subst['to'], $updateStr);
        /** @var \Maho\Simplexml\Element $updateXml */
        $updateXml = simplexml_load_string($updateStr, $this->getElementClass());
        $this->fetchRecursiveUpdates($updateXml);
        $this->addUpdate($updateXml->innerXml());

        \Maho\Profiler::stop($profilerKey);
        return true;
    }

    /**
     * Get update string
     *
     * @param string $handle
     * @return mixed
     */
    protected function _getUpdateString($handle)
    {
        return Mage::getResourceModel('core/layout')->fetchUpdatesByHandle($handle);
    }

    /**
     * @param SimpleXMLElement $updateXml
     * @return $this
     */
    public function fetchRecursiveUpdates($updateXml): static
    {
        foreach ($updateXml->children() as $child) {
            if ((strtolower($child->getName()) == 'update') && isset($child['handle'])) {
                $allow = true;
                if (isset($child['ifconfig']) && ($configPath = (string) $child['ifconfig'])) {
                    $allow = Mage::getStoreConfigFlag($configPath);
                }
                if ($allow) {
                    $this->merge((string) $child['handle']);
                    // Adding merged layout handle to the list of applied handles
                    $this->addHandle((string) $child['handle']);
                }
            }
        }
        return $this;
    }

    /**
     * Collect and merge layout updates from file
     *
     * @param string $area
     * @param string $package
     * @param string $theme
     * @param int|null $storeId
     * @return SimpleXMLElement
     */
    public function getFileLayoutUpdatesXml($area, $package, $theme, $storeId = null): \SimpleXMLElement|false
    {
        $storeId ??= Mage::app()->getStore()->getId();
        /** @var Mage_Core_Model_Design_Package $design */
        $design = Mage::getSingleton('core/design_package');
        $elementClass = $this->getElementClass();
        $updatesRoot = Mage::app()->getConfig()->getNode($area . '/layout/updates');
        Mage::dispatchEvent('core_layout_update_updates_get_after', ['updates' => $updatesRoot]);
        $updates = $updatesRoot->asArray();
        $themeUpdates = Mage::getSingleton('core/design_config')->getNode("$area/$package/$theme/layout/updates");
        if ($themeUpdates && is_array($themeUpdates->asArray())) {
            //array_values() to ensure that theme-specific layouts don't override, but add to module layouts
            $updates = array_merge($updates, array_values($themeUpdates->asArray()));
        }
        $updateFiles = [];
        foreach ($updates as $updateNode) {
            if (!empty($updateNode['file'])) {
                $module = $updateNode['@']['module'] ?? false;
                if ($module && Mage::getStoreConfigFlag('advanced/modules_disable_output/' . $module, $storeId)) {
                    continue;
                }
                $updateFiles[] = $updateNode['file'];
            }
        }
        // custom local layout updates file - load always last
        $updateFiles[] = 'local.xml';
        $layoutStr = '';
        foreach ($updateFiles as $file) {
            $filename = $design->getLayoutFilename($file, [
                '_area'    => $area,
                '_package' => $package,
                '_theme'   => $theme,
            ]);
            if (!is_readable($filename)) {
                continue;
            }
            $fileStr = file_get_contents($filename);
            $fileStr = str_replace($this->_subst['from'], $this->_subst['to'], $fileStr);
            /** @var \Maho\Simplexml\Element $fileXml */
            $fileXml = simplexml_load_string($fileStr, $elementClass);
            if (!$fileXml instanceof SimpleXMLElement) {
                continue;
            }
            $layoutStr .= $fileXml->innerXml();
        }
        return simplexml_load_string('<layouts>' . $layoutStr . '</layouts>', $elementClass);
    }
}
