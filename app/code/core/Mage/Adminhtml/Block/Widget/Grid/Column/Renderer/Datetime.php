<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Datetime extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    protected ?IntlDateFormatter $_formatter = null;

    protected function _getFormatter(?string $locale = null): IntlDateFormatter
    {
        return $this->_formatter ??= new IntlDateFormatter(
            $locale ?? Mage::app()->getLocale()->getLocaleCode(),
            IntlDateFormatter::MEDIUM,
            IntlDateFormatter::MEDIUM,
            (string) Mage::app()->getStore()->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE) ?: null,
        );
    }

    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        if ($data = $this->_getValue($row)) {
            try {
                $useTimezone = $this->getColumn()->getUseTimezone() ?? true;
                $locale = $this->getColumn()->getLocale();
                $locale = $locale === null ? null : (string) $locale;


                $dateObj = $useTimezone
                    ? Mage::app()->getLocale()->utcToStore(null, $data)
                    : new DateTime((string) $data);

                return (string) $this->_getFormatter($locale)->format($dateObj);
            } catch (Exception) {
                // Fallback to simple format
                try {
                    $dateObj = Mage::app()->getLocale()->utcToStore(null, $data);
                    return $dateObj->format('M j, Y, g:i:s A');
                } catch (Exception) {
                    return (string) $data;
                }
            }
        }
        return (string) $this->getColumn()->getDefault();
    }
}
