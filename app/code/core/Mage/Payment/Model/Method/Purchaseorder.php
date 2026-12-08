<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

class Mage_Payment_Model_Method_Purchaseorder extends Mage_Payment_Model_Method_Abstract
{
    #[\Override]
    protected ?string $_code  = 'purchaseorder';
    #[\Override]
    protected string $_formBlockType = 'payment/form_purchaseorder';
    #[\Override]
    protected string $_infoBlockType = 'payment/info_purchaseorder';

    /**
     * Assign data to info model instance
     *
     * @param \Maho\DataObject|array<string, mixed> $data
     */
    #[\Override]
    public function assignData(Maho\DataObject|array $data): static
    {
        if (!($data instanceof \Maho\DataObject)) {
            $data = new \Maho\DataObject($data);
        }

        $poNumber = $data->getPoNumber();
        $this->getInfoInstance()->setPoNumber($poNumber === null ? null : (string) $poNumber);

        return $this;
    }
}
