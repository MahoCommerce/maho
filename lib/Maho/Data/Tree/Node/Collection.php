<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

namespace Maho\Data\Tree\Node;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use Maho\Data\Tree;
use Maho\Data\Tree\Node;

/**
 * @implements ArrayAccess<array-key, Node>
 * @implements IteratorAggregate<array-key, Node>
 */
class Collection implements ArrayAccess, IteratorAggregate, Countable
{
    /**
     * @var Node[]
     */
    private array $_nodes;

    private Tree|Node $_container;

    public function __construct(Tree|Node $container)
    {
        $this->_nodes = [];
        $this->_container = $container;
    }

    /**
     * @return Node[]
     */
    public function getNodes(): array
    {
        return $this->_nodes;
    }

    /**
     * Implementation of IteratorAggregate::getIterator()
     */
    #[\Override]
    public function getIterator(): \Traversable
    {
        return new ArrayIterator($this->_nodes);
    }

    /**
     * Implementation of ArrayAccess:offsetSet()
     *
     * @param array-key|null $key
     * @param Node $value
     */
    #[\Override]
    public function offsetSet(mixed $key, mixed $value): void
    {
        if ($key === null) {
            $this->_nodes[] = $value;
        } else {
            $this->_nodes[$key] = $value;
        }
    }

    /**
     * Implementation of ArrayAccess:offsetGet()
     * @param array-key $key
     */
    #[\Override]
    public function offsetGet(mixed $key): ?Node
    {
        return $this->_nodes[$key] ?? null;
    }

    /**
     * Implementation of ArrayAccess:offsetUnset()
     * @param array-key $key
     */
    #[\Override]
    public function offsetUnset(mixed $key): void
    {
        unset($this->_nodes[$key]);
    }

    /**
     * Implementation of ArrayAccess:offsetExists()
     * @param array-key $key
     */
    #[\Override]
    public function offsetExists(mixed $key): bool
    {
        return isset($this->_nodes[$key]);
    }

    /**
     * Adds a node to this collection
     */
    public function add(Node $node): Node
    {
        // Set the Tree for the node
        if ($this->_container->getTree() instanceof Tree) {
            $node->setTree($this->_container->getTree());
        }

        $this->_nodes[$node->getId()] = $node;

        return $node;
    }

    /**
     * @param Node $node
     * @return $this
     */
    public function delete($node): static
    {
        $id = $node->getId();
        if (isset($this->_nodes[$id])) {
            unset($this->_nodes[$id]);
        }
        return $this;
    }

    /**
     * Implementation of Countable:count()
     */
    #[\Override]
    public function count(): int
    {
        return count($this->_nodes);
    }

    /**
     * @return Node|null
     */
    public function lastNode()
    {
        return empty($this->_nodes) ? null : $this->_nodes[count($this->_nodes) - 1];
    }

    /**
     * @return Node|null
     */
    public function searchById(int|string|null $nodeId)
    {
        return $this->_nodes[$nodeId] ?? null;
    }
}
