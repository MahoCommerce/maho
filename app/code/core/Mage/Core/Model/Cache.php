<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * The options of the cache, from the <global><cache> node of local.xml, with these keys. The cache ignores the
 * other keys.
 * - id_prefix, prefix: the text before each cache ID and each tag. id_prefix wins over prefix.
 * - backend: file or redis
 * - backend_options: the options of the backend adapter, such as the Redis server
 * - lifetime: the default lifetime in seconds
 * @phpstan-type CacheOptions array{
 *     cache_dir?: string,
 *     id_prefix?: string,
 *     prefix?: string,
 *     backend?: string,
 *     backend_options?: array<string, string>|string,
 *     lifetime?: string,
 *     ...<string, string|array<int|string, mixed>>
 * }
 */
class Mage_Core_Model_Cache
{
    /**
     * Cache settings
     */
    public const int DEFAULT_LIFETIME  = 7200;
    public const string OPTIONS_CACHE_ID  = 'core_cache_options';
    public const string INVALIDATED_TYPES = 'core_cache_invalidate';
    public const string XML_PATH_TYPES    = 'global/cache/types';

    protected string $_idPrefix    = '';

    /**
     * Cache frontend API
     * @phpstan-ignore property.internalClass
     */
    protected \Symfony\Component\Cache\Adapter\AbstractTagAwareAdapter $cacheAdapter;

    protected string $defaultAdapter = 'file';
    /** @var array<string, string> */
    protected array $defaultAdapterOptions = [];
    /** @var array<string, bool>|null */
    protected ?array $allowedCacheOptions = null;

    /**
     * Class constructor. Initialize cache instance based on options
     *
     * @param CacheOptions $options
     */
    public function __construct(array $options = [])
    {
        $this->defaultAdapterOptions['cache_dir'] = $options['cache_dir'] ?? Mage::getBaseDir('cache');

        // Initialize id prefix
        $this->_idPrefix = $options['id_prefix'] ?? '';
        if (!$this->_idPrefix && isset($options['prefix'])) {
            $this->_idPrefix = $options['prefix'];
        }
        if (empty($this->_idPrefix)) {
            $this->_idPrefix = substr(md5((string) Mage::getConfig()->getOptions()->getEtcDir()), 0, 3) . '_';
        }

        $cacheAdapterOptions = $this->getCacheAdapterOptions($options);
        $this->cacheAdapter = match ($cacheAdapterOptions['type']) {
            'redis' => new \Symfony\Component\Cache\Adapter\RedisTagAwareAdapter(
                \Symfony\Component\Cache\Adapter\RedisTagAwareAdapter::createConnection($cacheAdapterOptions['options']['dsn']),
                "maho-{$this->_idPrefix}",
                $cacheAdapterOptions['lifetime'],
                Mage::getModel('core/cache_marshaller'),
            ),
            default => new \Symfony\Component\Cache\Adapter\FilesystemTagAwareAdapter(
                "maho-{$this->_idPrefix}",
                $cacheAdapterOptions['lifetime'],
                $this->defaultAdapterOptions['cache_dir'],
                Mage::getModel('core/cache_marshaller'),
            ),
        };
    }

    /**
     * @param CacheOptions $cacheOptions
     * @return array{lifetime: int, type: string, options: array<string, string>}
     */
    protected function getCacheAdapterOptions(array $cacheOptions): array
    {
        $type = strtolower($cacheOptions['backend'] ?? $this->defaultAdapter);
        if (isset($cacheOptions['backend_options']) && is_array($cacheOptions['backend_options'])) {
            $options = $cacheOptions['backend_options'];
        } else {
            $options = [];
        }

        if (!in_array($type, ['file', 'redis'], true)) {
            throw new Exception("Supported cache backend are file/redis, $type passed.");
        }

        return [
            'lifetime' => (int) ($cacheOptions['lifetime'] ?? self::DEFAULT_LIFETIME),
            'type' => $type,
            'options' => $options,
        ];
    }

    /**
     * Prepare unified valid identifier with prefix
     */
    protected function _id(string $id): string
    {
        if ($id) {
            $id = strtoupper($id);
        }
        return $id;
    }

    /**
     * Prepare cache tags.
     *
     * @param array<int, string> $tags
     * @return array<int, string>
     */
    protected function _tags(array $tags = []): array
    {
        foreach ($tags as $key => $value) {
            $tags[$key] = $this->_id($value);
        }
        return $tags;
    }

