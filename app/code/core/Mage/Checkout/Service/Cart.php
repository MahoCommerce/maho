<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

use Maho\ApiPlatform\Service\StoreDefaults;

/**
 * Creates and finds carts, changes their items, codes, addresses, shipping and payment, and merges them.
 */
class Mage_Checkout_Service_Cart
{
    private const MAX_ITEM_QTY = 10000;

    /** The keys of a payment form that assignData() puts on the quote payment as they are, with no check. */
    public const PAYMENT_RESERVED_KEYS = [
        'additional_data', 'additional_information', 'method_instance',
        'payment_id', 'quote_id', 'parent_id', 'created_at', 'updated_at',
    ];

    /** The shape of a masked cart id, bare of delimiters so a route requirement can reuse it. */
    public const MASKED_ID_PATTERN = '[a-f0-9]{32}';

    /** additional_information key that holds the client payment data the API accepted. */
    public const PAYMENT_ADDITIONAL_DATA_KEY = 'api_additional_data';

    public function isValidMaskedId(mixed $maskedId): bool
    {
        return is_string($maskedId) && preg_match('/^' . self::MASKED_ID_PATTERN . '$/i', $maskedId) === 1;
    }

    /**
     * Create an empty active cart in $storeId, for a customer or, when $customerId is null, for a guest.
     * The masked id of the cart is in its masked_quote_id field.
     */
    public function create(?int $customerId, int $storeId): \Mage_Sales_Model_Quote
    {
        // The store drives pricing and the website of gift cards and coupons, so it must be an active store view.
        try {
            $store = \Mage::app()->getStore($storeId);
        } catch (\Throwable) {
            $store = null;
        }
        if (!$store || !$store->getId() || !$store->getIsActive()) {
            throw new \Mage_Core_Exception("Invalid store: {$storeId}");
        }

        $quote = \Mage::getModel('sales/quote');
        $quote->setStoreId((int) $store->getId());

        if ($customerId) {
            $customer = \Mage::getModel('customer/customer')->load($customerId);
            if (!$customer->getId()) {
                throw new \Mage_Core_Exception("Invalid customer: {$customerId}");
            }
            // setCustomer() also copies the customer group, which prices the cart
            $quote->setCustomer($customer);
            $quote->setCustomerIsGuest(false);
        } else {
            $quote->setCustomerIsGuest();
        }

        $quote->setIsActive();
        $quote->setData('masked_quote_id', $this->generateSecureMaskedId());
        $quote->save();

        return $quote;
    }

    /**
     * Get a cart by its id, in the scope of its own store. Never collects totals: mutations recollect
     * in their service methods, reads collect at the mapping boundary (CartMapper).
     */
    public function getById(int $cartId): ?\Mage_Sales_Model_Quote
    {
        // loadByIdWithoutStore() also finds a cart of another store than the current one, for example from the admin
        /** @var \Mage_Sales_Model_Quote $quote */
        $quote = \Mage::getModel('sales/quote')->loadByIdWithoutStore($cartId);

        if (!$quote->getId()) {
            return null;
        }

        if ($quote->getStoreId()) {
            $quote->setStore(\Mage::app()->getStore($quote->getStoreId()));
        }

        return $this->syncCustomerGroup($quote);
    }

    /**
     * Get an active cart by its masked id.
     */
    public function getByMaskedId(string $maskedId): ?\Mage_Sales_Model_Quote
    {
        $cartId = $this->getCartIdFromMaskedId($maskedId);

        return $cartId ? $this->getById($cartId) : null;
    }

    /**
     * Get the active cart of a customer in $storeId, and create it when the customer has none.
     */
    public function getForCustomer(int $customerId, int $storeId): \Mage_Sales_Model_Quote
    {
        // Scope the lookup to the store. loadByCustomer() otherwise
        // returns the most-recently-updated active quote across all stores, which
        // in a multi-store setup surfaces another store's cart (wrong prices,
        // currency and availability). Mirrors AuthTokenProcessor's grant path.
        $loadQuote = fn(): \Mage_Sales_Model_Quote => \Mage::getModel('sales/quote')
            ->setSharedStoreIds([$storeId])
            ->loadByCustomer($customerId);

        $quote = $loadQuote();
        if (!$quote->getId()) {
            // No active cart: create one. Two concurrent first-time requests can
            // race here and each create an active cart; the loser's cart is then
            // dropped on the next load. That's a rare, low-impact outcome (an
            // empty cart), so we don't serialize creation: the cost of a lock on
            // every cart bootstrap isn't worth guarding against it.
            return $this->create($customerId, $storeId);
        }

        return $this->syncCustomerGroup($quote);
    }

    /**
     * Give an active customer cart the current group of its customer.
     *
     * Change the cart in memory only. A read must not save a cart before the access check.
     */
    private function syncCustomerGroup(\Mage_Sales_Model_Quote $quote): \Mage_Sales_Model_Quote
    {
        $customerId = $quote->getCustomerId();
        if (!$customerId || !$quote->getIsActive()) {
            return $quote;
        }

        $resource = \Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $groupId = $read->fetchOne(
            $read->select()
                ->from($resource->getTableName('customer/entity'), ['group_id'])
                ->where('entity_id = ?', $customerId),
        );
        if ($groupId === false || (int) $groupId === $quote->getCustomerGroupId()) {
            return $quote;
        }

        return $quote->setCustomer(\Mage::getModel('customer/customer')->load($customerId));
    }

    /**
     * Verify the caller has access to this cart. Denials are 404, not 403:
     * cart ids are enumerable ints, so a status that differs from the
     * missing-cart response would leak which ids exist.
     *
     * @throws \Mage_Core_Exception_NoSuchEntity
     */
    public function verifyAccess(
        \Mage_Sales_Model_Quote $quote,
        bool $accessedByMaskedId,
        ?int $authenticatedCustomerId,
        bool $isPrivileged = false,
    ): void {
        // Admins, POS users, API users can access any cart
        if ($isPrivileged) {
            return;
        }

        $cartCustomerId = $quote->getCustomerId() ? (int) $quote->getCustomerId() : null;

        // Customer-owned cart: verify ownership
        if ($cartCustomerId !== null) {
            if ($authenticatedCustomerId === null || $cartCustomerId !== $authenticatedCustomerId) {
                throw new \Mage_Core_Exception_NoSuchEntity('Cart not found');
            }
            return;
        }

        // Guest cart: only the masked ID grants access. The numeric /carts/{id}
        // path is enumerable, so even authenticated customers must not see
        // someone else's pre-login cart through it.
        if (!$accessedByMaskedId) {
            throw new \Mage_Core_Exception_NoSuchEntity('Cart not found');
        }
    }

