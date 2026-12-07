<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

/**
 * Class Mage_Checkout_Block_Agreements
 *
 * @package    Mage_Checkout
 *
 * @method bool hasAgreements()
 */
class Mage_Checkout_Block_Agreements extends Mage_Core_Block_Template
{
    /**
     * @return list<Mage_Checkout_Model_Agreement>
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getAgreements(): array
    {
        if (!$this->hasAgreements()) {
            $this->setAgreements(Mage::getService('checkout/agreement')->getActive(
                (int) Mage::app()->getStore()->getId(),
                $this->getLocation(),
            ));
        }
        return $this->getData('agreements');
    }

    /**
     * The place where the block shows, a Mage_Checkout_Model_Agreement::LOCATION_* value. A layout sets it.
     */
    public function getLocation(): string
    {
        return (string) ($this->getData('location') ?: Mage_Checkout_Model_Agreement::LOCATION_CHECKOUT);
    }

    public function setLocation(string $value): static
    {
        return $this->setData('location', $value);
    }

    /**
     * @param list<Mage_Checkout_Model_Agreement> $value
     */
    public function setAgreements(array $value): static
    {
        return $this->setData('agreements', $value);
    }

    /**
     * The content of $agreement with its template directives resolved. A text agreement stays
     * literal: the template escapes it.
     */
    public function getProcessedContent(Mage_Checkout_Model_Agreement $agreement): string
    {
        $content = $agreement->getContent();
        return $content === null ? '' : $this->process($content, $agreement);
    }

    public function getProcessedCheckboxText(Mage_Checkout_Model_Agreement $agreement): string
    {
        $text = $agreement->getCheckboxText();
        return $text === null ? '' : $this->process($text, $agreement);
    }

    /**
     * The CMS page processor resolves {{store}}, {{block}} and {{widget}}.
     */
    private function process(string $text, Mage_Checkout_Model_Agreement $agreement): string
    {
        if ($agreement->getIsHtml() !== true || $text === '') {
            return $text;
        }
        return (string) Mage::helper('cms')->getPageTemplateProcessor()->filter($text);
    }
}
