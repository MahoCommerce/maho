<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Tree;

use Maho\Data\Tree;
use Maho\Data\Tree\Node\Collection as NodeCollection;

class Node extends \Maho\DataObject
{
    /**
     * Parent node
     */
    protected ?Node $_parent = null;

    /**
     * Main tree object
     */
    protected ?Tree $_tree = null;

    /**
     * Child nodes
     */
    protected ?NodeCollection $_childNodes = null;

    /**
     * Node ID field name
     */
    protected ?string $_idField = null;

    /**
     * Data tree node constructor
     *
     * @param array<string, mixed> $data
     * @param string $idField
     * @param Tree $tree
     * @param Node $parent
     */
    public function __construct($data, $idField, $tree, $parent = null)
    {
        parent::__construct();
        $this->setTree($tree);
        $this->setParent($parent);
        $this->setIdField($idField);
        $this->setData($data);
        $this->_childNodes = new NodeCollection($this);
    }

    /**
     * Retrieve node id
     *
     * @return int|string|null
     */
    #[\Override]
    public function getId(): mixed
    {
        return $this->getData($this->getIdField());
    }

    /**
     * Set node id field name
     *
     * @return  $this
     */
    public function setIdField(string $idField): static
    {
        $this->_idField = $idField;
        return $this;
    }

    /**
     * Retrieve node id field name
     */
    public function getIdField(): string
    {
        return $this->_idField;
    }

    /**
     * Set node tree object
     *
     * @return  $this
     */
    public function setTree(Tree $tree): static
    {
        $this->_tree = $tree;
        return $this;
    }

    /**
     * Retrieve node tree object
     *
     * @return Tree
     */
    public function getTree(): ?Tree
    {
        return $this->_tree;
    }

    /**
     * Set node parent
     *
     * @param   Node $parent
     */
    public function setParent(?Node $parent): static
    {
        $this->_parent = $parent;
        return $this;
    }

    /**
     * Retrieve node parent
     *
     * @return Node
     */
    public function getParent(): ?Node
    {
        return $this->_parent;
    }

    /**
     * Check node children
     */
    public function hasChildren(): bool
    {
        return $this->_childNodes->count() > 0;
    }

    /**
     * @param int $level
     * @return $this
     */
    public function setLevel(?int $level): static
    {
        $this->setData('level', $level);
        return $this;
    }

    /**
     * @param string|null $path The ids of the node and its parents, such as 1/2/5
     * @return $this
     */
    public function setPathId(?string $path): static
    {
        $this->setData('path_id', $path);
        return $this;
    }

    /**
     * Load node children
     */
    public function loadChildren(int $recursionLevel = 0): static
    {
        $this->_tree->load($this, $recursionLevel);
        return $this;
    }

    /**
     * Retrieve node children collection
     *
     * @return NodeCollection
     */
    public function getChildren(): ?NodeCollection
    {
        return $this->_childNodes;
    }

    /**
     * @param array<array-key, Node> $nodes
     * @return array<array-key, Node>
     */
    public function getAllChildNodes(array &$nodes = []): array
    {
        foreach ($this->_childNodes as $node) {
            $nodes[$node->getId()] = $node;
            $node->getAllChildNodes($nodes);
        }
        return $nodes;
    }

    /**
     * @return Node
     */
    public function getLastChild(): ?Node
    {
        return $this->_childNodes->lastNode();
    }

    /**
     * Add child node
     */
    public function addChild(Node $node): static
    {
        $node->setParent($this);
        $this->_childNodes->add($node);
        return $this;
    }

    /**
     * @return $this
     */
    public function appendChild(?\Maho\Data\Tree\Node $prevNode = null): static
    {
        $this->_tree->appendChild($this, $prevNode);
        return $this;
    }

    /**
     * @return $this
     */
    public function moveTo(\Maho\Data\Tree\Node $parentNode, ?\Maho\Data\Tree\Node $prevNode = null): static
    {
        $this->_tree->moveNodeTo($this, $parentNode, $prevNode);
        return $this;
    }

    /**
     * @return $this
     */
    public function copyTo(\Maho\Data\Tree\Node $parentNode, ?\Maho\Data\Tree\Node $prevNode = null): static
    {
        $this->_tree->copyNodeTo($this, $parentNode, $prevNode);
        return $this;
    }

    /**
     * @return $this
     */
    public function removeChild(\Maho\Data\Tree\Node $childNode): static
    {
        $this->_childNodes->delete($childNode);
        return $this;
    }

    /**
     * @param list<Node> $prevNodes
     * @return list<Node>
     */
    public function getPath(array &$prevNodes = []): array
    {
        if ($this->_parent) {
            $prevNodes[] = $this;
            $this->_parent->getPath($prevNodes);
        }
        return $prevNodes;
    }

    /**
     * @return bool
     */
    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return string
     */
    public function getName(): false|string|null
    {
        return $this->_getData('name');
    }

    public function setChildrenWrapClass(?string $value): static
    {
        return $this->setData('children_wrap_class', $value);
    }

    public function getClass(): ?string
    {
        $value = $this->getData('class');
        return $value === null ? null : (string) $value;
    }

    public function getIsFirst(): ?bool
    {
        $value = $this->getData('is_first');
        return $value === null ? null : (bool) $value;
    }

    public function getIsLast(): ?bool
    {
        $value = $this->getData('is_last');
        return $value === null ? null : (bool) $value;
    }

    public function getLevel(): ?int
    {
        $value = $this->getData('level');
        return $value === null ? null : (int) $value;
    }

    public function getOutermostClass(): ?string
    {
        $value = $this->getData('outermost_class');
        return $value === null ? null : (string) $value;
    }

    public function setOutermostClass(?string $value): static
    {
        return $this->setData('outermost_class', $value);
    }

    public function getPositionClass(): ?string
    {
        $value = $this->getData('position_class');
        return $value === null ? null : (string) $value;
    }

}
