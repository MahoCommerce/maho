<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

class Mage_Review_Model_Review_Summary extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('review/review_summary');
    }

    public function getEntityPkValue(): ?string
    {
        $value = $this->_getData('entity_pk_value');
        return $value === null ? null : (string) $value;
    }

    public function getRatingSummary(): ?int
    {
        $value = $this->getData('rating_summary');
        return $value === null ? null : (int) $value;
    }

    public function getReviewsCount(): ?int
    {
        $value = $this->getData('reviews_count');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }
}
