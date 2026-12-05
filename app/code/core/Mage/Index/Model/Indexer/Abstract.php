<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

/**
 * Abstract index process class
 * Predefine list of methods required by indexer
 *
 * @method Mage_Index_Model_Resource_Abstract _getResource()
 */
abstract class Mage_Index_Model_Indexer_Abstract extends Mage_Core_Model_Abstract
{
    /**
     * @var array<string, list<string>>
     */
    protected $_matchedEntities = [];

    /**
     * Whether the indexer should be displayed on process/list page
     *
     * @var bool
     */
    protected $_isVisible = true;

    /**
     * Whether a partial reindex of this indexer uses the _tmp tables that all processes share
     */
    protected bool $_usesTmpTables = false;

    /**
     * Get Indexer name
     *
     * @return string
     */
    abstract public function getName();

    /**
     * Get Indexer description
     *
     * @return string
     */
    public function getDescription()
    {
        return '';
    }

    /**
     * Register indexer required data inside event object
     */
    abstract protected function _registerEvent(Mage_Index_Model_Event $event): void;

    /**
     * Process event based on event state data
     */
    abstract protected function _processEvent(Mage_Index_Model_Event $event): void;

    /**
     * Register data required by process in event object
     *
     * @return Mage_Index_Model_Indexer_Abstract
     */
    public function register(Mage_Index_Model_Event $event)
    {
        if ($this->matchEvent($event)) {
            $this->_registerEvent($event);
        }
        return $this;
    }

    /**
     * Process event
     *
     * @return  Mage_Index_Model_Indexer_Abstract
     */
    public function processEvent(Mage_Index_Model_Event $event)
    {
        if ($this->matchEvent($event)) {
            $this->_processEvent($event);
        }
        return $this;
    }

    /**
     * Check if event can be matched by process
     *
     * @return bool
     */
    public function matchEvent(Mage_Index_Model_Event $event)
    {
        $entity = $event->getEntity();
        $type   = $event->getType();
        return $this->matchEntityAndType($entity, $type);
    }

    /**
     * Check if indexer matched specific entity and action type
     *
     * @param   string $entity
     * @param   string $type
     * @return  bool
     */
    public function matchEntityAndType($entity, $type)
    {
        if (!isset($this->_matchedEntities[$entity])) {
            return false;
        }

        if (in_array($type, $this->_matchedEntities[$entity])) {
            return true;
        }

        return false;
    }

    /**
     * Rebuild all index data
     */
    public function reindexAll(): void
    {
        $this->_getResource()->reindexAll();
    }

    /**
     * Try dynamically detect and call event handler from resource model.
     * Handler name will be generated from event entity and type code
     *
     * @return  Mage_Index_Model_Indexer_Abstract
     */
    public function callEventHandler(Mage_Index_Model_Event $event)
    {
        if ($event->getEntity()) {
            $method = $this->_camelize($event->getEntity() . '_' . $event->getType());
        } else {
            $method = $this->_camelize($event->getType());
        }

        $resourceModel = $this->_getResource();
        if (method_exists($resourceModel, $method)) {
            $resourceModel->$method($event);
        }
        return $this;
    }

    /**
     * Disable resource table keys
     *
     * @return Mage_Index_Model_Indexer_Abstract
     */
    public function disableKeys()
    {
        if (empty($this->_resourceName)) {
            return $this;
        }

        $resourceModel = $this->getResource();
        if ($resourceModel instanceof Mage_Index_Model_Resource_Abstract) {
            $resourceModel->disableTableKeys();
        }

        return $this;
    }

    /**
     * Enable resource table keys
     *
     * @return Mage_Index_Model_Indexer_Abstract
     */
    public function enableKeys()
    {
        if (empty($this->_resourceName)) {
            return $this;
        }

        $resourceModel = $this->getResource();
        if ($resourceModel instanceof Mage_Index_Model_Resource_Abstract) {
            $resourceModel->enableTableKeys();
        }

        return $this;
    }

