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
 * @phpstan-import-type DateFilterValue from Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Date
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Datetime extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Date
{
    /**
     * @return ($index is null ? DateFilterValue|null : string|null)
     */
    #[\Override]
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
            $value['datetime'] = true;
        }
        if (!empty($value['to']) && !$this->getColumn()->getFilterTime()) {
            try {
                $dateTime = new DateTime($value['to']);

                // Set timezone to store timezone
                $storeTimezone = Mage::app()->getStore()->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE);
                $dateTime->setTimezone(new DateTimeZone($storeTimezone));

                // Set to end of day (23:59:59) - DST-safe
                $dateTime->setTime(23, 59, 59);

                // Convert to UTC
                $dateTime->setTimezone(new DateTimeZone(Mage_Core_Model_Locale::DEFAULT_TIMEZONE));

                // Update the value with the processed date string
                $value['to'] = $dateTime->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
            } catch (Exception) {
            }
        }
        return $value;
    }

    /**
     * Convert given date to default (UTC) timezone
     *
     * @param string $date
     * @param string $locale
     */
    #[\Override]
    protected function _convertDate($date, $locale): ?string
    {
        if ($this->getColumn()->getFilterTime()) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $date)) {
                // Validate that the datetime is actually valid (not just format)
                $dateTime = DateTime::createFromFormat(Mage_Core_Model_Locale::HTML5_DATETIME_FORMAT, substr($date, 0, 16));
                if ($dateTime && $dateTime->format(Mage_Core_Model_Locale::HTML5_DATETIME_FORMAT) === substr($date, 0, 16)) {
                    return Mage::app()->getLocale()->storeToUtc(null, $date)->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
                }
            }
        }

        return parent::_convertDate($date, $locale);
    }

    #[\Override]
    public function getHtml(): string
    {
        $fromLabel = Mage::helper('adminhtml')->__('From');
        $toLabel = Mage::helper('adminhtml')->__('To');
        $htmlId = $this->_getHtmlId() . time();

        // Determine input type based on whether time is needed
        $inputType = $this->getColumn()->getFilterTime() ? 'datetime-local' : 'date';

        // Convert values to ISO format for native inputs
        $fromValue = '';
        $toValue = '';
        $isDateOnly = !$this->getColumn()->getFilterTime();

        $dateFormat = $isDateOnly ? Mage_Core_Model_Locale::DATE_FORMAT : Mage_Core_Model_Locale::HTML5_DATETIME_FORMAT;

        if ($fromDate = $this->getValue('from')) {
            $fromValue = Mage::app()->getLocale()->utcToStore(null, $fromDate)->format($dateFormat);
        }

        if ($toDate = $this->getValue('to')) {
            $toValue = Mage::app()->getLocale()->utcToStore(null, $toDate)->format($dateFormat);
        }

        $html = '<div class="range"><div class="range-line date">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($fromLabel) . '">&ge;</span>'
            . '<input type="' . $inputType . '" name="' . $this->_getHtmlName() . '[from]" id="' . $htmlId . '_from"'
                . ' aria-label="' . $this->quoteEscape($fromLabel) . '" title="' . $this->quoteEscape($fromLabel) . '"'
                . ' value="' . $this->escapeHtml($fromValue) . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '>'
            . '</div>';
        $html .= '<div class="range-line date">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($toLabel) . '">&le;</span>'
            . '<input type="' . $inputType . '" name="' . $this->_getHtmlName() . '[to]" id="' . $htmlId . '_to"'
                . ' aria-label="' . $this->quoteEscape($toLabel) . '" title="' . $this->quoteEscape($toLabel) . '"'
                . ' value="' . $this->escapeHtml($toValue) . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '>'
            . '</div></div>';
        $html .= '<input type="hidden" name="' . $this->_getHtmlName() . '[locale]"'
            . ' value="' . $this->getLocale()->getLocaleCode() . '"' . $this->_getUnboundFormAttribute() . '>';
        return $html;
    }

    /**
     * Return escaped value for calendar
     *
     * @param ?string $index
     * @return string|array<mixed>
     */
    #[\Override]
    public function getEscapedValue($index = null): array|string|null
    {
        return $this->escapeHtml($this->getValue($index));
    }
}
