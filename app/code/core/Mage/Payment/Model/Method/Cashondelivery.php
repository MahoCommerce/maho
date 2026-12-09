<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

class Mage_Payment_Model_Method_Cashondelivery extends Mage_Payment_Model_Method_Abstract
{
    /**
     * Payment method code
     */
    #[\Override]
    protected ?string $_code  = 'cashondelivery';

    /**
     * Cash On Delivery payment block paths
     */
    #[\Override]
    protected string $_formBlockType = 'payment/form_cashondelivery';
    #[\Override]
    protected string $_infoBlockType = 'payment/info';

    /**
     * Get instructions text from config
     */
    #[\Override]
    public function getInstructions(): string
    {
        return trim((string) $this->getConfigData('instructions'));
    }

    /**
     * Not available for quote without delivery
     */
    #[\Override]
    public function isApplicableToQuote(?Mage_Sales_Model_Quote $quote, ?int $checksBitMask): bool
    {
        if ($quote->getIsVirtual()) {
            return false;
        }
        return parent::isApplicableToQuote($quote, $checksBitMask);
    }
}
