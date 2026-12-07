<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

abstract class Mage_Core_Helper_Abstract
{
    /**
     * Helper module name
     */
    protected ?string $_moduleName = null;

    /**
     * Request object
     */
    protected ?Mage_Core_Controller_Request_Http $_request = null;

    /**
     * Layout model object
     */
    protected ?Mage_Core_Model_Layout $_layout = null;

    /** @var array<string, bool> */
    protected array $modulesDisabled = [];

    /**
     * Retrieve request object
     */
    protected function _getRequest(): Mage_Core_Controller_Request_Http
    {
        if (!$this->_request) {
            $this->_request = Mage::app()->getRequest();
        }
        return $this->_request;
    }

    /**
     * Loading cache data
     */
    protected function _loadCache(string $id): mixed
    {
        return Mage::app()->loadCache($id);
    }

    /**
     * Saving cache
     *
     * @param list<string> $tags
     */
    protected function _saveCache(mixed $data, string $id, array $tags = [], ?int $lifeTime = null): Mage_Core_Helper_Abstract
    {
        Mage::app()->saveCache($data, $id, $tags, $lifeTime);
        return $this;
    }

    /**
     * Removing cache
     */
    protected function _removeCache(string $id): Mage_Core_Helper_Abstract
    {
        Mage::app()->removeCache($id);
        return $this;
    }

    /**
     * Cleaning cache
     *
     * @param   list<string> $tags
     */
    protected function _cleanCache(array $tags = []): Mage_Core_Helper_Abstract
    {
        Mage::app()->cleanCache($tags);
        return $this;
    }

    /**
     * Retrieve helper module name
     */
    protected function _getModuleName(): string
    {
        if (!$this->_moduleName) {
            $class = static::class;
            $this->_moduleName = implode('_', array_slice(explode('_', $class), 0, 2));
        }
        return $this->_moduleName;
    }

    /**
     * Check whether the module output is enabled in Configuration
     *
     * @param string $moduleName Full module name
     */
    public function isModuleOutputEnabled(?string $moduleName = null): bool
    {
        $moduleName ??= $this->_getModuleName();

        if (!$this->isModuleEnabled($moduleName)) {
            return false;
        }

        return !Mage::getStoreConfigFlag('advanced/modules_disable_output/' . $moduleName);
    }

    /**
     * Check is module exists and enabled in global config.
     *
     * @param string $moduleName the full module name, example Mage_Core
     */
    public function isModuleEnabled(?string $moduleName = null): bool
    {
        $moduleName ??= $this->_getModuleName();

        if (array_key_exists($moduleName, $this->modulesDisabled)) {
            return $this->modulesDisabled[$moduleName];
        }

        if (!Mage::getConfig()->getNode('modules/' . $moduleName)) {
            return $this->modulesDisabled[$moduleName] = false;
        }

        $isActive = Mage::getConfig()->getNode('modules/' . $moduleName . '/active');
        if (!$isActive || !in_array((string) $isActive, ['true', '1'])) {
            return $this->modulesDisabled[$moduleName] = false;
        }
        return $this->modulesDisabled[$moduleName] = true;
    }

    /**
     * Translate
     */
    public function __(): string
    {
        $args = func_get_args();
        $expr = new Mage_Core_Model_Translate_Expr((string) array_shift($args), $this->_getModuleName());
        array_unshift($args, $expr);
        return Mage::app()->getTranslator()->translate($args);
    }

    /**
     * Escape html entities
     *
     * @param null|int|float|string|array<int|float|string|null> $data
     * @param null|string[] $allowedTags
     * @return ($data is array ? array<?string> : ?string)
     */
    public function escapeHtml(array|float|int|string|null $data, array|false|string|null $allowedTags = null): array|string|null
    {
        if (is_int($data) || is_float($data)) {
            $data = (string) $data;
        }
        if (is_array($data)) {
            $result = [];
            foreach ($data as $item) {
                $result[] = $this->escapeHtml($item);
            }
        } else {
            // process single item
            if (is_string($data) && strlen($data)) {
                if (is_array($allowedTags) && !empty($allowedTags)) {
                    $allowed = implode('|', $allowedTags);
                    $result = preg_replace('/<([\/\s\r\n]*)(' . $allowed . ')([\/\s\r\n]*)>/si', '##$1$2$3##', $data);
                    $result = htmlspecialchars($result, ENT_QUOTES, 'UTF-8', false);
                    $result = preg_replace('/##([\/\s\r\n]*)(' . $allowed . ')([\/\s\r\n]*)##/si', '<$1$2$3>', $result);
                } else {
                    $result = htmlspecialchars($data, ENT_QUOTES, 'UTF-8', false);
                }
            } else {
                $result = $data;
            }
        }
        return $result;
    }