    /**
     * Add item to cart
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param string $sku Product SKU
     * @param float $qty Quantity
     * @param array $options Custom options (option_id => value)
     * @param float|null $customPrice Unit price override in quote currency (caller must authorize)
     */
    public function addItem(\Mage_Sales_Model_Quote $quote, string $sku, float $qty, array $options = [], ?float $customPrice = null): \Mage_Sales_Model_Quote
    {
        // Validate quantity
        if ($qty <= 0) {
            throw new \Mage_Core_Exception('Quantity must be greater than zero');
        }
        if ($qty > self::MAX_ITEM_QTY) {
            throw new \Mage_Core_Exception('Quantity cannot exceed 10,000');
        }
        if ($customPrice !== null && $customPrice < 0) {
            throw new \Mage_Core_Exception('Custom price cannot be negative');
        }

        // First find product ID by SKU
        $productId = \Mage::getResourceModel('catalog/product')->getIdBySku($sku);

        if (!$productId) {
            throw new \Mage_Core_Exception("Product with SKU '{$sku}' not found");
        }

        $this->logDebug("Adding product {$sku} (ID: {$productId}) to quote {$quote->getId()}, quote store_id: {$quote->getStoreId()}");

        // Load product in the quote's store context to get correct prices
        $product = \Mage::getModel('catalog/product')
            ->setStoreId($quote->getStoreId())
            ->load($productId);

        if (!$product->getId()) {
            throw new \Mage_Core_Exception("Product with SKU '{$sku}' not found");
        }

        // Status gate, addProduct does not check this itself, so without an
        // explicit guard a disabled SKU is addable through the public API.
        if ((int) $product->getStatus() !== \Mage_Catalog_Model_Product_Status::STATUS_ENABLED) {
            throw new \Mage_Core_Exception("Product '{$sku}' is not available");
        }

        // Visibility gate: refuse 'not_visible_individually' simples that
        // aren't part of a configurable. Variants of a configurable are
        // legitimately not-visible-individually and are auto-promoted to the
        // configurable parent below.
        $visibility = (int) $product->getVisibility();
        if ($visibility === \Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE
            && $product->getTypeId() !== \Mage_Catalog_Model_Product_Type::TYPE_SIMPLE
        ) {
            throw new \Mage_Core_Exception("Product '{$sku}' is not available");
        }

        // Check if this simple product is a child of a configurable
        // If so, add the configurable parent with the proper super_attribute options
        $buyRequest = new \Maho\DataObject(['qty' => $qty]);

        // Add custom options, downloadable links, grouped, and bundle params if provided
        // Supports two formats:
        //   Structured: ['options' => [...], 'links' => [...], 'super_group' => [...], 'bundle_option' => [...]] (from GraphQL CartProcessor)
        //   Flat: [optionId => valueId, ...] (from REST GuestCartController)
        if (!empty($options)) {
            if (isset($options['options']) || isset($options['links']) || isset($options['super_group']) || isset($options['bundle_option']) || isset($options['giftcard_amount'])) {
                // Structured format
                if (!empty($options['options'])) {
                    $buyRequest->setData('options', $options['options']);
                }
                if (!empty($options['links'])) {
                    $buyRequest->setData('links', $options['links']);
                }
                if (!empty($options['super_group'])) {
                    $buyRequest->setData('super_group', $options['super_group']);
                }
                if (!empty($options['bundle_option'])) {
                    $buyRequest->setData('bundle_option', $options['bundle_option']);
                }
                if (!empty($options['bundle_option_qty'])) {
                    $buyRequest->setData('bundle_option_qty', $options['bundle_option_qty']);
                }
                foreach ([
                    'giftcard_amount', 'giftcard_sender_name', 'giftcard_sender_email',
                    'giftcard_recipient_name', 'giftcard_recipient_email',
                    'giftcard_message', 'giftcard_delivery_date',
                ] as $gcKey) {
                    if (!empty($options[$gcKey])) {
                        $buyRequest->setData($gcKey, $options[$gcKey]);
                    }
                }
            } else {
                // Flat custom options format (REST)
                $buyRequest->setData('options', $options);
            }
        }

        // Only auto-promote a simple to its configurable parent when the simple
        // is not individually visible. A simple that *is* visible on its own
        // (e.g. POS adding a specific variant SKU) is sold as-is; otherwise we
        // resolve to the parent so the cart shows the configurable, matching
        // storefront behaviour.
        if ($product->getTypeId() === \Mage_Catalog_Model_Product_Type::TYPE_SIMPLE
            && (int) $product->getVisibility() === \Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE
        ) {
            $parentIds = \Mage::getModel('catalog/product_type_configurable')
                ->getParentIdsByChild((int) $productId);

            if (!empty($parentIds)) {
                $parentId = $parentIds[0];
                $this->logDebug("Simple product {$productId} has configurable parent {$parentId}, adding as configurable");

                // Load the configurable parent
                $configurableProduct = \Mage::getModel('catalog/product')
                    ->setStoreId($quote->getStoreId())
                    ->load($parentId);

                if ($configurableProduct->getId()) {
                    // The originally-loaded simple passed the status gate, but the
                    // product actually added to the cart is the configurable parent.
                    // A disabled parent with an enabled child must not be addable.
                    if ((int) $configurableProduct->getStatus() !== \Mage_Catalog_Model_Product_Status::STATUS_ENABLED) {
                        throw new \Mage_Core_Exception("Product '{$sku}' is not available");
                    }

                    // Get the super_attribute values for this simple product
                    $superAttributes = $this->getSuperAttributesForSimple($configurableProduct, $product);

                    if (!empty($superAttributes)) {
                        // Build buy request with super_attribute
                        $buyRequest->setData('product', $parentId);
                        $buyRequest->setData('super_attribute', $superAttributes);

                        // Use the configurable product instead
                        $product = $configurableProduct;
                        $this->logDebug("Using configurable product {$parentId} with super_attributes: " . \Mage::helper('core')->jsonEncode($superAttributes));
                    }
                }
            }
        }

        // If the product is still a not-visible simple at this point, it was not
        // promoted to a configurable parent (no parent, or super-attributes could
        // not be resolved). Such a SKU must not be added directly, as that would
        // bypass the visibility gate. Only genuine configurable variants reach the
        // cart, and always as their configurable parent.
        if ($product->getTypeId() === \Mage_Catalog_Model_Product_Type::TYPE_SIMPLE
            && (int) $product->getVisibility() === \Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE
        ) {
            throw new \Mage_Core_Exception("Product '{$sku}' is not available");
        }

        $this->logDebug("Product loaded: ID={$product->getId()}, StoreId={$product->getStoreId()}, Price={$product->getPrice()}, FinalPrice={$product->getFinalPrice()}");
        // Convert flat date/datetime values to the array format Magento expects
        $currentOptions = $buyRequest->getData('options') ?: [];
        if (!empty($currentOptions)) {
            foreach ($product->getOptions() as $opt) {
                $optId = (string) $opt->getId();
                if (!isset($currentOptions[$optId])) {
                    continue;
                }
                $val = $currentOptions[$optId];
                if (is_string($val) && in_array($opt->getType(), [
                    \Mage_Catalog_Model_Product_Option::OPTION_TYPE_DATE,
                    \Mage_Catalog_Model_Product_Option::OPTION_TYPE_DATE_TIME,
                    \Mage_Catalog_Model_Product_Option::OPTION_TYPE_TIME,
                ], true)) {
                    if ($opt->getType() === \Mage_Catalog_Model_Product_Option::OPTION_TYPE_DATE) {
                        $currentOptions[$optId] = ['date' => $val];
                    } elseif ($opt->getType() === \Mage_Catalog_Model_Product_Option::OPTION_TYPE_DATE_TIME) {
                        $currentOptions[$optId] = ['datetime' => $val];
                    } elseif ($opt->getType() === \Mage_Catalog_Model_Product_Option::OPTION_TYPE_TIME) {
                        $currentOptions[$optId] = ['time' => $val];
                    }
                }
            }
            $buyRequest->setData('options', $currentOptions);
        }

        // Inject API file uploads into buyRequest (prevents forgery, uses DataObject pattern)
        if (!empty($options['options_files'])) {
            $optionsFiles = [];
            foreach ($options['options_files'] as $optionId => $fileData) {
                $optionId = (int) $optionId;
                // Verify this option ID belongs to a file-type option on this product
                $productOption = $product->getOptionById((string) $optionId);
                if (!$productOption || $productOption->getType() !== \Mage_Catalog_Model_Product_Option::OPTION_TYPE_FILE) {
                    throw new \Mage_Core_Exception("Option ID {$optionId} is not a valid file-type option for this product");
                }
                if (!is_array($fileData) || empty($fileData['base64_encoded_data']) || empty($fileData['name'])) {
                    throw new \Mage_Core_Exception("File option {$optionId} requires 'name' and 'base64_encoded_data'");
                }
                $optionsFiles[$optionId] = $fileData;
            }
            if (!empty($optionsFiles)) {
                $buyRequest->setData('options_files', $optionsFiles);
            }
        }
        return $this->inQuoteStoreScope($quote, function () use ($quote, $product, $buyRequest, $customPrice): \Mage_Sales_Model_Quote {
            $result = $quote->addProduct($product, $buyRequest);

            // addProduct returns a string error message on failure
            if (is_string($result)) {
                $this->logDebug("Failed to add product: {$result}");
                throw new \Mage_Core_Exception("Failed to add product: {$result}");
            }

            if ($customPrice !== null) {
                // A persisted id means addProduct() merged into an existing line, and the
                // override would apply to units already in the cart at another price
                // (compared at the column's DECIMAL(12,4) scale, so a re-add of the same value passes)
                $existingOverride = $result->getOriginalCustomPrice();
                if ($result->getId() && ($existingOverride === null || round((float) $existingOverride, 4) !== round($customPrice, 4))) {
                    throw new \Mage_Core_Exception_Conflict('customPrice would reprice units already in the cart; update the existing item instead');
                }
                $result->setCustomPrice($customPrice);
                $result->setOriginalCustomPrice($customPrice);
            }

            $this->collectAndSave($quote);

            return $quote;
        });
    }

