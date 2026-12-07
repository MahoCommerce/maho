<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Shipping
 */

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Shipping_Model_Carrier_Tablerate>
 */
class Mage_Shipping_Model_Resource_Carrier_Tablerate_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * directory/country table name
     */
    protected ?string $_countryTable = null;

    /**
     * directory/country_region table name
     */
    protected ?string $_regionTable = null;

    /**
     * Define resource model and item
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('shipping/carrier_tablerate');
        $this->_countryTable    = $this->getTable('directory/country');
        $this->_regionTable     = $this->getTable('directory/country_region');
    }

    /**
     * Initialize select, add country iso3 code and region name
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();

        $this->_select
            ->joinLeft(
                ['country_table' => $this->_countryTable],
                'country_table.country_id = main_table.dest_country_id',
                ['dest_country' => 'iso3_code'],
            )
            ->joinLeft(
                ['region_table' => $this->_regionTable],
                'region_table.region_id = main_table.dest_region_id',
                ['dest_region' => 'code'],
            );

        $this->addOrder('dest_country', self::SORT_ORDER_ASC);
        $this->addOrder('dest_region', self::SORT_ORDER_ASC);
        $this->addOrder('dest_zip', self::SORT_ORDER_ASC);
        $this->addOrder('condition_value', self::SORT_ORDER_ASC);

        return $this;
    }

    /**
     * Add website filter to collection
     *
     * @return $this
     */
    public function setWebsiteFilter(int $websiteId): static
    {
        return $this->addFieldToFilter('website_id', $websiteId);
    }

    /**
     * Add condition name (code) filter to collection
     *
     * @return $this
     */
    public function setConditionFilter(string $conditionName): static
    {
        return $this->addFieldToFilter('condition_name', $conditionName);
    }

    /**
     * Add country filter to collection
     *
     * @return $this
     */
    public function setCountryFilter(string $countryId): static
    {
        return $this->addFieldToFilter('dest_country_id', $countryId);
    }
}
