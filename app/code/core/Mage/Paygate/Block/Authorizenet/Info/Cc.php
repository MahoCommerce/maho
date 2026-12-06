<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Paygate
 */

class Mage_Paygate_Block_Authorizenet_Info_Cc extends Mage_Payment_Block_Info_Cc
{
    /**
     * Checkout progress information block flag
     *
     * @var bool
     */
    protected $_isCheckoutProgressBlockFlag = true;
    /**
     * Set block template
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('paygate/info/cc.phtml');
    }

    /**
     * Render as PDF
     *
     * @return string
     */
    #[\Override]
    public function toPdf()
    {
        $this->setTemplate('paygate/info/pdf.phtml');
        return $this->toHtml();
    }

    /**
     * Retrieve card info object
     *
     * @return Mage_Payment_Model_Info
     */
    #[\Override]
    public function getInfo()
    {
        $cardInfo = $this->getCardInfoObject();
        if (!$cardInfo instanceof \Maho\DataObject) {
            return parent::getInfo();
        }
        if (!$cardInfo instanceof Mage_Payment_Model_Info) {
            $cardInfo = Mage::getModel('payment/info')->setData($cardInfo->getData());
            $this->setCardInfoObject($cardInfo);
        }
        return $cardInfo;
    }

    /**
     * A card info object has no payment method, so it always renders in secure mode.
     */
    #[\Override]
    public function getIsSecureMode()
    {
        if (!$this->hasIsSecureMode() && $this->getCardInfoObject() instanceof \Maho\DataObject) {
            return true;
        }
        return parent::getIsSecureMode();
    }

    /**
     * Set checkout progress information block flag
     * to avoid showing credit card information from payment quote
     * in Previously used card information block
     *
     * @param bool $flag
     * @return $this
     */
    public function setCheckoutProgressBlock($flag): static
    {
        $this->_isCheckoutProgressBlockFlag = $flag;
        return $this;
    }

    /**
     * Retrieve credit cards info
     *
     * @return list<array<string, mixed>>
     */
    public function getCards(): array
    {
        $cardsData = $this->getMethod()->getCardsStorage()->getCards();
        $cards = [];

        if (is_array($cardsData)) {
            foreach ($cardsData as $cardInfo) {
                $data = [];
                if ($cardInfo->getProcessedAmount()) {
                    $amount = Mage::helper('core')->currency($cardInfo->getProcessedAmount(), true, false);
                    $data[Mage::helper('paygate')->__('Processed Amount')] = $amount;
                }
                if ($cardInfo->getBalanceOnCard() && is_numeric($cardInfo->getBalanceOnCard())) {
                    $balance = Mage::helper('core')->currency($cardInfo->getBalanceOnCard(), true, false);
                    $data[Mage::helper('paygate')->__('Remaining Balance')] = $balance;
                }
                $this->setCardInfoObject($cardInfo);
                $cards[] = array_merge($this->getSpecificInformation(), $data);
                $this->unsCardInfoObject();
                $this->_paymentSpecificInformation = null;
            }
        }
        if ($this->getInfo()->getCcType() && $this->_isCheckoutProgressBlockFlag) {
            $cards[] = $this->getSpecificInformation();
        }
        return $cards;
    }
}