    /**
     * Update cart item
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param int $itemId Item ID
     * @param float|null $qty New quantity, null keeps the current one
     * @param float|null $customPrice New unit price override in quote currency (caller must authorize)
     */
    public function updateItem(\Mage_Sales_Model_Quote $quote, int $itemId, ?float $qty, ?float $customPrice = null): \Mage_Sales_Model_Quote
    {
        if ($customPrice !== null && $customPrice < 0) {
            throw new \Mage_Core_Exception('Custom price cannot be negative');
        }

        $item = $quote->getItemById($itemId);

        if (!$item) {
            throw new \Mage_Core_Exception_NoSuchEntity("Cart item with ID '{$itemId}' not found");
        }

        $qty ??= (float) $item->getQty();

        // Validate quantity
        if ($qty <= 0) {
            throw new \Mage_Core_Exception('Quantity must be greater than zero');
        }
        if ($qty > self::MAX_ITEM_QTY) {
            throw new \Mage_Core_Exception('Quantity cannot exceed 10,000');
        }

        return $this->inQuoteStoreScope($quote, function () use ($quote, $item, $qty, $customPrice): \Mage_Sales_Model_Quote {
            $item->setQty($qty);
            if ($customPrice !== null) {
                $item->setCustomPrice($customPrice);
                $item->setOriginalCustomPrice($customPrice);
            }

            $this->collectAndSave($quote);

            return $quote;
        });
    }

    /**
     * Remove item from cart
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param int $itemId Item ID
     */
    public function removeItem(\Mage_Sales_Model_Quote $quote, int $itemId): \Mage_Sales_Model_Quote
    {
        // removeItem() is a silent no-op for an unknown ID, so guard explicitly
        // to return a 404 instead of a false-positive 200 (mirrors updateItem()).
        if (!$quote->getItemById($itemId)) {
            throw new \Mage_Core_Exception_NoSuchEntity("Cart item with ID '{$itemId}' not found");
        }

        return $this->inQuoteStoreScope($quote, function () use ($quote, $itemId): \Mage_Sales_Model_Quote {
            $quote->removeItem($itemId);
            $this->collectAndSave($quote);

            return $quote;
        });
    }

    /**
     * Apply coupon code
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param string $couponCode Coupon code
     */
    public function applyCoupon(\Mage_Sales_Model_Quote $quote, string $couponCode): \Mage_Sales_Model_Quote
    {
<<<<<<< HEAD
        // Validate coupon exists in the database before applying
=======
        $countryId = (string) $estimate->getCountryId();
        try {
            $country = \Mage::getModel('directory/country')->loadByCode($countryId);
        } catch (\Mage_Core_Exception) {
            $country = null;
        }
        if (!$country?->getId()) {
            throw new \Mage_Core_Exception_Input()->addError('country_id', \Mage::helper('directory')->__('Invalid country code: %s', $countryId));
        }

        $quote->getShippingAddress()
            ->setCountryId($countryId)
            ->setCity($estimate->getCity())
            ->setPostcode($estimate->getPostcode())
            ->setRegionId($estimate->getRegionId())
            ->setRegion($estimate->getRegion());
        $this->refreshShippingRates($quote);

        return $quote;
    }

    /**
     * Add item to cart
     *
     * @param array $options Custom options (option_id => value), or the keys of a buy request
     * @param float|null $customPrice the unit price in the currency of the cart, which only staff can set
     */
    #[\Deprecated(message: 'use getProductBySku() and addProduct()', since: '27.1')]
    public function addItem(
        \Mage_Sales_Model_Quote $quote,
        string $sku,
        float $qty,
        array $options = [],
        ?float $customPrice = null,
        \Mage_Checkout_Model_Actor $actor = \Mage_Checkout_Model_Actor::Customer,
    ): \Mage_Sales_Model_Quote {
        $buyRequest = new \Maho\DataObject(['qty' => $qty]);
        $structuredKeys = [
            'options', 'options_files', 'links', 'super_group', 'bundle_option', 'bundle_option_qty',
            'giftcard_amount', 'giftcard_sender_name', 'giftcard_sender_email', 'giftcard_recipient_name',
            'giftcard_recipient_email', 'giftcard_message', 'giftcard_delivery_date',
        ];
        if (array_intersect_key($options, array_flip(['options', 'links', 'super_group', 'bundle_option', 'giftcard_amount', 'options_files']))) {
            $buyRequest->addData(array_filter(array_intersect_key($options, array_flip($structuredKeys)), boolval(...)));
        } elseif ($options !== []) {
            $buyRequest->setData('options', $options);
        }

        $product = $this->getProductBySku($sku, (int) $quote->getStoreId());
        $this->addProduct($quote, $product, $buyRequest, $actor, $customPrice);

        return $quote;
    }

    /**
     * Return the cart line $itemId. A child item of a bundle or a configurable product is not a cart line.
     *
     * @throws \Mage_Core_Exception_Input when $itemId is empty
     * @throws \Mage_Core_Exception_NoSuchEntity when the cart has no line $itemId
     */
    private function requireItem(\Mage_Sales_Model_Quote $quote, int $itemId): \Mage_Sales_Model_Quote_Item
    {
        $helper = \Mage::helper('checkout');
        if ($itemId <= 0) {
            throw new \Mage_Core_Exception_Input()->addError('item_id', $helper->__('Item ID is required'));
        }
        $item = $quote->getVisibleItemById($itemId);
        if (!$item) {
            throw new \Mage_Core_Exception_NoSuchEntity($helper->__("Cart item with ID '%s' not found", $itemId));
        }
        return $item;
    }

    /**
     * The stock check of a cart line marks a qty above the maximum sale qty as an error of the line, and does not
     * run for a cart in super mode (the admin order create). Refuse such a qty before it goes to the cart.
     *
     * @throws \Mage_Core_Exception when $qty is not above 0 or is above the maximum sale qty of $product
     */
    private function assertQty(float $qty, \Mage_Sales_Model_Quote $quote, \Mage_Catalog_Model_Product $product): void
    {
        if ($qty <= 0) {
            throw new \Mage_Core_Exception(\Mage::helper('checkout')->__('Quantity must be greater than zero'));
        }
        $stockItem = $quote->getIsSuperMode() ? null : $product->getStockItem();
        $maximumQty = $stockItem instanceof \Mage_CatalogInventory_Model_Stock_Item ? $stockItem->getMaxSaleQty() : 0.0;
        if ($maximumQty > 0 && $qty > $maximumQty) {
            throw new \Mage_Core_Exception(
                \Mage::helper('cataloginventory')->__('The maximum quantity allowed for purchase is %s.', $maximumQty * 1),
            );
        }
    }

    /**
     * @throws \Mage_Core_Exception_Forbidden when a customer sets a price
     * @throws \Mage_Core_Exception when $price is negative
     */
    private function assertCustomPrice(?float $price, \Mage_Checkout_Model_Actor $actor): void
    {
        if ($price === null) {
            return;
        }
        if ($actor !== \Mage_Checkout_Model_Actor::Staff) {
            throw new \Mage_Core_Exception_Forbidden(\Mage::helper('checkout')->__('customPrice requires admin or carts/write authorization'));
        }
        if ($price < 0) {
            throw new \Mage_Core_Exception(\Mage::helper('checkout')->__('Custom price cannot be negative'));
        }
    }

    /**
     * @throws \Mage_Core_Exception when $product is disabled or is not in the website of $storeId
     */
    private function assertSellable(\Mage_Catalog_Model_Product $product, int $storeId, string $sku): void
    {
        $websiteId = (int) \Mage::app()->getStore($storeId)->getWebsiteId();
        if ((int) $product->getStatus() !== \Mage_Catalog_Model_Product_Status::STATUS_ENABLED
            || !in_array($websiteId, array_map(intval(...), (array) $product->getWebsiteIds()), true)
        ) {
            throw new \Mage_Core_Exception(\Mage::helper('checkout')->__("Product '%s' is not available", $sku));
        }
    }

