<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * The parameters of a design file or a skin URL, with these keys. The `{{skin}}` directive of the email and
 * catalog template filters passes its parameters as strings, with the url and the other keys that the template
 * writes.
 * - _type: the file type: layout, template, skin or locale
 * - _store: the store, its ID or its code
 * - _secure: true for an HTTPS skin URL, false for an HTTP skin URL
 *
 * @phpstan-type DesignParams array{
 *     _type?: string,
 *     _area?: string,
 *     _package?: string,
 *     _theme?: string,
 *     _store?: Mage_Core_Model_Store|int|string|null,
 *     _default?: bool|string,
 *     _relative?: bool|string,
 *     _secure?: bool|string,
 *     ...<string, mixed>
 * }
 * The store, the area and the package of the design. The store is a store, its ID or its code.
 * @phpstan-type DesignScope array{store?: Mage_Core_Model_Store|int|string, area?: string, package?: string}
 */
class Mage_Core_Model_Design_Package
{
    public const string DEFAULT_AREA    = Mage_Core_Model_App_Area::AREA_FRONTEND;
    public const string DEFAULT_PACKAGE = 'default';
    public const string DEFAULT_THEME   = 'default';
    public const string BASE_PACKAGE    = 'base';
    /** The stylesheets base shipped before the Tailwind skin; kept for themes built on them. */
    public const string LEGACY_PACKAGE  = 'legacy';

    /** Storefront query parameters the admin theme preview renders another design with. */
    public const string PREVIEW_PACKAGE_PARAM = '___package';
    public const string PREVIEW_SKIN_PARAM = '___skin';

    /** @var array<string, array<string, true>> */
    private static array $_regexMatchCache      = [];
    /** @var array<string, string> */
    private static array $_customThemeTypeCache = [];

    /**
     * Current Store for generation ofr base_dir and base_url
     *
     * @var string|integer|Mage_Core_Model_Store|null
     */
    protected $_store = null;

    /**
     * Package area
     *
     * @var string|null
     */
    protected $_area;

    /**
     * Package name
     *
     * @var string
     */
    protected $_name;

    /**
     * Package theme of each type: layout, template, skin, locale and default
     *
     * @var array<string, string|null>|null
     */
    protected ?array $_theme = null;

    /**
     * Package root directory
     *
     * @var string
     */
    protected $_rootDir;

    /**
     * Directory of the css file
     * Using only to transmit additional parameter in callback functions
     * @var string
     */
    protected $_callbackFileDir;

    /**
     * @var Mage_Core_Model_Design_Config|null
     */
    protected $_config = null;

    /**
     * @var Mage_Core_Model_Design_Fallback|null
     */
    protected $_fallback = null;

    /**
     * Whether theme/skin hierarchy should be checked via fallback mechanism
     * @var bool
     */
    protected $_shouldFallback = true;

    public function __construct()
    {
        $this->_config ??= Mage::getSingleton('core/design_config');
        $this->_fallback ??= Mage::getSingleton('core/design_fallback', [
            'config' => $this->_config,
        ]);
    }

    /**
     * Set store
     *
     * @param  string|int|Mage_Core_Model_Store $store
     * @return $this
     */
    public function setStore($store)
    {
        if ($this->_fallback) {
            $this->_fallback->setStore($store);
        }
        $this->_store = $store;
        return $this;
    }

    /**
     * Retrieve store
     *
     * @return string|integer|Mage_Core_Model_Store
     */
    public function getStore()
    {
        return $this->_store ?? Mage::app()->getStore();
    }

    /**
     * Set package area
     *
     * @param  string $area
     * @return $this
     */
    public function setArea($area)
    {
        $this->_area = $area;
        return $this;
    }

    /**
     * Retrieve package area
     *
     * @return string
     */
    public function getArea()
    {
        $this->_area ??= self::DEFAULT_AREA;
        return $this->_area;
    }

    /**
     * Set package name
     * In case of any problem, the default will be set.
     *
     * @param  string $name
     * @return $this
     */
    public function setPackageName($name = '')
    {
        if (empty($name)) {
            // see, if exceptions for user-agents defined in config
            $customPackage = $this->_checkUserAgentAgainstRegexps('design/package/ua_regexp');
            $preview = $this->previewParam(self::PREVIEW_PACKAGE_PARAM);
            if ($preview !== null && $this->previewPackageExists($preview)) {
                $this->_name = $preview;
            } elseif ($customPackage) {
                $this->_name = $customPackage;
            } else {
                $this->_name = Mage::getStoreConfig('design/package/name', $this->getStore());
            }
        } else {
            $this->_name = $name;
        }
        // make sure not to crash, if wrong package specified
        if (!$this->designPackageExists($this->_name, $this->getArea())) {
            $this->_name = self::DEFAULT_PACKAGE;
        }
        return $this;
    }

