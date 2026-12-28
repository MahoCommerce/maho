<?php

/**
 * A dimension of a plan, with its field, its granularity and its SQL alias.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Report;

use Maho\Report\Definition\Dimension;
use Maho\Report\Definition\Field;
use Maho\Report\Definition\Granularity;

final readonly class PlannedDimension
{
    public function __construct(
        public Dimension $dimension,
        public Field $field,
        public ?Granularity $granularity,
        public string $alias,
    ) {}
}
