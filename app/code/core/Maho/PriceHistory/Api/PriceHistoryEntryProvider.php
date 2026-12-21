<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

namespace Maho\PriceHistory\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use Maho\ApiPlatform\Provider;

final class PriceHistoryEntryProvider extends Provider
{
    /**
     * @return TraversablePaginator<PriceHistoryEntry>
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): TraversablePaginator
    {
        $productId = (int) ($uriVariables['productId'] ?? 0);
        if (!\Mage::getModel('catalog/product')->load($productId)->getId()) {
            throw new \Mage_Core_Exception_NoSuchEntity(\Mage::helper('pricehistory')->__('The product does not exist.'));
        }

        ['page' => $page, 'pageSize' => $pageSize] = $this->extractPagination($context, 100, 500);
        $filters = $context['filters'] ?? [];
        $collection = \Mage::getResourceModel('pricehistory/history_collection')
            ->addFieldToFilter('product_id', $productId);
        $websiteId = $this->intFilter($filters, 'websiteId');
        if ($websiteId !== null) {
            $this->assertRequestedWebsiteAllowed($websiteId, $this->requireUser());
            $collection->addFieldToFilter('website_id', $websiteId);
        }
        $allowedWebsiteIds = $this->allowedWebsiteIds($this->requireUser());
        if ($allowedWebsiteIds !== null) {
            $collection->addFieldToFilter('website_id', ['in' => $allowedWebsiteIds]);
        }
        $customerGroupId = $this->intFilter($filters, 'customerGroupId');
        if ($customerGroupId !== null) {
            $collection->addFieldToFilter('customer_group_id', $customerGroupId);
        }

        $collection->setOrder('recorded_at', 'DESC')
            ->setOrder('history_id', 'DESC')
            ->setPageSize($pageSize)
            ->setCurPage($page);

        $items = [];
        foreach ($collection as $row) {
            $dto = new PriceHistoryEntry();
            $dto->id = (int) $row->getId();
            $dto->productId = (int) $row->getProductId();
            $dto->websiteId = (int) $row->getWebsiteId();
            $dto->customerGroupId = (int) $row->getCustomerGroupId();
            $dto->price = $row->getPrice();
            $dto->finalPrice = $row->getFinalPrice();
            $dto->minPrice = $row->getMinPrice();
            $dto->recordedAt = (string) $row->getRecordedAt();
            $items[] = $dto;
        }
        return new TraversablePaginator(new \ArrayIterator($items), $page, $pageSize, $collection->getSize());
    }
}
