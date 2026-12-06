<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ConfigurableSwatches
 */

declare(strict_types=1);

class Mage_ConfigurableSwatches_Helper_Swatchdimensions extends Mage_Core_Helper_Abstract
{
    public const string AREA_DETAIL = 'product_detail_dimensions';
    public const string AREA_LISTING = 'product_listing_dimensions';
    public const string AREA_LAYER = 'layered_nav_dimensions';

    public const string DIM_WIDTH = 'width';
    public const string DIM_HEIGHT = 'height';

    #[\Override]
    protected $_moduleName = 'Mage_ConfigurableSwatches';

    /**
     * The buffer between the "inner" and "outer" dimensions of a swatch
     *
     * @var int
     */
    protected $_dimensionBuffer = 2;

    /**
     * Get any dimension
     *
     * @return int
     */
    public function getDimension(string $area, string $dimension, bool $outer = false): int|float
    {
        $dimension = Mage::getStoreConfigAsInt(
            Mage_ConfigurableSwatches_Helper_Data::CONFIG_PATH_BASE . '/' . $area . '/' . $dimension,
        );
        if ($outer) {
            $dimension += $this->_dimensionBuffer;
        }
        return $dimension;
    }

    /**
     * Get inner width for any area
     *
     * @return int
     */
    public function getInnerWidth(string $area): int|float
    {
        return $this->getDimension($area, self::DIM_WIDTH);
    }

    /**
     * Get inner height for any area
     *
     * @return int
     */
    public function getInnerHeight(string $area): int|float
    {
        return $this->getDimension($area, self::DIM_HEIGHT);
    }

    /**
     * Get outer width for any area
     *
     * @return int
     */
    public function getOuterWidth(string $area): int|float
    {
        return $this->getDimension($area, self::DIM_WIDTH, true);
    }

    /**
     * Get outer height for any area
     *
     * @return int
     */
    public function getOuterHeight(string $area): int|float
    {
        return $this->getDimension($area, self::DIM_HEIGHT, true);
    }
}
