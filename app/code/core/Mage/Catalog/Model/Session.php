<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @method $this unsDisplayMode()
 * @method $this unsLimitPage()
 * @method $this unsSortDirection()
 * @method $this unsSortOrder()
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 */

class Mage_Catalog_Model_Session extends Mage_Core_Model_Session_Abstract
{
    public function __construct()
    {
        parent::__construct();
        $this->init('catalog');
    }

    #[\Override]
    protected function getDisposableKeys(): array
    {
        return [
            'last_visited_category_id',
            'last_viewed_category_id',
            'last_viewed_product_id',
            'sort_order',
            'sort_direction',
            'display_mode',
            'limit_page',
            'catalog_compare_items_count',
        ];
    }

    public function getDisplayMode(): ?string
    {
        $value = $this->_getData('display_mode');
        return $value === null ? null : (string) $value;
    }

    public function setBeforeCompareUrl(?string $value): static
    {
        return $this->setData('before_compare_url', $value);
    }

    /**
     * @return StringTree|null
     */
    public function getFormData(bool $clear = false): ?array
    {
        return $this->getData('form_data', $clear ?: null);
    }

    /**
     * @param StringTree|null $value
     */
    public function setFormData(?array $value): static
    {
        return $this->setData('form_data', $value);
    }

    public function getLastViewedCategoryId(bool $clear = false): ?int
    {
        $value = $this->getData('last_viewed_category_id', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function getLastViewedProductId(bool $clear = false): ?int
    {
        $value = $this->getData('last_viewed_product_id', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function setLastViewedProductId(?int $value): static
    {
        return $this->setData('last_viewed_product_id', $value);
    }

    public function getLastVisitedCategoryId(bool $clear = false): ?int
    {
        $value = $this->getData('last_visited_category_id', $clear ?: null);
        return $value === null ? null : (int) $value;
    }

    public function getLimitPage(bool $clear = false): ?string
    {
        $value = $this->getData('limit_page', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function getParamsMemorizeDisabled(bool $clear = false): ?bool
    {
        $value = $this->getData('params_memorize_disabled', $clear ?: null);
        return $value === null ? null : (bool) $value;
    }

    public function getSortDirection(bool $clear = false): ?string
    {
        $value = $this->getData('sort_direction', $clear ?: null);
        return $value === null ? null : (string) $value;
    }

    public function getSortOrder(bool $clear = false): ?string
    {
        $value = $this->getData('sort_order', $clear ?: null);
        return $value === null ? null : (string) $value;
    }
}
