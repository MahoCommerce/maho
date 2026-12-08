<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Filter;

class Sprintf
{
    protected string $_format;
    protected ?int $_decimals = null;
    protected string $_decPoint;
    protected string $_thousandsSep;

    public function __construct(string $format, ?int $decimals = null, string $decPoint = '.', string $thousandsSep = ',')
    {
        $this->_format = $format;
        $this->_decimals = $decimals;
        $this->_decPoint = $decPoint;
        $this->_thousandsSep = $thousandsSep;
    }

    public function filter(float|int|string|null $value): string
    {
        if (!is_null($this->_decimals)) {
            $value = number_format((float) $value, $this->_decimals
, $this->_decPoint, $this->_thousandsSep);
        }
        $value = sprintf($this->_format, $value);
        return $value;
    }
}
