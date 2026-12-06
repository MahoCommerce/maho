<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * The scope of the translator: the area, the locale, the store ID, and the package and the theme of the
 * translate.csv of the theme. Each value is also a part of the cache ID.
 * @phpstan-type TranslateConfig array{area?: string, locale?: string, store?: int|null, package?: string, theme?: string}
 */
class Mage_Core_Model_Translate
{
    public const string CSV_SEPARATOR     = ',';
    public const string SCOPE_SEPARATOR   = '::';
    public const string CACHE_TAG         = 'translate';

    public const string CONFIG_KEY_AREA   = 'area';
    public const string CONFIG_KEY_LOCALE = 'locale';
    public const string CONFIG_KEY_STORE  = 'store';
    public const string CONFIG_KEY_DESIGN_PACKAGE = 'package';
    public const string CONFIG_KEY_DESIGN_THEME   = 'theme';

    /**
     * Default translation string
     */
    public const string DEFAULT_STRING = 'Translate String';

    /**
     * Locale name
     *
     * @var string|null
     */
    protected $_locale;

    /**
     * Translator configuration array
     *
     * @var TranslateConfig
     */
    protected array $_config = [];

    protected bool $_useCache = true;

    /**
     * Cache identifier
     *
     * @var string|null
     */
    protected $_cacheId;

    /**
     * Translation data
     *
     * @var array<string, string>
     */
    protected array $_data = [];

    /**
     * Translation data for data scope (per module)
     *
     * @var array<string, string>
     */
    protected array $_dataScope = [];

    /**
     * Initialization translation data
     *
     * @param string $area
     * @param bool $forceReload
     * @return $this
     */
    public function init($area, $forceReload = false): static
    {
        $this->setConfig([self::CONFIG_KEY_AREA => $area]);

        if (!$forceReload) {
            if ($this->_canUseCache()) {
                $data = $this->_loadCache();
                if ($data !== false) {
                    $this->_data = $data;
                    return $this;
                }
            }
            Mage::app()->removeCache($this->getCacheId());
        }

        $this->_data = [];
        $this->_dataScope = [];

        foreach ($this->getModulesConfig() as $moduleName => $info) {
            $info = $info->asArray();
            $this->_loadModuleTranslation($moduleName, $info['files']);
        }

        $this->_loadThemeTranslation();
        $this->_loadDbTranslation();

        if (!$forceReload && $this->_canUseCache()) {
            $this->_saveCache();
        }

        return $this;
    }

    /**
     * Return the <translate><modules> declaration of each module for the area of the translator, by module name.
     *
     * @return array<string, \Maho\Simplexml\Element>
     */
    public function getModulesConfig(): array
    {
        $node = Mage::getConfig()->getNode($this->getConfig(self::CONFIG_KEY_AREA) . '/translate/modules');
        if (!$node) {
            return [];
        }

        $modules = [];
        foreach ($node->children() as $moduleName => $info) {
            $modules[$moduleName] = $info;
        }
        return $modules;
    }

    /**
     * Initialize configuration
     *
     * @param TranslateConfig $config
     */
    public function setConfig(array $config): static
    {
        $this->_config = $config;
        $this->_cacheId = null;
        $this->_config[self::CONFIG_KEY_LOCALE] ??= $this->getLocale();
        $this->_config[self::CONFIG_KEY_STORE] ??= Mage::app()->getStore()->getId();
        $this->_config[self::CONFIG_KEY_DESIGN_PACKAGE] ??= Mage::getDesign()->getPackageName();
        $this->_config[self::CONFIG_KEY_DESIGN_THEME] ??= Mage::getDesign()->getTheme('locale');
        return $this;
    }

    /**
     * Retrieve config value by key
     *
     * @param   string $key
     * @return  mixed
     */
    public function getConfig($key)
    {
        return $this->_config[$key] ?? null;
    }

    /**
     * Loading data from module translation files
     *
     * @param array<string, string> $files
     */
    protected function _loadModuleTranslation(string $moduleName, array $files): static
    {
        foreach ($files as $file) {
            $file = $this->_getModuleFilePath($moduleName, $file);
            $this->_addData($this->_getFileData($file), $moduleName);
        }
        return $this;
    }

