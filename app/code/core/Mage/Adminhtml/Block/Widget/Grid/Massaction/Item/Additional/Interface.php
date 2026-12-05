<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * One field that a mass action shows after the select: the form element settings and, for a select, the
 * options by value
 * @phpstan-type AdditionalField array{name: string, type: string, label?: string, class?: string, values?: array<array-key, string|array{value: int|string, label: string}>}
 */
interface Mage_Adminhtml_Block_Widget_Grid_Massaction_Item_Additional_Interface
{
    /**
     * @param array<string, AdditionalField> $configuration the element data by element ID
     */
    public function createFromConfiguration(array $configuration): static;
}
