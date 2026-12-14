<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * PHPStan cannot declare a recursive alias, so the values of a nested array are mixed.
 *
 * @phpstan-type QueryTree array<int|string, string|array<int|string, mixed>>
 * @phpstan-type QueryParam array{key: string, value: string|QueryTree}
 */
class Mage_Core_Helper_String extends Mage_Core_Helper_Abstract
{
    public const string ICONV_CHARSET = 'UTF-8';

    public const int MAX_SEARCH_WORDS = 10;

    /**
     * The elements that htmlToText() separates from the text around them with a space.
     *
     * @var list<string>
     */
    public const array HTML_TEXT_BLOCKS = [
        'article',
        'blockquote',
        'br',
        'dd',
        'div',
        'dt',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'hr',
        'li',
        'p',
        'section',
        'td',
        'th',
        'tr',
    ];

    #[\Override]
    protected ?string $_moduleName = 'Mage_Core';

    protected ?Mage_Core_Helper_Array $_arrayHelper = null;

    /**
     * Truncate a string to a certain length if necessary, appending the $etc string.
     * $remainder will contain the string that has been replaced with $etc.
     *
     * @param string &$remainder
     */
    public function truncate(?string $string, ?int $length = 80, string $etc = '...', false|string|null &$remainder = '', bool $breakWords = true): string
    {
        $remainder = '';
        if (is_null($string) || $length == 0) {
            return '';
        }

        $originalLength = $this->strlen($string);
        if ($originalLength > $length) {
            $length -= $this->strlen($etc);
            if ($length <= 0) {
                return '';
            }
            $preparedString = $string;
            $preparedlength = $length;
            if (!$breakWords) {
                $preparedString = preg_replace('/\s+?(\S+)?$/u', '', (string) $this->substr($string, 0, $length + 1));
                $preparedlength = $this->strlen($preparedString);
            }
            $remainder = $this->substr($string, $preparedlength, $originalLength);
            return $this->substr($preparedString, 0, $length) . $etc;
        }

        return $string;
    }

    /**
     * Turn an HTML fragment into plain text on one line, for a meta tag or a label.
     * Remove the template directives first: plain text does not resolve them.
     */
    public function htmlToText(string $html): string
    {
        $html = Mage_Core_Model_Input_Filter_MaliciousCode::stripDirectives($html);
        // The parser reads "&copy-12" and "&#169-12" as "©-12", so encode each "&" that starts no complete entity.
        $html = (string) preg_replace_callback(
            '/&(?!#(?:\d+|x[0-9a-f]+);)(?:\w+;)?/i',
            fn(array $match): string => html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8') === $match[0]
                ? '&amp;' . substr($match[0], 1)
                : $match[0],
            $html,
        );
        $body = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->body;
        if ($body === null) {
            return '';
        }

        foreach ($body->querySelectorAll('script, style, template, noscript') as $node) {
            $node->remove();
        }
        foreach ($body->querySelectorAll(implode(', ', static::HTML_TEXT_BLOCKS)) as $node) {
            $node->before(' ');
            $node->after(' ');
        }

        return trim((string) preg_replace('/\s+/u', ' ', $body->textContent));
    }

    /**
     * Retrieve string length using default charset
     */
    public function strlen(bool|float|int|string|null $string): false|int
    {
        return is_null($string) ? 0 : iconv_strlen((string) $string, self::ICONV_CHARSET);
    }

    /**
     * Passthrough to iconv_substr()
     */
    public function substr(?string $string, false|float|int $offset, false|int|string|null $length = null): false|string
    {
        if (is_null($string)) {
            return '';
        }
        $string = (string) $this->cleanString($string);
        $length ??= $this->strlen($string) - $offset;
        return iconv_substr($string, (int) $offset, (int) $length, self::ICONV_CHARSET);
    }

    /**
     * Split string and appending $insert string after $needle
     */
    public function splitInjection(?string $str, int $length = 50, string $needle = '-', string $insert = ' '): string
    {
        $str = $this->str_split($str, $length);
        $newStr = '';
        foreach ($str as $part) {
            if ($this->strlen($part) >= $length) {
                $lastDelimetr = $this->strpos($this->strrev($part), $needle);
                $tmpNewStr = $this->substr($this->strrev($part), 0, $lastDelimetr)
                    . $insert . $this->substr($this->strrev($part), $lastDelimetr);
                $newStr .= $this->strrev($tmpNewStr);
            } else {
                $newStr .= $part;
            }
        }
        return $newStr;
    }