    // @phpstan-ignore return.internalClass
    public function getCacheAdapter(): \Symfony\Component\Cache\Adapter\AbstractTagAwareAdapter
    {
        return $this->cacheAdapter;
    }

    /**
     * Load data from cache by id
     */
    public function load(string $id): mixed
    {
        \Maho\Profiler::start('cache.load', static fn(): array => ['cache.key' => $id]);
        try {
            $item = $this->getCacheAdapter()->getItem($this->_id($id)); // @phpstan-ignore method.internalClass
            return $item->isHit() ? $item->get() : false;
        } finally {
            \Maho\Profiler::stop('cache.load');
        }
    }

    /**
     * @param array<int, string> $tags
     */
    public function save(mixed $data, string $id, array $tags = [], ?int $lifeTime = null): bool
    {
        \Maho\Profiler::start('cache.save', static fn(): array => [
            'cache.key' => $id,
            'cache.tags' => implode(',', $tags),
        ]);
        try {
            $cacheItem = $this->cacheAdapter->getItem($this->_id($id)) // @phpstan-ignore method.internalClass
                ->set($data)
                ->tag($this->_tags($tags));

            if ($lifeTime) {
                $cacheItem->expiresAfter($lifeTime);
            }

            return $this->cacheAdapter->save($cacheItem); // @phpstan-ignore method.internalClass
        } finally {
            \Maho\Profiler::stop('cache.save');
        }
    }

    /**
     * Check if a key is a cache hit
     */
    public function test(string $id): bool
    {
        return $this->cacheAdapter->getItem($this->_id($id))->isHit(); // @phpstan-ignore method.internalClass
    }

    /**
     * Remove cached data by identifier
     */
    public function remove(string $id): bool
    {
        \Maho\Profiler::start('cache.remove', static fn(): array => ['cache.key' => $id]);
        try {
            return $this->cacheAdapter->deleteItem($this->_id($id)); // @phpstan-ignore method.internalClass
        } finally {
            \Maho\Profiler::stop('cache.remove');
        }
    }

    /**
     * Clean cached data by specific tag
     *
     * @param array<int, string>|string $tags
     */
    public function clean(array|string $tags = []): bool
    {
        \Maho\Profiler::start('cache.clean');
        try {
            $args = func_get_args();
            if (count($args) > 1 && is_array($args[1])) {
                $tags = $args[1];
            }

            if (!empty($tags) && !is_array($tags)) {
                $tags = [$tags];
            }

            if (is_array($tags) && count($tags) > 0) {
                return $this->cacheAdapter->invalidateTags($this->_tags($tags)); // @phpstan-ignore method.internalClass
            }
            return $this->flush();
        } finally {
            \Maho\Profiler::stop('cache.clean');
        }
    }

    public function prune(): bool
    {
        if ($this->cacheAdapter instanceof \Symfony\Component\Cache\PruneableInterface) {
            return $this->cacheAdapter->prune();
        }
        return true;
    }

    public function flush(): bool
    {
        \Maho\Profiler::start('cache.flush');
        try {
            return $this->cacheAdapter->clear(); // @phpstan-ignore method.internalClass
        } finally {
            \Maho\Profiler::stop('cache.flush');
        }
    }

    /**
     * Get cache resource model
     */
    protected function _getResource(): Mage_Core_Model_Resource_Cache
    {
        return Mage::getResourceSingleton('core/cache');
    }

    /**
     * Initialize cache types options
     */
    protected function _initOptions(): static
    {
        $options = $this->load(self::OPTIONS_CACHE_ID);
        if ($options === false) {
            $options = $this->_getResource()->getAllOptions();
            if (is_array($options)) {
                $this->save($options, self::OPTIONS_CACHE_ID);
                // Another request can change the options after the read above, so the cached copy can be old
                if ($this->_getResource()->getAllOptions() !== $options) {
                    $this->remove(self::OPTIONS_CACHE_ID);
                }
            } else {
                $options = [];
            }
        }
        $this->allowedCacheOptions = array_map(boolval(...), $options);

        if (Mage::getConfig()->getOptions()->getData('global_ban_use_cache')) {
            foreach ($this->allowedCacheOptions as $key => $val) {
                $this->allowedCacheOptions[$key] = false;
            }
        }

        return $this;
    }

