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
    protected ?string $_moduleName = 'Mage_CatalogSearch';

    /**
     * Query object
     */
    protected ?Mage_CatalogSearch_Model_Query $_query = null;

    /**
     * Query string
     */
    protected ?string $_queryText = null;

    /**
     * Note messages
     *
     * @var list<string>
     */
    protected array $_messages = [];

    /**
     * Is a maximum length cut
     */
    protected bool $_isMaxLength = false;

    /**
     * Memoized rate limiter verdict, so one request records one hit
     */
    protected ?bool $_canLogQuery = null;

    protected ?Mage_CatalogSearch_Model_Resource_Fulltext_Engine $_engine = null;

    /**
     * Retrieve search query parameter name
     */
    public function getQueryParamName(): string
    {
        return self::QUERY_VAR_NAME;
    }

    /**
     * Retrieve query model object
     */
    public function getQuery(): Mage_CatalogSearch_Model_Query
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
     */
    public function isMinQueryLength(): bool
    {
        $minQueryLength = $this->getMinQueryLength();
        $thisQueryLength = Mage::helper('core/string')->strlen($this->getQueryText());
        return !$thisQueryLength || $minQueryLength !== null && $thisQueryLength < $minQueryLength;
    }

    /**
     * Retrieve search query text
     */
    public function getQueryText(): string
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
     * length. A request parameter can be an array: the result is then an empty string.
     *
     * @param array<mixed>|string|null $text
     */
    protected function _cleanQueryText(array|string|null $text): string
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
        if ($maxQueryLength !== null && $stringHelper->strlen($text) > $maxQueryLength) {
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
    public function getEscapedQueryText(): ?string
    {
        return $this->escapeHtml($this->getQueryText());
    }

    /**
     * Retrieve suggest collection for query
     */
    public function getSuggestCollection(): Mage_CatalogSearch_Model_Resource_Query_Collection
    {
        return $this->getQuery()->getSuggestCollection();
    }

    /**
     * Retrieve result page url and set "secure" param to avoid confirm
     * message when we submit form from secure page to unsecure
     */
    public function getResultUrl(?string $query = null): string
    {
        return $this->_getUrl('catalogsearch/result', [
            '_query' => [self::QUERY_VAR_NAME => $query],
            '_secure' => $this->_getApp()->getFrontController()->getRequest()->isSecure(),
        ]);
    }

    /**
     * Retrieve suggest url
     */
    public function getSuggestUrl(): string
    {
        return $this->_getUrl('catalogsearch/ajax/suggest', [
            '_secure' => Mage::app()->isCurrentlySecure(),
        ]);
    }

    /**
     * Get App
     */
    protected function _getApp(): \Mage_Core_Model_App
    {
        return Mage::app();
    }

    /**
     * Retrieve advanced search URL
     */
    public function getAdvancedSearchUrl(): string
    {
        return $this->_getUrl('catalogsearch/advanced');
    }

    /**
     * Retrieve minimum query length, or null when the configuration sets none
     */
    public function getMinQueryLength(Mage_Core_Model_Store|int|string|null $store = null): ?int
    {
        $value = Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_MIN_QUERY_LENGTH, $store);
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Retrieve maximum query length, or null when the configuration sets none
     */
    public function getMaxQueryLength(Mage_Core_Model_Store|int|string|null $store = null): ?int
    {
        $value = Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_MAX_QUERY_LENGTH, $store);
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Retrieve maximum query words count for like search, or null when the configuration sets none
     */
    public function getMaxQueryWords(Mage_Core_Model_Store|int|string|null $store = null): ?int
    {
        $value = Mage::getStoreConfig(Mage_CatalogSearch_Model_Query::XML_PATH_MAX_QUERY_WORDS, $store);
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * Add Note message
     *
     * @return $this
     */
    public function addNoteMessage(string $message): static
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
     */
    public function checkNotes(Mage_Core_Model_Store|int|string|null $store = null): void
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
                fn(string $word): bool => mb_strlen($word) >= $minWordLength,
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
