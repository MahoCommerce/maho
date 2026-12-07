<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

declare(strict_types=1);

interface Mage_Widget_Block_Interface
{
    /**
     * Produce and return widget's html output
     *
     * @return string
     */
    public function toHtml(): ?string;

    /**
     * Add data to the widget.
     * Retains previous data in the widget.
     *
     * @param array<array-key, mixed> $arr
     * @return Mage_Widget_Block_Interface
     */
    public function addData(array $arr): Mage_Widget_Block_Interface|static;

    /**
     * Overwrite data in the widget.
     *
     * $key can be string or array.
     * If $key is string, the attribute value will be overwritten by $value.
     * If $key is an array, it will overwrite all the data in the widget.
     *
     * @param array-key|array<array-key, mixed> $key
     * @return \Maho\DataObject
     */
    public function setData(array|int|string|null $key, mixed $value = null): Maho\DataObject|static;
}