    /**
     * Save the state of the cache types in $options. The other cache types keep their state.
     *
     * @param array<string, int> $options the state by type code: 1 when the cache type is enabled, 0 when not
     */
    public function saveOptions(array $options): self
    {
        $this->_getResource()->saveAllOptions($options);
        // After the write, because a request that runs during the write caches the old options again
        $this->remove(self::OPTIONS_CACHE_ID);
        return $this;
    }

    /**
     * Check if cache can be used for specific data type
     */
    public function canUse(string $typeCode): bool
    {
        if (is_null($this->allowedCacheOptions)) {
            $this->_initOptions();
        }

        return $this->allowedCacheOptions[$typeCode] ?? false;
    }

    /**
     * Disable cache usage for specific data type
     */
    public function banUse(string $typeCode): static
    {
        $this->allowedCacheOptions[$typeCode] = false;
        return $this;
    }

    /**
     * Enable cache usage for specific data type
     */
    public function unbanUse(string $typeCode): static
    {
        $this->allowedCacheOptions[$typeCode] = true;
        return $this;
    }

    /**
     * Run $callback with the cache type $typeCode off, so that the callback neither reads nor
     * writes that type. After the callback, the type gets back its earlier state.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function runWithout(string $typeCode, callable $callback): mixed
    {
        $allowed = $this->canUse($typeCode);
        $this->banUse($typeCode);
        try {
            return $callback();
        } finally {
            if ($allowed) {
                $this->unbanUse($typeCode);
            }
        }
    }

    /**
     * Get cache tags by cache type from configuration
     *
     * @return list<string>
     */
    public function getTagsByType(string $type): array
    {
        $tagsConfig = Mage::getConfig()->getNode(self::XML_PATH_TYPES . '/' . $type . '/tags');
        return $tagsConfig ? explode(',', (string) $tagsConfig) : [];
    }

    /**
     * Get information about all declared cache types
     *
     * @return array<string, \Maho\DataObject>
     */
    public function getTypes(): array
    {
        $types = [];
        $config = Mage::getConfig()->getNode(self::XML_PATH_TYPES);
        if ($config) {
            foreach ($config->children() as $type => $node) {
                $types[$type] = new \Maho\DataObject([
                    'id'            => $type,
                    'cache_type'    => Mage::helper('core')->__((string) $node->label),
                    'description'   => Mage::helper('core')->__((string) $node->description),
                    'tags'          => strtoupper((string) $node->tags),
                    'status'        => (int) $this->canUse($type),
                ]);
            }
        }
        return $types;
    }

    /**
     * Get invalidate types codes
     *
     * @return array<string, int>
     */
    protected function _getInvalidatedTypes(): array
    {
        $types = $this->load(self::INVALIDATED_TYPES);
        if (!$types) {
            $types = [];
        }
        return $types;
    }

    /**
     * Save invalidated cache types
     *
     * @param array<string, int> $types
     */
    protected function _saveInvalidatedTypes(array $types): static
    {
        $this->save($types, self::INVALIDATED_TYPES);
        return $this;
    }

    /**
     * Get array of all invalidated cache types
     *
     * @return array<string, \Maho\DataObject>
     */
    public function getInvalidatedTypes(): array
    {
        $invalidatedTypes = [];
        $types = $this->_getInvalidatedTypes();
        if ($types !== []) {
            $allTypes = $this->getTypes();
            foreach (array_keys($types) as $type) {
                if (isset($allTypes[$type]) && $this->canUse($type)) {
                    $invalidatedTypes[$type] = $allTypes[$type];
                }
            }
        }
        return $invalidatedTypes;
    }

    /**
     * Mark specific cache type as invalidated
     */
    public function invalidateType(string $typeCode): static
    {
        $types = $this->_getInvalidatedTypes();
        $types[$typeCode] = 1;
        $this->_saveInvalidatedTypes($types);
        return $this;
    }

    /**
     * Clean cached data for specific cache type
     */
    public function cleanType(string $typeCode): static
    {
        $this->clean($this->getTagsByType($typeCode));

        $types = $this->_getInvalidatedTypes();
        unset($types[$typeCode]);
        $this->_saveInvalidatedTypes($types);
        return $this;
    }
}
