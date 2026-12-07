<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Giftcard
 */

declare(strict_types=1);

/**
 * Gift Card Product Type Model
 */
class Maho_Giftcard_Model_Product_Type_Giftcard extends Mage_Catalog_Model_Product_Type_Virtual
{
    public const string TYPE_CODE = 'giftcard';

    /**
     * Check if product can be configured
     * @param Mage_Catalog_Model_Product|null $product
     */
    #[\Override]
    public function canConfigure($product = null): bool
    {
        return true;
    }

    /**
     * Check is product available for sale
     * Gift cards are always available (no stock management)
     * @param Mage_Catalog_Model_Product|null $product
     */
    #[\Override]
    public function isSalable($product = null): bool
    {
        return true;
    }

    /**
     * Delete data specific to this product type
     */
    public function deleteTypeSpecificData(Mage_Catalog_Model_Product $product): void
    {
        // No type-specific data to delete
    }

    /**
     * Prepare additional options/information for order item
     *
     * Transfer gift card fields from request to buyRequest so they get
     * serialized into info_buyRequest by the parent _prepareProduct method.
     *
     * @return array<int, int|string>|string the value of each custom option by option ID, or an error message
     */
    #[\Override]
    protected function _prepareOptions(Maho\DataObject $buyRequest, \Mage_Catalog_Model_Product $product, string $processMode): array|string
    {
        // Transfer gift card fields from request to buyRequest
        $request = Mage::app()->getRequest();
        if ($request->getParam('giftcard_amount') && !$buyRequest->getGiftcardAmount()) {
            $buyRequest->setGiftcardAmount($request->getParam('giftcard_amount'));
        }
        if ($request->getParam('giftcard_recipient_name') && !$buyRequest->getGiftcardRecipientName()) {
            $buyRequest->setGiftcardRecipientName($request->getParam('giftcard_recipient_name'));
        }
        if ($request->getParam('giftcard_recipient_email') && !$buyRequest->getGiftcardRecipientEmail()) {
            $buyRequest->setGiftcardRecipientEmail($request->getParam('giftcard_recipient_email'));
        }
        if ($request->getParam('giftcard_sender_name') && !$buyRequest->getGiftcardSenderName()) {
            $buyRequest->setGiftcardSenderName($request->getParam('giftcard_sender_name'));
        }
        if ($request->getParam('giftcard_sender_email') && !$buyRequest->getGiftcardSenderEmail()) {
            $buyRequest->setGiftcardSenderEmail($request->getParam('giftcard_sender_email'));
        }
        if ($request->getParam('giftcard_message') && !$buyRequest->getGiftcardMessage()) {
            $buyRequest->setGiftcardMessage($request->getParam('giftcard_message'));
        }
        if ($request->getParam('giftcard_delivery_date') && !$buyRequest->getGiftcardDeliveryDate()) {
            $buyRequest->setGiftcardDeliveryDate($request->getParam('giftcard_delivery_date'));
        }

        // Return parent options (product custom options only)
        return parent::_prepareOptions($buyRequest, $product, $processMode);
    }

    /**
     * Prepare product for cart
     * Set custom price based on gift card amount
     *
     * @return list<Mage_Catalog_Model_Product>|string
     * @throws Mage_Core_Exception_Input when the delivery date is not a date in the format Y-m-d, or when a name,
     *     an email or the message is not a text
     * @param Mage_Catalog_Model_Product|null $product
     */
    #[\Override]
    public function prepareForCartAdvanced(Maho\DataObject $buyRequest, $product = null, ?string $processMode = null): array|string
    {
        $result = parent::prepareForCartAdvanced($buyRequest, $product, $processMode);

        if (is_string($result)) {
            return $result; // Error message
        }

        $deliveryDate = $buyRequest->getData('giftcard_delivery_date');
        if ($deliveryDate !== null && $deliveryDate !== ''
            && (!is_string($deliveryDate) || !Mage::helper('giftcard')->isValidDeliveryDate($deliveryDate))
        ) {
            throw new Mage_Core_Exception_Input()->addError(
                'giftcard_delivery_date',
                Mage::helper('giftcard')->__('Please enter the delivery date in the format YYYY-MM-DD.'),
            );
        }
        foreach (array_keys(Maho_Giftcard_Helper_Data::DISPLAY_OPTIONS) as $field) {
            $value = $buyRequest->getData($field);
            if ($value !== null && !is_string($value)) {
                throw new Mage_Core_Exception_Input()->addError($field, Mage::helper('giftcard')->__('Please enter a text value.'));
            }
        }

        // Validate and set the price to the gift card amount
        if ($buyRequest->getGiftcardAmount()) {
            $amount = (float) $buyRequest->getGiftcardAmount();

            // Get the product from result to access its attributes
            $productInstance = $this->getProduct($product);

            // Manually load gift card attributes if not already loaded
            if (!$productInstance->hasData('giftcard_type') && $productInstance->getId()) {
                $attributes = ['giftcard_type', 'giftcard_amounts', 'giftcard_min_amount', 'giftcard_max_amount'];
                foreach ($attributes as $code) {
                    $value = $productInstance->getResource()->getAttributeRawValue(
                        $productInstance->getId(),
                        $code,
                        $productInstance->getStoreId(),
                    );
                    $productInstance->setData($code, $value);
                }
            }

            // Validate custom amount against min/max if type allows custom
            $giftcardType = $productInstance->getGiftcardType();
            if ($giftcardType === 'range' || $giftcardType === 'combined') {
                $minAmount = $productInstance->getGiftcardMinAmount();
                $maxAmount = $productInstance->getGiftcardMaxAmount();

                // For combined type, check if amount matches a fixed value first
                $isFixedAmount = false;
                if ($giftcardType === 'combined') {
                    $allowedAmounts = $productInstance->getData('giftcard_amounts');
                    if ($allowedAmounts) {
                        $amounts = array_map(trim(...), explode(',', $allowedAmounts));
                        $amounts = array_map(floatval(...), $amounts);
                        foreach ($amounts as $allowedAmount) {
                            if (abs($amount - $allowedAmount) < 0.01) {
                                $isFixedAmount = true;
                                break;
                            }
                        }
                    }
                }

                // Only validate min/max for custom amounts
                if (!$isFixedAmount) {
                    if ($minAmount && $amount < (float) $minAmount) {
                        return Mage::helper('giftcard')->__('Gift card amount cannot be less than %s', Mage::app()->getStore()->formatPrice($minAmount));
                    }

                    if ($maxAmount && $amount > (float) $maxAmount) {
                        return Mage::helper('giftcard')->__('Gift card amount cannot be more than %s', Mage::app()->getStore()->formatPrice($maxAmount));
                    }
                }
            }

            // Validate fixed amount is in allowed list
            if ($giftcardType === 'fixed') {
                $allowedAmounts = $productInstance->getData('giftcard_amounts');
                if ($allowedAmounts) {
                    $amounts = array_map(trim(...), explode(',', $allowedAmounts));
                    $amounts = array_map(floatval(...), $amounts);
                    $isValid = array_any($amounts, fn(?float $allowedAmount) => abs($amount - $allowedAmount) < 0.01);

                    if (!$isValid) {
                        return Mage::helper('giftcard')->__('Please select a valid gift card amount');
                    }
                }
            }

            // Set custom price and add additional options for each item
            foreach ($result as $item) {
                $item->setCustomPrice($amount);
                $item->setOriginalCustomPrice($amount);
                if ($item->getProduct()) {
                    $item->getProduct()->setIsSuperMode(true);
                }

                // Add additional options for display in cart/order
                $this->_addAdditionalOptions($item, $buyRequest);
            }
        }

        return $result;
    }

