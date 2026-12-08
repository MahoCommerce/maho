<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

class Maho_Paypal_Model_Resource_Vault_Token extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('paypal/vault_token', 'token_id');
    }

    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        $paypalTokenId = $object->getData('paypal_token_id');
        if ($paypalTokenId !== null && $paypalTokenId !== '') {
            $helper = Mage::helper('core');
            $plaintext = $helper->tryDecrypt($paypalTokenId) ?? $paypalTokenId;
            $object->setData('paypal_token_id_hash', self::hashTokenId($plaintext));
            $object->setData('paypal_token_id', $helper->encrypt($plaintext));
        }
        return parent::_beforeSave($object);
    }

    #[\Override]
    protected function _afterLoad(Mage_Core_Model_Abstract $object): static
    {
        $encrypted = $object->getData('paypal_token_id');
        if ($encrypted !== null && $encrypted !== '') {
            $object->setData('paypal_token_id', Mage::helper('core')->decrypt($encrypted));
        }
        return parent::_afterLoad($object);
    }

    public static function hashTokenId(string $paypalTokenId): string
    {
        return hash('sha256', $paypalTokenId);
    }
}
