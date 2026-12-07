<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

namespace Maho\DataObject;

use Maho\Exception;

/**
 * Object Cache
 *
 * Stores objects for reuse, cleanup and to avoid circular references
 */
class Cache
{
    /**
     * Singleton instance
     */
    protected static ?Cache $_instance = null;

    /**
     * Running object index for anonymous objects
     */
    protected int $_idx = 0;

    /**
     * Array of objects
     *
     * @var array<string, object>
     */
    protected array $_objects = [];

    /**
     * SPL object hashes
     *
     * @var array<int, string>
     */
    protected array $_hashes = [];

    /**
     * SPL hashes by object
     *
     * @var array<string, int>
     */
    protected array $_objectHashes = [];

    /**
     * Objects by tags for cleanup
     *
     * @var array<string, array<string, true>>
     */
    protected array $_tags = [];

    /**
     * Tags by objects
     *
     * @var array<string, array<string, true>>
     */
    protected array $_objectTags = [];

    /**
     * References to objects
     *
     * @var array<string, string>
     */
    protected array $_references = [];

    /**
     * References by object
     *
     * @var array<string, array<string, true>>
     */
    protected array $_objectReferences = [];

    /**
     * @var array<string, array<string, true>>
     */
    protected array $_referencesByObject = [];

    /**
     * Debug data such as backtrace per class
     *
     * @var array<string, list<array{file: string|null, line: int|null, function: string}>>
     */
    protected array $_debug = [];

