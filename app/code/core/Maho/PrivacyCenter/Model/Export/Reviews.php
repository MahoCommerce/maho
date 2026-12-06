<?php

/**
 * The product reviews that the customer wrote, with the rating votes of each review.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Subject as Subject;

class Maho_PrivacyCenter_Model_Export_Reviews extends Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    #[\Override]
    public function getLabel(): string
    {
        return Mage::helper('privacycenter')->__('Product Reviews');
    }

    /**
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function export(Subject $subject): array
    {
        if ($subject->isGuest()) {
            return [];
        }
        $reviews = Mage::getResourceModel('review/review_product_collection')
            ->addCustomerFilter((int) $subject->customerId)
            ->setDateOrder();
        $votes = $this->getVotes(array_map(intval(...), $reviews->getColumnValues('review_id')));
        $data = [];
        foreach ($reviews as $review) {
            $row = array_intersect_key(
                $review->getData(),
                array_flip(['name', 'sku', 'nickname', 'title', 'detail', 'review_created_at']),
            );
            $row['ratings'] = $votes[(int) $review->getData('review_id')] ?? [];
            $data[] = $this->clean($row);
        }
        return $data;
    }

    /**
     * The rating votes of the reviews $reviewIds, by review ID.
     *
     * @param list<int> $reviewIds
     * @return array<int, list<array<string, mixed>>>
     */
    protected function getVotes(array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $select = $adapter->select()
            ->from(['v' => $resource->getTableName('rating/rating_option_vote')], ['review_id', 'value', 'remote_ip'])
            ->join(['r' => $resource->getTableName('rating/rating')], 'r.rating_id = v.rating_id', ['rating' => 'rating_code'])
            ->where('v.review_id IN (?)', $reviewIds)
            ->order('v.vote_id');
        $votes = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $votes[(int) $row['review_id']][] = ['rating' => $row['rating'], 'value' => (int) $row['value'], 'remote_ip' => $row['remote_ip']];
        }
        return $votes;
    }
}
