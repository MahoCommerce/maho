<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Tree;

use Maho\Data\Tree;
use Maho\Data\Tree\Node\Collection as NodeCollection;
use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Expr;
use Maho\Db\Select;

/**
 * Data DB tree
 *
 * Data model:
 * id  |  path  |  order
 */
class Dbp extends Tree
{
    public const string ID_FIELD      = 'id';
    public const string PATH_FIELD    = 'path';
    public const string ORDER_FIELD   = 'order';
    public const string LEVEL_FIELD   = 'level';

    /**
     * DB connection
     */
    protected ?AdapterInterface $_conn = null;

    /**
     * Data table name
     */
    protected ?string $_table = null;

    protected bool $_loaded = false;

    /**
     * SQL select object
     */
    protected ?Select $_select = null;

    /**
     * Tree ctructure field names
     */
    protected ?string $_idField = null;
    protected ?string $_pathField = null;
    protected ?string $_orderField = null;
    protected ?string $_levelField = null;

    /**
     * Db tree constructor
     *
     * $fields = array(
     *      self::ID_FIELD       => string,
     *      self::PATH_FIELD     => string,
     *      self::ORDER_FIELD    => string
     *      self::LEVEL_FIELD    => string
     * )
     *
     * @param array<string, string> $fields
     */
    public function __construct(AdapterInterface|false $connection, string $table, array $fields)
    {
        parent::__construct();

        if (!$connection) {
            throw new \Exception('Wrong "$connection" parameter');
        }

        $this->_conn    = $connection;
        $this->_table   = $table;

        if (!isset($fields[self::ID_FIELD])
            || !isset($fields[self::PATH_FIELD])
            || !isset($fields[self::LEVEL_FIELD])
            || !isset($fields[self::ORDER_FIELD])
        ) {
            throw new \Exception('"$fields" tree configuration array');
        }

        $this->_idField     = $fields[self::ID_FIELD];
        $this->_pathField   = $fields[self::PATH_FIELD];
        $this->_orderField  = $fields[self::ORDER_FIELD];
        $this->_levelField  = $fields[self::LEVEL_FIELD];

        $select = $this->_conn->select();
        $this->_select = $select;
        $this->_select->from($this->_table);
    }

    public function getDbSelect(): ?Select
    {
        return $this->_select;
    }

    public function setDbSelect(\Maho\Db\Select $select): void
    {
        $this->_select = $select;
    }

    /**
     * Load tree
     */
    #[\Override]
    public function load(?\Maho\Data\Tree\Node $parentNode = null, ?int $recursionLevel = 0): static
    {
        if (!$this->_loaded) {
            $startLevel = 1;
            $parentPath = '';

            if ($parentNode instanceof Node) {
                $parentPath = (string) $parentNode->getData($this->_pathField);
                $startLevel = $parentNode->getData($this->_levelField);
            }

            $select = clone $this->_select;

            $select->order($this->_table . '.' . $this->_orderField . ' ASC');
            if ($parentPath) {
                $pathField = $this->_conn->quoteIdentifier([$this->_table, $this->_pathField]);
                $select->where("{$pathField} LIKE ?", "{$parentPath}/%");
            }
            if ($recursionLevel != 0) {
                $levelField = $this->_conn->quoteIdentifier([$this->_table, $this->_levelField]);
                $select->where("{$levelField} <= ?", $startLevel + $recursionLevel);
            }

            $arrNodes = $this->_conn->fetchAll($select);

            $childrenItems = [];

            foreach ($arrNodes as $nodeInfo) {
                $pathToParent = explode('/', (string) $nodeInfo[$this->_pathField]);
                array_pop($pathToParent);
                $pathToParent = implode('/', $pathToParent);
                $childrenItems[$pathToParent][] = $nodeInfo;
            }

            $this->addChildNodes($childrenItems, $parentPath, $parentNode);

            $this->_loaded = true;
        }

        return $this;
    }

    /**
     * @param Node|array<array-key, list<array<string, mixed>>> $children
     */
    public function addChildNodes(Node|array $children, ?string $path, ?Node $parentNode, int $level = 0): void
    {
        if (isset($children[$path])) {
            foreach ($children[$path] as $child) {
                $nodeId = $child[$this->_idField] ?? false;
                if ($parentNode && $nodeId && $node = $parentNode->getChildren()->searchById($nodeId)) {
                    $node->addData($child);
                } else {
                    $node = new Node($child, $this->_idField, $this, $parentNode);
                }

                //$node->setLevel(count(explode('/', $node->getData($this->_pathField)))-1);
                $nodeLevel = $node->getData($this->_levelField);
                $nodePath = $node->getData($this->_pathField);
                $node->setLevel($nodeLevel === null ? null : (int) $nodeLevel);
                $node->setPathId($nodePath === null ? null : (string) $nodePath);
                $this->addNode($node, $parentNode);

                if ($path) {
                    $childrenPath = explode('/', $path);
                } else {
                    $childrenPath = [];
                }
                $childrenPath[] = $node->getId();
                $childrenPath = implode('/', $childrenPath);

                $this->addChildNodes($children, $childrenPath, $node, $level + 1);
            }
        }
    }

    #[\Override]
    public function loadNode(int $nodeId): Node
    {
        $select = clone $this->_select;
        $condField = $this->_conn->quoteIdentifier([$this->_table, $this->_idField]);

        $select->where("{$condField} = ?", $nodeId);

        $node = new Node($this->_conn->fetchRow($select) ?: [], $this->_idField, $this);
        $this->addNode($node);
        return $node;
    }