    /**
     * Adding translation data
     *
     * @param array<int|string, ?string> $data the translations, by source text. PHP makes a numeric source text an int key.
     */
    protected function _addData(array $data, string $scope): static
    {
        foreach ($data as $key => $value) {
            if ($key === $value) {
                continue;
            }
            $key    = $this->_prepareDataString($key);
            $value  = $value === null ? '' : $this->_prepareDataString($value);
            if ($scope && isset($this->_dataScope[$key])) {
                /**
                 * Checking previous value
                 */
                $scopeKey = $this->_dataScope[$key] . self::SCOPE_SEPARATOR . $key;
                if (!isset($this->_data[$scopeKey])) {
                    if (isset($this->_data[$key])) {
                        $this->_data[$scopeKey] = $this->_data[$key];
                        /**
                         * Not allow use translation not related to module
                         */
                        if (Mage::getIsDeveloperMode()) {
                            unset($this->_data[$key]);
                        }
                    }
                }
                $scopeKey = $scope . self::SCOPE_SEPARATOR . $key;
                $this->_data[$scopeKey] = $value;
            } else {
                $this->_data[$key]     = $value;
                $this->_dataScope[$key] = $scope;
            }
        }
        return $this;
    }

    /**
     * @param string $string
     */
    protected function _prepareDataString($string): string
    {
        return str_replace('""', '"', $string);
    }

    /**
     * Loading current theme translation
     */
    protected function _loadThemeTranslation(): static
    {
        $file = Mage::getDesign()->getLocaleFileName('translate.csv');
        $this->_addData($this->_getFileData($file), '');
        return $this;
    }

    /**
     * Loading current store translation from DB
     *
     * @return $this
     */
    protected function _loadDbTranslation(): static
    {
        $arr = $this->getResource()->getTranslationArray(null, $this->getLocale());
        $this->_addData($arr, (string) $this->getConfig(self::CONFIG_KEY_STORE));
        return $this;
    }

    /**
     * Retrieve translation file for module
     *
     * @param string $module
     * @param string $fileName
     * @return string
     */
    protected function _getModuleFilePath($module, $fileName): string|false
    {
        return Maho::findFile("app/locale/{$this->getLocale()}/{$fileName}");
    }

    /**
     * Retrieve data from file
     *
     * @param string|false $file the path of the CSV file, or false when the design or the module has no such file
     * @return array<int|string, ?string> the translations, by source text
     */
    protected function _getFileData(string|false $file): array
    {
        $data = [];
        if ($file !== false && file_exists($file)) {
            $parser = new \Maho\File\Csv();
            $parser->setDelimiter(self::CSV_SEPARATOR);
            $data = $parser->getDataPairs($file);
        }
        return $data;
    }

    /**
     * Retrieve translation data
     *
     * @return array<string, string>
     */
    public function getData(): array
    {
        return $this->_data;
    }

    /**
     * Retrieve locale
     *
     * @return string
     */
    public function getLocale()
    {
        $this->_locale ??= Mage::app()->getLocale()->getLocaleCode();
        return $this->_locale;
    }

    /**
     * @param string $locale
     * @return $this
     */
    public function setLocale($locale): static
    {
        $this->_locale = $locale;
        return $this;
    }

    /**
     * Return the loaded translations and their configuration. Pass the result to setState() to put them back.
     */
    public function getState(): Mage_Core_Model_Translate_State
    {
        return new Mage_Core_Model_Translate_State(
            locale: $this->_locale,
            config: $this->_config,
            cacheId: $this->_cacheId,
            data: $this->_data,
            dataScope: $this->_dataScope,
        );
    }

    public function setState(Mage_Core_Model_Translate_State $state): static
    {
        $this->_locale = $state->locale;
        $this->_config = $state->config;
        $this->_cacheId = $state->cacheId;
        $this->_data = $state->data;
        $this->_dataScope = $state->dataScope;
        return $this;
    }

    /**
     * Retrieve DB resource model
     *
     * @return Mage_Core_Model_Resource_Translate
     */
    public function getResource()
    {
        return Mage::getResourceSingleton('core/translate');
    }

