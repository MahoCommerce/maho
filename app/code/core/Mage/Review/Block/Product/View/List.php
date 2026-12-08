<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

class Mage_Review_Block_Product_View_List extends Mage_Review_Block_Product_View
{
    protected bool $_forceHasOptions = false;

    #[\Override]
    public function getProductId(): ?int
    {
        $value = Mage::registry('product')->getId();
        return $value === null ? null : (int) $value;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();

        if ($toolbar = $this->getLayout()->getBlock('product_review_list.toolbar')) {
            $toolbar->setCollection($this->getReviewsCollection());
            $this->setChild('toolbar', $toolbar);
        }

        return $this;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _beforeToHtml(): ?static
    {
        $this->getReviewsCollection()
            ->load()
            ->addRateVotes();
        return parent::_beforeToHtml();
    }
}
