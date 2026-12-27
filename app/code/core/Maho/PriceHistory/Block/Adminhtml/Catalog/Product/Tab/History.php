<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The "Price History" tab of the product edit page: what the store shows for the product, a chart of the last
 * 90 days and the recorded rows.
 *
 * @phpstan-import-type HistoryRow from Maho_PriceHistory_Model_Resource_History
 * @phpstan-type ChartData array{labels: list<string>, final: list<float|null>, price: list<float|null>, lowest: float|null}
 */
class Maho_PriceHistory_Block_Adminhtml_Catalog_Product_Tab_History extends Mage_Adminhtml_Block_Template implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    public const int CHART_DAYS = 90;
    public const int ROW_LIMIT = 100;

    /** @var array<int, string>|null */
    protected ?array $customerGroupNames = null;

    /** @var array<int, list<HistoryRow>> */
    protected array $websiteRows = [];

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('pricehistory/product/tab.phtml');
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return $this->__('Price History');
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return $this->__('Price History');
    }

    public function getTabUrl(): string
    {
        return $this->getUrl('*/catalog_pricehistory/historyProduct', ['id' => $this->getProductId()]);
    }

    public function getTabClass(): string
    {
        return 'ajax';
    }

    public function getSkipGenerateContent(): bool
    {
        return true;
    }

    #[\Override]
    public function canShowTab(): bool
    {
        return $this->getProductId() !== null
            && Mage::getSingleton('admin/session')->isAllowed('report/products/price_history');
    }

    #[\Override]
    public function isHidden(): bool
    {
        return false;
    }

    public function getProductId(): ?int
    {
        $product = Mage::registry('current_product');
        if ($product instanceof Mage_Catalog_Model_Product) {
            return $product->getId() ? (int) $product->getId() : null;
        }
        // The AJAX request of the tab loads no product
        return (int) $this->getRequest()->getParam('id') ?: null;
    }

    /**
     * @return list<Maho_PriceHistory_Model_Reference>
     */
    public function getReferences(): array
    {
        $collection = Mage::getResourceModel('pricehistory/reference_collection')
            ->addFieldToFilter('product_id', (int) $this->getProductId())
            ->setOrder('website_id', 'ASC')
            ->setOrder('customer_group_id', 'ASC');
        return array_values($collection->getItems());
    }

    /**
     * @return list<Maho_PriceHistory_Model_History>
     */
    public function getRows(): array
    {
        $collection = Mage::getResourceModel('pricehistory/history_collection')
            ->addFieldToFilter('product_id', (int) $this->getProductId())
            ->setOrder('recorded_at', 'DESC')
            ->setOrder('history_id', 'DESC')
            ->setPageSize(self::ROW_LIMIT);
        return array_values($collection->getItems());
    }

    public function getStatusText(Maho_PriceHistory_Model_Reference $reference): string
    {
        $text = $this->getRuleText($reference);
        $store = Mage::app()->getWebsite((int) $reference->getWebsiteId())->getDefaultStore();
        $helper = Mage::helper('pricehistory');
        if ($store && !$helper->isEnabled($store)) {
            $text .= ' ' . $this->__('The store keeps its own crossed-out price, because the price history is off.');
        } elseif ($store && !$helper->isOverrideEnabled($store)) {
            $text .= ' ' . $this->__('The store keeps its own crossed-out price, because the Crossed-Out Price setting is "Record and report only".');
        }
        return $text;
    }

    protected function getRuleText(Maho_PriceHistory_Model_Reference $reference): string
    {
        $currency = Mage::app()->getWebsite((int) $reference->getWebsiteId())->getBaseCurrency();
        return match (true) {
            !$reference->getIsReduced() => $this->__('The product has no reduction.'),
            $reference->getReferencePrice() !== null => $this->__(
                'The rule allows the store to cross out %s, the lowest price of the period, next to %s.',
                $currency->formatTxt((float) $reference->getReferencePrice()),
                $currency->formatTxt((float) $reference->getComparedPrice()),
            ),
            Maho_PriceHistory_Model_Source_Status::getStatus($reference) === Maho_PriceHistory_Model_Source_Status::HIDDEN_NOT_LOWER => $this->__(
                'The rule does not allow this reduction: %s is not below the lowest price of the period, %s.',
                $currency->formatTxt((float) $reference->getComparedPrice()),
                $currency->formatTxt((float) $reference->getLowestPrice()),
            ),
            $reference->getLowestPrice() === null => $this->__('The rule does not allow this reduction: the product is reduced since the history started, so the store does not know the earlier price. The next change of the final price ends this state.'),
            default => $this->__('The rule does not allow this reduction: the history is shorter than the period.'),
        };
    }

    /**
     * The history of a bundle shows its lowest configuration price, and a bundle has no regular price to show.
     */
    public function isBundle(int $productId): bool
    {
        return (Mage::getResourceSingleton('pricehistory/reference')->getProductTypeIds([$productId])[$productId] ?? '')
            === Mage_Catalog_Model_Product_Type::TYPE_BUNDLE;
    }

    public function getWebsiteName(int $websiteId): string
    {
        return (string) Mage::app()->getWebsite($websiteId)->getName();
    }

    public function getCustomerGroupName(int $customerGroupId): string
    {
        $this->customerGroupNames ??= Mage::getResourceModel('customer/group_collection')->toOptionHash();
        return (string) ($this->customerGroupNames[$customerGroupId] ?? '');
    }

    /**
     * One point a day for the last 90 days: the price in effect at the end of each day.
     *
     * @return ChartData
     */
    public function getChartData(Maho_PriceHistory_Model_Reference $reference): array
    {
        $websiteId = (int) $reference->getWebsiteId();
        $this->websiteRows[$websiteId] ??= Mage::getResourceSingleton('pricehistory/history')->getRows($websiteId, [(int) $reference->getProductId()]);
        $rows = array_values(array_filter(
            $this->websiteRows[$websiteId],
            static fn(array $row): bool => $row['customer_group_id'] === $reference->getCustomerGroupId(),
        ));

        $priceKey = $this->isBundle((int) $reference->getProductId()) ? 'min_price' : 'final_price';
        $utc = new DateTimeZone('UTC');
        $day = new DateTimeImmutable('today', $utc)->modify(sprintf('-%d days', self::CHART_DAYS - 1));
        $data = ['labels' => [], 'final' => [], 'price' => [], 'lowest' => $reference->getLowestPrice()];
        $index = 0;
        $current = null;
        for ($i = 0; $i < self::CHART_DAYS; $i++) {
            $endOfDay = $day->modify('+1 day');
            while ($index < count($rows) && new DateTimeImmutable($rows[$index]['recorded_at'], $utc) < $endOfDay) {
                $current = $rows[$index++];
            }
            $data['labels'][] = $day->format(Mage_Core_Model_Locale::DATE_FORMAT);
            $data['final'][] = $current && $current[$priceKey] !== null ? (float) $current[$priceKey] : null;
            $data['price'][] = $priceKey === 'final_price' && $current && $current['price'] !== null ? (float) $current['price'] : null;
            $day = $endOfDay;
        }
        return $data;
    }
}
