<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

class Maho_PriceHistory_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_ENABLED = 'catalog/price_history/enabled';
    public const string XML_PATH_PERIOD_DAYS = 'catalog/price_history/period_days';
    public const string XML_PATH_CUSTOMER_GROUPS = 'catalog/price_history/customer_groups';
    public const string XML_PATH_DISPLAY_MODE = 'catalog/price_history/display_mode';
    public const string XML_PATH_INCOMPLETE_HISTORY = 'catalog/price_history/incomplete_history';
    public const string XML_PATH_SHOW_NOTICE = 'catalog/price_history/show_notice';
    public const string XML_PATH_NOTICE_SHOWS_AMOUNT = 'catalog/price_history/notice_shows_amount';
    public const string XML_PATH_SHOW_NOTICE_IN_REPORT_MODE = 'catalog/price_history/show_notice_in_report_mode';
    public const string XML_PATH_RETENTION_DAYS = 'catalog/price_history/retention_days';

    public const int DEFAULT_PERIOD_DAYS = 30;

    public const string DISPLAY_MODE_OVERRIDE = 'override';
    public const string DISPLAY_MODE_REPORT_ONLY = 'report_only';

    public const string INCOMPLETE_HISTORY_HIDE = 'hide';
    public const string INCOMPLETE_HISTORY_KNOWN = 'known';

    #[\Override]
    protected ?string $_moduleName = 'Maho_PriceHistory';

    public function isEnabled(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_ENABLED, $store);
    }

    /**
     * True when the store crosses out the lowest price of the period. In report mode, the store keeps its own prices.
     */
    public function isOverrideEnabled(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->isEnabled($store)
            && Mage::getStoreConfig(self::XML_PATH_DISPLAY_MODE, $store) !== self::DISPLAY_MODE_REPORT_ONLY;
    }

    public function isNoticeEnabled(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->isOverrideEnabled($store) && Mage::getStoreConfigFlag(self::XML_PATH_SHOW_NOTICE, $store);
    }

    /**
     * In report mode, the merchant sets the crossed-out price and is responsible for the notice.
     */
    public function isNoticeEnabledInReportMode(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return $this->isEnabled($store)
            && !$this->isOverrideEnabled($store)
            && Mage::getStoreConfigFlag(self::XML_PATH_SHOW_NOTICE_IN_REPORT_MODE, $store);
    }

    public function noticeShowsAmount(Mage_Core_Model_Store|int|string|null $store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_NOTICE_SHOWS_AMOUNT, $store);
    }

    /**
     * The websites that have at least one store view with the history turned on.
     *
     * @return list<int>
     */
    public function getRecordedWebsiteIds(): array
    {
        $websiteIds = [];
        foreach (Mage::app()->getStores() as $store) {
            if ($this->isEnabled($store)) {
                $websiteIds[(int) $store->getWebsiteId()] = (int) $store->getWebsiteId();
            }
        }
        return array_values($websiteIds);
    }

    /**
     * The websites that have at least one store view that shows the crossed-out prices of the history.
     *
     * @return list<int>
     */
    public function getOverrideWebsiteIds(): array
    {
        $websiteIds = [];
        foreach (Mage::app()->getStores() as $store) {
            if ($this->isOverrideEnabled($store)) {
                $websiteIds[(int) $store->getWebsiteId()] = (int) $store->getWebsiteId();
            }
        }
        return array_values($websiteIds);
    }

    public function getPeriodDays(int $websiteId): int
    {
        $periodDays = (int) Mage::app()->getWebsite($websiteId)->getConfig(self::XML_PATH_PERIOD_DAYS);
        return $periodDays > 0 ? $periodDays : self::DEFAULT_PERIOD_DAYS;
    }

    /**
     * @return list<int>
     */
    public function getCustomerGroupIds(int $websiteId): array
    {
        $value = (string) Mage::app()->getWebsite($websiteId)->getConfig(self::XML_PATH_CUSTOMER_GROUPS);
        $groupIds = array_map(intval(...), array_filter(explode(',', $value), static fn(string $id): bool => $id !== ''));
        return array_values(array_unique($groupIds));
    }

    public function isCustomerGroupTracked(int $websiteId, int $customerGroupId): bool
    {
        return in_array($customerGroupId, $this->getCustomerGroupIds($websiteId), true);
    }

    /**
     * Use the rows that exist when the history is shorter than the period, for example for a new product.
     */
    public function useKnownHistory(int $websiteId): bool
    {
        return (string) Mage::app()->getWebsite($websiteId)->getConfig(self::XML_PATH_INCOMPLETE_HISTORY)
            === self::INCOMPLETE_HISTORY_KNOWN;
    }

    /**
     * Keep at least two periods, so that the row in effect at the start of a period is always there.
     */
    public function getRetentionDays(): int
    {
        $longestPeriod = self::DEFAULT_PERIOD_DAYS;
        foreach (Mage::app()->getWebsites() as $website) {
            $longestPeriod = max($longestPeriod, $this->getPeriodDays((int) $website->getId()));
        }
        return max(2 * $longestPeriod, (int) Mage::getStoreConfig(self::XML_PATH_RETENTION_DAYS));
    }

    /**
     * The settings that the reference prices of each website depend on.
     *
     * @return array<int, string> a hash of the settings, keyed by website ID
     */
    public function getSettingsFingerprints(): array
    {
        $fingerprints = [];
        foreach (Mage::app()->getWebsites() as $website) {
            $websiteId = (int) $website->getId();
            $settings = [$this->getPeriodDays($websiteId), $this->getCustomerGroupIds($websiteId), $this->useKnownHistory($websiteId)];
            $fingerprints[$websiteId] = hash('sha256', Mage::helper('core')->jsonEncode($settings));
        }
        return $fingerprints;
    }
}
