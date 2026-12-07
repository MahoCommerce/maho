<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

declare(strict_types=1);

class Mage_Reports_Model_Resource_Entity_Summary_Collection_Abstract extends \Maho\Data\Collection
{
    /**
     * Entity collection for summaries
     */
    protected ?Mage_Eav_Model_Entity_Collection_Abstract $_entityCollection = null;

    /**
     * Filters the summaries by some period
     *
     * @return $this
     */
    public function setSelectPeriod(string $periodType, int|string|null $customStart = null, int|string|null $customEnd = null): static
    {
        return $this;
    }

    /**
     * Set date period
     *
     * @return $this
     */
    public function setDatePeriod(int $period): static
    {
        return $this;
    }

    /**
     * Set store filter
     *
     * @return $this
     */
    public function setStoreFilter(int $storeId): static
    {
        return $this;
    }

    /**
     * Return collection for summaries
     *
     * @return Mage_Eav_Model_Entity_Collection_Abstract
     */
    public function getCollection(): ?Mage_Eav_Model_Entity_Collection_Abstract
    {
        if (empty($this->_entityCollection)) {
            $this->_initCollection();
        }
        return $this->_entityCollection;
    }

    /**
     * Init collection
     *
     * @return $this
     */
    protected function _initCollection(): static
    {
        return $this;
    }
}
