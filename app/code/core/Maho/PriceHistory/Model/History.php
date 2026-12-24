<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * One price that the shopper saw from recorded_at until the next row of the same product, website and customer group.
 */
class Maho_PriceHistory_Model_History extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/history');
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setProductId(?int $value): static
    {
        return $this->setData('product_id', $value);
    }

    public function getWebsiteId(): ?int
    {
        $value = $this->getData('website_id');
        return $value === null ? null : (int) $value;
    }

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }

    public function getCustomerGroupId(): ?int
    {
        $value = $this->getData('customer_group_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerGroupId(?int $value): static
    {
        return $this->setData('customer_group_id', $value);
    }

    public function getPrice(): ?float
    {
        $value = $this->getData('price');
        return $value === null ? null : (float) $value;
    }

    public function setPrice(?float $value): static
    {
        return $this->setData('price', $value);
    }

    public function getFinalPrice(): ?float
    {
        $value = $this->getData('final_price');
        return $value === null ? null : (float) $value;
    }

    public function setFinalPrice(?float $value): static
    {
        return $this->setData('final_price', $value);
    }

    public function getMinPrice(): ?float
    {
        $value = $this->getData('min_price');
        return $value === null ? null : (float) $value;
    }

    public function setMinPrice(?float $value): static
    {
        return $this->setData('min_price', $value);
    }

    /**
     * Whether the product has a reduction, before the rule decides if the store announces it
     */
    public function getIsReduced(): ?bool
    {
        $value = $this->getData('is_reduced');
        return $value === null ? null : (bool) $value;
    }

    public function setIsReduced(?bool $value = true): static
    {
        return $this->setData('is_reduced', $value);
    }

    public function getRecordedAt(): ?string
    {
        $value = $this->getData('recorded_at');
        return $value === null ? null : (string) $value;
    }

    public function setRecordedAt(?string $value): static
    {
        return $this->setData('recorded_at', $value);
    }
}