    /**
     * Add additional options for display in cart/order
     */
    protected function _addAdditionalOptions(Mage_Catalog_Model_Product $product, Maho\DataObject $buyRequest): void
    {
        $additionalOptions = Mage::helper('giftcard')->buildAdditionalOptions($buyRequest);

        if ($additionalOptions !== []) {
            $product->addCustomOption('additional_options', Mage::helper('core')->jsonEncode($additionalOptions));
        }
    }

    /**
     * Get final price of product
     */
    public function getPrice(Mage_Catalog_Model_Product $product): float
    {
        // If custom price is set (from cart item), use that
        if ($product->getCustomPrice()) {
            return $product->getCustomPrice();
        }

        // Return minimum possible price for display
        return $this->getMinimumPrice($product);
    }

    /**
     * Get minimum possible price for the gift card
     */
    public function getMinimumPrice(?Mage_Catalog_Model_Product $product = null): float
    {
        $product = $this->getProduct($product);

        // Load gift card attributes if needed
        if (!$product->hasData('giftcard_type') && $product->getId()) {
            $attributes = ['giftcard_type', 'giftcard_amounts', 'giftcard_min_amount'];
            foreach ($attributes as $code) {
                $value = $product->getResource()->getAttributeRawValue(
                    $product->getId(),
                    $code,
                    $product->getStoreId(),
                );
                $product->setData($code, $value);
            }
        }

        // For fixed amounts, return the lowest amount
        $amounts = $product->getData('giftcard_amounts');
        if ($amounts) {
            $amountsArray = array_map(trim(...), explode(',', $amounts));
            $amountsArray = array_filter($amountsArray, fn(?string $a) => is_numeric($a) && $a > 0);
            if ($amountsArray !== []) {
                return (float) min($amountsArray);
            }
        }

        // For custom amounts, return the minimum amount
        $minAmount = $product->getData('giftcard_min_amount');
        if ($minAmount && $minAmount > 0) {
            return (float) $minAmount;
        }

        return 0.0;
    }

    /**
     * Check if product has required options
     * @param Mage_Catalog_Model_Product|null $product
     */
    #[\Override]
    public function hasRequiredOptions($product = null): bool
    {
        // Gift cards always have required options (amount, recipient info)
        return true;
    }

    /**
     * Check if product has options
     * Gift cards always have options (amount selection, recipient info)
     * @param Mage_Catalog_Model_Product|null $product
     */
    #[\Override]
    public function hasOptions($product = null): bool
    {
        return true;
    }

    /**
     * Process buy request to return preconfigured values for form pre-filling
     *
     * This method is called when editing a cart item to restore form field values.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function processBuyRequest(Mage_Catalog_Model_Product $product, Maho\DataObject $buyRequest): array
    {
        return [
            'giftcard_amount' => $buyRequest->getGiftcardAmount(),
            'giftcard_recipient_name' => $buyRequest->getGiftcardRecipientName(),
            'giftcard_recipient_email' => $buyRequest->getGiftcardRecipientEmail(),
            'giftcard_sender_name' => $buyRequest->getGiftcardSenderName(),
            'giftcard_sender_email' => $buyRequest->getGiftcardSenderEmail(),
            'giftcard_message' => $buyRequest->getGiftcardMessage(),
            'giftcard_delivery_date' => $buyRequest->getGiftcardDeliveryDate(),
        ];
    }
}
