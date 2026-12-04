<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

namespace Tests\Helpers;

use Mage_Core_Model_Abstract;

/**
 * The save() of the tax/rate, tax/rule and salesrule/rule services of main, which 26.11 does not have.
 */
final class BackportModelService
{
    /**
     * @template TModel of Mage_Core_Model_Abstract
     * @param TModel $model
     * @return TModel
     */
    public function save(Mage_Core_Model_Abstract $model): Mage_Core_Model_Abstract
    {
        $model->save();
        return $model;
    }
}
