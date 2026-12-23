<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * Feed Generator
 *
 * Orchestrates feed generation with streaming/batching support for large catalogs.
 * Uses the shared output engine from ProductWriterTrait for all format handling.
 *
 * Error Handling Pattern:
 * - generate(): Returns Log model with status, catches all exceptions internally
 * - Product processing: Errors are collected in Log, generation continues with remaining products
 * - File operations: Writes a local temp file, then puts it on the media mount in one step, cleans up on failure
 * - Static getGenerationStatus(): Returns array with status info, never throws
 */
class Maho_FeedManager_Model_Generator
{
    use Maho_FeedManager_Model_Generator_ProductWriterTrait;

    /** A strict filter can match few products, so a preview looks at this many pages and then stops */
    protected const int SAMPLE_MAX_PAGES = 20;
    protected const int SAMPLE_PAGE_SIZE = 50;

    protected Maho_FeedManager_Model_Feed $_feed;
    protected Maho_FeedManager_Model_Mapper $_mapper;
    protected ?Maho_FeedManager_Model_Platform_AdapterInterface $_platform = null;
    protected ?Maho_FeedManager_Model_Log $_log = null;
    protected int $_batchSize = 1000;
    /** @var list<string> */
    protected array $_errors = [];
    protected ?string $_tempPath = null;

    /**
     * Generate a feed
     *
     * @param (callable(string, Maho_FeedManager_Model_Log): void)|null $afterPublish Gets the local file of the
     *     published feed before generate() deletes it, so a remote mount is not read back. It must not throw.
     * @return Maho_FeedManager_Model_Log Generation log
     */
    public function generate(Maho_FeedManager_Model_Feed $feed, ?callable $afterPublish = null): Maho_FeedManager_Model_Log
    {
        $this->_feed = $feed;
        $this->_platform = Maho_FeedManager_Model_Platform::getAdapter($feed->getPlatform());
        $this->_batchSize = Mage::helper('feedmanager')->getBatchSize();
        $this->_mapper = Mage::getModel('feedmanager/mapper', $feed);
        $this->_configureMapperFromBuilder();
        $this->_productCount = 0;
        $this->_processedCount = 0;
        $this->_errorCount = 0;
        $this->_errors = [];

        // Check for existing running generation (race condition prevention)
        $existingLog = $this->_acquireGenerationLock(false);
        if ($existingLog) {
            return $existingLog;
        }

        try {
            $this->_checkDynamicRules();
            $this->_tempPath = Mage::helper('feedmanager')->createTempFile();
            $this->_openOutput($this->_tempPath);
            $this->_checkMeasureUnits();

            $totalProducts = $this->_getProductCollection()->getSize();
            $this->_log->setData('total_products', $totalProducts)->save();

            Mage::log(
                "FeedManager: Processing {$totalProducts} products for feed '{$feed->getName()}'",
                Mage::LOG_INFO,
            );

            $page = 1;
            while ($this->_processedCount < $totalProducts) {
                $processedBefore = $this->_processedCount;
                $this->_processOneBatch($page++);
                if ($this->_processedCount === $processedBefore) {
                    throw new RuntimeException('Generation stopped because a batch visited no products before the initial total was reached');
                }
            }

            $this->_closeOutput();

            $this->_tempPath = $this->_validateAndPublish($this->_tempPath, $this->_errors);

            // Finalize: update log, feed, and reset notifier
            $fileSize = (int) filesize($this->_tempPath);
            $this->_finalizeGenerationSuccess($this->_productCount, $fileSize, $this->_errors);

            Mage::log(
                "FeedManager: Generated feed '{$feed->getName()}' with {$this->_productCount} products",
                Mage::LOG_INFO,
            );

            if ($afterPublish !== null) {
                $afterPublish($this->_tempPath, $this->_log);
            }

        } catch (\Throwable $e) {
            $this->_errors[] = $e->getMessage();
            try {
                $this->_closeOutput();
            } catch (\Throwable $closeError) {
                $this->_errors[] = "Failed to close generation output: {$closeError->getMessage()}";
            }
            $this->_log->setStatus(Maho_FeedManager_Model_Log::STATUS_FAILED);

            Mage::logException($e);
            Mage::log(
                "FeedManager: Failed to generate feed '{$feed->getName()}': {$e->getMessage()}",
                Mage::LOG_ERROR,
            );

            // Send failure notification
            $notifier = Mage::getModel('feedmanager/notifier');
            $notifier->notify($feed, $this->_errors, 'generation');

            $this->_saveErrorsToLog($this->_errors);
            $this->_log->save();
        } finally {
            if ($this->_tempPath !== null && is_file($this->_tempPath)) {
                @unlink($this->_tempPath);
            }
            $this->_tempPath = null;
        }

        return $this->_log;
    }