    /**
     * Binary-safe strrev()
     */
    public function strrev(string $str): string
    {
        $result = '';
        $strlen = $this->strlen($str);
        if (!$strlen) {
            return $result;
        }
        for ($i = $strlen - 1; $i >= 0; $i--) {
            $result .= $this->substr($str, $i, 1);
        }
        return $result;
    }

    /**
     * Binary-safe variant of str_split()
     * + option not to break words
     * + option to trim spaces (between each word)
     * + option to set character(s) (pcre pattern) to be considered as words separator
     *
     * @return list<string>
     */
    public function str_split(?string $str, int $length = 1, bool $keepWords = false, bool $trim = false, string $wordSeparatorRegex = '\s'): array
    {
        $result = [];
        $strlen = $this->strlen($str);
        if ((!$strlen) || ($length <= 0)) {
            return $result;
        }
        // trim
        if ($trim) {
            $str = trim((string) preg_replace('/\s{2,}/siu', ' ', (string) $str));
            /**
             * In cases like:
             * Mage::helper('core/string')->str_split('0 1 2   ', 2, false, true);
             * the result array have elements with boolean "false" value.
             * So it fixed by
             */
            $strlen = $this->strlen($str);
        }
        // do a usual str_split, but safe for our encoding
        if ((!$keepWords) || ($length < 2)) {
            for ($offset = 0; $offset < $strlen; $offset += $length) {
                $result[] = $this->substr($str, $offset, $length);
            }
        } else { // split smartly, keeping words
            $split = preg_split('/(' . $wordSeparatorRegex . '+)/siu', (string) $str, -1, PREG_SPLIT_DELIM_CAPTURE);
            $i        = 0;
            $space    = '';
            $spaceLen = 0;
            foreach ($split as $key => $part) {
                if ($trim) {
                    // ignore spaces (even keys)
                    if ($key % 2) {
                        continue;
                    }
                    $space    = ' ';
                    $spaceLen = 1;
                }
                /**
                 * The empty($result[$i]) is not appropriate, because in case with empty("0") expression returns "true",
                 * so in cases when string have "0" symbol, the "0" will lost.
                 * Try Mage::helper('core/string')->str_split("0 aa", 2, true);
                 * Therefore the empty($result[$i]) expression
                 * replaced by !isset($result[$i]) || isset($result[$i]) && $result[$i] === ''
                 */
                if (!isset($result[$i]) || isset($result[$i]) && $result[$i] === '') {
                    $currentLength = 0;
                    $result[$i]    = '';
                    $space         = '';
                    $spaceLen      = 0;
                } else {
                    $currentLength = $this->strlen($result[$i]);
                }
                $partLength = $this->strlen($part);
                // add part to current last element
                if (($currentLength + $spaceLen + $partLength) <= $length) {
                    $result[$i] .= $space . $part;
                } elseif ($partLength <= $length) { // add part to new element
                    $i++;
                    $result[$i] = $part;
                } else { // break too long part recursively
                    foreach ($this->str_split($part, $length, false, $trim, $wordSeparatorRegex) as $subpart) {
                        $i++;
                        $result[$i] = $subpart;
                    }
                }
            }
        }
        // remove last element, if empty
        if ($count = count($result)) {
            if ($result[$count - 1] === '') {
                unset($result[$count - 1]);
            }
        }
        // remove first element, if empty
        if (isset($result[0]) && $result[0] === '') {
            array_shift($result);
        }
        return $result;
    }

