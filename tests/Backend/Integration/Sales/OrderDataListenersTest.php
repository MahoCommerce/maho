<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * These listeners copy cart data to the order. The test loads the global events only, as the
 * REST API and the CLI do, and places the order through the service that the REST API uses.
 */

/**
 * @return array{orders: list<int>, quotes: list<int>, products: list<int>, files: list<string>}
 */
function &orderDataCreated(): array
{
    static $created = ['orders' => [], 'quotes' => [], 'products' => [], 'files' => []];
    return $created;
}

function orderDataPlace(Mage_Sales_Model_Quote $quote): Mage_Sales_Model_Order
{
    $cart = Mage::getService('checkout/cart');
    $address = \Mage\Checkout\Api\CartRequest::mapAddress([
        'firstName' => 'Test', 'lastName' => 'Buyer', 'street' => ['123 Test St'], 'city' => 'Los Angeles',
        'region' => 'California', 'postcode' => '90210', 'countryId' => 'US', 'telephone' => '5550100',
    ]);
    $cart->applyBillingAddress($quote, $address);
    if (!$quote->isVirtual()) {
        $cart->applyShippingAddress($quote, $address);
        $quote->getShippingAddress()->setShippingMethod('flatrate_flatrate');
    }
    $cart->collectAndVerifyTotals($quote);
    $cart->importPaymentData($quote, 'checkmo', null, Mage_Payment_Model_Method_Abstract::checksForCurrentScope());
    $quote->save();

    $order = Mage::getService('sales/order')->place($quote, 'buyer@example.com')['order'];
    $created = &orderDataCreated();
    $created['orders'][] = (int) $order->getId();

    return Mage::getModel('sales/order')->load($order->getId());
}

function orderDataQuote(): Mage_Sales_Model_Quote
{
    $quote = Mage::getService('checkout/cart')->create(null, 1);
    $created = &orderDataCreated();
    $created['quotes'][] = (int) $quote->getId();

    return $quote;
}

/**
 * A product that manages no stock, made here since the sample data has no bundle and no downloadable product
 *
 * @param array<string, mixed> $data
 */
function orderDataProduct(array $data = [], string $type = Mage_Catalog_Model_Product_Type::TYPE_SIMPLE): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product')->setStoreId(0)
        ->setTypeId($type)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('pest-order-data-' . uniqid())->setName('Pest order data product')->setPrice(10.0)->setWeight(1)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->addData($data);
    // Bundle selections read the product from the registry, which the admin product save fills
    Mage::register('product', $product, true);
    try {
        $product->save();
    } finally {
        Mage::unregister('product');
    }
    $created = &orderDataCreated();
    $created['products'][] = (int) $product->getId();

    return $product;
}

function orderDataBundle(): Mage_Catalog_Model_Product
{
    $options = [];
    $selections = [];
    foreach (['First', 'Second'] as $position => $title) {
        $options[] = ['title' => $title, 'default_title' => $title, 'type' => 'select', 'required' => 1, 'position' => $position, 'delete' => ''];
        $selections[] = [[
            'product_id' => (int) orderDataProduct()->getId(), 'selection_qty' => 1, 'selection_can_change_qty' => 0,
            'position' => 0, 'is_default' => 1, 'selection_price_type' => 0, 'selection_price_value' => 0, 'delete' => '',
        ]];
    }

    return orderDataProduct([
        'price' => null,
        'price_type' => Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC,
        'sku_type' => 0,
        'weight_type' => 0,
        'shipment_type' => 0,
        'price_view' => 0,
        'can_save_bundle_selections' => true,
        'bundle_options_data' => $options,
        'bundle_selections_data' => $selections,
    ], Mage_Catalog_Model_Product_Type::TYPE_BUNDLE);
}

function orderDataDownloadable(): Mage_Catalog_Model_Product
{
    $product = orderDataProduct(['links_purchased_separately' => 1], Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE);
    foreach (['first', 'second'] as $position => $name) {
        $link = Mage::getModel('downloadable/link')
            ->setProductId((int) $product->getId())
            ->setSortOrder($position)
            ->setNumberOfDownloads(0)
            ->setIsShareable(Mage_Downloadable_Model_Link::LINK_SHAREABLE_CONFIG)
            ->setLinkType(Mage_Downloadable_Helper_Download::LINK_TYPE_URL)
            ->setLinkUrl("https://example.com/{$name}")
            ->setTitle($name)
            ->setStoreId(0)
            ->setWebsiteId(0)
            ->setPrice(0.0);
        $link->save();
        Mage::getResourceSingleton('downloadable/link')->saveItemTitleAndPrice($link);
    }

    return Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId());
}

