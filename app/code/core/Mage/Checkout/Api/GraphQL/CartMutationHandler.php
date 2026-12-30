<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

namespace Mage\Checkout\Api\GraphQL;

use Mage\Checkout\Api\CartRequest;
use Mage\Checkout\Api\Cart;
use Mage\Checkout\Api\CartMapper;
use Maho\ApiPlatform\Exception\ValidationException;
use Maho\ApiPlatform\Http\RequestInput;
use Maho\ApiPlatform\Security\AdminAcl;
use Maho\ApiPlatform\Trait\AdminQuoteTrait;
use Maho\Giftcard\Api\GiftCard;

/**
 * Cart Mutation Handler.
 *
 * Handles all cart-related GraphQL operations for admin API.
 * Uses CartMapper::mapQuoteToCart() for DTO building to ensure
 * events (api_cart_dto_build) and extensions fire consistently.
 *
 * @phpstan-import-type AdminContext from \Maho\ApiPlatform\Controller\AdminGraphQlController
 * The variables of a GraphQL operation, by name, as the client sent them.
 * @phpstan-type Variables array<string, mixed>
 * A cart as \Mage\Checkout\Api\Cart::toArray() gives it: the properties of the Cart resource by name.
 * @phpstan-type CartArray array<string, mixed>
 */
class CartMutationHandler
{
    use AdminQuoteTrait;

    private readonly \Mage_Checkout_Service_Cart $cartService;

    public function __construct(private CartMapper $cartMapper)
    {
        $this->cartService = \Mage::getService('checkout/cart');
    }

    /**
     * Handle getCart query
     *
     * @param Variables $variables
     * @return array{cart: CartArray|null}
     */
    public function handleGetCart(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $input = RequestInput::of($variables);
        $quote = CartRequest::load($input->int('cartId', 'id'), $input->string('maskedId'));
        return ['cart' => $quote ? $this->mapCart($quote) : null];
    }

    /**
     * Handle createCart mutation
     *
     * @param Variables $variables
     * @param AdminContext $context
     * @return array{createCart: CartArray}
     */
    public function handleCreateCart(array $variables, array $context): array
    {
        AdminAcl::checkResource(Cart::class);
        $input = RequestInput::of($variables);
        $quote = $this->cartService->create($input->int('customerId') ?: null, $input->int('storeId') ?? $context['store_id']);
        $mapped = $this->mapCart($quote);
        $mapped['maskedId'] = $quote->getData('masked_quote_id');
        return ['createCart' => $mapped];
    }

    /**
     * Handle addToCart mutation
     *
     * @param Variables $variables
     * @return array{addToCart: CartArray}
     */
    public function handleAddToCart(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        // A field can be a variable of its own or a key of the input variable
        $fields = array_filter($variables, static fn(mixed $value): bool => $value !== null)
            + (RequestInput::of($variables)->array('input') ?? []);
        if (($fields['customPrice'] ?? null) === '') {
            unset($fields['customPrice']);
        }
        $input = RequestInput::of($fields);
        $cartId = $input->int('cartId');
        $sku = $input->string('sku');
        // Admin-only surface (AdminAcl gate above), so no extra gate on the price override
        $customPrice = $input->float('customPrice');

        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        if (!$sku) {
            throw ValidationException::requiredField('sku');
        }
        $quote = $this->loadAdminQuote($cartId);
        $this->cartService->addProduct(
            $quote,
            $this->cartService->getProductBySku($sku, (int) $quote->getStoreId()),
            CartRequest::buildBuyRequest($fields),
            \Mage_Checkout_Model_Actor::Staff,
            $customPrice,
        );

        return ['addToCart' => $this->mapCart($quote)];
    }

    /**
     * Handle updateQty mutation
     *
     * @param Variables $variables
     * @return array{updateQty: CartArray}
     */
    public function handleUpdateQty(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $input = RequestInput::of($variables);
        $cartId = $input->int('cartId');
        $itemId = $input->int('itemId');
        $qty = $input->float('qty');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        if (!$itemId) {
            throw ValidationException::requiredField('itemId');
        }
        if ($qty === null) {
            throw ValidationException::requiredField('qty');
        }
        $quote = $this->loadAdminQuote($cartId);
        $quote = $this->cartService->updateItems($quote, [$itemId => $qty]);
        return ['updateQty' => $this->mapCart($quote)];
    }

    /**
     * Handle removeItem mutation
     *
     * @param Variables $variables
     * @return array{removeItem: CartArray}
     */
    public function handleRemoveItem(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $input = RequestInput::of($variables);
        $cartId = $input->int('cartId');
        $itemId = $input->int('itemId');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        if (!$itemId) {
            throw ValidationException::requiredField('itemId');
        }
        $quote = $this->loadAdminQuote($cartId);
        $quote = $this->cartService->removeItem($quote, $itemId);
        return ['removeItem' => $this->mapCart($quote)];
    }


    /**
     * Handle applyCoupon mutation
     *
     * @param Variables $variables
     * @return array{applyCoupon: CartArray}
     */
    public function handleApplyCoupon(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $input = RequestInput::of($variables);
        $cartId = $input->int('cartId');
        $couponCode = $input->string('couponCode') ?? '';
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        $quote = $this->loadAdminQuote($cartId);

        // One code field takes a coupon code or a gift card code
        $this->cartService->applyCode($quote, $couponCode, \Mage_Checkout_Model_Actor::Staff);

        return ['applyCoupon' => $this->mapCart($quote)];
    }

