<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Directory
 */

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Directory_Model_Region>
 */
class Mage_Directory_Model_Resource_Region_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Locale region name table name
     */
    protected ?string $_regionNameTable = null;

    /**
     * Country table name
     */
    protected ?string $_countryTable = null;

    /**
     * Define main, country, locale region name tables
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('directory/region');

        $this->_countryTable    = $this->getTable('directory/country');
        $this->_regionNameTable = $this->getTable('directory/country_region_name');
    }

    /**
     * Initialize select object
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();
        $locale = Mage::app()->getLocale()->getLocaleCode();

        $this->getSelect()->joinLeft(
            ['rname' => $this->_regionNameTable],
            $this->getConnection()->quoteInto('main_table.region_id = rname.region_id AND rname.locale = ?', $locale),
            ['name'],
        );

        $this->getSelect()->order(['name', 'default_name']);

        return $this;
    }

    /**
     * Filter by country_id
     *
     * @param string|array<string>|null $countryId
     * @return $this
     */
    public function addCountryFilter(array|int|string|null $countryId): static
    {
        if (!empty($countryId)) {
            if (is_array($countryId)) {
                $this->addFieldToFilter('main_table.country_id', ['in' => $countryId]);
            } else {
                $this->addFieldToFilter('main_table.country_id', $countryId);
            }
        }
        return $this;
    }

    /**
     * Filter by country code (ISO 3)
     *
     * @return $this
     */
    public function addCountryCodeFilter(string $countryCode): static
    {
        $this->getSelect()
            ->joinLeft(
                ['country' => $this->_countryTable],
                'main_table.country_id = country.country_id',
            )
            ->where('country.iso3_code = ?', $countryCode);

        return $this;
    }

    /**
     * Filter by Region code
     *
     * @param string|array<string> $regionCode
     * @return $this
     */
    public function addRegionCodeFilter(array|string $regionCode): static
    {
        if (!empty($regionCode)) {
            if (is_array($regionCode)) {
                $this->addFieldToFilter('main_table.code', ['in' => $regionCode]);
            } else {
                $this->addFieldToFilter('main_table.code', $regionCode);
            }
        }
        return $this;
    }

    /**
     * Filter by region name
     *
     * @param string|array<string> $regionName
     * @return $this
     */
    public function addRegionNameFilter(array|int|string|null $regionName): static
    {
        if (!empty($regionName)) {
            if (is_array($regionName)) {
                $this->addFieldToFilter('main_table.default_name', ['in' => $regionName]);
            } else {
                $this->addFieldToFilter('main_table.default_name', $regionName);
            }
        }
        return $this;
    }

    /**
     * Filter region by its code or name
     *
     * @param string|array<string> $region
     * @return $this
     */
    public function addRegionCodeOrNameFilter(array|string $region): static
    {
        if (!empty($region)) {
            $condition = is_array($region) ? ['in' => $region] : $region;
            $this->addFieldToFilter(['main_table.code', 'main_table.default_name'], [$condition, $condition]);
        }
        return $this;
    }

    /**
     * @return array<int|string, string>
     */
    #[\Override]
    public function toOptionHash(): array
    {
        $res = [];

        foreach ($this as $regionId => $region) {
            $res[$regionId] = $region->getName();
        }

        Mage::helper('core/string')->sortMultibyte($res, true);
        return $res;
    }

    /**
     * @return list<array{title: ?string, value: int|string, label: string}>
     */
    #[\Override]
    public function toOptionArray(bool $addEmpty = true): array
    {
        $res = $this->toOptionHash();
        $options = [];

        foreach ($res as $regionId => $name) {
            $options[] = [
                'title' => $name,
                'value' => $regionId,
                'label' => $name,
            ];
        }

        if (count($options) > 0 && $addEmpty) {
            array_unshift($options, [
                'title' => null,
                'value' => '',
                'label' => Mage::helper('directory')->__('-- Please select --'),
            ]);
        }

        return $options;
    }
}