    /**
     * @param bool $uniqueOnly Unique words only
     * @param int $maxWordLength Limit words count
     * @return array<string>
     */
    public function splitWords(?string $str, bool $uniqueOnly = false, int $maxWordLength = 0, string $wordSeparatorRegexp = '\s+'): array
    {
        if ($str === null || $str === '') {
            return [];
        }

        $result = [];
        $split = preg_split('#' . $wordSeparatorRegexp . '#siu', trim($str), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($split as $word) {
            if ($uniqueOnly) {
                $result[$word] = $word;
            } else {
                $result[] = $word;
            }
        }
        if ($maxWordLength && count($result) > $maxWordLength) {
            $result = array_slice($result, 0, $maxWordLength);
        }

        return $result;
    }

    /**
     * Split $search at white space and return its first $limit words.
     * Each word of a search adds a LIKE condition, so a search uses only its first words.
     *
     * @return list<string>
     */
    public function splitSearchWords(?string $search, int $limit = self::MAX_SEARCH_WORDS): array
    {
        $words = preg_split('/\s+/', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_slice($words, 0, $limit);
    }

    /**
     * Clean non UTF-8 characters
     */
    public function cleanString(bool|float|int|string|null $string): false|string
    {
        if (is_null($string)) {
            return '';
        }
        return '"libiconv"' == ICONV_IMPL
            ? iconv(self::ICONV_CHARSET, self::ICONV_CHARSET . '//IGNORE', (string) $string)
            : (string) $string;
    }

    /**
     * Find position of first occurrence of a string
     */
    public function strpos(string $haystack, string $needle, int $offset = 0): int|false
    {
        return iconv_strpos((string) $haystack, (string) $needle, $offset, self::ICONV_CHARSET);
    }

    /**
     * Sorts array with multibyte string values
     *
     * @param array<string> $sort
     * @param-out array<string> $sort
     * @return array<string>|false
     */
    public function sortMultibyte(array &$sort, bool $preserveKeys = false): array|false
    {
        if (empty($sort)) {
            return false;
        }
        $sorted = $this->sortByStoreLocale($sort);
        $sort = $preserveKeys ? $sorted : array_values($sorted);

        return $sort;
    }

    /**
     * Sorts array with multibyte string keys
     *
     * @template TValue
     * @param array<TValue> $sort
     * @param-out array<TValue> $sort
     * @return array<TValue>|false
     */
    public function ksortMultibyte(array &$sort): array|false
    {
        if (empty($sort)) {
            return false;
        }
        $order = array_flip(array_values($this->sortByStoreLocale(array_keys($sort))));
        uksort($sort, static fn(int|string $a, int|string $b): int => $order[$a] <=> $order[$b]);

        return $sort;
    }

    /**
     * @template TKey of array-key
     * @template TValue of array-key
     * @param array<TKey, TValue> $values
     * @return array<TKey, TValue>
     */
    private function sortByStoreLocale(array $values): array
    {
        $locale = Mage::app()->getLocale()->getLocaleCode();
        $sorted = $values;
        try {
            $collator = new Collator($locale);
            if ($collator->asort($sorted, Collator::SORT_STRING)) {
                return $sorted;
            }
        } catch (IntlException) {
            // Use the same fallback when intl.use_exceptions is enabled.
        }

        // Start with the original array if ICU could not compare its values.
        asort($values, SORT_STRING);
        return $values;
    }

    /**
     * Parse query string to array
     *
     * @return QueryTree
     */
    public function parseQueryStr(?string $str): array
    {
        if ($str === null) {
            return [];
        }
        $argSeparator = '&';
        $result = [];
        $partsQueryStr = explode($argSeparator, $str);

        foreach ($partsQueryStr as $partQueryStr) {
            if ($this->_validateQueryStr($partQueryStr)) {
                $param = $this->_explodeAndDecodeParam($partQueryStr);
                $param = $this->_handleRecursiveParamForQueryStr($param);
                $result = $this->_appendParam($result, $param);
            }
        }
        return $result;
    }

    /**
     * Validate query pair string
     */
    protected function _validateQueryStr(string $str): bool
    {
        if (!$str || !str_contains($str, '=')) {
            return false;
        }
        return true;
    }

    /**
     * Prepare param
     *
     * @return QueryParam
     */
    protected function _explodeAndDecodeParam(string $str): array
    {
        $preparedParam = [];
        $param = explode('=', $str);
        $preparedParam['key'] = urldecode((string) array_shift($param));
        $preparedParam['value'] = urldecode((string) array_shift($param));

        return $preparedParam;
    }

    /**
     * Append param to general result
     *
     * @param QueryTree $result
     * @param QueryParam $param
     * @return QueryTree
     */
    protected function _appendParam(array $result, array $param): array
    {
        $key   = $param['key'];
        $value = $param['value'];

        if ($key) {
            if (is_array($value) && is_array($result[$key] ?? null)) {
                $helper = $this->getArrayHelper();
                $result[$key] = $helper->mergeRecursiveWithoutOverwriteNumKeys($result[$key], $value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Handle param recursively
     *
     * @param QueryParam $param
     * @return QueryParam
     */
    protected function _handleRecursiveParamForQueryStr(array $param): array
    {
        $value = $param['value'];
        $key = $param['key'];

        $subKeyBrackets = $this->_getLastSubkey($key);
        $subKey = $this->_getLastSubkey($key, false);
        if ($subKeyBrackets) {
            if ($subKey) {
                $param['value'] = [$subKey => $value];
            } else {
                $param['value'] = [$value];
            }
            $param['key'] = $this->_removeSubkeyPartFromKey($key, $subKeyBrackets);
            $param = $this->_handleRecursiveParamForQueryStr($param);
        }

        return $param;
    }

    protected function _removeSubkeyPartFromKey(string $key, string $subKeyBrackets): string
    {
        return substr($key, 0, (int) strrpos($key, $subKeyBrackets));
    }

    /**
     * Get last part key from query array
     */
    protected function _getLastSubkey(string $key, bool $withBrackets = true): string
    {
        $subKey = '';
        $leftBracketSymbol  = '[';
        $rightBracketSymbol = ']';

        $firstPos = strrpos($key, $leftBracketSymbol);
        $lastPos  = strrpos($key, $rightBracketSymbol);

        if (($firstPos !== false || $lastPos !== false)
            && $firstPos < $lastPos
        ) {
            $keyLenght = $lastPos - $firstPos + 1;
            $subKey = substr($key, (int) $firstPos, $keyLenght);
            if (!$withBrackets) {
                $subKey = ltrim($subKey, $leftBracketSymbol);
                $subKey = rtrim($subKey, $rightBracketSymbol);
            }
        }
        return $subKey;
    }

    /**
     * @param Mage_Core_Helper_Array $helper
     */
    public function setArrayHelper(Mage_Core_Helper_Abstract $helper): static
    {
        $this->_arrayHelper = $helper;
        return $this;
    }

    public function getArrayHelper(): Mage_Core_Helper_Array
    {
        if (!$this->_arrayHelper) {
            $this->_arrayHelper = Mage::helper('core/array');
        }
        return $this->_arrayHelper;
    }

    /**
     * Unicode compatible ord() method
     *
     * @param  string $c char to get value from
     */
    public function uniOrd(string $c): int
    {
        $h = ord($c[0]);

        if ($h <= 0x7F) {
            $ord = $h;
        } elseif ($h < 0xC2) {
            $ord = 0;
        } elseif ($h <= 0xDF) {
            $ord = (($h & 0x1F) << 6 | (ord($c[1]) & 0x3F));
        } elseif ($h <= 0xEF) {
            $ord = (($h & 0x0F) << 12 | (ord($c[1]) & 0x3F) << 6 | (ord($c[2]) & 0x3F));
        } elseif ($h <= 0xF4) {
            $ord = (($h & 0x0F) << 18 | (ord($c[1]) & 0x3F) << 12
                | (ord($c[2]) & 0x3F) << 6 | (ord($c[3]) & 0x3F));
        } else {
            $ord = 0;
        }

        return $ord;
    }

    /**
     * UnSerialize string
     */
    public function unserialize(?string $str): mixed
    {
        if (is_null($str)) {
            return null;
        }

        if (json_validate($str)) {
            return Mage::helper('core')->jsonDecode($str);
        }

        // Tolerate never-serialized input (e.g. plain custom-option values): pass it through
        // unchanged instead of warning. serialize(false) is the one input that legitimately
        // unserializes to false, so it must not be treated as a decode failure.
        $result = @unserialize($str, ['allowed_classes' => false]);
        if ($result === false && $str !== 'b:0;') {
            return $str;
        }
        return $result;
    }

    /**
     * Detect serialization of data Array or Object
     */
    public function isSerializedArrayOrObject(mixed $data): bool
    {
        if (is_string($data) && json_validate($data)) {
            return $data[0] === '{' || $data[0] === '[';
        }
        $pattern
            = '/^a:\d+:\{(i:\d+;|s:\d+:\".+\";|N;|O:\d+:\"\w+\":\d+:\{\w:\d+:)+|^O:\d+:\"\w+\":\d+:\{(s:\d+:\"|i:\d+;)/';
        return is_string($data) && preg_match($pattern, $data);
    }

    /**
     * Validate is Serialized Data Object in string
     */
    public function validateSerializedObject(?string $str): bool
    {
        if (!$this->isSerializedArrayOrObject($str)) {
            return true;
        }

        // JSON cannot encode PHP objects — unserialize() must never run on it
        if (json_validate((string) $str)) {
            return true;
        }

        if (!unserialize((string) $str, ['allowed_classes' => false])) {
            return false;
        }

        return true;
    }
}
