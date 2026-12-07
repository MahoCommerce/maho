<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Model_Resource_Url_Rewrite_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Define resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/url_rewrite');
    }

    /**
     * Filter collections by stores
     *
     * @param array<int|string>|Mage_Core_Model_Store|bool|int|string|null $store
     * @return $this
     */
    public function addStoreFilter(array|Mage_Core_Model_Store|bool|int|string|null $store, ?bool $withAdmin = true): static
    {
        if (!is_array($store)) {
            $store = [Mage::app()->getStore($store)->getId()];
        }
        if ($withAdmin) {
            $store[] = 0;
        }

        $this->addFieldToFilter('store_id', ['in' => $store]);

        return $this;
    }

    /**
     *  Add filter by catalog product Id
     *
     * @return $this
     */
    public function filterAllByProductId(int $productId): static
    {
        $this->getSelect()
            ->where('id_path = ?', "product/{$productId}")
            ->orWhere('id_path LIKE ?', "product/{$productId}/%");

        return $this;
    }

    /**
     * Add filter by all catalog category
     *
     * @return $this
     */
    public function filterAllByCategory(): static
    {
        $idPathExpr = $this->getConnection()->getConcatSql(["'category/'", 'category_id']);
        $this->getSelect()
            ->where('id_path LIKE ?', 'category/%')
            ->where('category_id IS NOT NULL')
            ->where("id_path = {$idPathExpr}");
        return $this;
    }
}