    /**
     * Set store/package/area at once, and get respective values, that were before
     *
     * @param DesignScope $storePackageArea
     * @return DesignScope
     */
    public function setAllGetOld(array $storePackageArea): array
    {
        $oldValues = [];
        if (array_key_exists('store', $storePackageArea)) {
            $oldValues['store'] = $this->getStore();
            $this->setStore($storePackageArea['store']);
        }
        if (array_key_exists('area', $storePackageArea)) {
            $oldValues['area'] = $this->getArea();
            $this->setArea($storePackageArea['area']);
        }
        if (array_key_exists('package', $storePackageArea)) {
            $oldValues['package'] = $this->getPackageName();
            $this->setPackageName($storePackageArea['package']);
        }
        return $oldValues;
    }

    /**
     * Return the store, the area, the package and the themes. Pass the result to setState() to put them back.
     */
    public function getState(): Mage_Core_Model_Design_State
    {
        return new Mage_Core_Model_Design_State(
            store: $this->_store,
            area: $this->_area,
            package: $this->_name,
            theme: $this->_theme,
        );
    }

    public function setState(Mage_Core_Model_Design_State $state): static
    {
        $this->_store = $state->store;
        $this->_area = $state->area;
        $this->_name = $state->package;
        $this->_theme = $state->theme;
        $this->_fallback?->setStore($this->getStore());
        return $this;
    }

    /**
     * Use the admin area, with the package and the themes that the admin store configures.
     * Mage_Adminhtml_Controller_Action::preDispatch() calls it for each admin request.
     */
    public function applyAdminDesign(): static
    {
        $config = Mage::getConfig();
        $this->setArea(Mage_Core_Model_App_Area::AREA_ADMINHTML)
            ->setPackageName((string) $config->getNode('stores/admin/design/package/name'))
            ->setTheme((string) $config->getNode('stores/admin/design/theme/openmage'));
        foreach (['layout', 'template', 'skin', 'locale'] as $type) {
            $theme = (string) $config->getNode("stores/admin/design/theme/{$type}");
            if ($theme !== '') {
                $this->setTheme($type, $theme);
            }
        }
        return $this;
    }

    /**
     * Retrieve package name
     *
     * @return string
     */
    public function getPackageName()
    {
        if ($this->_name === null) {
            $this->setPackageName();
        }
        return $this->_name;
    }

    /**
     * @param string $packageName
     * @param string $area
     * @return bool
     */
    public function designPackageExists($packageName, $area = self::DEFAULT_AREA)
    {
        return true;
    }

    /**
     * Declare design package theme params
     * Polymorph method:
     * 1) if 1 parameter specified, sets everything to this value
     * 2) if 2 parameters, treats 1st as key and 2nd as value
     *
     * @return $this
     */
    public function setTheme()
    {
        switch (func_num_args()) {
            case 1:
                foreach (['layout', 'template', 'skin', 'locale', 'default'] as $type) {
                    $this->_theme[$type] = func_get_arg(0);
                }
                break;

            case 2:
                $this->_theme[func_get_arg(0)] = func_get_arg(1);
                break;

            default:
                throw Mage::exception(Mage::helper('core')->__('Wrong number of arguments for %s', __METHOD__));
        }
        return $this;
    }

    /**
     * @param string $type
     * @return string
     */
    public function getTheme($type)
    {
        if (empty($this->_theme[$type])) {
            $this->_theme[$type] = Mage::getStoreConfig('design/theme/' . $type, $this->getStore());
            $preview = $type === 'skin' ? $this->previewParam(self::PREVIEW_SKIN_PARAM) : null;
            if ($preview !== null && is_dir($this->getSkinBaseDir(['_package' => $this->getPackageName(), '_theme' => $preview]))) {
                $this->_theme[$type] = $preview;
            }
            if ($type !== 'default' && empty($this->_theme[$type])) {
                $this->_theme[$type] = $this->getTheme('default');
                if (empty($this->_theme[$type])) {
                    $this->_theme[$type] = self::DEFAULT_THEME;
                }
            }
        }

        // + "default", "skin"

        // set exception value for theme, if defined in config
        $customThemeType = $this->_checkUserAgentAgainstRegexps("design/theme/{$type}_ua_regexp");
        if ($customThemeType) {
            $this->_theme[$type] = $customThemeType;
        }

        return $this->_theme[$type];
    }

