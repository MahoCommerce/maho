<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 * The value of a date filter of a grid, with these keys.
 * - from, to: the dates of the range, in UTC after the filter converts them
 * - orig_from, orig_to: the dates as the admin typed them
 * - locale: the locale of the typed dates
 * - date, datetime: true when the filter is for a date or for a date and a time
 * @phpstan-type DateFilterValue array{from?: string|null, to?: string|null, locale?: string, orig_from?: string, orig_to?: string, date?: true, datetime?: true}
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Date extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract
{
    protected ?Mage_Core_Model_Locale $_locale = null;

    #[\Override]
    protected function _prepareLayout(): static
    {
        if ($head = $this->getLayout()->getBlock('head')) {
            $head->setCanLoadCalendarJs(true);
        }
        return parent::_prepareLayout();
    }

    /**
     * @throws Exception
     */
    #[\Override]
    public function getHtml(): string
    {
        $fromLabel = Mage::helper('adminhtml')->__('From');
        $toLabel = Mage::helper('adminhtml')->__('To');
        $htmlId = $this->_getHtmlId() . time();

        // Convert values to ISO format for native date input
        $fromValue = '';
        $toValue = '';

        if ($fromDate = $this->getValue('from')) {
            $fromValue = Mage::app()->getLocale()->utcToStore(null, $fromDate)->format(Mage_Core_Model_Locale::DATE_FORMAT);
        }

        if ($toDate = $this->getValue('to')) {
            $toValue = Mage::app()->getLocale()->utcToStore(null, $toDate)->format(Mage_Core_Model_Locale::DATE_FORMAT);
        }

        $html = '<div class="range"><div class="range-line date">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($fromLabel) . '">&ge;</span>'
            . '<input type="date" name="' . $this->_getHtmlName() . '[from]" id="' . $htmlId . '_from"'
                . ' aria-label="' . $this->quoteEscape($fromLabel) . '" title="' . $this->quoteEscape($fromLabel) . '"'
                . ' value="' . $this->escapeHtml($fromValue) . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '>'
            . '</div>';
        $html .= '<div class="range-line date">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($toLabel) . '">&le;</span>'
            . '<input type="date" name="' . $this->_getHtmlName() . '[to]" id="' . $htmlId . '_to"'
                . ' aria-label="' . $this->quoteEscape($toLabel) . '" title="' . $this->quoteEscape($toLabel) . '"'
                . ' value="' . $this->escapeHtml($toValue) . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '>'
            . '</div></div>';
        $html .= '<input type="hidden" name="' . $this->_getHtmlName() . '[locale]"'
            . 'value="' . $this->getLocale()->getLocaleCode() . '"' . $this->_getUnboundFormAttribute() . '>';
        return $html;
    }

    /**
     * @return array<mixed>|string|null
     */
    #[\Override]
    public function getEscapedValue(?string $index = null): array|string|null
    {
        return $this->getValue($index);
    }

    /**
     * @return ($index is null ? DateFilterValue|null : string|null)
     */
    public function getValue(?string $index = null): array|string|null
    {
        if ($index) {
            if ($data = $this->getData('value', 'orig_' . $index)) {
                return $data;//date('Y-m-d', strtotime($data));
            }
            return null;
        }
        $value = $this->getData('value');
        if (is_array($value)) {
            $value['date'] = true;
        }
        return $value;
    }

    /**
     * @return DateFilterValue|null the from and to dates of the filter, or null for no filter
     */
    #[\Override]
    public function getCondition(): ?array
    {
        return $this->getValue();
    }

    /**
     * @param StringTree|string|null $value
     */
    public function setValue(array|string|null $value): static
    {
        $value = is_array($value) ? array_filter(array_intersect_key($value, array_flip(['from', 'to', 'locale'])), is_string(...)) : null;
        if (isset($value['locale'])) {
            if (!empty($value['from'])) {
                $value['orig_from'] = $value['from'];
                $value['from'] = $this->_convertDate($this->stripTags($value['from']), $value['locale']);
            }
            if (!empty($value['to'])) {
                $value['orig_to'] = $value['to'];
                $value['to'] = $this->_convertDate($this->stripTags($value['to']), $value['locale']);
            }
        }
        if (empty($value['from']) && empty($value['to'])) {
            $value = null;
        }
        $this->setData('value', $value);
        return $this;
    }

    /**
     * Retrieve locale
     */
    public function getLocale(): Mage_Core_Model_Locale
    {
        if (!$this->_locale) {
            $this->_locale = Mage::app()->getLocale();
        }
        return $this->_locale;
    }

    /**
     * Convert given date to default (UTC) timezone
     */
    protected function _convertDate(string $date, string $locale): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            // Validate that the date is actually valid (not just format)
            $dateTime = DateTime::createFromFormat(Mage_Core_Model_Locale::DATE_FORMAT, $date);
            if ($dateTime && $dateTime->format(Mage_Core_Model_Locale::DATE_FORMAT) === $date) {
                return Mage::app()->getLocale()->storeToUtc(null, $date)->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
            }
        }

        return null;
    }
}