    /**
     * Handle removeCoupon mutation
     *
     * @param Variables $variables
     * @return array{removeCoupon: CartArray}
     */
    public function handleRemoveCoupon(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $cartId = RequestInput::of($variables)->int('cartId');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        $quote = $this->loadAdminQuote($cartId);
        $this->cartService->removeCoupon($quote);
        return ['removeCoupon' => $this->mapCart($quote)];
    }

    /**
     * Handle assignCustomerToCart mutation
     *
     * @param Variables $variables
     * @return array{assignCustomerToCart: CartArray}
     */
    public function handleAssignCustomer(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $input = RequestInput::of($variables);
        $cartId = $input->int('cartId');
        $customerId = $input->int('customerId');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        $quote = $this->loadAdminQuote($cartId);
        $customer = \Mage::getModel('customer/customer');
        if ($customerId) {
            $customer->load($customerId);
        }
        $quote = $this->cartService->assignCustomer($quote, $customer);
        return ['assignCustomerToCart' => $this->mapCart($quote)];
    }

    /**
     * Handle checkGiftCardBalance query
     *
     * @param Variables $variables
     * @return array{checkGiftCardBalance: array{code: ?string, currency: string, balance: float, status: ?string, isValid: bool, expiresAt: ?string}}
     */
    public function handleCheckGiftCardBalance(array $variables): array
    {
        AdminAcl::checkResource(GiftCard::class);
        $code = RequestInput::of($variables)->string('code');
        if (!$code) {
            throw ValidationException::requiredField('code');
        }
        /** @var \Maho_Giftcard_Service_Giftcard $service */
        $service = \Mage::getService('giftcard/giftcard');
        $giftcard = $service->getByCode($code);
        ['balance' => $balance, 'currency' => $currencyCode] = $service->getDisplayBalance($giftcard, \Mage::app()->getStore());
        return ['checkGiftCardBalance' => [
            'code' => $giftcard->getCode(),
            'currency' => $currencyCode,
            'balance' => $balance,
            'status' => $giftcard->getStatus(),
            'isValid' => $giftcard->isValid(),
            'expiresAt' => $giftcard->getExpiresAt(),
        ]];
    }

    /**
     * Handle applyGiftCard mutation
     *
     * @param Variables $variables
     * @return array{applyGiftcardToCart: CartArray}
     */
    public function handleApplyGiftCard(array $variables): array
    {
        AdminAcl::checkResource(GiftCard::class);
        $input = RequestInput::of($variables);
        $cartId = $input->int('cartId');
        // Accept both 'code' and 'giftcardCode' parameter names
        $code = $input->string('code', 'giftcardCode');
        $amount = $input->float('amount');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        if (!$code) {
            throw ValidationException::requiredField('code');
        }

        $quote = $this->loadAdminQuote($cartId);

        \Mage::getService('giftcard/giftcard')->applyToCart($quote, $code, $amount, \Mage_Checkout_Model_Actor::Staff);

        return ['applyGiftcardToCart' => $this->mapCart($quote)];
    }

    /**
     * Handle removeGiftCard mutation
     *
     * @param Variables $variables
     * @return array{removeGiftcardFromCart: CartArray}
     */
    public function handleRemoveGiftCard(array $variables): array
    {
        AdminAcl::checkResource(GiftCard::class);
        $input = RequestInput::of($variables);
        $cartId = $input->int('cartId');
        // Accept both 'code' and 'giftcardCode' parameter names
        $code = $input->string('code', 'giftcardCode');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }
        if (!$code) {
            throw ValidationException::requiredField('code');
        }

        $quote = $this->loadAdminQuote($cartId);

        \Mage::getService('giftcard/giftcard')->removeFromCart($quote, $code);

        return ['removeGiftcardFromCart' => $this->mapCart($quote)];
    }

    /**
     * Handle availableShippingMethods query
     *
     * @param Variables $variables
     * @return array{availableShippingMethods: list<array{carrierCode: string, carrierTitle: string, methodCode: string, methodTitle: string, amount: float, currency: string, available: bool, errorMessage: string|null}>}
     */
    public function handleShippingMethods(array $variables): array
    {
        AdminAcl::checkResource(Cart::class);
        $cartId = RequestInput::of($variables)->int('cartId');
        if (!$cartId) {
            throw ValidationException::requiredField('cartId');
        }

        $quote = $this->cartService->refreshShippingRates($this->loadAdminQuote($cartId));
        $currency = $this->cartService->inQuoteStoreScope($quote, fn(): string => $quote->getStore()->getCurrentCurrencyCode());

        // CartMapper owns the rate mapping, so REST and GraphQL give the same methods at the same price
        $methods = [];
        foreach ($this->cartMapper->getShippingMethodsOfCart($quote) as $method) {
            $methods[] = [
                'carrierCode' => $method['carrierCode'],
                'carrierTitle' => $method['carrierTitle'],
                'methodCode' => $method['methodCode'],
                'methodTitle' => $method['methodTitle'],
                'amount' => $method['price'],
                'currency' => $currency,
                'available' => $method['available'],
                'errorMessage' => $method['errorMessage'],
            ];
        }

        return ['availableShippingMethods' => $methods];
    }

    /**
     * Map cart/quote to array format
     *
     * @return CartArray
     */
    public function mapCart(\Mage_Sales_Model_Quote $quote): array
    {
        // Use CartMapper for consistent DTO building (fires api_cart_dto_build + api_cart_item_dto_build)
        $dto = $this->cartMapper->mapQuoteToCart($quote);
        $data = $dto->toArray();

        // maskedId is the real, CSPRNG-generated masked_quote_id (set by CartMapper).
        // Never derive it from the quote id, that would be reversible and guessable.

        // appliedGiftcards and per-item data are already populated by
        // CartMapper::mapQuoteToCart(), so REST and GraphQL share one source.
        return $data;
    }
}