afterEach(function (): void {
    $created = &orderDataCreated();
    $messageIds = [];
    foreach ($created['orders'] as $orderId) {
        $order = Mage::getModel('sales/order')->load($orderId);
        // Neither purchased links nor gift messages are deleted with the order or the cart
        foreach (Mage::getModel('downloadable/link_purchased')->getCollection()->addFieldToFilter('order_id', $orderId) as $purchased) {
            $purchased->delete();
        }
        $messageIds[] = $order->getGiftMessageId();
        foreach ($order->getAllItems() as $item) {
            $messageIds[] = $item->getGiftMessageId();
        }
        $order->delete();
    }
    foreach ($created['quotes'] as $quoteId) {
        $quote = Mage::getModel('sales/quote')->setStoreId(1)->load($quoteId);
        $messageIds[] = $quote->getGiftMessageId();
        foreach ($quote->getAllItems() as $item) {
            $messageIds[] = $item->getGiftMessageId();
        }
        $quote->delete();
    }
    foreach (array_unique(array_filter($messageIds)) as $messageId) {
        Mage::getModel('giftmessage/message')->load($messageId)->delete();
    }
    foreach ($created['products'] as $productId) {
        Mage::getModel('catalog/product')->load($productId)->delete();
    }
    $mount = Mage::getStorage('custom_options');
    foreach ($created['files'] as $path) {
        if ($mount->fileExists($path)) {
            $mount->delete($path);
        }
    }
    $created = ['orders' => [], 'quotes' => [], 'products' => [], 'files' => []];
});

it('copies the gift messages of the cart and of a cart line to the order, and the order page shows the message', function (): void {
    $store = Mage::app()->getStore(1);
    $store->setConfig(Mage_GiftMessage_Helper_Message::XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ORDER, '1');
    $store->setConfig(Mage_GiftMessage_Helper_Message::XPATH_CONFIG_GIFT_MESSAGE_ALLOW_ITEMS, '1');

    $cart = Mage::getService('checkout/cart');
    $quote = $cart->addItem(orderDataQuote(), orderDataProduct()->getSku(), 1);
    $itemId = (int) $quote->getAllVisibleItems()[0]->getId();
    $cart->setGiftMessage($quote, null, 'Alice', 'Bob', 'Order message');
    $cart->setGiftMessage($quote, $itemId, 'Carol', 'Dave', 'Line message');

    $order = orderDataPlace($quote);

    expect(Mage::getModel('giftmessage/message')->load($order->getGiftMessageId())->getMessage())->toBe('Order message')
        ->and(Mage::getModel('giftmessage/message')->load($order->getAllVisibleItems()[0]->getGiftMessageId())->getMessage())->toBe('Line message');

    // The order service registered the order as current_order, and the block reads it from there
    expect(Mage::app()->getLayout()->createBlock('sales/order_view')->toHtml())->toContain('Order message');
});

it('stores the selection attributes on each child line of a bundle', function (): void {
    $bundle = Mage::getModel('catalog/product')->setStoreId(1)->load(orderDataBundle()->getId());
    $selections = [];
    $typeInstance = $bundle->getTypeInstance(true);
    foreach ($typeInstance->getSelectionsCollection($typeInstance->getOptionsIds($bundle), $bundle) as $selection) {
        if ($selection->isSalable()) {
            $selections[$selection->getOptionId()] ??= (int) $selection->getSelectionId();
        }
    }

    $quote = Mage::getService('checkout/cart')->addItem(orderDataQuote(), $bundle->getSku(), 1, ['bundle_option' => $selections]);
    $order = orderDataPlace($quote);

    $children = array_filter($order->getAllItems(), fn(Mage_Sales_Model_Order_Item $item): bool => $item->getParentItemId() !== null);
    expect($children)->not->toBeEmpty();
    foreach ($children as $child) {
        expect($child->getProductOptions())->toHaveKey('bundle_selection_attributes');
    }
});