    /**
     * @param list<int|string|null> $result
     * @return list<int|string|null>
     */
    #[\Override]
    public function getChildren(\Maho\Data\Tree\Node $node, bool $recursive = true, array $result = []): array
    {
        foreach ($node->getChildren() as $child) {
            if ($recursive) {
                if ($child->getChildren()) {
                    $result = $this->getChildren($child, $recursive, $result);
                }
            }
            $result[] = $child->getId();
        }
        return $result;
    }

    /**
     * Move tree node
     *
     * @todo Use adapter for generate conditions
     */
    public function move(Node|\Maho\DataObject $node, Node $newParent, ?Node $prevNode = null): void
    {
        $oldPath = $node->getData($this->_pathField);
        $newPath = $newParent->getData($this->_pathField);

        $newPath = $newPath . '/' . $node->getId();
        $oldPathLength = strlen((string) $oldPath);

        $newLevel = $newParent->getLevel() + 1;
        $levelDisposition = $newLevel - $node->getLevel();

        $data = [
            $this->_levelField => new Expr("{$this->_levelField} + '{$levelDisposition}'"),
            $this->_pathField  => new Expr("CONCAT('$newPath', RIGHT($this->_pathField, LENGTH($this->_pathField) - {$oldPathLength}))"),
        ];
        $condition = $this->_conn->quoteInto("$this->_pathField REGEXP ?", "^$oldPath(/|$)");

        $this->_conn->beginTransaction();

        $reorderData = [$this->_orderField => new Expr("$this->_orderField + 1")];
        try {
            if ($prevNode && $prevNode->getId()) {
                $reorderCondition = "{$this->_orderField} > {$prevNode->getData($this->_orderField)}";
                $position = $prevNode->getData($this->_orderField) + 1;
            } else {
                $reorderCondition = $this->_conn->quoteInto("{$this->_pathField} REGEXP ?", "^{$newParent->getData($this->_pathField)}/[0-9]+$");
                $select = $this->_conn->select()
                    ->from($this->_table, new Expr("MIN({$this->_orderField})"))
                    ->where($reorderCondition);

                $position = (int) $this->_conn->fetchOne($select);
            }
            $this->_conn->update($this->_table, $reorderData, $reorderCondition);
            $this->_conn->update($this->_table, $data, $condition);
            $this->_conn->update(
                $this->_table,
                [$this->_orderField => $position, $this->_levelField => $newLevel],
                $this->_conn->quoteInto("{$this->_idField} = ?", $node->getId()),
            );

            $this->_conn->commit();
        } catch (\Exception $e) {
            $this->_conn->rollBack();
            throw new \Exception("Can't move tree node due to error: " . $e->getMessage(), previous: $e);
        }
    }

    public function loadEnsuredNodes(\Mage_Catalog_Model_Category $category, \Maho\Data\Tree\Node $rootNode): void
    {
        $pathIds = $category->getPathIds();
        $rootNodeId = $rootNode->getId();
        $rootNodePath = (string) $rootNode->getData($this->_pathField);

        $select = clone $this->_select;
        $select->order($this->_table . '.' . $this->_orderField . ' ASC');

        if ($pathIds !== []) {
            $condition = $this->_conn->quoteInto("$this->_table.$this->_idField in (?)", $pathIds);
            $select->where($condition);
        }

        $arrNodes = $this->_conn->fetchAll($select);

        if ($arrNodes !== []) {
            $childrenItems = [];
            foreach ($arrNodes as $nodeInfo) {
                $nodeId = $nodeInfo[$this->_idField];
                if ($nodeId <= $rootNodeId) {
                    continue;
                }

                $pathToParent = explode('/', (string) $nodeInfo[$this->_pathField]);
                array_pop($pathToParent);
                $pathToParent = implode('/', $pathToParent);
                $childrenItems[$pathToParent][] = $nodeInfo;
            }

            $this->_addChildNodes($childrenItems, $rootNodePath, $rootNode, true);
        }
    }

    /**
     * @param Node|array<array-key, list<array<string, mixed>>> $children
     */
    protected function _addChildNodes(Node|array $children, ?string $path, Node $parentNode, bool $withChildren = false, int $level = 0): void
    {
        if (isset($children[$path])) {
            foreach ($children[$path] as $child) {
                $nodeId = $child[$this->_idField] ?? false;
                if ($nodeId && $node = $parentNode->getChildren()->searchById($nodeId)) {
                    $node->addData($child);
                } else {
                    $node = new Node($child, $this->_idField, $this, $parentNode);
                    $nodeLevel = $node->getData($this->_levelField);
                    $nodePath = $node->getData($this->_pathField);
                    $node->setLevel($nodeLevel === null ? null : (int) $nodeLevel);
                    $node->setPathId($nodePath === null ? null : (string) $nodePath);
                    $this->addNode($node, $parentNode);
                }

                if ($withChildren) {
                    $this->_loaded = false;
                    $node->loadChildren(1);
                    $this->_loaded = false;
                }

                if ($path) {
                    $childrenPath = explode('/', $path);
                } else {
                    $childrenPath = [];
                }
                $childrenPath[] = $node->getId();
                $childrenPath = implode('/', $childrenPath);

                $this->_addChildNodes($children, $childrenPath, $node, $withChildren, $level + 1);
            }
        }
    }
}
