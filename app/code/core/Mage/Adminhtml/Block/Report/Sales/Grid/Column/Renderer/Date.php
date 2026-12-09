<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Report_Sales_Grid_Column_Renderer_Date extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Date
{
    protected function _getFormat(): string
    {
        $column = $this->getColumn();
        return (string) $column->getFormat()
            ?: Mage::app()->getLocale()->getDateFormatByPeriodType($column->getPeriodType() === null ? null : (string) $column->getPeriodType());
    }

    #[\Override]
    protected function _getFormatter(): IntlDateFormatter
    {
        return $this->_formatter ??= new IntlDateFormatter(
            Mage::app()->getLocale()->getLocaleCode(),
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            null,
            null,
            $this->_getFormat(),
        );
    }

    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $column = $this->getColumn();
        if ($data = $row->getData($column->getIndex())) {
            // A year period holds only the year. DateTime reads '2018' as a clock time.
            if ($column->getPeriodType() === 'year' && !$column->getFormat()) {
                return (string) $data;
            }
            try {
                $dateObj = ($column->getGmtoffset())
                    ? Mage::app()->getLocale()->utcToStore(null, $data)
                    : new DateTime((string) $data);

                return (string) $this->_getFormatter()->format($dateObj);
            } catch (Exception) {
                try {
                    $dateObj = ($column->getTimezone())
                        ? Mage::app()->getLocale()->utcToStore(null, $data)
                        : new DateTime((string) $data);

                    return (string) $this->_getFormatter()->format($dateObj);
                } catch (Exception) {
                    // Final fallback: return raw data
                    return (string) $data;
                }
            }
        }
        return (string) $column->getDefault();
    }
}