it('orders each bundle choice once, at the last price, when its price changes between two adds', function (): void {
    $bundleId = (int) orderDataBundle()->getId();
    $cart = Mage::getService('checkout/cart');
    $bundle = $cart->getProductById($bundleId, 1);
    $type = $bundle->getTypeInstance(true);
    $choices = [];
    $productIds = [];
    foreach ($type->getSelectionsCollection($type->getOptionsIds($bundle), $bundle) as $selection) {
        $choices[(int) $selection->getOptionId()] = (int) $selection->getSelectionId();
        $productIds[] = (int) $selection->getProductId();
    }

    $cartId = (int) orderDataQuote()->getId();
    foreach ([10.0, 12.0] as $price) {
        Mage::getModel('catalog/product')->setStoreId(0)->load(min($productIds))->setPrice($price)->save();
        $cart->addProduct(
            $cart->getById($cartId),
            $cart->getProductById($bundleId, 1),
            new \Maho\DataObject(['qty' => 1, 'bundle_option' => $choices]),
        );
    }
    $order = orderDataPlace($cart->getById($cartId));

    $qtys = [];
    $prices = [];
    foreach ($order->getAllItems() as $item) {
        if ($item->getParentItemId() !== null) {
            $qtys[] = (float) $item->getQtyOrdered();
            $prices[] = (float) Mage::helper('core')->jsonDecode($item->getProductOptions()['bundle_selection_attributes'])['price'];
        }
    }
    sort($prices);
    expect($qtys)->toBe([2.0, 2.0])
        ->and($prices)->toBe([10.0, 12.0])
        ->and((float) $order->getBaseSubtotal())->toBe(44.0);
});

it('gives a weight to each bundle choice that the cart selects by itself', function (): void {
    $quote = Mage::getService('checkout/cart')->addItem(orderDataQuote(), orderDataBundle()->getSku(), 1);

    $children = $quote->getAllVisibleItems()[0]->getChildren();
    expect(array_map(static fn(Mage_Sales_Model_Quote_Item_Abstract $child): float => (float) $child->getWeight(), $children))->toBe([1.0, 1.0]);
});

it('creates the purchased links of a downloadable line', function (): void {
    // A guest cannot buy a downloadable product by default
    Mage::app()->getStore(1)->setConfig(Mage_Downloadable_Model_Observer::XML_PATH_DISABLE_GUEST_CHECKOUT, '0');
    $product = orderDataDownloadable();
    $linkIds = array_keys($product->getTypeInstance(true)->getLinks($product));

    $quote = Mage::getService('checkout/cart')->addItem(orderDataQuote(), $product->getSku(), 1, ['links' => $linkIds]);
    $order = orderDataPlace($quote);

    $item = $order->getAllVisibleItems()[0];
    $countLinks = fn(): array => [
        Mage::getModel('downloadable/link_purchased')->getCollection()->addFieldToFilter('order_item_id', $item->getId())->getSize(),
        Mage::getModel('downloadable/link_purchased_item')->getCollection()->addFieldToFilter('order_item_id', $item->getId())->getSize(),
    ];
    expect($countLinks())->toBe([1, count($linkIds)]);

    // The listeners run on every later save of the order, so they must not add links twice
    $item->setDataChanges(true)->save();
    $order->setDataChanges(true)->save();
    expect($countLinks())->toBe([1, count($linkIds)]);
});

it('copies an uploaded file option to the order directory', function (): void {
    $product = orderDataProduct([
        'has_options' => true, 'required_options' => true, 'can_save_custom_options' => true,
        'product_options' => [['title' => 'Upload', 'type' => 'file', 'is_require' => 1, 'price' => 0,
            'price_type' => 'fixed', 'file_extension' => 'png', 'sort_order' => 0]],
    ]);
    $optionId = (int) Mage::getModel('catalog/product_option')->getCollection()
        ->addFieldToFilter('product_id', $product->getId())->getFirstItem()->getId();

    $image = imagecreatetruecolor(2, 2);
    imagesetpixel($image, 0, 0, random_int(0, 0xFFFFFF));
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $quote = Mage::getService('checkout/cart')->addItem(orderDataQuote(), $product->getSku(), 1, [
        'options_files' => [(string) $optionId => ['name' => 'pixel.png', 'base64_encoded_data' => base64_encode($png)]],
    ]);
    $order = orderDataPlace($quote);

    $fileOption = Mage::getModel('catalog/product_option_type_file');
    $value = null;
    foreach ($order->getAllVisibleItems()[0]->getProductOptions()['options'] ?? [] as $option) {
        if ($option['option_type'] === 'file') {
            $value = Mage::helper('core/unserializeArray')->unserialize($option['option_value']);
        }
    }
    expect($value)->toBeArray();

    $orderPath = (string) $fileOption->resolveStoragePath($value, 'order_path');
    $created = &orderDataCreated();
    array_push($created['files'], $orderPath, (string) $fileOption->resolveStoragePath($value, 'quote_path'));

    expect(Mage::getStorage('custom_options')->fileExists($orderPath))->toBeTrue();
});
