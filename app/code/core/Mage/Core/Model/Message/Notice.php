<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Message_Notice extends Mage_Core_Model_Message_Abstract
{
    /**
     * Mage_Core_Model_Message_Notice constructor.
     */
    public function __construct(string $code)
    {
        parent::__construct(Mage_Core_Model_Message::NOTICE, $code);
    }
}
