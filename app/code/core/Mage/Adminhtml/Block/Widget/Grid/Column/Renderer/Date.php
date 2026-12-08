<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Date extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    #[\Override]
    protected ?int $_defaultWidth = 160;
    protected ?IntlDateFormatter $_formatter = null;

    protected function _getFormatter(): IntlDateFormatter
    {
        return $this->_formatter ??= new IntlDateFormatter(
            Mage::app()->getLocale()->getLocaleCode(),
            IntlDateFormatter::MEDIUM,
            IntlDateFormatter::NONE,
            (string) Mage::app()->getStore()->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE) ?: null,
        );
    }

    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        if ($data = $row->getData($this->getColumn()->getIndex())) {
            try {
                if ($this->getColumn()->getGmtoffset()) {
                    $dateObj = Mage::app()->getLocale()->utcToStore(null, $data);
                } else {
                    $dateObj = new DateTime((string) $data);
                }

                return (string) $this->_getFormatter()->format($dateObj);
            } catch (Exception) {
                // Fallback to simple format
                try {
                    if ($this->getColumn()->getTimezone()) {
                        $dateObj = Mage::app()->getLocale()->utcToStore(null, $data);
                    } else {
                        $dateObj = new DateTime((string) $data);
                    }
                    return $dateObj->format('M j, Y');
                } catch (Exception) {
                    return (string) $data;
                }
            }
        }
        return (string) $this->getColumn()->getDefault();
    }
}
