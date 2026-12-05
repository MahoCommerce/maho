<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

/**
 * The data that the search index keeps for a product: the values of each attribute by attribute code. A value
 * is one value, or the values of the product and of its children by product ID.
 * @phpstan-type ProductIndex array<string, scalar|null|array<int, scalar|null>>
 */
class Mage_CatalogSearch_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Query variable name
     */
    public const string QUERY_VAR_NAME = 'q';

    /**
     * Maximum query length
     */
    public const int MAX_QUERY_LEN  = 200;

    #[\Override]
    protected $_moduleName = 'Mage_CatalogSearch';

    /**
     * Query object
     *
     * @var Mage_CatalogSearch_Model_Query|null
     */
    protected $_query;

    /**
     * Query string
     *
     * @var string|null
     */
    protected $_queryText;

    /**
     * Note messages
     *
     * @var list<string>
     */
    protected array $_messages = [];

    /**
     * Is a maximum length cut
     *
     * @var bool
     */
    protected $_isMaxLength = false;

    /**
     * Memoized rate limiter verdict, so one request records one hit
     */
    protected ?bool $_canLogQuery = null;

    protected ?Mage_CatalogSearch_Model_Resource_Fulltext_Engine $_engine = null;

    /**
     * Retrieve search query parameter name
     *
     * @return string
     */
    public function getQueryParamName()
    {
        return self::QUERY_VAR_NAME;
    }

    /**
     * Retrieve query model object
     *
     * @return Mage_CatalogSearch_Model_Query
     */
    public function getQuery()
    {
        if (!$this->_query) {
            $this->_query = Mage::getModel('catalogsearch/query')
                ->loadByQuery($this->getQueryText());
            if (!$this->_query->getId()) {
                $this->_query->setQueryText($this->getQueryText());
            }
        }
        return $this->_query;
    }

    /**
     * True when this client may still write search analytics.
     *
     * The budget is on the client, not on the term: a blocked client still gets its
     * results, only the `catalogsearch_query` row and its popularity count are skipped.
     * A limit of 0 disables the limiter.
     */
    public function canLogQuery(): bool
    {
        if ($this->_canLogQuery === null) {
            $limit = (int) Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_LOG_RATE_LIMIT);
            $this->_canLogQuery = Mage::helper('core')
                ->rateLimiter('catalogsearch_query', $limit, Mage_CatalogSearch_Model_Query::LOG_RATE_LIMIT_WINDOW)
                ->attempt();
        }
        return $this->_canLogQuery;
    }

    /**
     * Is a minimum query length
     *
     * @return bool
     */
    public function isMinQueryLength()
    {
        $minQueryLength = $this->getMinQueryLength();
        $thisQueryLength = Mage::helper('core/string')->strlen($this->getQueryText());
        return !$thisQueryLength || $minQueryLength !== '' && $thisQueryLength < $minQueryLength;
    }

    /**
     * Retrieve search query text
     *
     * @return string
     */
    public function getQueryText()
    {
        $this->_queryText ??= $this->_cleanQueryText($this->_getRequest()->getParam($this->getQueryParamName()));
        return $this->_queryText;
    }

    /**
     * Search for $text, and not for the text of the request. A caller without a search request, such as the API,
     * gives its text here.
     */
    public function setQueryText(string $text): static
    {
        $this->_query = null;
        $this->_isMaxLength = false;
        $this->_queryText = $this->_cleanQueryText($text);
        return $this;
    }

    /**
     * Return the text $text without the characters that a search cannot use, and not longer than the maximum
     * length.
     */
    protected function _cleanQueryText(mixed $text): string
    {
        if ($text === null || is_array($text)) {
            return '';
        }
        /** @var Mage_Core_Helper_String $stringHelper */
        $stringHelper = Mage::helper('core/string');
        $text = $stringHelper->cleanString(trim((string) $text));

        // No search needs 4-byte characters such as emoji. Before ./maho migrate, the
        // utf8mb3 query column also refuses them, and the failed insert shows an error page.
        $stripped = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $text);
        if ($stripped !== null) {
            $text = trim($stripped);
        }

        $maxQueryLength = $this->getMaxQueryLength();
        if ($maxQueryLength !== '' && $stringHelper->strlen($text) > $maxQueryLength) {
            $text = $stringHelper->substr($text, 0, $maxQueryLength);
            $this->_isMaxLength = true;
        }
        return $text;
    }

    /**
     * Retrieve HTML escaped search query
     *
     * @return string
     */
    public function getEscapedQueryText()
    {
        return $this->escapeHtml($this->getQueryText());
    }

    /**
     * Retrieve suggest collection for query
     *
     * @return Mage_CatalogSearch_Model_Resource_Query_Collection
     */
    public function getSuggestCollection()
    {
        return $this->getQuery()->getSuggestCollection();
    }

    /**
     * Retrieve result page url and set "secure" param to avoid confirm
     * message when we submit form from secure page to unsecure
     *
     * @param   string $query
     * @return  string
     */
    public function getResultUrl($query = null)
    {
        return $this->_getUrl('catalogsearch/result', [
            '_query' => [self::QUERY_VAR_NAME => $query],
            '_secure' => $this->_getApp()->getFrontController()->getRequest()->isSecure(),
        ]);
    }

    /**
     * Retrieve suggest url
     *
     * @return string
     */
    public function getSuggestUrl()
    {
        return $this->_getUrl('catalogsearch/ajax/suggest', [
            '_secure' => Mage::app()->isCurrentlySecure(),
        ]);
    }

    /**
     * Get App
     *
     * @return Mage_Core_Model_App
     */
    protected function _getApp()
    {
        return Mage::app();
    }

    /**
     * Retrieve advanced search URL
     *
     * @return string
     */
    public function getAdvancedSearchUrl()
    {
        return $this->_getUrl('catalogsearch/advanced');
    }

    /**
     * Retrieve minimum query length
     *
     * @param mixed $store
     * @return int|string
     */
    public function getMinQueryLength($store = null)
    {
        return Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_MIN_QUERY_LENGTH, $store);
    }

    /**
     * Retrieve maximum query length
     *
     * @param mixed $store
     * @return int|string
     */
    public function getMaxQueryLength($store = null)
    {
        return Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_MAX_QUERY_LENGTH, $store);
    }

    /**
     * Retrieve maximum query words count for like search
     *
     * @param mixed $store
     * @return int
     */
    public function getMaxQueryWords($store = null)
    {
        return Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_MAX_QUERY_WORDS, $store);
    }

    /**
     * Add Note message
     *
     * @param string $message
     * @return $this
     */
    public function addNoteMessage($message)
    {
        $this->_messages[] = $message;
        return $this;
    }

    /**
     * Set Note messages
     *
     * @param list<string> $messages
     */
    public function setNoteMessages(array $messages): static
    {
        $this->_messages = $messages;
        return $this;
    }

    /**
     * Retrieve Current Note messages
     *
     * @return list<string>
     */
    public function getNoteMessages(): array
    {
        return $this->_messages;
    }

    /**
     * Check query of a warnings
     *
     * @param mixed $store
     */
    public function checkNotes($store = null): void
    {
        if ($this->_isMaxLength) {
            $this->addNoteMessage($this->__('Maximum Search query length is %s. Your query was cut.', $this->getMaxQueryLength()));
        }

        /** @var Mage_Core_Helper_String $stringHelper */
        $stringHelper = Mage::helper('core/string');

        $searchType = Mage::getStoreConfig(Mage_CatalogSearch_Model_Fulltext::XML_PATH_CATALOG_SEARCH_TYPE);
        if ($searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_COMBINE
            || $searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_LIKE
        ) {
            $minWordLength = (int) $this->getMinQueryLength();
            $wordsFull = array_filter(
                $stringHelper->splitWords($this->getQueryText(), true),
                fn($word) => mb_strlen($word) >= $minWordLength,
            );
            $wordsLike = array_slice($wordsFull, 0, (int) $this->getMaxQueryWords() ?: null);
            if (count($wordsFull) > count($wordsLike)) {
                $wordsCut = array_map($this->escapeHtml(...), array_diff($wordsFull, $wordsLike));
                $this->addNoteMessage(
                    $this->__('Maximum words count is %1$s. In your search query was cut next part: %2$s.', $this->getMaxQueryWords(), implode(' ', $wordsCut)),
                );
            }
        }
    }

    /**
     * Join index array to string by separator
     * Support 2 level array gluing
     *
     * @param ProductIndex $index
     */
    public function prepareIndexdata(array $index, string $separator = ' '): string
    {
        $_index = [];
        foreach ($index as $value) {
            if (!is_array($value)) {
                $_index[] = $value;
            } else {
                $_index = array_merge($_index, $value);
            }
        }
        return implode($separator, $_index);
    }

    public function getEngine(): Mage_CatalogSearch_Model_Resource_Fulltext_Engine
    {
        if (!$this->_engine) {
            $engine = Mage::getStoreConfig('catalog/search/engine');

            /**
             * This needed if there already was saved in configuration some none-default engine
             * and module of that engine was disabled after that.
             * Problem is in this engine in database configuration still set.
             */
            if ($engine && Mage::getConfig()->getResourceModelClassName($engine)) {
                $model = Mage::getResourceSingleton($engine);
                if ($model instanceof Mage_CatalogSearch_Model_Resource_Fulltext_Engine && $model->test()) {
                    $this->_engine = $model;
                }
            }
            if (!$this->_engine) {
                $this->_engine = Mage::getResourceSingleton('catalogsearch/fulltext_engine');
            }
        }

        return $this->_engine;
    }

    public function isAdvancedSearchEnabled(): bool
    {
        return Mage::getStoreConfigFlag('catalog/advanced_search/enabled');
    }
}