    /**
     * Whether the indexer should be displayed on process/list page
     *
     * @return bool
     */
    public function isVisible()
    {
        return $this->_isVisible;
    }

    public function usesTmpTables(): bool
    {
        return $this->_usesTmpTables;
    }

    /**
     * Whether pending events of this indexer can be reindexed together with processBatch()
     */
    public function supportsBatchEvents(): bool
    {
        return false;
    }

    /**
     * The largest number of events, and of entity ids, that one processBatch() call gets
     */
    public function getBatchSize(): int
    {
        return 500;
    }

    /**
     * Return the entity ids that $event reindexes, [] when it has no work for this indexer,
     * or null when it must be processed alone. Read only the new data of $event: its data
     * object is not stored with a pending event.
     *
     * @return array<int|string>|null
     */
    public function getBatchEntityIds(Mage_Index_Model_Event $event): ?array
    {
        return null;
    }

    /**
     * Reindex $entityIds as the events that getBatchEntityIds() accepted would do one by one
     *
     * @param list<int> $entityIds
     */
    public function processBatch(array $entityIds): void
    {
        $this->reindexEntity($entityIds);
    }

    /**
     * @param int|array<int> $entityIds
     */
    public function reindexEntity(int|array $entityIds): self
    {
        if (!is_array($entityIds)) {
            $entityIds = [$entityIds];
        }

        // Check if this indexer supports product entities at all
        if (!$this->matchEntityAndType(Mage_Catalog_Model_Product::ENTITY, Mage_Index_Model_Event::TYPE_SAVE)
            && !$this->matchEntityAndType(Mage_Catalog_Model_Product::ENTITY, Mage_Index_Model_Event::TYPE_MASS_ACTION)) {
            // This indexer doesn't handle product entities, skip silently
            return $this;
        }

        // Try resource-level reindexing first (more reliable)
        $resourceModel = $this->_getResource();

        if (method_exists($resourceModel, 'reindexProductIds')) {
            $resourceModel->reindexProductIds($entityIds);
        } elseif (method_exists($resourceModel, 'reindexEntities')) {
            $resourceModel->reindexEntities($entityIds);
        } elseif (method_exists($resourceModel, 'reindexProducts')) {
            $resourceModel->reindexProducts($entityIds);
        } elseif ($this->matchEntityAndType(Mage_Catalog_Model_Product::ENTITY, Mage_Index_Model_Event::TYPE_MASS_ACTION)) {
            // Create comprehensive mass action data object that all indexers expect
            $actionObject = new class ($entityIds) extends \Maho\DataObject {
                /**
                 * @param array<int> $productIds
                 */
                public function __construct(private array $productIds)
                {
                    parent::__construct();
                }

                /**
                 * @return array<int>
                 */
                public function getProductIds(): array
                {
                    return $this->productIds;
                }

                /**
                 * @return array{force_reindex_required: true}
                 */
                public function getAttributesData(): array
                {
                    return ['force_reindex_required' => true];
                }

                public function getWebsiteIds(): null
                {
                    return null;
                }

                public function getActionType(): null
                {
                    return null;
                }
            };

            $event = Mage::getModel('index/event')
                ->setEntity(Mage_Catalog_Model_Product::ENTITY)
                ->setType(Mage_Index_Model_Event::TYPE_MASS_ACTION)
                ->setDataObject($actionObject);

            $this->register($event);
            $this->processEvent($event);
            return $this;
        } else {
            // Final fallback: simulate individual save events
            foreach ($entityIds as $productId) {
                $product = Mage::getModel('catalog/product')->load($productId);
                if ($product->getId()) {
                    $event = Mage::getModel('index/event')
                        ->setEntity(Mage_Catalog_Model_Product::ENTITY)
                        ->setType(Mage_Index_Model_Event::TYPE_SAVE)
                        ->setDataObject($product);

                    $this->_processEvent($event);
                }
                unset($product); // Free memory immediately
            }
        }

        return $this;
    }
}