    /**
     * Singleton factory
     */
    public static function singleton(): Cache
    {
        if (!self::$_instance) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * Load an object from registry
     *
     * @param string|object $idx
     * @param object $default
     * @return object
     */
    public function load(object|string|null $idx, ?object $default = null): mixed
    {
        if (isset($this->_references[$idx])) {
            $idx = $this->_references[$idx];
        }
        return $this->_objects[$idx] ?? $default;
    }

    /**
     * Save an object entry
     *
     * @param object $object
     * @param string $idx
     * @param array<string>|string $tags
     * @return string|false
     */
    public function save(?object $object, ?string $idx = null, array|string|null $tags = null): false|string
    {
        //Maho\Profiler::start('OBJECT_SAVE');
        if (!is_object($object)) {
            return false;
        }

        $hash = spl_object_id($object);
        if (!is_null($idx) && strpos($idx, '{')) {
            $idx = str_replace('{hash}', (string) $hash, $idx);
        }
        if (isset($this->_hashes[$hash])) {
            //throw new Exception('test');
            if (!is_null($idx)) {
                $this->_references[$idx] = $this->_hashes[$hash];
            }
            return $this->_hashes[$hash];
        }

        $idx ??= '#' . (++$this->_idx);
        if (isset($this->_objects[$idx])) {
            throw new Exception('Object already exists in registry (' . $idx . '). Old object class: ' . $this->_objects[$idx]::class . ', new object class: ' . $object::class);
        }

        $this->_objects[$idx] = $object;

        $this->_hashes[$hash] = $idx;
        $this->_objectHashes[$idx] = $hash;

        if (is_string($tags)) {
            $this->_tags[$tags][$idx] = true;
            $this->_objectTags[$idx][$tags] = true;
        } elseif (is_array($tags)) {
            foreach ($tags as $t) {
                $this->_tags[$t][$idx] = true;
                $this->_objectTags[$idx][$t] = true;
            }
        }
        //Maho\Profiler::stop('OBJECT_SAVE');

        return $idx;
    }

    /**
     * Add a reference to an object
     *
     * @param string|array<string> $refName
     */
    public function reference(string|array $refName, string $idx): bool
    {
        if (is_array($refName)) {
            foreach ($refName as $ref) {
                $this->reference($ref, $idx);
            }
            return false;
        }

        if (isset($this->_references[$refName])) {
            throw new Exception('The reference already exists: ' . $refName . '. New index: ' . $idx . ', old index: ' . $this->_references[$refName]);
        }
        $this->_references[$refName] = $idx;
        $this->_objectReferences[$idx][$refName] = true;

        return true;
    }

    /**
     * Delete an object from registry
     */
    public function delete(object|string $idx): bool
    {
        //Maho\Profiler::start("OBJECT_DELETE");
        if (is_object($idx)) {
            $idx = $this->find($idx);
            if (false === $idx) {
                //Maho\Profiler::stop("OBJECT_DELETE");
                return false;
            }
            unset($this->_objects[$idx]);
            //Maho\Profiler::stop("OBJECT_DELETE");
            return false;
        }
        if (!isset($this->_objects[$idx])) {
            //Maho\Profiler::stop("OBJECT_DELETE");
            return false;
        }

        unset($this->_objects[$idx]);

        unset($this->_hashes[$this->_objectHashes[$idx]], $this->_objectHashes[$idx]);

        if (isset($this->_objectTags[$idx])) {
            foreach ($this->_objectTags[$idx] as $t => $dummy) {
                unset($this->_tags[$t][$idx]);
            }
            unset($this->_objectTags[$idx]);
        }

        if (isset($this->_objectReferences[$idx])) {
            foreach (array_keys($this->_references) as $r) {
                unset($this->_references[$r]);
            }
            unset($this->_objectReferences[$idx]);
        }
        //Maho\Profiler::stop("OBJECT_DELETE");

        return true;
    }

    /**
     * Cleanup by class name for objects of subclasses too
     */
    public function deleteByClass(string $class): void
    {
        foreach ($this->_objects as $idx => $object) {
            if ($object instanceof $class) {
                $this->delete($idx);
            }
        }
    }

    /**
     * Cleanup objects by tags
     *
     * @param array<string>|string $tags
     */
    public function deleteByTags(array|string $tags): bool
    {
        if (is_string($tags)) {
            $tags = [$tags];
        }
        foreach ($tags as $t) {
            foreach ($this->_tags[$t] as $idx => $dummy) {
                $this->delete($idx);
            }
        }
        return true;
    }

    /**
     * Check whether object id exists in registry
     */
    public function has(string $idx): bool
    {
        return isset($this->_objects[$idx]) || isset($this->_references[$idx]);
    }

    /**
     * Find an object id
     */
    public function find(object $object): string|bool
    {
        foreach ($this->_objects as $idx => $obj) {
            if ($object === $obj) {
                return $idx;
            }
        }
        return false;
    }

    /**
     * @param array<string> $ids
     * @return array<string, object>
     */
    public function findByIds(array $ids): array
    {
        $objects = [];
        foreach ($this->_objects as $idx => $obj) {
            if (in_array($idx, $ids)) {
                $objects[$idx] = $obj;
            }
        }
        return $objects;
    }

    public function findByHash(string $hash): ?object
    {
        return isset($this->_hashes[$hash]) ? $this->_objects[$this->_hashes[$hash]] : null;
    }

    /**
     * Find objects by tags
     *
     * @param array<string>|string $tags
     * @return array<string, object>
     */
    public function findByTags(array|string $tags): array
    {
        if (is_string($tags)) {
            $tags = [$tags];
        }
        $objects = [];
        foreach ($tags as $t) {
            foreach ($this->_tags[$t] as $idx => $dummy) {
                if (isset($objects[$idx])) {
                    continue;
                }
                $objects[$idx] = $this->load($idx);
            }
        }
        return $objects;
    }

    /**
     * Find by class name for objects of subclasses too
     *
     * @return array<string, object>
     */
    public function findByClass(string $class): array
    {
        $objects = [];
        foreach ($this->_objects as $idx => $object) {
            if ($object instanceof $class) {
                $objects[$idx] = $object;
            }
        }
        return $objects;
    }

    public function debug(string $idx, ?object $object = null): void
    {
        $bt = debug_backtrace();
        $debug = [];
        foreach ($bt as $i => $step) {
            $debug[$i] = [
                'file'     => $step['file'] ?? null,
                'line'     => $step['line'] ?? null,
                'function' => $step['function'],
            ];
        }
        $this->_debug[$idx] = $debug;
    }

    /**
     * Return debug information by ids
     *
     * @param array<string>|string $ids
     * @return array<string, list<array{file: string|null, line: int|null, function: string}>>
     */
    public function debugByIds(array|string $ids): array
    {
        if (is_string($ids)) {
            $ids = [$ids];
        }
        $debug = [];
        foreach ($ids as $idx) {
            $debug[$idx] = $this->_debug[$idx];
        }
        return $debug;
    }

    /**
     * Get all objects
     *
     * @return array<string, object>
     */
    public function getAllObjects(): array
    {
        return $this->_objects;
    }

    /**
     * Get all tags
     *
     * @return array<string, array<string, true>>
     */
    public function getAllTags(): array
    {
        return $this->_tags;
    }

    /**
     * Get all tags by object
     *
     * @return array<string, array<string, true>>
     */
    public function getAllTagsByObject(): array
    {
        return $this->_objectTags;
    }

    /**
     * Get all references
     *
     * @return array<string, string>
     */
    public function getAllReferences(): array
    {
        return $this->_references;
    }

    /**
     * Get all references by object
     *
     * @return array<string, array<string, true>>
     */
    public function getAllReferencesByObject(): array
    {
        return $this->_referencesByObject;
    }
}
