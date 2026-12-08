<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

class Mage_Review_Block_Product_View extends Mage_Catalog_Block_Product_View
{
    protected ?Mage_Review_Model_Resource_Review_Collection $_reviewsCollection = null;

    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _toHtml(): string
    {
        $this->getProduct()->setShortDescription(null);

        return parent::_toHtml();
    }

    /**
     * Replace review summary html with more detailed review summary
     * Reviews collection count will be jerked here
     *
     * @param string|false $templateType
     * @throws Mage_Core_Model_Store_Exception|Mage_Core_Exception
     */
    #[\Override]
    public function getReviewsSummaryHtml(Mage_Catalog_Model_Product $product, string|bool $templateType = false, bool $displayIfNoReviews = false): string
    {
        /** @var Mage_Core_Block_Template $reviewContBlock */
        $reviewContBlock = $this->getLayout()->getBlock('product_review_list.count');
        $ratingHtml = '';
        if (Mage::helper('review')->isModuleEnabled('Mage_Rating')) {
            $productId = $this->getProduct()->getId();
            $ratingHtml = $this->getLayout()->createBlock('rating/entity_detailed')
                ->setEntityId($productId === null ? null : (int) $productId)
                ->toHtml();
        }
        return $ratingHtml
            . $reviewContBlock
                ->assign('count', $this->getReviewsCollection()->getSize())
                ->toHtml()
        ;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception|Mage_Core_Exception
     */
    public function getReviewsCollection(): ?\Mage_Review_Model_Resource_Review_Collection
    {
        $this->_reviewsCollection ??= Mage::getModel('review/review')->getCollection()
            ->addStoreFilter(Mage::app()->getStore()->getId())
            ->addStatusFilter(Mage_Review_Model_Review::STATUS_APPROVED)
            ->addEntityFilter('product', $this->getProduct()->getId())
            ->setDateOrder();
        return $this->_reviewsCollection;
    }

    /**
     * Force product view page behave like without options
     *
     * @return false
     */
    #[\Override]
    public function hasOptions(): bool
    {
        return false;
    }
}
