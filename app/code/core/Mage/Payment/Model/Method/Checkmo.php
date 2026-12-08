<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

class Mage_Payment_Model_Method_Checkmo extends Mage_Payment_Model_Method_Abstract
{
    #[\Override]
    protected ?string $_code  = 'checkmo';
    #[\Override]
    protected string $_formBlockType = 'payment/form_checkmo';
    #[\Override]
    protected string $_infoBlockType = 'payment/info_checkmo';

    /**
     * Assign data to info model instance
     *
     * @param \Maho\DataObject|array<string, mixed> $data
     * @return $this
     */
    #[\Override]
    public function assignData(Maho\DataObject|array $data): static
    {
        $details = [];
        if ($this->getPayableTo()) {
            $details['payable_to'] = $this->getPayableTo();
        }
        if ($this->getMailingAddress()) {
            $details['mailing_address'] = $this->getMailingAddress();
        }
        if (!empty($details)) {
            $this->getInfoInstance()->setAdditionalData(Mage::helper('core')->jsonEncode($details));
        }
        return $this;
    }

    /**
     * @return string
     */
    public function getPayableTo(): ?string
    {
        return $this->getConfigData('payable_to');
    }

    /**
     * @return string
     */
    public function getMailingAddress(): ?string
    {
        return $this->getConfigData('mailing_address');
    }
}