    /**
     * Remove html tags, but leave "<" and ">" signs
     *
     * Repeat the pass until the result does not change: the decode after strip_tags() can make
     * new tags from encoded markup, such as "&lt;img&gt;".
     *
     * @param   string $html
     */
    public function removeTags(int|string|null $html): string
    {
        $html = (string) $html;
        do {
            $previous = $html;
            $html = (string) preg_replace_callback(
                "# <(?![/a-z]) | (?<=\s)>(?![a-z]) #xi",
                fn(array $matches) => htmlentities($matches[0]),
                $html,
            );
            $html = htmlspecialchars_decode(strip_tags($html));
        } while ($html !== $previous);

        return $html;
    }

    /**
     * Wrapper for standard strip_tags() function with extra functionality for html entities
     *
     * @param string $data
     * @param null|string|string[] $allowableTags
     * @return string
     */
    public function stripTags(bool|float|int|string|null $data, array|string|null $allowableTags = null, bool $escape = false): ?string
    {
        if ($data === null) {
            return '';
        }
        $result = strip_tags($data, $allowableTags);
        return $escape ? $this->escapeHtml($result, $allowableTags) : $result;
    }

    /**
     * Escape html entities in url
     */
    public function escapeUrl(string $data): string
    {
        return htmlspecialchars(
            $this->escapeScriptIdentifiers((string) $data),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        );
    }

