<?php

/**
 * A client fault: the carrier no longer offers the shipping method of the cart, or its price changed. The cart has
 * the new rates, so the customer can select a shipping method again.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

class Mage_Sales_Exception_ShippingRateChanged extends Mage_Core_Exception_Conflict {}
