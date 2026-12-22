<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The current price of a product for one website and customer group, and the reduction that the store may announce for it.
 */
class Maho_PriceHistory_Model_Reference extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/reference');
    }

    /**
     * The key of the row, as "product-website-group", so that a collection keeps one item for each row.
     */
    #[\Override]
    public function getId(): ?string
    {
        if ($this->getProductId() === null) {
            return null;
        }
        return sprintf('%d-%d-%d', $this->getProductId(), (int) $this->getWebsiteId(), (int) $this->getCustomerGroupId());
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

    /**
     * The price that the rule compares: the final price, or the lowest configuration price of a bundle
     */
    public function getComparedPrice(): ?float
    {
        $value = $this->getData('compared_price');
        return $value === null ? null : (float) $value;
    }

    public function setComparedPrice(?float $value): static
    {
        return $this->setData('compared_price', $value);
    }

    public function getLowestPrice(): ?float
    {
        $value = $this->getData('lowest_price');
        return $value === null ? null : (float) $value;
    }

    public function setLowestPrice(?float $value): static
    {
        return $this->setData('lowest_price', $value);
    }

    public function getReferencePrice(): ?float
    {
        $value = $this->getData('reference_price');
        return $value === null ? null : (float) $value;
    }

    public function setReferencePrice(?float $value): static
    {
        return $this->setData('reference_price', $value);
    }

    public function getDiscountPercent(): ?int
    {
        $value = $this->getData('discount_percent');
        return $value === null ? null : (int) $value;
    }

    public function setDiscountPercent(?int $value): static
    {
        return $this->setData('discount_percent', $value);
    }

    public function getReductionStartedAt(): ?string
    {
        $value = $this->getData('reduction_started_at');
        return $value === null ? null : (string) $value;
    }

    public function setReductionStartedAt(?string $value): static
    {
        return $this->setData('reduction_started_at', $value);
    }

    public function getPeriodStartedAt(): ?string
    {
        $value = $this->getData('period_started_at');
        return $value === null ? null : (string) $value;
    }

    public function setPeriodStartedAt(?string $value): static
    {
        return $this->setData('period_started_at', $value);
    }

    public function getCoverageComplete(): ?bool
    {
        $value = $this->getData('coverage_complete');
        return $value === null ? null : (bool) $value;
    }

    public function setCoverageComplete(?bool $value = true): static
    {
        return $this->setData('coverage_complete', $value);
    }

    public function getIsNoncompliant(): ?bool
    {
        $value = $this->getData('is_noncompliant');
        return $value === null ? null : (bool) $value;
    }

    public function setIsNoncompliant(?bool $value = true): static
    {
        return $this->setData('is_noncompliant', $value);
    }

    public function getComputedAt(): ?string
    {
        $value = $this->getData('computed_at');
        return $value === null ? null : (string) $value;
    }

    public function setComputedAt(?string $value): static
    {
        return $this->setData('computed_at', $value);
    }
}
