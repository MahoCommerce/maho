<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

class Mage_Payment_Model_Method_Cc extends Mage_Payment_Model_Method_Abstract
{
    #[\Override]
    protected string $_formBlockType = 'payment/form_cc';
    #[\Override]
    protected string $_infoBlockType = 'payment/info_cc';
    protected bool $_canSaveCc = false;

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
        $toString = static fn(mixed $value): ?string => $value === null ? null : (string) $value;
        $info = $this->getInfoInstance();
        $info->setCcType($toString($data->getCcType()))
            ->setCcOwner($toString($data->getCcOwner()))
            ->setCcLast4(substr((string) $data->getCcNumber(), -4))
            ->setCcNumber($toString($data->getCcNumber()))
            ->setCcCid($toString($data->getCcCid()))
            ->setCcExpMonth($toString($data->getCcExpMonth()))
            ->setCcExpYear($toString($data->getCcExpYear()))
            ->setCcSsIssue($toString($data->getCcSsIssue()))
            ->setCcSsStartMonth($toString($data->getCcSsStartMonth()))
            ->setCcSsStartYear($toString($data->getCcSsStartYear()))
        ;
        return $this;
    }

    /**
     * Prepare info instance for save
     */
    #[\Override]
    public function prepareSave(): static
    {
        $info = $this->getInfoInstance();
        if ($this->_canSaveCc) {
            $info->setCcNumberEnc($info->encrypt($info->getCcNumber()));
        }
        //$info->setCcCidEnc($info->encrypt($info->getCcCid()));
        $info->setCcNumber(null)
            ->setCcCid(null);
        return $this;
    }

    /**
     * Validate payment method information object
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function validate(): static
    {
        /*
        * calling parent validate function
        */
        parent::validate();

        $info = $this->getInfoInstance();
        $errorMsg = false;
        $availableTypes = explode(',', (string) $this->getConfigData('cctypes'));

        $ccNumber = $info->getCcNumber();

        // remove credit card number delimiters such as "-" and space
        $ccNumber = (string) preg_replace('/[\-\s]+/', '', (string) $ccNumber);
        $info->setCcNumber($ccNumber);

        if (in_array($info->getCcType(), $availableTypes)) {
            if ($this->validateCcNum($ccNumber)
                // Other credit card type number validation
                || ($this->otherCcType($info->getCcType()) && $this->validateCcNumOther($ccNumber))
            ) {
                $discoverNetworkRegexp = '/^(30[0-5]\d{13}|3095\d{12}|35(2[8-9]\d{12}|[3-8]\d{13})|36\d{12}'
                    . '|3[8-9]\d{14}|6011(0\d{11}|[2-4]\d{11}|74\d{10}|7[7-9]\d{10}|8[6-9]\d{10}|9\d{11})'
                    . '|62(2(12[6-9]\d{10}|1[3-9]\d{11}|[2-8]\d{12}|9[0-1]\d{11}|92[0-5]\d{10})|[4-6]\d{13}'
                    . '|8[2-8]\d{12})|6(4[4-9]\d{13}|5\d{14}))$/';
                $ccTypeRegExpList = [
                    //Solo, Switch or Maestro. International safe
                    // Solo only
                    'SO' => '/(^(6334)[5-9](\d{11}$|\d{13,14}$))|(^(6767)(\d{12}$|\d{14,15}$))/',
                    // Visa
                    'VI'  => '/^4[0-9]{12}([0-9]{3})?$/',
                    // Master Card
                    'MC'  => '/^(5[1-5][0-9]{14}|2(22[1-9][0-9]{12}|2[3-9][0-9]{13}|[3-6][0-9]{14}|7[0-1][0-9]{13}|720[0-9]{12}))$/',
                    // American Express
                    'AE'  => '/^3[47][0-9]{13}$/',
                    // Discover Network
                    'DI'  => $discoverNetworkRegexp,
                    // Dinners Club (Belongs to Discover Network)
                    'DICL' => $discoverNetworkRegexp,
                    // JCB (Belongs to Discover Network)
                    'JCB' => $discoverNetworkRegexp,

                    // Maestro & Switch
                    'SM' => '/(^(5[0678])\d{11,18}$)|(^(6[^05])\d{11,18}$)|(^(601)[^1]\d{9,16}$)|(^(6011)\d{9,11}$)'
                    . '|(^(6011)\d{13,16}$)|(^(65)\d{11,13}$)|(^(65)\d{15,18}$)'
                    . '|(^(49030)[2-9](\d{10}$|\d{12,13}$))|(^(49033)[5-9](\d{10}$|\d{12,13}$))'
                    . '|(^(49110)[1-2](\d{10}$|\d{12,13}$))|(^(49117)[4-9](\d{10}$|\d{12,13}$))'
                    . '|(^(49118)[0-2](\d{10}$|\d{12,13}$))|(^(4936)(\d{12}$|\d{14,15}$))/',
                ];

                $specifiedCCType = $info->getCcType();
                if (array_key_exists((string) $specifiedCCType, $ccTypeRegExpList)) {
                    $ccTypeRegExp = $ccTypeRegExpList[$specifiedCCType];
                    if (!preg_match($ccTypeRegExp, $ccNumber)) {
                        $errorMsg = Mage::helper('payment')->__('Credit card number mismatch with credit card type.');
                    }
                }
            } else {
                $errorMsg = Mage::helper('payment')->__('Invalid Credit Card Number');
            }
        } else {
            $errorMsg = Mage::helper('payment')->__('Credit card type is not allowed for this payment method.');
        }

        //validate credit card verification number
        if ($errorMsg === false && $this->hasVerification()) {
            $verifcationRegEx = $this->getVerificationRegEx();
            $regExp = $verifcationRegEx[$info->getCcType()] ?? '';
            if (!$info->getCcCid() || !$regExp || !preg_match($regExp, $info->getCcCid())) {
                $errorMsg = Mage::helper('payment')->__('Please enter a valid credit card verification number.');
            }
        }

        if ($info->getCcType() != 'SS' && !$this->_validateExpDate($info->getCcExpYear(), $info->getCcExpMonth())) {
            $errorMsg = Mage::helper('payment')->__('Incorrect credit card expiration date.');
        }

        if ($errorMsg) {
            Mage::throwException($errorMsg);
        }

        return $this;
    }

    public function hasVerification(): bool
    {
        $configData = $this->getConfigData('useccv');
        if (is_null($configData)) {
            return true;
        }
        return (bool) $configData;
    }

    /**
     * @return array<string, string>
     */
    public function getVerificationRegEx(): array
    {
        return [
            'VI' => '/^[0-9]{3}$/', // Visa
            'MC' => '/^[0-9]{3}$/',       // Master Card
            'AE' => '/^[0-9]{4}$/',        // American Express
            'DI' => '/^[0-9]{3}$/',          // Discovery
            'SS' => '/^[0-9]{3,4}$/',
            'SM' => '/^[0-9]{3,4}$/', // Switch or Maestro
            'SO' => '/^[0-9]{3,4}$/', // Solo
            'OT' => '/^[0-9]{3,4}$/',
            'JCB' => '/^[0-9]{3,4}$/', //JCB
        ];
    }

    protected function _validateExpDate(?string $expYear, ?string $expMonth): bool
    {
        $date = Mage::app()->getLocale()->utcToStore();
        if (!$expYear || !$expMonth || ((int) $date->format('Y') > $expYear)
            || ((int) $date->format('Y') == $expYear && (int) $date->format('n') > $expMonth)
        ) {
            return false;
        }
        return true;
    }

    public function otherCcType(?string $type): bool
    {
        return $type == 'OT';
    }

    /**
     * Validate credit card number
     */
    public function validateCcNum(?string $ccNumber): bool
    {
        $cardNumber = strrev((string) $ccNumber);
        $numSum = 0;

        for ($i = 0; $i < strlen($cardNumber); $i++) {
            $currentNum = (int) substr($cardNumber, $i, 1);

            /**
             * Double every second digit
             */
            if ($i % 2 === 1) {
                $currentNum *= 2;
            }

            /**
             * Add digits of 2-digit numbers together
             */
            if ($currentNum > 9) {
                $firstNum = $currentNum % 10;
                $secondNum = ($currentNum - $firstNum) / 10;
                $currentNum = $firstNum + $secondNum;
            }

            $numSum += $currentNum;
        }

        /**
         * If the total has no remainder it's OK
         */
        return ($numSum % 10 === 0);
    }

    /**
     * Other credit cart type number validation
     */
    public function validateCcNumOther(?string $ccNumber): int|false
    {
        return preg_match('/^\\d+$/', (string) $ccNumber);
    }

    /**
     * Check whether there are CC types set in configuration
     */
    #[\Override]
    public function isAvailable(?Mage_Sales_Model_Quote $quote = null): bool
    {
        return $this->getConfigData('cctypes', ($quote ? $quote->getStoreId() : null))
            && parent::isAvailable($quote);
    }
}