    /**
     * Staff can add any product of the website that is enabled. A customer can add only a product that the
     * storefront shows.
     *
     * @throws \Mage_Core_Exception
     */
    private function assertAvailable(\Mage_Catalog_Model_Product $product, int $storeId, \Mage_Checkout_Model_Actor $actor, string $sku): void
    {
        $this->assertSellable($product, $storeId, $sku);
        if ($actor === \Mage_Checkout_Model_Actor::Customer && !\Mage::helper('catalog/product')->isVisibleInStore($product, $storeId)) {
            throw new \Mage_Core_Exception(\Mage::helper('checkout')->__("Product '%s' is not available", $sku));
        }
    }

    /**
     * Return the product that goes to the cart for $product: the configurable parent when $product is a simple product
     * that the storefront does not show, else $product. For a parent, point $buyRequest at it with the values of
     * $product. A caller that adds a product without addProduct() uses it, so that a variant goes to the cart as its
     * parent on every path.
     *
     * @throws \Mage_Core_Exception when the parent is disabled or is not in the website of $storeId
     */
    public function getCartProduct(
        \Mage_Catalog_Model_Product $product,
        \Maho\DataObject $buyRequest,
        int $storeId,
    ): \Mage_Catalog_Model_Product {
        if ($product->getTypeId() !== \Mage_Catalog_Model_Product_Type::TYPE_SIMPLE
            || (int) $product->getVisibility() !== \Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE
        ) {
            return $product;
        }

        $parentId = \Mage::getModel('catalog/product_type_configurable')->getParentIdsByChild((int) $product->getId())[0] ?? null;
        if (!$parentId) {
            return $product;
        }
        $parent = \Mage::getModel('catalog/product')->setStoreId($storeId)->load($parentId);
        if (!$parent->getId()) {
            return $product;
        }
        $superAttributes = $this->getSuperAttributesForSimple($parent, $product);
        if ($superAttributes === []) {
            return $product;
        }
        $this->assertSellable($parent, $storeId, (string) $product->getSku());

        $buyRequest->setData('product', (int) $parent->getId());
        $buyRequest->setData('super_attribute', $superAttributes);
        $this->logDebug("Simple product {$product->getId()} goes to the cart as its configurable parent {$parent->getId()}");

        return $parent;
    }

    /**
     * Check the uploaded files of the buy request, and give a date, date and time, or time option that the buy request
     * holds as one string the array shape of the product form.
     *
     * @throws \Mage_Core_Exception when a file is not for a file option of $product, or has no name or no data
     */
    private function prepareOptions(\Mage_Catalog_Model_Product $product, \Maho\DataObject $buyRequest): void
    {
        $files = $buyRequest->getData('options_files');
        if (!empty($files)) {
            $optionsFiles = [];
            foreach ((array) $files as $optionId => $fileData) {
                $optionId = (int) $optionId;
                $productOption = $product->getOptionById((string) $optionId);
                if (!$productOption || $productOption->getType() !== \Mage_Catalog_Model_Product_Option::OPTION_TYPE_FILE) {
                    throw new \Mage_Core_Exception(\Mage::helper('checkout')->__('Option ID %s is not a valid file-type option for this product', $optionId));
                }
                if (!is_array($fileData) || empty($fileData['base64_encoded_data']) || empty($fileData['name'])) {
                    throw new \Mage_Core_Exception(\Mage::helper('checkout')->__("File option %s requires 'name' and 'base64_encoded_data'", $optionId));
                }
                $optionsFiles[$optionId] = $fileData;
            }
            $buyRequest->setData('options_files', $optionsFiles);
        }

        $options = $buyRequest->getData('options');
        if (!is_array($options) || $options === []) {
            return;
        }
        $shapes = [
            \Mage_Catalog_Model_Product_Option::OPTION_TYPE_DATE => 'date',
            \Mage_Catalog_Model_Product_Option::OPTION_TYPE_DATE_TIME => 'datetime',
            \Mage_Catalog_Model_Product_Option::OPTION_TYPE_TIME => 'time',
        ];
        foreach ($product->getOptions() as $option) {
            $optionId = (string) $option->getId();
            if (is_string($options[$optionId] ?? null) && isset($shapes[$option->getType()])) {
                $options[$optionId] = [$shapes[$option->getType()] => $options[$optionId]];
            }
        }
        $buyRequest->setData('options', $options);
    }

    /**
     * A new line below the minimum sale qty of its product gets the minimum. The stock check does not run for a cart
     * in super mode (the admin order create), so its qty stays.
     */
    private function raiseToMinimumSaleQty(\Mage_Sales_Model_Quote $quote, \Mage_Catalog_Model_Product $product, \Maho\DataObject $buyRequest): void
    {
        $stockItem = $product->getStockItem();
        if ($quote->getIsSuperMode() || $product->isConfigurable() || !$stockItem) {
            return;
        }
        $minimumQty = (float) $stockItem->getMinSaleQty();
        if ($minimumQty > 0 && (float) $buyRequest->getQty() < $minimumQty && !$quote->hasProductId($product->getId())) {
            $buyRequest->setQty($minimumQty);
        }
    }

    /**
     * Collect the shipping rates of $quote again and save the cart. A change of the items can change the rates, and
     * a later choice of a shipping method is checked against the saved rates.
     */
    public function refreshShippingRates(\Mage_Sales_Model_Quote $quote): \Mage_Sales_Model_Quote
    {
        $quote->getShippingAddress()->setCollectShippingRates(true);
        $this->collectAndSave($quote);

        return $quote;
    }