    /**
     * A design named in the URL, for the admin preview. Frontend only, and a cached
     * block must not carry the previewed design to shoppers, so the block cache is
     * banned for the request.
     */
    private function previewParam(string $name): ?string
    {
        if ($this->getArea() !== self::DEFAULT_AREA) {
            return null;
        }
        $value = Mage::app()->getRequest()->getQuery($name);
        if (!is_string($value) || !preg_match('/^[a-z0-9_-]+$/i', $value)) {
            return null;
        }
        Mage::app()->getCache()->banUse(Mage_Core_Block_Abstract::CACHE_GROUP);
        return $value;
    }

    /** designPackageExists() accepts every name, so look at the two roots a package can live in. */
    private function previewPackageExists(string $name): bool
    {
        $area = $this->getArea();
        return is_dir(Mage::getBaseDir('design') . DS . $area . DS . $name)
            || is_dir(Mage::getBaseDir('skin') . DS . $area . DS . $name);
    }

    /**
     * @return string
     */
    public function getDefaultTheme()
    {
        return self::DEFAULT_THEME;
    }

    /**
     * @param DesignParams $params
     */
    public function updateParamDefaults(array &$params): static
    {
        if ($this->getStore()) {
            $params['_store'] = $this->getStore();
        }
        if (empty($params['_area'])) {
            $params['_area'] = $this->getArea();
        }
        if (empty($params['_package'])) {
            $params['_package'] = $this->getPackageName();
        }
        if (empty($params['_theme'])) {
            $params['_theme'] = $this->getTheme($params['_type'] ?? '');
        }
        if (empty($params['_default'])) {
            $params['_default'] = false;
        }
        return $this;
    }

    /**
     * @param DesignParams $params
     */
    public function getBaseDir(array $params): string
    {
        $this->updateParamDefaults($params);
        return (empty($params['_relative']) ? Mage::getBaseDir('design') . DS : '')
            . $params['_area'] . DS . $params['_package'] . DS . $params['_theme'] . DS . $params['_type'];
    }

    /**
     * @param DesignParams $params
     */
    public function getSkinBaseDir(array $params = []): string
    {
        $params['_type'] = 'skin';
        $this->updateParamDefaults($params);
        return (empty($params['_relative']) ? Mage::getBaseDir('skin') . DS : '')
            . $params['_area'] . DS . $params['_package'] . DS . $params['_theme'];
    }

    /**
     * @param DesignParams $params
     */
    public function getLocaleBaseDir(array $params = []): string
    {
        $params['_type'] = 'locale';
        $this->updateParamDefaults($params);
        return (empty($params['_relative']) ? Mage::getBaseDir('design') . DS : '')
            . $params['_area'] . DS . $params['_package'] . DS . $params['_theme'] . DS . 'locale' . DS
            . Mage::app()->getLocale()->getLocaleCode();
    }

    /**
     * @param DesignParams $params
     */
    public function getSkinBaseUrl(array $params = []): string
    {
        $params['_type'] = 'skin';
        $this->updateParamDefaults($params);
        $urlPath = $params['_area'] . '/' . $params['_package'] . '/' . $params['_theme'] . '/';
        // Prevent XSS through malformed configuration
        $urlPath = htmlspecialchars($urlPath, ENT_HTML5 | ENT_QUOTES, 'UTF-8');
        return Mage::getBaseUrl('skin', isset($params['_secure']) ? (bool) $params['_secure'] : null) . $urlPath;
    }

    /**
     * Check whether requested file exists in specified theme params
     *
     * Possible params:
     * - _type: layout|template|skin|locale
     * - _package: design package, if not set = default
     * - _theme: if not set = default
     * - _file: path relative to theme root
     *
     * @see Mage_Core_Model_Config::getBaseDir
     * @param DesignParams $params
     */
    public function validateFile(string $file, array $params): string|false
    {
        $fileName = $this->_renderFilename($file, $params);
        $fileName = (empty($params['_relative']) ? '' : Mage::getBaseDir('design') . DS) . $fileName;
        $fileName = Maho::findFile($fileName);
        return $fileName;
    }

    /**
     * Get filename by specified theme parameters
     *
     * @param DesignParams $params
     */
    protected function _renderFilename(string $file, array $params): string
    {
        $dir = match ($params['_type']) {
            'skin' => $this->getSkinBaseDir($params),
            'locale' => $this->getLocaleBaseDir($params),
            default => $this->getBaseDir($params),
        };
        return $dir . DS . $file;
    }