    /**
     * Encode $data as a complete JavaScript literal. The result includes its own quotes.
     * The result is HTML-safe. Use it in an HTML attribute or in a script block without escapeHtml().
     */
    public function jsEscape(mixed $data): string
    {
        return json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP,
        );
    }

    /**
     * Remove `\t`,`\n`,`\r`,`\0`,`\x0B:` symbols from the string.
     */
    public function escapeSpecial(string $data): string
    {
        $specialSymbolsFiltrationPattern = '/[\t\n\r\0\x0B]+/';

        return (string) preg_replace($specialSymbolsFiltrationPattern, '', $data);
    }

    /**
     * Remove `javascript:`, `vbscript:`, `data:` words from the string.
     */
    public function escapeScriptIdentifiers(string $data): string
    {
        $scripIdentifiersFiltrationPattern = '/((javascript(\\\\x3a|:|%3A))|(data(\\\\x3a|:|%3A))|(vbscript:))|'
            . '((\\\\x6A\\\\x61\\\\x76\\\\x61\\\\x73\\\\x63\\\\x72\\\\x69\\\\x70\\\\x74(\\\\x3a|:|%3A))|'
            . '(\\\\x64\\\\x61\\\\x74\\\\x61(\\\\x3a|:|%3A)))/i';

        $preFilteredData = $this->escapeSpecial($data);
        $filteredData = preg_replace($scripIdentifiersFiltrationPattern, ':', $preFilteredData) ?: '';
        if (preg_match($scripIdentifiersFiltrationPattern, $filteredData)) {
            $filteredData = $this->escapeScriptIdentifiers($filteredData);
        }

        return $filteredData;
    }

    /**
     * Escape $data for use inside a JavaScript string that the template quotes with $quote.
     * The result has no quotes of its own. It cannot end the string or the script element.
     * The function escapes the backslash, $quote, CR, LF, U+2028, U+2029, "</" and "<!--".
     * A backslash before "n", "r" or "t" stays, so a translation can use these sequences.
     * The result is not HTML-safe. Prefer jsEscape(): it returns a complete and HTML-safe literal.
     */
    public function jsQuoteEscape(string $data, string $quote = '\''): string
    {
        // No /u modifier: the pattern matches U+2028 and U+2029 as bytes, so invalid UTF-8 does not make preg fail
        $pattern = '#\\\\(?![nrt])|\r|\n|\xE2\x80\xA8|\xE2\x80\xA9|</|<!--';
        if ($quote !== '' && $quote !== '\\') {
            $pattern .= '|' . preg_quote($quote, '#');
        }

        return (string) preg_replace_callback(
            $pattern . '#',
            static fn(array $match): string => match ($match[0]) {
                '\\' => '\\\\',
                "\r" => '\r',
                "\n" => '\n',
                "\u{2028}" => '\u2028',
                "\u{2029}" => '\u2029',
                '</' => '<\/',
                '<!--' => '\u003C!--',
                default => '\\' . $match[0],
            },
            $data,
        );
    }

    /**
     * Escape quotes inside html attributes
     * Use $addSlashes = false for escaping js that inside html attribute (onClick, onSubmit etc)
     *
     * @param string $data
     */
    public function quoteEscape(?string $data, bool $addSlashes = false): string
    {
        if (!$data) {
            return (string) $data;
        }
        if ($addSlashes === true) {
            $data = addslashes($data);
        }
        return htmlspecialchars($data, ENT_QUOTES, null, false);
    }

    /**
     * Retrieve url
     *
     * @param array<string, mixed> $params
     */
    protected function _getUrl(string $route, array $params = []): string
    {
        return Mage::getUrl($route, $params);
    }

    /**
     * Declare layout
     */
    public function setLayout(Mage_Core_Model_Layout $layout): Mage_Core_Helper_Abstract
    {
        $this->_layout = $layout;
        return $this;
    }

    /**
     * Retrieve layout model object
     *
     * @return Mage_Core_Model_Layout
     */
    public function getLayout(): ?Mage_Core_Model_Layout
    {
        return $this->_layout;
    }

    /**
     *  base64_encode() for URLs encoding
     *
     *  @param    string $url
     */
    public function urlEncode(?string $url): string
    {
        return strtr(base64_encode($url), '+/=', '-_,');
    }

    /**
     *  base64_decode() for URLs decoding
     *
     *  @param    string $url
     */
    public function urlDecode(?string $url): string
    {
        return base64_decode(strtr($url, '-_,', '+/='));
    }

    /**
     *  base64_decode() and escape quotes in url
     *
     *  @param    string $url
     */
    public function urlDecodeAndEscape(?string $url): string
    {
        $url = $this->urlDecode($url);
        $quote = ['\'', '"'];
        $replace = ['%27', '%22'];
        $url = str_replace($quote, $replace, $url);
        return $url;
    }

    /**
     * Translate the value of each "label" key in $arr and in the arrays that $arr contains.
     *
     * @param array<array-key, mixed> $arr
     * @return array<array-key, mixed>
     */
    public function translateArray(array $arr = []): array
    {
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $v = self::translateArray($v);
            } elseif ($k === 'label') {
                $v = self::__($v);
            }
            $arr[$k] = $v;
        }
        return $arr;
    }

    /**
     * Check for tags in multidimensional arrays
     *
     * @param string|array<array-key, mixed> $data
     * @param list<string> $arrayKeys keys of the array being checked that are excluded and included in the check
     * @param bool $skipTags skip transferred array keys, if false then check only them
     */
    public function hasTags(array|string|null $data, array $arrayKeys = [], bool $skipTags = true): bool
    {
        if (is_array($data)) {
            foreach ($data as $key => $item) {
                if ($skipTags && in_array($key, $arrayKeys)) {
                    continue;
                }
                if (is_array($item)) {
                    if ($this->hasTags($item, $arrayKeys, $skipTags)) {
                        return true;
                    }
                } elseif ((bool) strcmp($item, $this->removeTags($item))
                    || (bool) strcmp($key, $this->removeTags($key))
                ) {
                    if (!$skipTags && !in_array($key, $arrayKeys)) {
                        continue;
                    }
                    return true;
                }
            }
            return false;
        }
        return (bool) strcmp($data, $this->removeTags($data));
    }
}