    /**
     * Get current generation status for a feed
     *
     * @return array{status: string, progress: int, total: int, message: string, log_id?: int, started_at?: string, completed_at?: string|null, file_size?: int}
     */
    public static function getGenerationStatus(int $feedId): array
    {
        $log = Mage::getResourceModel('feedmanager/log_collection')
            ->addFeedFilter($feedId)
            ->setOrder('started_at', 'DESC')
            ->setPageSize(1)
            ->getFirstItem();

        if (!$log->getId()) {
            return [
                'status' => 'none',
                'progress' => 0,
                'total' => 0,
                'message' => 'No generation history',
            ];
        }

        $status = $log->getStatus();
        $progress = (int) $log->getProductCount();
        $total = (int) $log->getData('total_products') ?: $progress;

        $message = match ($status) {
            Maho_FeedManager_Model_Log::STATUS_RUNNING => "Processing products ({$progress}" . ($total ? "/{$total}" : '') . ')',
            Maho_FeedManager_Model_Log::STATUS_COMPLETED => "Completed with {$progress} products",
            Maho_FeedManager_Model_Log::STATUS_FAILED => 'Failed: ' . ($log->getErrorMessagesArray()[0] ?? 'Unknown error'),
            default => 'Unknown status',
        };

        return [
            'status' => $status,
            'progress' => $progress,
            'total' => $total,
            'message' => $message,
            'log_id' => $log->getId(),
            'started_at' => $log->getStartedAt(),
            'completed_at' => $log->getCompletedAt(),
            'file_size' => $log->getFileSize(),
        ];
    }

    /**
     * Check if a generation of the feed runs. A generation that runs for longer than
     * Maho_FeedManager_Model_Cron::HUNG_FEED_TIMEOUT_MINUTES does not count: the next generation replaces it.
     */
    public static function isGenerating(int $feedId): bool
    {
        $status = self::getGenerationStatus($feedId);

        if ($status['status'] !== Maho_FeedManager_Model_Log::STATUS_RUNNING) {
            return false;
        }

        return empty($status['started_at'])
            || time() - strtotime($status['started_at']) <= Maho_FeedManager_Model_Cron::HUNG_FEED_TIMEOUT_MINUTES * 60;
    }

    #[\Deprecated(message: 'Use Maho_FeedManager_Service_Feed::reset() instead')]
    public static function markStuckJobAsFailed(int $feedId): void
    {
        $feed = Mage::getModel('feedmanager/feed')->load($feedId);
        if ($feed->getId()) {
            Mage::getService('feedmanager/feed')->reset($feed);
        }
    }

    /**
     * Get errors from last generation
     *
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->_errors;
    }

    /**
     * Get product count from last generation
     */
    public function getProductCount(): int
    {
        return $this->_productCount;
    }

