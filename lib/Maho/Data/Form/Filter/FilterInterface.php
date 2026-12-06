<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Form\Filter;

interface FilterInterface
{
    /**
     * Returns the result of filtering $value
     *
     * @return string|null
     */
    public function inputFilter(string $value);

    /**
     * Returns the result of filtering $value
     *
     * @return string
     */
    public function outputFilter(string $value);
}