    /**
     * Check for files existence by specified scheme
     *
     * If fallback enabled, the first found file will be returned. Otherwise the base package / default theme file,
     *   regardless of found or not.
     * If disabled, the lookup won't be performed to spare filesystem calls.
     *
     * @param DesignParams $params
     * @param list<array{_package?: string, _theme?: string}> $fallbackScheme
     */
    protected function _fallback(string $file, array &$params, array $fallbackScheme = [[]]): string|false
    {
        if ($this->_shouldFallback) {
            foreach ($fallbackScheme as $try) {
                $params = array_merge($params, $try);
                $filename = $this->validateFile($file, $params);
                if ($filename) {
                    return $filename;
                }
            }
            $params['_package'] = self::BASE_PACKAGE;
            $params['_theme']   = self::DEFAULT_THEME;
        }
        return $this->validateFile($file, $params);
    }

    /**
     * Use this one to get existing file name with fallback to default
     *
     * $params['_type'] is required
     *
     * @param DesignParams $params
     * @throws Exception
     */
    public function getFilename(string $file, array $params): string|false
    {
        \Maho\Profiler::start(__METHOD__);

        // Prevent reading files outside of the proper directory while still allowing symlinked files
        if (str_contains($file, '..')) {
            Mage::log(sprintf('Invalid path requested: %s (params: %s)', $file, json_encode($params)), Mage::LOG_ERROR);
            throw new Exception('Invalid path requested.');
        }

        $this->updateParamDefaults($params);
        $result = $this->_fallback(
            $file,
            $params,
            $this->_fallback->getFallbackScheme(
                $params['_area'],
                $params['_package'],
                $params['_theme'],
            ),
        );
        \Maho\Profiler::stop(__METHOD__);
        return $result;
    }

    public function getStoreSkinFilename(string $file, Mage_Core_Model_Store $store): string|false
    {
        [$package, $theme] = $this->_config->getStoreSkinTheme((int) $store->getId());
        $design = clone $this;
        $design->_fallback = Mage::getModel('core/design_fallback', ['config' => $this->_config]);
        return $design->setStore($store)->getFilename($file, [
            '_type' => 'skin',
            '_area' => self::DEFAULT_AREA,
            '_package' => $package,
            '_theme' => $theme,
        ]);
    }

    /**
     * @param DesignParams $params
     */
    public function getLayoutFilename(string $file, array $params = []): string|false
    {
        $params['_type'] = 'layout';
        return $this->getFilename($file, $params);
    }

    /**
     * Return the path of the template file $file. A block without a template gives a null $file,
     * which this method reads as an empty file name.
     *
     * @param DesignParams $params
     */
    public function getTemplateFilename(?string $file, array $params = []): string|false
    {
        $params['_type'] = 'template';
        return $this->getFilename($file ?? '', $params);
    }

    /**
     * @param DesignParams $params
     */
    public function getLocaleFileName(string $file, array $params = []): string|false
    {
        $params['_type'] = 'locale';
        return $this->getFilename($file, $params);
    }

    /**
     * Get skin file url
     *
     * @param DesignParams $params
     * @throws Exception
     */
    public function getSkinUrl(?string $file = null, array $params = []): string
    {
        \Maho\Profiler::start(__METHOD__);

        // Prevent reading files outside of the proper directory while still allowing symlinked files
        if (str_contains((string) $file, '..')) {
            Mage::log(sprintf('Invalid path requested: %s (params: %s)', $file, json_encode($params)), Mage::LOG_ERROR);
            throw new Exception('Invalid path requested.');
        }

        if (empty($params['_type'])) {
            $params['_type'] = 'skin';
        }
        if (empty($params['_default'])) {
            $params['_default'] = false;
        }
        $this->updateParamDefaults($params);
        if (!empty($file)) {
            // This updates $params with the base package and default theme if the file is not found
            $this->_fallback(
                $file,
                $params,
                $this->_fallback->getFallbackScheme(
                    $params['_area'],
                    $params['_package'],
                    $params['_theme'],
                ),
            );
        }
        $result = $this->getSkinBaseUrl($params) . (empty($file) ? '' : $file);

        \Maho\Profiler::stop(__METHOD__);
        return $result;
    }

    /**
     * Design packages list getter
     *
     * @return array<int, string>
     */
    public function getPackageList(): array
    {
        $directory = Mage::getBaseDir('design') . DS . 'frontend';
        return Maho::listDirectories($directory);
    }

