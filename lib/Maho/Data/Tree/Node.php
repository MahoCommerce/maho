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
     *
     * @var Node
     */
    protected $_parent;

    /**
     * Main tree object
     *
     * @var Tree
     */
    protected $_tree;

    /**
     * Child nodes
     *
     * @var NodeCollection
     */
    protected $_childNodes;

    /**
     * Node ID field name
     *
     * @var string
     */
    protected $_idField;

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
    public function getId()
    {
        return $this->getData($this->getIdField());
    }

    /**
     * Set node id field name
     *
     * @param   string $idField
     * @return  $this
     */
    public function setIdField($idField): static
    {
        $this->_idField = $idField;
        return $this;
    }

    /**
     * Retrieve node id field name
     *
     * @return string
     */
    public function getIdField()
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
    public function getTree()
    {
        return $this->_tree;
    }

    /**
     * Set node parent
     *
     * @param   Node $parent
     */
    public function setParent($parent): static
    {
        $this->_parent = $parent;
        return $this;
    }

    /**
     * Retrieve node parent
     *
     * @return Node
     */
    public function getParent()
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
    public function setLevel($level): static
    {
        $this->setData('level', $level);
        return $this;
    }

    /**
     * @param int $path
     * @return $this
     */
    public function setPathId($path): static
    {
        $this->setData('path_id', $path);
        return $this;
    }

    /**
     * @param Node $node
     * @todo LTS implement
     */
    public function isChildOf($node): void {}

    /**
     * Load node children
     *
     * @param   int  $recursionLevel
     */
    public function loadChildren($recursionLevel = 0): static
    {
        $this->_tree->load($this, $recursionLevel);
        return $this;
    }

    /**
     * Retrieve node children collection
     *
     * @return NodeCollection
     */
    public function getChildren()
    {
        return $this->_childNodes;
    }

    /**
     * @param array<array-key, Node> $nodes
     * @return array<array-key, Node>
     */
    public function getAllChildNodes(&$nodes = []): array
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
    public function getLastChild()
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
     * @param Node|null $prevNode
     * @return $this
     */
    public function appendChild($prevNode = null): static
    {
        $this->_tree->appendChild($this, $prevNode);
        return $this;
    }

    /**
     * @param Node $parentNode
     * @param Node|null $prevNode
     * @return $this
     */
    public function moveTo($parentNode, $prevNode = null): static
    {
        $this->_tree->moveNodeTo($this, $parentNode, $prevNode);
        return $this;
    }

    /**
     * @param Node $parentNode
     * @param Node|null $prevNode
     * @return $this
     */
    public function copyTo($parentNode, $prevNode = null): static
    {
        $this->_tree->copyNodeTo($this, $parentNode, $prevNode);
        return $this;
    }

    /**
     * @param Node $childNode
     * @return $this
     */
    public function removeChild($childNode): static
    {
        $this->_childNodes->delete($childNode);
        return $this;
    }

    /**
     * @param list<Node> $prevNodes
     * @return list<Node>
     */
    public function getPath(&$prevNodes = []): array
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
    public function getIsActive()
    {
        return $this->_getData('is_active');
    }

    /**
     * @return string
     */
    public function getName()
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