    /**
     * Apply the coupon $couponCode to $quote. A coupon that applies tells that its code exists, so a shopper
     * has a limit of codes per minute. Staff has no limit.
     * When the coupon does not apply, the cart keeps its previous coupon and nothing is saved.
     *
     * @throws \Mage_Core_Exception_Input when the code is empty
     * @throws \Mage_Core_Exception_Conflict when the cart has no items
     * @throws \Mage_Core_Exception_TooManyRequests when the shopper is over the limit
     * @throws \Mage_Core_Exception when the code does not exist or its rule does not apply to the cart
     */
    public function applyCoupon(
        \Mage_Sales_Model_Quote $quote,
        string $couponCode,
        \Mage_Checkout_Model_Actor $actor = \Mage_Checkout_Model_Actor::Customer,
    ): \Mage_Sales_Model_Quote {
        $helper = \Mage::helper('checkout');
        $couponCode = trim($couponCode);
        if ($couponCode === '') {
            throw new \Mage_Core_Exception_Input()->addError('coupon_code', \Mage::helper('salesrule')->__('Coupon code is required'));
        }
        if (!$quote->getItemsCount()) {
            throw new \Mage_Core_Exception_Conflict($helper->__('Your shopping cart is empty.'));
        }
        if ($actor === \Mage_Checkout_Model_Actor::Customer) {
            \Mage::helper('core')->rateLimiter(
                'cart_coupon',
                (int) \Mage::getStoreConfig(\Mage_SalesRule_Service_Rule::XML_PATH_CHECK_RATE_LIMIT),
                self::CODE_RATE_LIMIT_WINDOW,
                RateLimitScope::Ip,
            )->attemptOrThrow();
        }

        // A code that is longer than a coupon code can be does not exist
>>>>>>> 0f3d117a (Fixed the security issues that OpenMage 20.19.3 fixed: cart prices, child items in the cart, shipping rates at login, stock items, custom options, import paths, reset tokens and escaping (#2057))
        /** @var \Mage_SalesRule_Model_Coupon $coupon */
        $coupon = \Mage::getModel('salesrule/coupon')->load($couponCode, 'code');
        if (!$coupon->getId()) {
            throw new \Mage_Core_Exception("Coupon code '{$couponCode}' is not valid");
        }

        $quote->setCouponCode($couponCode);

        return $this->inQuoteStoreScope($quote, function () use ($quote, $couponCode, $coupon): \Mage_Sales_Model_Quote {
            self::collectTotalsInCurrentScope($quote);

            // setCouponCode() keeps the string even when the rule does not fire
            // (inactive/expired/exhausted/wrong website), so confirm the rule id
            // landed on a quote address before persisting anything
            if ($quote->getCouponCode() !== $couponCode || !$this->isCouponRuleApplied($quote, (int) $coupon->getRuleId())) {
                throw new \Mage_Core_Exception("Coupon code '{$couponCode}' could not be applied");
            }

            $quote->save();

            return $quote;
        });
    }

    /**
     * Whether the given salesrule rule id fired on any quote address after
     * totals collection (i.e. the coupon genuinely applied).
     */
    private function isCouponRuleApplied(\Mage_Sales_Model_Quote $quote, int $ruleId): bool
    {
        if ($ruleId === 0) {
            return false;
        }
        foreach ($quote->getAllAddresses() as $address) {
            $ruleIds = $address->getAppliedRuleIds();
            $ruleIds = is_string($ruleIds) ? $ruleIds : '';
            $applied = array_filter(explode(',', $ruleIds), static fn(string $id): bool => $id !== '');
            if (in_array((string) $ruleId, $applied, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove coupon code
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     */
    public function removeCoupon(\Mage_Sales_Model_Quote $quote): \Mage_Sales_Model_Quote
    {
        $quote->setCouponCode('');
        $this->collectAndSave($quote);

        return $quote;
    }

    /**
     * Apply gift card to cart
     *
     * @throws \Mage_Core_Exception
     */
    public function applyGiftcard(\Mage_Sales_Model_Quote $quote, string $giftcardCode, ?float $amount = null): \Mage_Sales_Model_Quote
    {
        $giftcard = $this->validateGiftcard($quote, $giftcardCode);
        $giftcardCode = (string) $giftcard->getCode();

        $appliedCodes = $quote->getGiftcardCodes();
        $appliedCodes = $appliedCodes ? \Mage::helper('core')->jsonDecode($appliedCodes, true) : [];

        // giftcard_codes is a base-currency map: convert the requested amount back to base
        // with the same rate the cart's own prices were converted by
        $baseCurrency = $quote->getStore()->getBaseCurrencyCode();
        $cartCurrency = $quote->getStore()->getCurrentCurrencyCode();
        if ($amount !== null && $cartCurrency !== $baseCurrency) {
            $amount /= $quote->getStore()->getCurrentCurrencyRate();
        }
        $balance = (float) $giftcard->getBalance($baseCurrency);
        $appliedCodes[$giftcardCode] = $amount === null ? $balance : min($amount, $balance);

        $quote->setGiftcardCodes(\Mage::helper('core')->jsonEncode($appliedCodes));
        $this->collectAndSave($quote);

        return $quote;
    }

    /**
     * Return the gift card of $giftcardCode when $quote can take it.
     *
     * The admin order page calls this without applyGiftcard(), because it collects the totals itself.
     *
     * @throws \Mage_Core_Exception when the card does not exist, cannot pay for this cart, or is already applied
     */
    public function validateGiftcard(\Mage_Sales_Model_Quote $quote, string $giftcardCode): \Maho_Giftcard_Model_Giftcard
    {
        $helper = \Mage::helper('giftcard');
        if (!$giftcardCode) {
            throw new \Mage_Core_Exception($helper->__('Please enter a gift card code.'));
        }

        foreach ($quote->getAllItems() as $item) {
            if ($item->getProductType() === 'giftcard') {
                throw new \Mage_Core_Exception($helper->__('Gift cards cannot be used to purchase gift card products.'));
            }
        }

        // A card of another website gets the same message as an unknown code
        $giftcard = \Mage::getModel('giftcard/giftcard')->loadByCode($giftcardCode);
        if (!$giftcard->getId() || !$giftcard->isAvailableOnWebsite((int) $quote->getStore()->getWebsiteId())) {
            throw new \Mage_Core_Exception($helper->__('Gift card "%s" is not valid.', $giftcardCode));
        }
        $giftcardCode = (string) $giftcard->getCode();

        if (!$giftcard->isValid()) {
            throw new \Mage_Core_Exception(match ($giftcard->getStatus()) {
                \Maho_Giftcard_Model_Giftcard::STATUS_EXPIRED => $helper->__('Gift card "%s" has expired.', $giftcardCode),
                \Maho_Giftcard_Model_Giftcard::STATUS_USED => $helper->__('Gift card "%s" has been fully used.', $giftcardCode),
                default => $helper->__('Gift card "%s" is not active.', $giftcardCode),
            });
        }

        $appliedCodes = $quote->getGiftcardCodes();
        $appliedCodes = $appliedCodes ? \Mage::helper('core')->jsonDecode($appliedCodes, true) : [];
        // A cart saved before the code was stored in its own case can hold it as the customer typed it
        if (array_find_key($appliedCodes, fn($amount, $code) => strcasecmp((string) $code, $giftcardCode) === 0) !== null) {
            throw new \Mage_Core_Exception_Conflict($helper->__('Gift card "%s" is already applied.', $giftcardCode));
        }

        return $giftcard;
    }

    /**
     * Re-validate every applied gift card against the live DB balance
     * immediately before order placement. The amount stored on the quote is
     * a snapshot from applyGiftcard(); without this re-check, a card that has
     * been spent elsewhere between apply and place would still discount the
     * order at its original (now stale) balance and the store would eat the
     * difference.
     *
     * @throws \Mage_Core_Exception when an applied card is no longer redeemable
     */
    public function revalidateGiftcards(\Mage_Sales_Model_Quote $quote): \Mage_Sales_Model_Quote
    {
        $applied = $quote->getGiftcardCodes();
        $applied = $applied ? \Mage::helper('core')->jsonDecode($applied, true) : [];
        if (!$applied) {
            return $quote;
        }

        $changed = false;
        // The snapshot map is base currency; compare live balances in base too.
        $baseCurrency = $quote->getStore()->getBaseCurrencyCode();
        $websiteId = (int) $quote->getStore()->getWebsiteId();

        foreach ($applied as $code => $snapshotBalance) {
            $card = \Mage::getModel('giftcard/giftcard')->loadByCode((string) $code);
            if (!$card->getId() || !$card->isValidForWebsite($websiteId)) {
                throw new \Mage_Core_Exception('Gift card "' . $code . '" is no longer valid');
            }

            $live = (float) $card->getBalance($baseCurrency);
            if ($live <= 0) {
                throw new \Mage_Core_Exception('Gift card "' . $code . '" has no remaining balance');
            }

            // Cap the applied amount at the live balance
            if ($live < (float) $snapshotBalance) {
                $applied[$code] = $live;
                $changed = true;
            }
        }

        if ($changed) {
            $quote->setGiftcardCodes(\Mage::helper('core')->jsonEncode($applied));
            $this->collectAndSave($quote);
        }

        return $quote;
    }

    /**
     * Remove gift card from cart
     *
     * @throws \Mage_Core_Exception
     */
    public function removeGiftcard(\Mage_Sales_Model_Quote $quote, string $giftcardCode): \Mage_Sales_Model_Quote
    {
        if (!$giftcardCode) {
            throw new \Mage_Core_Exception('Gift card code is required');
        }

        // Get currently applied codes
        $appliedCodes = $quote->getGiftcardCodes();
        $appliedCodes = $appliedCodes ? \Mage::helper('core')->jsonDecode($appliedCodes, true) : [];
        $giftcardCode = (string) (array_find_key($appliedCodes, fn($amount, $code) => strcasecmp((string) $code, $giftcardCode) === 0) ?? $giftcardCode);

        // Check if gift card is applied
        if (!isset($appliedCodes[$giftcardCode])) {
            throw new \Mage_Core_Exception_NoSuchEntity('Gift card "' . $giftcardCode . '" is not applied to this cart');
        }

        // Remove the code
        unset($appliedCodes[$giftcardCode]);

        if (empty($appliedCodes)) {
            $quote->setGiftcardCodes(null);
            $quote->setGiftcardAmount(0);
            $quote->setBaseGiftcardAmount(0);
        } else {
            $quote->setGiftcardCodes(\Mage::helper('core')->jsonEncode($appliedCodes));
        }

        // Force a fresh totals pass, otherwise an already-collected quote in the
        // same request leaves a stale giftcard_amount on the saved quote.
        $this->collectAndSave($quote);

        return $quote;
    }

    /**
     * Set (or update) the gift message on the whole cart, or on a single cart
     * item when $itemId is given. Mirrors the storefront
     * Mage_GiftMessage_Model_Observer::checkoutEventCreateGiftMessage flow:
     * a giftmessage/message row is created/loaded and the entity's
     * gift_message_id is pointed at it. Requires the GiftMessage module and the
     * relevant store-config toggle to be enabled.
     *
     * @throws \Mage_Core_Exception when gift messages are disabled for the target
     */
    public function setGiftMessage(
        \Mage_Sales_Model_Quote $quote,
        ?int $itemId,
        string $sender,
        string $recipient,
        string $message,
    ): \Mage_Sales_Model_Quote {
        if (!\Mage::helper('core')->isModuleEnabled('Mage_GiftMessage')) {
            throw new \Mage_Core_Exception('Gift messages are not available');
        }

        $entity = $this->resolveGiftMessageEntity($quote, $itemId);
        $helper = \Mage::helper('giftmessage/message');
        $type = $itemId === null ? 'quote' : 'item';
        if (!$helper->isMessagesAvailable($type, $entity, $quote->getStoreId())) {
            throw new \Mage_Core_Exception('Gift messages are not available for this ' . ($itemId === null ? 'cart' : 'item'));
        }

        if (trim($message) === '') {
            return $this->removeGiftMessage($quote, $itemId);
        }

        $giftMessage = \Mage::getModel('giftmessage/message');
        if ($entity->getGiftMessageId()) {
            $giftMessage->load($entity->getGiftMessageId());
        }
        $giftMessage->setSender($sender)
            ->setRecipient($recipient)
            ->setMessage($message)
            ->save();

        $entity->setGiftMessageId($giftMessage->getId())->save();

        return $quote;
    }

    /**
     * Remove the gift message from the cart or a single cart item.
     */
    public function removeGiftMessage(\Mage_Sales_Model_Quote $quote, ?int $itemId): \Mage_Sales_Model_Quote
    {
        $entity = $this->resolveGiftMessageEntity($quote, $itemId);

        $messageId = (int) $entity->getGiftMessageId();
        if ($messageId) {
            $giftMessage = \Mage::getModel('giftmessage/message')->load($messageId);
            if ($giftMessage->getId()) {
                $giftMessage->delete();
            }
            $entity->setGiftMessageId(0)->save();
        }

        return $quote;
    }

    /**
     * Resolve the entity a gift message attaches to: the quote itself, or one of
     * its items. Throws when the item id doesn't belong to the quote.
     */
    private function resolveGiftMessageEntity(\Mage_Sales_Model_Quote $quote, ?int $itemId): \Mage_Core_Model_Abstract
    {
        if ($itemId === null) {
            return $quote;
        }
        $item = $quote->getItemById($itemId);
        if (!$item || !$item->getId()) {
            throw new \Mage_Core_Exception_NoSuchEntity('Cart item not found');
        }
        return $item;
    }

    /**
     * Reject a partial payload on the checkout address setters. GraphQL declares
     * these fields non-null; the REST bodies carry no schema, so without this a
     * `{}` PUT blanks an already-valid address and only fails at order placement.
     */
    public function assertCompleteAddressInput(array $addressData): void
    {
        $errors = \Mage::getModel('sales/quote_address')->addData($addressData)->validate();
        if ($errors !== true) {
            throw new \Mage_Core_Exception(implode(' ', $errors));
        }
    }

    /**
     * Map a storefront address payload (camelCase) into the snake_case keys
     * the quote address model expects, resolving region_id from region text
     * when the client didn't send one.
     *
     * Single source of truth for every API address write (cart addresses and
     * place-order, REST and GraphQL), so all paths share the same lookup
     * precedence: region codes are the more precise identifier, so try
     * loadByCode first, then loadByName; on a match the region text is
     * normalised to the canonical name. Countries with a fixed region list
     * (US, CA, ...) reject an address without a numeric region_id, and
     * storefront clients commonly send only the region name/code.
     */
    public function mapAddressInput(array $input): array
    {
        $regionId = $input['regionId'] ?? null;
        $regionText = $input['region'] ?? null;
        $countryId = $input['countryId'] ?? '';

        if (!$regionId && $regionText && $countryId !== '') {
            $region = \Mage::getModel('directory/region')->loadByCodeOrName((string) $regionText, (string) $countryId);
            if ($region->getId()) {
                $regionId = (int) $region->getId();
                $regionText = $region->getName();
            }
        }

        return [
            'firstname' => $input['firstName'] ?? '',
            'lastname' => $input['lastName'] ?? '',
            'company' => $input['company'] ?? null,
            'street' => $input['street'] ?? [],
            'city' => $input['city'] ?? '',
            'region' => $regionText,
            'region_id' => $regionId,
            'postcode' => $input['postcode'] ?? '',
            'country_id' => $countryId,
            'telephone' => $input['telephone'] ?? '',
        ];
    }

    /**
     * Apply a shipping address in-memory, for callers that batch several
     * checkout fields and collect once afterwards (order placement).
     */
    public function applyShippingAddress(\Mage_Sales_Model_Quote $quote, array $addressData): void
    {
        $address = $quote->getShippingAddress();
        $address->addData(StoreDefaults::filterAddressKeys($this->sanitizeAddressData($addressData)));

        // Flag to trigger shipping rate collection
        $address->setCollectShippingRates();
        // Address changes reprice tax and shipping; a stale flag would let the
        // read boundary (CartMapper) skip recollecting them
        $quote->setTotalsCollectedFlag(false);
    }

    /**
     * Apply a billing address in-memory without recollecting or saving
     */
    public function applyBillingAddress(\Mage_Sales_Model_Quote $quote, array $addressData): void
    {
        $address = $quote->getBillingAddress();
        $address->addData(StoreDefaults::filterAddressKeys($this->sanitizeAddressData($addressData)));
        $quote->setTotalsCollectedFlag(false);
    }

    public function setShippingAddress(\Mage_Sales_Model_Quote $quote, array $addressData): \Mage_Sales_Model_Quote
    {
        $this->applyShippingAddress($quote, $addressData);
        $this->collectAndSave($quote);

        return $quote;
    }

    /**
     * Set billing address
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param array $addressData Address data
     * @param bool $sameAsShipping Same as shipping
     */
    public function setBillingAddress(\Mage_Sales_Model_Quote $quote, array $addressData, bool $sameAsShipping = false): \Mage_Sales_Model_Quote
    {
        if ($sameAsShipping) {
            $shippingAddress = $quote->getShippingAddress();
            if (!$shippingAddress->getCountryId()) {
                throw new \Mage_Core_Exception_Conflict('Cart has no shipping address to copy');
            }
            $addressData = StoreDefaults::extractAddressFields($shippingAddress);
        }

        $this->applyBillingAddress($quote, $addressData);
        $this->collectAndSave($quote);

        return $quote;
    }

    /**
     * Set shipping method
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param string $carrierCode Carrier code
     * @param string $methodCode Method code
     */
    public function setShippingMethod(\Mage_Sales_Model_Quote $quote, string $carrierCode, string $methodCode, bool $skipValidation = false): \Mage_Sales_Model_Quote
    {
        $shippingMethod = $carrierCode . '_' . $methodCode;

        return $this->inQuoteStoreScope($quote, function () use ($quote, $shippingMethod, $skipValidation): \Mage_Sales_Model_Quote {
            $address = $quote->getShippingAddress();

            // Same gate as OrderProcessor: a carrier error entry would price the shipment at 0
            if (!$skipValidation) {
                $address->collectShippingRates();
                $rate = $address->getShippingRateByCode($shippingMethod);
                if (!$rate || $rate->getErrorMessage()) {
                    throw new \Mage_Core_Exception('Shipping method is not available for this address');
                }
            }

            $address->setShippingMethod($shippingMethod);
            $this->collectAndSave($quote);

            return $quote;
        });
    }

    /**
     * Set payment method
     *
     * @param \Mage_Sales_Model_Quote $quote Quote
     * @param string $methodCode Method code
     * @param array|null $additionalData Additional payment data
     */
    public function setPaymentMethod(\Mage_Sales_Model_Quote $quote, string $methodCode, ?array $additionalData = null): \Mage_Sales_Model_Quote
    {
<<<<<<< HEAD
        // Resolve the checks in the caller's scope, before entering the quote's store scope
        $checks = \Mage_Payment_Model_Method_Abstract::checksForCurrentScope();
=======
        $rate = $quote->getShippingAddress()->getShippingRateByCode($shippingMethod);
        if (!$rate || !$rate->isSelectable()) {
            throw new \Mage_Core_Exception(\Mage::helper('checkout')->__('Shipping method is not available for this address'));
        }
    }

    /**
     * Give $quote the payment method $methodCode with the flat scalar keys of $additionalData, and save the cart. It
     * is for a client that cannot send card data: it refuses a card method and removes the keys that
     * buildPaymentImportData() lists. $actor gives the checks of the method, see getPaymentChecks().
     *
     * @throws \Mage_Core_Exception_Input when $methodCode is empty
     * @throws \Mage_Core_Exception when the method is not available for the cart, or refuses the data
     */
    public function setPaymentMethod(
        \Mage_Sales_Model_Quote $quote,
        string $methodCode,
        ?array $additionalData = null,
        \Mage_Checkout_Model_Actor $actor = \Mage_Checkout_Model_Actor::Customer,
    ): \Mage_Sales_Model_Quote {
        if ($methodCode === '') {
            throw new \Mage_Core_Exception_Input()->addError('method_code', \Mage::helper('checkout')->__('Payment method code is required'));
        }
        $checks = $this->getPaymentChecks($actor);
>>>>>>> 0f3d117a (Fixed the security issues that OpenMage 20.19.3 fixed: cart prices, child items in the cart, shipping rates at login, stock items, custom options, import paths, reset tokens and escaping (#2057))

        return $this->inQuoteStoreScope($quote, function () use ($quote, $methodCode, $additionalData, $checks): \Mage_Sales_Model_Quote {
            $this->assertPaymentMethodAvailable($quote, $methodCode);

            // Suppress importData()'s recollect; collectAndSave() below runs the real pass
            $quote->setTotalsCollectedFlag();
            $this->importPaymentData($quote, $methodCode, $additionalData, $checks);

            $this->collectAndSave($quote);

            return $quote;
        });
    }

    /** Import sanitized client payment data onto the quote payment and keep the backup copy. */
    public function importPaymentData(\Mage_Sales_Model_Quote $quote, string $methodCode, ?array $additionalData, int $checks): void
    {
        $paymentData = $this->buildPaymentImportData($methodCode, $additionalData, $checks);
        // Only a Mage_Core_Exception is the client's fault; anything else must surface as a 500
        try {
            $quote->getPayment()->importData($paymentData);
        } catch (\Mage_Core_Exception $e) {
            throw new \Mage_Core_Exception('Payment method is not available: ' . $e->getMessage());
        }
        $this->backupPaymentAdditionalData($quote->getPayment(), $paymentData);
    }

    public function buildPaymentImportData(string $methodCode, ?array $additionalData, int $checks): array
    {
        // assignData() puts these flat keys straight onto the quote payment. The paypal_*
        // ids assert "already paid", and the storefront accepts one only after its replay
        // checks (assertPaypalOrderMatchesQuoteOrOrder), which this path never runs.
        $reservedKeys = array_flip([
            'method', 'checks', ...self::PAYMENT_RESERVED_KEYS,
            'paypal_order_id', 'paypal_authorization_id', 'paypal_capture_id',
        ]);
        $paymentData = ['method' => $methodCode];
        if ($additionalData) {
            // Flat scalars only: cc_* would carry raw card data, and a non-scalar under a
            // column-backed key (e.g. po_number) would corrupt the quote payment save
            $paymentData = array_merge(
                array_filter(
                    array_diff_key($additionalData, $reservedKeys),
                    fn(mixed $value, string|int $key): bool => (is_scalar($value) || $value === null)
                        && !str_starts_with((string) $key, 'cc_'),
                    ARRAY_FILTER_USE_BOTH,
                ),
                $paymentData,
            );
        }
        $paymentData['checks'] = $checks;

        return $paymentData;
    }

    /**
     * Keep the accepted client data, which importData() delivers flat and the save then drops
     * unless the method owns a column for it. Nesting keeps it away from assignData() and from
     * any top-level additional_information lookup.
     */
    public function backupPaymentAdditionalData(\Mage_Sales_Model_Quote_Payment $payment, array $paymentImportData): void
    {
        $backup = array_diff_key($paymentImportData, array_flip(['method', 'checks']));
        if ($backup) {
            $payment->setAdditionalInformation(self::PAYMENT_ADDITIONAL_DATA_KEY, $backup);
        } else {
            // Clear a previous selection's backup so a method switch cannot carry it onto the order
            $payment->unsAdditionalInformation(self::PAYMENT_ADDITIONAL_DATA_KEY);
        }
    }

    /** buildPaymentImportData() strips every cc_* key, so a card method always fails validate(). */
    public function isMethodUsableOverApi(\Mage_Payment_Model_Method_Abstract $method): bool
    {
        return !$method instanceof \Mage_Payment_Model_Method_Cc;
    }

    /**
     * Gate a payment method on availability for this quote;
     * importData()/setMethod() alone accept any configured code.
     */
    public function assertPaymentMethodAvailable(\Mage_Sales_Model_Quote $quote, string $methodCode): void
    {
        $model = \Mage::helper('payment')->getPaymentMethods($quote->getStoreId())[$methodCode]['model'] ?? null;
        $method = $model ? \Mage::getModel($model) : null;
        if (!$method instanceof \Mage_Payment_Model_Method_Abstract || !$this->isMethodUsableOverApi($method)) {
            throw new \Mage_Core_Exception('Payment method is not available for this cart');
        }

        $method->setStore($quote->getStoreId());
        if (!$method->isAvailable($quote)) {
            throw new \Mage_Core_Exception('Payment method is not available for this cart');
        }
    }

    /**
<<<<<<< HEAD
     * Sanitize address data to prevent stored XSS
=======
     * Assignment changes the quote's customer group, so collect the totals and the shipping rates again.
>>>>>>> 0f3d117a (Fixed the security issues that OpenMage 20.19.3 fixed: cart prices, child items in the cart, shipping rates at login, stock items, custom options, import paths, reset tokens and escaping (#2057))
     *
     * Strips HTML tags and limits field lengths for all string address fields.
     * Called before passing user-supplied address data to quote address models.
     *
     * @param array $addressData Raw address data from API input
     * @return array Sanitized address data
     */
    private function sanitizeAddressData(array $addressData): array
    {
        $maxLengths = [
            'firstname' => 255,
            'lastname' => 255,
            'company' => 255,
            'city' => 255,
            'region' => 255,
            'postcode' => 20,
            'telephone' => 50,
            'fax' => 50,
            'email' => 255,
            'prefix' => 40,
            'suffix' => 40,
            'middlename' => 255,
            'vat_id' => 50,
        ];

        foreach ($addressData as $key => $value) {
            if ($key === 'street') {
                if (is_array($value)) {
                    $addressData[$key] = array_map(fn($line) => mb_substr(strip_tags((string) $line), 0, 255), $value);
                } elseif (is_string($value)) {
                    // Quote addresses store street as one newline-joined string;
                    // cap per line like the array branch, or copying a multi-line
                    // street (sameAsShipping) silently truncates it
                    $addressData[$key] = implode("\n", array_map(
                        fn($line) => mb_substr(strip_tags($line), 0, 255),
                        preg_split('/\r\n|\r|\n/', $value) ?: [$value],
                    ));
                }
                continue;
            }

            if (is_string($value)) {
                $value = strip_tags($value);
                $maxLen = $maxLengths[$key] ?? 255;
                $addressData[$key] = mb_substr($value, 0, $maxLen);
            }
        }

        return $addressData;
    }

    /**
     * Assignment changes the quote's customer group, so totals must be recollected.
     */
    public function assignCustomer(\Mage_Sales_Model_Quote $quote, \Mage_Customer_Model_Customer $customer): \Mage_Sales_Model_Quote
    {
        $quote->assignCustomer($customer);
        $quote->setCustomerIsGuest(false);

        return $this->refreshShippingRates($quote);
    }

    /**
     * Merge guest cart into customer cart
     *
     * @param string $guestMaskedId Guest cart masked ID
     * @param int $customerId Customer ID
     * @return \Mage_Sales_Model_Quote Customer cart with merged items
     */
    public function merge(string $guestMaskedId, int $customerId): \Mage_Sales_Model_Quote
    {
        $guestCartId = $this->getCartIdFromMaskedId($guestMaskedId);
        if (!$guestCartId) {
            throw new \Mage_Core_Exception_NoSuchEntity('Guest cart not found');
        }
        // Use loadByIdWithoutStore, admin context may sit on a different store
        // than the guest cart, and store-scoped load() would return an empty
        // quote even though the masked-ID lookup just resolved successfully.
        $guestCart = \Mage::getModel('sales/quote')->loadByIdWithoutStore($guestCartId);

        if (!$guestCart->getId()) {
            throw new \Mage_Core_Exception_NoSuchEntity('Guest cart not found');
        }

        // Reject any masked ID that resolves to a cart owned by a different
        // customer, regardless of the customer_is_guest flag. A cart can carry
        // customer_is_guest=1 together with a foreign customer_id, which the
        // previous guard let slip through and allowed to be absorbed.
        $sourceCustomerId = $guestCart->getCustomerId();
        if ($sourceCustomerId && (int) $sourceCustomerId !== $customerId) {
            throw new \Mage_Core_Exception_NoSuchEntity('Guest cart not found');
        }

        // The merge uses the customer cart of the current store. An admin-scoped
        // caller must not land the merge in an admin-store cart (repricing the
        // items), so it merges in the guest cart's store. A storefront caller keeps
        // its own scope: its later customer-cart lookups are ambient-scoped, and a
        // merge pinned to another store view would leave the merged cart invisible.
        $merge = function () use ($guestCart, $customerId): \Mage_Sales_Model_Quote {
            $customerCart = $this->getForCustomer($customerId, (int) \Mage::app()->getStore()->getId());
            $customerCart->merge($guestCart);

            // Import customer default addresses onto the cart so shipping quotes work
            $customer = \Mage::getModel('customer/customer')->load($customerId);
            if ($customer->getId()) {
                $defaultShipping = $customer->getDefaultShippingAddress();
                if ($defaultShipping && $defaultShipping->getId()) {
                    $shippingAddress = $customerCart->getShippingAddress();
                    if (!$shippingAddress->getFirstname()) {
                        $shippingAddress->importCustomerAddress($defaultShipping);
                        $shippingAddress->setSaveInAddressBook(false);
                    }
                }
                $defaultBilling = $customer->getDefaultBillingAddress();
                if ($defaultBilling && $defaultBilling->getId()) {
                    $billingAddress = $customerCart->getBillingAddress();
                    if (!$billingAddress->getFirstname()) {
                        $billingAddress->importCustomerAddress($defaultBilling);
                        $billingAddress->setSaveInAddressBook(false);
                    }
                }
            }
            $customerCart->setCustomerIsGuest(false);
            $this->collectAndSave($customerCart);

            return $customerCart;
        };
        $customerCart = \Mage::app()->getStore()->isAdmin()
            ? $this->inQuoteStoreScope($guestCart, $merge)
            : $merge();

        // Deactivate guest cart
        $guestCart->setIsActive(false);
        $guestCart->save();

        return $customerCart;
    }

    /**
     * Generate cryptographically secure masked ID for cart
     *
     * @return string 32-character hex string
     */
    private function generateSecureMaskedId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Get cart ID from masked ID via database lookup
     *
     * Security: Only accepts 32-character hex masked IDs (cryptographically secure).
     * Legacy base64 format has been removed as it was predictable and reversible.
     *
     * @param string $maskedId Masked ID (32-char hex string)
     * @return int|null Cart ID or null if not found
     */
    private function getCartIdFromMaskedId(string $maskedId): ?int
    {
        // Only accept secure 32-char hex format
        if (!$this->isValidMaskedId($maskedId)) {
            return null;
        }

        // Masked IDs are always generated lowercase (bin2hex); normalize so the
        // lookup is deterministic regardless of the column collation and matches
        // the stored value no matter how the caller cased the input.
        $maskedId = strtolower($maskedId);

        // Database lookup
        $resource = \Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $quoteTable = $resource->getTableName('sales/quote');

        $quoteId = $read->fetchOne(
            $read->select()
                ->from($quoteTable, ['entity_id'])
                ->where('masked_quote_id = ?', $maskedId)
                ->where('is_active = ?', 1),
        );

        return $quoteId ? (int) $quoteId : null;
    }




    /**
     * Get super_attribute values for a simple product that belongs to a configurable
     *
     * @param \Mage_Catalog_Model_Product $configurableProduct The parent configurable product
     * @param \Mage_Catalog_Model_Product $simpleProduct The child simple product
     * @return array Attribute ID => Option Value ID mapping
     */
    private function getSuperAttributesForSimple(
        \Mage_Catalog_Model_Product $configurableProduct,
        \Mage_Catalog_Model_Product $simpleProduct,
    ): array {
        $superAttributes = [];

        /** @var \Mage_Catalog_Model_Product_Type_Configurable $typeInstance */
        $typeInstance = $configurableProduct->getTypeInstance(true);

        // Get configurable attributes (size, color, etc.)
        $configurableAttributes = $typeInstance->getConfigurableAttributesAsArray($configurableProduct);

        foreach ($configurableAttributes as $attribute) {
            $attributeId = $attribute['attribute_id'];
            $attributeCode = $attribute['attribute_code'];

            // Get the simple product's value for this attribute
            $optionValue = $simpleProduct->getData($attributeCode);

            if ($optionValue !== null) {
                $superAttributes[$attributeId] = $optionValue;
                $this->logDebug("Super attribute: {$attributeCode} (ID: {$attributeId}) = {$optionValue}");
            }
        }

        return $superAttributes;
    }

    /**
     * Recollect totals in the quote's store scope, after priming the quote
     * addresses and clearing their cached item lists.
     */
    public function collectAndVerifyTotals(\Mage_Sales_Model_Quote $quote): void
    {
        $this->inQuoteStoreScope($quote, fn() => self::collectTotalsInCurrentScope($quote));
    }

    /**
     * The totals-collection body; callers must already hold the quote's store scope.
     */
    private static function collectTotalsInCurrentScope(\Mage_Sales_Model_Quote $quote): void
    {
        self::primeQuoteForCollect($quote);
        $quote->collectTotals();
    }

    /**
     * Prepare the quote so the next collectTotals() call runs and is correct:
     * prime the addresses, drop stale address item caches, clear the
     * totals-collected flag.
     */
    private static function primeQuoteForCollect(\Mage_Sales_Model_Quote $quote): void
    {
        // Ensure quote has addresses, collectTotals() calculates per-address,
        // so without addresses all totals (including discounts) return 0
        $quote->getBillingAddress();
        $quote->getShippingAddress();

        // Clear address item cache, getAllItems() caches its result, so if collectTotals
        // was called before the item was added (e.g. during cart creation), the cache is stale.
        foreach ($quote->getAllAddresses() as $address) {
            $address->unsetData('cached_items_all');
        }

        $quote->setTotalsCollectedFlag(false);
    }

    /**
     * Recollect totals and persist the quote, both in its own store scope.
     */
    public function collectAndSave(\Mage_Sales_Model_Quote $quote): void
    {
        $this->inQuoteStoreScope($quote, function () use ($quote): void {
            self::collectTotalsInCurrentScope($quote);
            $quote->save();
        });
    }

    /**
     * Run $callback in the quote's store scope, then restore the caller's:
     * a leaked switch sent admin MOTO orders as storefront 3DS sales (issue #1337).
     */
    public function inQuoteStoreScope(\Mage_Sales_Model_Quote $quote, \Closure $callback): mixed
    {
        if (!$quote->getStoreId()) {
            return $callback();
        }

        return \Mage::app()->withStore((int) $quote->getStoreId(), $callback);
    }

    /**
     * Log per-add cart trace lines only when developer mode is on. Without the
     * gate, busy storefronts fill system.log with one line per product add.
     */
    private function logDebug(string $message): void
    {
        if (!\Mage::getIsDeveloperMode()) {
            return;
        }
        \Mage::log($message, \Mage::LOG_DEBUG);
    }
}
