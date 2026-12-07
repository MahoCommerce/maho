<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

interface Mage_Adminhtml_Block_Widget_Tab_Interface
{
    /**
     * Return Tab label
     */
    public function getTabLabel(): string;

    /**
     * Return Tab title
     */
    public function getTabTitle(): string;

    /**
     * Can show tab in tabs
     */
    public function canShowTab(): bool;

    /**
     * Tab is hidden
     */
    public function isHidden(): bool;
}
