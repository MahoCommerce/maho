<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

interface Mage_Adminhtml_Block_Widget_Grid_Massaction_Item_Additional_Interface
{
    /**
     * @param array<string, array<string, mixed>> $configuration the element data by element ID
     */
    public function createFromConfiguration(array $configuration): static;
}
