<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

namespace Maho\Data;

use Maho\Data\Tree\Node;
use Maho\Data\Tree\Node\Collection as NodeCollection;

class Tree
{
    /**
     * Nodes collection
     */
    protected ?NodeCollection $_nodes = null;

    public function __construct()
    {
        $this->_nodes = new NodeCollection($this);
    }

    public function getTree(): static
    {
        return $this;
    }

    /**
     * @param Node $parentNode
     * @param int $recursionLevel
     */
    public function load(?Node $parentNode = null, ?int $recursionLevel = 0): static
    {
        return $this;
    }

    public function loadNode(int $nodeId): ?Node
    {
        return null;
    }

    /**
     * @param array<string, mixed>|Node $data
     * @param Node $prevNode
     */
    public function appendChild(array|Node $data, Node $parentNode, ?Node $prevNode = null): Node
    {
        if (is_array($data)) {
            return $this->addNode(
                new Node($data, $parentNode->getIdField(), $this),
                $parentNode,
            );
        }
        return $this->addNode($data, $parentNode);
    }

    /**
     * @param Node $parent
     */
    public function addNode(Node $node, ?Node $parent = null): Node
    {
        $this->_nodes->add($node);
        $node->setParent($parent);
        if (!is_null($parent)) {
            $parent->addChild($node);
        }
        return $node;
    }

    public function moveNodeTo(\Maho\Data\Tree\Node $node, \Maho\Data\Tree\Node $parentNode, ?\Maho\Data\Tree\Node $prevNode = null): void {}

    public function copyNodeTo(\Maho\Data\Tree\Node $node, \Maho\Data\Tree\Node $parentNode, ?\Maho\Data\Tree\Node $prevNode = null): void {}

    public function removeNode(Node $node): static
    {
        $this->_nodes->delete($node);
        if ($node->getParent()) {
            $node->getParent()->removeChild($node);
        }
        unset($node);
        return $this;
    }

    public function createNode(\Maho\Data\Tree\Node $parentNode, ?\Maho\Data\Tree\Node $prevNode = null): void {}

    public function getChild(\Maho\Data\Tree\Node $node): void {}

    /**
     * @return list<mixed>
     */
    public function getChildren(\Maho\Data\Tree\Node $node): array
    {
        return [];
    }

    /**
     * @return NodeCollection
     */
    public function getNodes(): ?NodeCollection
    {
        return $this->_nodes;
    }

    /**
     * Retrieve ids of all nodes in the tree
     *
     * @return list<string>
     */
    public function getAllIds(): array
    {
        $ids = [];
        foreach ($this->getNodes() as $node) {
            $ids[] = $node->getId();
        }
        return $ids;
    }

    /**
     * @param int $nodeId
     */
    public function getNodeById(int|string|null $nodeId): ?Node
    {
        return $this->_nodes->searchById($nodeId);
    }

    /**
     * @param Node $node
     * @return list<Node>
     */
    public function getPath(float|int|Node|string|null $node): array
    {
        if ($node instanceof Node) {
        } elseif (is_numeric($node)) {
            if ($_node = $this->getNodeById($node)) {
                return $_node->getPath();
            }
        }
        return [];
    }
}