    /**
     * Generate a preview of the feed with limited products
     *
     * @param Maho_FeedManager_Model_Feed $feed Feed to preview
     * @param int $limit Number of products to include in preview
     * @return string Preview output
     */
    /**
     * The first $limit products that the generation of $feed writes, for a preview.
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getSampleProducts(Maho_FeedManager_Model_Feed $feed, int $limit): array
    {
        $this->_feed = $feed;
        $products = [];
        for ($page = 1; $page <= self::SAMPLE_MAX_PAGES; $page++) {
            $collection = $this->_getProductCollection()->setPageSize(self::SAMPLE_PAGE_SIZE)->setCurPage($page);
            // A collection repeats its last page for a page past the end
            if ($collection->getCurPage() !== $page) {
                break;
            }
            foreach ($collection as $product) {
                if (!$this->_validateProductConditions($product)) {
                    continue;
                }
                $product->setStockItem(Mage::getModel('cataloginventory/stock_item')->loadByProduct($product));
                $products[] = $product;
                if (count($products) === $limit) {
                    return $products;
                }
            }
        }

        return $products;
    }

    public function generatePreview(Maho_FeedManager_Model_Feed $feed, int $limit = 3): string
    {
        $this->_feed = $feed;
        $this->_platform = Maho_FeedManager_Model_Platform::getAdapter($feed->getPlatform());
        $this->_mapper = Mage::getModel('feedmanager/mapper', $feed);

        // Check XML preview mode
        $xmlStructure = $feed->getXmlStructure();
        $xmlTemplate = $feed->getXmlItemTemplate();
        if (!empty($xmlStructure) && $feed->getFileFormat() === 'xml') {
            return $this->_generateXmlStructurePreview($feed, $limit);
        }

        if (!empty($xmlTemplate) && $feed->getFileFormat() === 'xml') {
            return $this->_generateXmlTemplatePreview($feed, $limit);
        }

        // Use standard writer for preview
        $output = '';
        $this->_writer = $this->_createWriter($feed->getFileFormat() ?: 'xml');

        // Create temp file for preview
        $tempFile = sys_get_temp_dir() . '/feedmanager_preview_' . uniqid() . '.' . $this->_writer->getFileExtension();

        try {
            $this->_writer->open($tempFile, $this->_platform);

            // Get limited product collection
            $collection = $this->_getProductCollectionForPreview($limit);

            foreach ($collection as $product) {
                // Load stock item
                $stockItem = Mage::getModel('cataloginventory/stock_item')->loadByProduct($product);
                $product->setStockItem($stockItem);

                // Map product data
                $mappedData = $this->_mapper->mapProduct($product);

                // Write to output
                $this->_writer->writeProduct($mappedData);
            }

            $this->_writer->close();

            // Read the generated file
            if (file_exists($tempFile)) {
                $output = file_get_contents($tempFile);
                unlink($tempFile);
            }

        } catch (Exception $e) {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
            throw $e;
        }

        return $output;
    }

    /**
     * Generate XML preview using visual builder structure
     */
    protected function _generateXmlStructurePreview(Maho_FeedManager_Model_Feed $feed, int $limit): string
    {
        $output = '';

        // Render header
        $header = $feed->getXmlHeader();
        if (!empty($header)) {
            $output .= $this->_renderHeaderFooter($header, $feed) . "\n";
        }

        // Get limited product collection
        $collection = $this->_getProductCollectionForPreview($limit);

        // Parse the XML structure
        $structureJson = $feed->getXmlStructure();
        $structure = Mage::helper('core')->jsonDecode($structureJson);
        $itemTag = trim($feed->getXmlItemTag() ?: 'item');

        foreach ($collection as $product) {
            // Load stock item
            $stockItem = Mage::getModel('cataloginventory/stock_item')->loadByProduct($product);
            $product->setStockItem($stockItem);

            // Generate XML using Mapper
            $output .= $this->_mapper->mapProductToXmlStructure($product, $structure, $itemTag, 1);
        }

        // Render footer
        $footer = $feed->getXmlFooter();
        if (!empty($footer)) {
            $output .= $this->_renderHeaderFooter($footer, $feed);
        }

        return $output;
    }

    /**
     * Generate XML preview using legacy template
     */
    protected function _generateXmlTemplatePreview(Maho_FeedManager_Model_Feed $feed, int $limit): string
    {
        $output = '';

        // Render header
        $header = $feed->getXmlHeader();
        if (!empty($header)) {
            $output .= $this->_renderHeaderFooter($header, $feed) . "\n";
        }

        // Get limited product collection
        $collection = $this->_getProductCollectionForPreview($limit);

        // Render each product
        $itemTemplate = $feed->getXmlItemTemplate();
        $itemTag = trim($feed->getXmlItemTag() ?: '');

        foreach ($collection as $product) {
            // Load stock item
            $stockItem = Mage::getModel('cataloginventory/stock_item')->loadByProduct($product);
            $product->setStockItem($stockItem);

            $itemXml = $this->_renderItemTemplate($itemTemplate, $product, $feed);

            // Wrap with item tag if configured
            if ($itemTag !== '') {
                $output .= "  <{$itemTag}>\n";
                $output .= '    ' . str_replace("\n", "\n    ", trim($itemXml)) . "\n";
                $output .= "  </{$itemTag}>\n";
            } else {
                $output .= $itemXml . "\n";
            }
        }

        // Render footer
        $footer = $feed->getXmlFooter();
        if (!empty($footer)) {
            $output .= $this->_renderHeaderFooter($footer, $feed);
        }

        return $output;
    }

    /**
     * Get limited product collection for preview
     */
    protected function _getProductCollectionForPreview(int $limit): Mage_Catalog_Model_Resource_Product_Collection
    {
        $collection = Mage::getResourceModel('catalog/product_collection');
        $collection->setStoreId($this->_feed->getStoreId() ?: 0);
        $collection->addAttributeToSelect('*');

        // Only enabled products
        $collection->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED);

        // Apply product type filter if set
        $includeTypes = $this->_feed->getData('include_product_types');
        if (!empty($includeTypes)) {
            $types = array_map(trim(...), explode(',', $includeTypes));
            $collection->addAttributeToFilter('type_id', ['in' => $types]);
        }

        // Always exclude products with zero final price (invalid for any feed)
        $collection->addPriceData();
        $collection->getSelect()->where('price_index.final_price > 0');

        $collection->setPageSize($limit);
        $collection->setCurPage(1);

        return $collection;
    }
}