    /**
     * Return the themes of each frontend design package, by package name.
     *
     * @return array<string, array<int, string>>
     */
    public function getThemeList(): array
    {
        $result = [];
        foreach ($this->getPackageList() as $package) {
            $result[$package] = $this->getPackageThemeList($package);
        }
        return $result;
    }

    /**
     * Return the themes of the frontend design package $package.
     *
     * @return array<int, string>
     */
    public function getPackageThemeList(string $package): array
    {
        return Maho::listDirectories(Mage::getBaseDir('design') . DS . 'frontend' . DS . $package);
    }

    /**
     * Get regex rules from config and check user-agent against them
     *
     * Rules must be stored in config as a serialized [['regexp']=>'...', ['value'] => '...']
     * Will return false or found string.
     */
    protected function _checkUserAgentAgainstRegexps(string $regexpsConfigPath): string|false
    {
        if (empty($_SERVER['HTTP_USER_AGENT'])) {
            return false;
        }

        if (!empty(self::$_customThemeTypeCache[$regexpsConfigPath])) {
            return self::$_customThemeTypeCache[$regexpsConfigPath];
        }

        $configValueSerialized = Mage::getStoreConfig($regexpsConfigPath, $this->getStore());

        if (!$configValueSerialized) {
            return false;
        }

        try {
            $regexps = Mage::helper('core/unserializeArray')->unserialize($configValueSerialized);
        } catch (Exception $e) {
            Mage::logException($e);
        }

        if (empty($regexps)) {
            return false;
        }

        return self::getPackageByUserAgent($regexps, $regexpsConfigPath);
    }

    /**
     * Return package name based on design exception rules
     *
     * @param array<string, array{regexp: string, value: string}> $rules design exception rules, by row id
     */
    public static function getPackageByUserAgent(array $rules, string $regexpsConfigPath = 'path_mock'): string|false
    {
        foreach ($rules as $rule) {
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            if (!empty(self::$_regexMatchCache[$rule['regexp']][$userAgent])) {
                self::$_customThemeTypeCache[$regexpsConfigPath] = $rule['value'];
                return $rule['value'];
            }

            $regexp = '/' . trim($rule['regexp'], '/') . '/';

            if (@preg_match($regexp, $userAgent)) {
                self::$_regexMatchCache[$rule['regexp']][$userAgent] = true;
                self::$_customThemeTypeCache[$regexpsConfigPath] = $rule['value'];
                return $rule['value'];
            }
        }

        return false;
    }

    /**
     * Set file dir for css file
     *
     * @param string $file
     */
    protected function _setCallbackFileDir($file): void
    {
        $file = str_replace(Mage::getBaseDir() . DS, '', $file);
        $this->_callbackFileDir = dirname($file);
    }

    /**
     * Prepare url for css replacement
     *
     * @param string $uri
     * @return string
     */
    protected function _prepareUrl($uri)
    {
        // check absolute or relative url
        if (!preg_match('/^https?:/i', $uri) && !preg_match('/^\//i', $uri)) {
            $fileDir = '';
            $pathParts = explode(DS, $uri);
            $fileDirParts = explode(DS, $this->_callbackFileDir);
            $store = $this->getStore();
            if (is_int($store)) {
                $store = Mage::app()->getStore($store);
            }
            if ($store->isAdmin()) {
                $secure = $store->isAdminUrlSecure();
            } else {
                $secure = $store->isFrontUrlSecure() && Mage::app()->getRequest()->isSecure();
            }

            if ($fileDirParts[0] == 'skin') {
                $baseUrl = Mage::getBaseUrl('skin', $secure);
                $fileDirParts = array_slice($fileDirParts, 1);
            } elseif ($fileDirParts[0] == 'media') {
                $baseUrl = Mage::getBaseUrl('media', $secure);
                $fileDirParts = array_slice($fileDirParts, 1);
            } else {
                $baseUrl = Mage::getBaseUrl('web', $secure);
            }

            foreach ($pathParts as $key => $part) {
                if ($part == '.' || $part == '..') {
                    unset($pathParts[$key]);
                }
                if ($part == '..' && count($fileDirParts)) {
                    $fileDirParts = array_slice($fileDirParts, 0, count($fileDirParts) - 1);
                }
            }

            if (count($fileDirParts)) {
                $fileDir = implode('/', $fileDirParts) . '/';
            }

            $uri = $baseUrl . $fileDir . implode('/', $pathParts);
        }
        return $uri;
    }
}