    /**
     * Translate
     *
     * @param list<Mage_Core_Model_Translate_Expr|\DateTimeInterface|\Stringable|scalar|null> $args
     */
    public function translate(array $args): string
    {
        $text = array_shift($args);

        if (is_string($text) && $text == ''
            || is_null($text)
            || is_bool($text) && $text === false
            || is_object($text) && $text->getText() == ''
        ) {
            return '';
        }
        if ($text instanceof Mage_Core_Model_Translate_Expr) {
            $code = $text->getCode(self::SCOPE_SEPARATOR);
            $text = $text->getText();
            $translated = $this->_getTranslatedString($text, $code);
        } else {
            if (!empty($_REQUEST['theme'])) {
                $module = 'frontend/default/' . $_REQUEST['theme'];
            } else {
                $module = 'frontend/default/default';
            }
            $code = $module . self::SCOPE_SEPARATOR . $text;
            $translated = $this->_getTranslatedString($text, $code);
        }

        try {
            if (!empty($args)) {
                // Convert any non-string values to strings for vsprintf
                $stringArgs = array_map(function ($arg) {
                    if ($arg instanceof DateTimeInterface) {
                        return $arg->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
                    }
                    return (string) $arg;
                }, $args);
                $result = vsprintf($translated, $stringArgs);
            } else {
                $result = false;
            }
        } catch (ValueError) {
            $result = false;
        }

        if ($result === false) {
            $result = $translated;
        }

        return $result;
    }

    /**
     * Retrieve translated template file
     *
     * @param string $file
     * @param string $type
     * @param string $localeCode
     */
    public function getTemplateFile($file, $type, $localeCode = null): string
    {
        if (is_null($localeCode) || preg_match('/[^a-zA-Z_]/', $localeCode)) {
            $localeCode = $this->getLocale();
        }

        $templatePath = 'template' . DS . $type . DS . $file;
        $filePath = Maho::findFile('app/locale/' . $localeCode . '/' . $templatePath);

        // If no template specified for this locale, use store default
        if (!$filePath) {
            $filePath = Maho::findFile('app/locale/' . Mage::app()->getLocale()->getDefaultLocale() . '/' . $templatePath);
        }

        // If no template specified as store default locale, use en_US
        if (!$filePath) {
            $filePath = Maho::findFile('app/locale/' . Mage_Core_Model_Locale::DEFAULT_LOCALE . '/' . $templatePath);
        }

        if (!$filePath) {
            return '';
        }

        $ioAdapter = new \Maho\Io\File();
        $ioAdapter->open(['path' => dirname($filePath)]);

        return (string) $ioAdapter->read($filePath);
    }

    /**
     * Retrieve cache identifier
     *
     * @return string
     */
    public function getCacheId()
    {
        if (is_null($this->_cacheId)) {
            $this->_cacheId = 'translate';
            if (isset($this->_config[self::CONFIG_KEY_LOCALE])) {
                $this->_cacheId .= '_' . $this->_config[self::CONFIG_KEY_LOCALE];
            }
            if (isset($this->_config[self::CONFIG_KEY_AREA])) {
                $this->_cacheId .= '_' . $this->_config[self::CONFIG_KEY_AREA];
            }
            if (isset($this->_config[self::CONFIG_KEY_STORE])) {
                $this->_cacheId .= '_' . $this->_config[self::CONFIG_KEY_STORE];
            }
            if (isset($this->_config[self::CONFIG_KEY_DESIGN_PACKAGE])) {
                $this->_cacheId .= '_' . $this->_config[self::CONFIG_KEY_DESIGN_PACKAGE];
            }
            if (isset($this->_config[self::CONFIG_KEY_DESIGN_THEME])) {
                $this->_cacheId .= '_' . $this->_config[self::CONFIG_KEY_DESIGN_THEME];
            }
        }
        return $this->_cacheId;
    }

    /**
     * Loading data cache
     *
     * @return array<string, string>|false
     */
    protected function _loadCache(): array|false
    {
        if (!$this->_canUseCache()) {
            return false;
        }
        // A locale with no translations has an empty set, which is a hit too
        $data = Mage::app()->loadCache($this->getCacheId());
        return is_array($data) ? $data : false;
    }

    /**
     * Saving data cache
     *
     * @return $this
     */
    protected function _saveCache(): static
    {
        if (!$this->_canUseCache()) {
            return $this;
        }
        Mage::app()->saveCache($this->getData(), $this->getCacheId(), [self::CACHE_TAG]);
        return $this;
    }

    /**
     * Check cache usage availability
     */
    protected function _canUseCache(): bool
    {
        return Mage::app()->useCache('translate');
    }

    /**
     * Return translated string from text.
     *
     * @param string $text
     * @param string $code
     * @return string
     */
    protected function _getTranslatedString($text, $code)
    {
        if (array_key_exists($code, $this->getData())) {
            $translated = $this->_data[$code];
        } elseif (array_key_exists($text, $this->getData())) {
            $translated = $this->_data[$text];
        } else {
            $translated = $text;
        }
        return $translated;
    }
}
