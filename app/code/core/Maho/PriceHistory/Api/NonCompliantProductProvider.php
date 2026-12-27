<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

namespace Maho\PriceHistory\Api;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use Maho\ApiPlatform\Provider;

final class NonCompliantProductProvider extends Provider
{
    /**
     * @return TraversablePaginator<NonCompliantProduct>|null
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?TraversablePaginator
    {
        if (!$operation instanceof CollectionOperationInterface) {
            return null;
        }

        ['page' => $page, 'pageSize' => $pageSize] = $this->extractPagination($context, 100, 500);
        $filters = $context['filters'] ?? [];
        $websiteId = $this->intFilter($filters, 'websiteId');
        $customerGroupId = $this->intFilter($filters, 'customerGroupId') ?? \Mage_Customer_Model_Group::NOT_LOGGED_IN_ID;

        $collection = \Mage::getResourceModel('pricehistory/reference_collection')
            ->addProductData()
            ->addFieldToFilter('main_table.is_noncompliant', 1)
            ->addFieldToFilter('main_table.customer_group_id', $customerGroupId);
        if ($websiteId !== null) {
            $this->assertRequestedWebsiteAllowed($websiteId, $this->requireUser());
            $collection->addFieldToFilter('main_table.website_id', $websiteId);
        }
        $allowedWebsiteIds = $this->allowedWebsiteIds($this->requireUser());
        if ($allowedWebsiteIds !== null) {
            $collection->addFieldToFilter('main_table.website_id', ['in' => $allowedWebsiteIds]);
        }

        $total = $collection->getSize();
        $collection->getSelect()
            ->order([new \Maho\Db\Expr('main_table.price - main_table.lowest_price DESC'), 'main_table.product_id ASC'])
            ->limit($pageSize, ($page - 1) * $pageSize);

        $items = [];
        foreach ($collection as $reference) {
            $items[] = $this->referenceToDto($reference);
        }
        return new TraversablePaginator(new \ArrayIterator($items), $page, $pageSize, $total);
    }

    private function referenceToDto(\Maho_PriceHistory_Model_Reference $reference): NonCompliantProduct
    {
        $dto = new NonCompliantProduct();
        $dto->productId = (int) $reference->getProductId();
        $dto->sku = (string) $reference->getData('sku');
        $dto->name = (string) $reference->getData('name');
        $dto->websiteId = (int) $reference->getWebsiteId();
        $dto->customerGroupId = (int) $reference->getCustomerGroupId();
        $dto->price = (float) $reference->getPrice();
        $dto->finalPrice = (float) $reference->getFinalPrice();
        $dto->lowestPrice = (float) $reference->getLowestPrice();
        $dto->referencePrice = $reference->getReferencePrice();
        $dto->difference = round($dto->price - $dto->lowestPrice, 4);
        $dto->reductionStartedAt = (string) $reference->getReductionStartedAt();
        $dto->computedAt = (string) $reference->getComputedAt();
        return $dto;
    }
}
