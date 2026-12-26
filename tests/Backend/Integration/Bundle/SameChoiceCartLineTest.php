<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const SAME_CHOICE_DYNAMIC = Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC;
const SAME_CHOICE_FIXED = Mage_Bundle_Model_Product_Price::PRICE_TYPE_FIXED;

/**
 * @param array<string, mixed> $data
 */
function sameChoiceProduct(string $type, array $data): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product')->setStoreId(0)->setTypeId($type)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('same-choice-' . uniqid())->setName('Same choice test')->setWeight(1)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 1, 'is_in_stock' => 1, 'qty' => 100])
        ->addData($data);
    // Bundle selections read the product from the registry, which the admin product save fills
    Mage::register('product', $product, true);
    try {
        $product->save();
    } finally {
        Mage::unregister('product');
    }
    return $product;
}

/**
 * A bundle with a frame at 10.00 or 15.00, and two pedals at 4.00 each. The customer can change the qty of the pedals.
 *
 * @return array{
 *     bundle: int,
 *     products: array{0: int, 1: int, 2: int},
 *     options: array{frame: int, pedals: int},
 *     frameSelections: list<int>,
 *     buyRequest: array<string, mixed>
 * } the products are the two frames and the pedals
 */
function sameChoiceBundle(int $priceType): array
{
    $dynamic = $priceType === SAME_CHOICE_DYNAMIC;
    $frames = [];
    foreach ([10.0, 15.0] as $price) {
        $frames[] = (int) sameChoiceProduct('simple', ['price' => $price])->getId();
    }
    $pedals = (int) sameChoiceProduct('simple', ['price' => 4.0])->getId();

    $selection = static fn(int $productId, int $qty, int $canChangeQty, float $price): array => [
        'product_id' => $productId, 'selection_qty' => $qty, 'selection_can_change_qty' => $canChangeQty, 'position' => 0,
        'is_default' => 0, 'selection_price_type' => 0, 'selection_price_value' => $dynamic ? 0 : $price, 'delete' => '',
    ];
    $option = static fn(string $title, int $position): array => [
        'title' => $title, 'default_title' => $title, 'type' => 'select', 'required' => 1, 'position' => $position, 'delete' => '',
    ];
    $bundle = sameChoiceProduct('bundle', [
        'price' => $dynamic ? null : 20.0,
        'price_type' => $priceType,
        'sku_type' => 0,
        'weight_type' => 0,
        'shipment_type' => 0,
        'price_view' => 0,
        'can_save_bundle_selections' => true,
        'bundle_options_data' => [$option('Frame', 0), $option('Pedals', 1)],
        'bundle_selections_data' => [
            [$selection($frames[0], 1, 0, 10.0), $selection($frames[1], 1, 0, 15.0)],
            [$selection($pedals, 2, 1, 4.0)],
        ],
    ]);
    Mage::getResourceSingleton('cataloginventory/indexer_stock')->reindexProducts([...$frames, $pedals, (int) $bundle->getId()]);

    $type = $bundle->getTypeInstance(true);
    $selections = [];
    foreach ($type->getSelectionsCollection($type->getOptionsIds($bundle), $bundle) as $item) {
        $selections[(int) $item->getProductId()] = [(int) $item->getOptionId(), (int) $item->getSelectionId()];
    }
    [$frameOption, $frame] = $selections[$frames[0]];
    [$pedalsOption, $pedalsSelection] = $selections[$pedals];

    return [
        'bundle' => (int) $bundle->getId(),
        'products' => [$frames[0], $frames[1], $pedals],
        'options' => ['frame' => $frameOption, 'pedals' => $pedalsOption],
        'frameSelections' => [$frame, $selections[$frames[1]][1]],
        'buyRequest' => [
            'qty' => 1,
            'bundle_option' => [$frameOption => $frame, $pedalsOption => $pedalsSelection],
            'bundle_option_qty' => [$pedalsOption => 2],
        ],
    ];
}

/**
 * @param array{products: array{0: int, 1: int, 2: int}} $fixture
 * @return array<int, list<float>> the child items of a line with the first frame and the default qty of pedals
 */
function sameChoiceChildren(array $fixture): array
{
    return [$fixture['products'][0] => [1.0], $fixture['products'][2] => [2.0]];
}

/**
 * Add the bundle to the cart $cartId as a new request does: a cart and a product read from the database.
 *
 * @param array<string, mixed> $buyRequest
 */
function sameChoiceAdd(int $cartId, int $productId, array $buyRequest): Mage_Sales_Model_Quote
{
    $service = Mage::getService('checkout/cart');
    $quote = $service->getById($cartId);
    $storeId = (int) Mage::app()->getStore()->getId() ?: 1;
    $service->addProduct($quote, $service->getProductById($productId, $storeId), new \Maho\DataObject($buyRequest));

    return $service->getById($cartId);
}

/**
 * @return list<array{qty: float, children: array<int, list<float>>}> the qty of each cart line, and the qty of its child
 *                                                                    items by product
 */
function sameChoiceLines(Mage_Sales_Model_Quote $quote): array
{
    $lines = [];
    foreach ($quote->getAllVisibleItems() as $item) {
        $children = [];
        foreach ($item->getChildren() as $child) {
            $children[(int) $child->getProductId()][] = (float) $child->getQty();
        }
        ksort($children);
        $lines[] = ['qty' => (float) $item->getQty(), 'children' => $children];
    }
    return $lines;
}

/**
 * @return array{string, float} the title of the bundle option and the price of the choice that the order shows
 */
function sameChoiceShown(string $attributes): array
{
    $attributes = Mage::helper('core')->jsonDecode($attributes);
    return [$attributes['option_label'], (float) $attributes['price']];
}

function sameChoiceSetOptionTitle(int $optionId, int $storeId, string $title): void
{
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->insertOnDuplicate(
        $resource->getTableName('bundle/option_value'),
        ['option_id' => $optionId, 'store_id' => $storeId, 'title' => $title],
        ['title'],
    );
}

function sameChoiceSetPrice(int $productId, float $price): void
{
    Mage::getModel('catalog/product')->setStoreId(0)->load($productId)->setPrice($price)->save();
}

beforeEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->beginTransaction();
    Mage::app()->setCurrentStore(1);
    foreach ([
        'carriers/flatrate/active' => '1', 'carriers/flatrate/price' => '0', 'payment/checkmo/active' => '1',
        'sales_email/order/enabled' => '0',
    ] as $path => $value) {
        Mage::app()->getStore(1)->setConfig($path, $value);
    }
    $this->cartId = (int) Mage::getService('checkout/cart')->create(null, 1)->getId();
});

afterEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->rollBack();
    resetCurrencyState();
    Mage::app()->setCurrentStore(Mage_Core_Model_App::ADMIN_STORE_ID);
});

dataset('changes between two adds of the same choice', [
    'nothing' => [SAME_CHOICE_DYNAMIC, static function (array $fixture): void {}, 18.0, ['Frame', 10.0]],
    'nothing, fixed price' => [SAME_CHOICE_FIXED, static function (array $fixture): void {}, 38.0, ['Frame', 10.0]],
    'a new option title' => [
        SAME_CHOICE_DYNAMIC,
        static fn(array $fixture) => sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame'),
        18.0,
        ['Choose a frame', 10.0],
    ],
    'a new option title, fixed price' => [
        SAME_CHOICE_FIXED,
        static fn(array $fixture) => sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame'),
        38.0,
        ['Choose a frame', 10.0],
    ],
    'a new price of a selected product' => [
        SAME_CHOICE_DYNAMIC,
        static fn(array $fixture) => sameChoiceSetPrice($fixture['products'][0], 12.0),
        20.0,
        ['Frame', 12.0],
    ],
    'a new price of a selection, fixed price' => [
        SAME_CHOICE_FIXED,
        static fn(array $fixture) => Mage::getModel('bundle/selection')->load($fixture['frameSelections'][0])
            ->setSelectionPriceValue(12.0)->save(),
        40.0,
        ['Frame', 12.0],
    ],
    'another store view with its own option title' => [
        SAME_CHOICE_DYNAMIC,
        static function (array $fixture): void {
            sameChoiceSetOptionTitle($fixture['options']['frame'], 2, 'Cadre');
            Mage::app()->setCurrentStore(2);
        },
        18.0,
        ['Cadre', 10.0],
    ],
    'another currency' => [
        SAME_CHOICE_DYNAMIC,
        static function (array $fixture): void {
            Mage::getModel('directory/currency')->saveRates(['USD' => ['EUR' => 0.8]]);
            setStoreDisplayCurrency('USD', 'USD,EUR')->setCurrentCurrencyCode('EUR');
        },
        18.0,
        ['Frame', 8.0],
    ],
]);

it('keeps one line with one set of child items when the same choice comes again after', function (
    int $priceType,
    Closure $change,
    float $unitPrice,
    array $frame,
): void {
    $fixture = sameChoiceBundle($priceType);
    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);
    $children = sameChoiceChildren($fixture);
    expect(sameChoiceLines($quote))->toBe([['qty' => 1.0, 'children' => $children]]);

    $change($fixture);
    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);

    expect(sameChoiceLines($quote))->toBe([['qty' => 2.0, 'children' => $children]])
        ->and((float) $quote->getBaseSubtotal())->toBe(2 * $unitPrice)
        ->and($quote->getItemsCollection()->count())->toBe(3)
        ->and(sameChoiceShown($quote->getAllVisibleItems()[0]->getChildren()[0]->getOptionByCode('bundle_selection_attributes')->getValue()))
        ->toBe($frame);
})->with('changes between two adds of the same choice');

it('keeps two lines when the second add has', function (Closure $request, array $secondChildren): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_DYNAMIC);
    sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);
    sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame');

    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], $request($fixture));

    $expected = [];
    foreach ($secondChildren as $index => $qty) {
        $expected[$fixture['products'][$index]] = [$qty];
    }
    expect(sameChoiceLines($quote))->toBe([
        ['qty' => 1.0, 'children' => sameChoiceChildren($fixture)],
        ['qty' => 1.0, 'children' => $expected],
    ]);
})->with([
    'another selection' => [
        static fn(array $fixture): array => array_replace_recursive(
            $fixture['buyRequest'],
            ['bundle_option' => [$fixture['options']['frame'] => $fixture['frameSelections'][1]]],
        ),
        [1 => 1.0, 2 => 2.0],
    ],
    'another qty of a selection' => [
        static fn(array $fixture): array => array_replace_recursive(
            $fixture['buyRequest'],
            ['bundle_option_qty' => [$fixture['options']['pedals'] => 3]],
        ),
        [0 => 1.0, 2 => 3.0],
    ],
]);

it('compares the custom options of a fixed price bundle', function (string $secondText, array $expectedQtys): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_FIXED);
    $option = Mage::getModel('catalog/product_option')->setProductId($fixture['bundle'])->setStoreId(0)->addData([
        'title' => 'Engraving', 'type' => 'field', 'is_require' => 0, 'price' => 0, 'price_type' => 'fixed', 'sort_order' => 0,
    ])->save();
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')
        ->update($resource->getTableName('catalog/product'), ['has_options' => 1], ['entity_id = ?' => $fixture['bundle']]);

    sameChoiceAdd($this->cartId, $fixture['bundle'], [...$fixture['buyRequest'], 'options' => [$option->getId() => 'Anna']]);
    sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame');
    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], [...$fixture['buyRequest'], 'options' => [$option->getId() => $secondText]]);

    $children = sameChoiceChildren($fixture);
    expect(sameChoiceLines($quote))
        ->toBe(array_map(static fn(float $qty): array => ['qty' => $qty, 'children' => $children], $expectedQtys));
})->with([
    'the same text' => ['Anna', [2.0]],
    'another text' => ['Ben', [1.0, 1.0]],
]);

it('keeps one set of child items when the customer edits the line after a new option title', function (): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_DYNAMIC);
    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);
    sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame');

    $quote->updateItem((int) $quote->getAllVisibleItems()[0]->getId(), new \Maho\DataObject([...$fixture['buyRequest'], 'qty' => 3]));
    Mage::getService('checkout/cart')->collectAndSave($quote);

    $quote = Mage::getService('checkout/cart')->getById($this->cartId);
    expect(sameChoiceLines($quote))->toBe([['qty' => 3.0, 'children' => sameChoiceChildren($fixture)]])
        ->and((float) $quote->getBaseSubtotal())->toBe(54.0);
});

it('keeps one line in the admin order create after a new price', function (): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_DYNAMIC);
    Mage::app()->setCurrentStore(Mage_Core_Model_App::ADMIN_STORE_ID);
    Mage::getSingleton('adminhtml/session_quote')->setStoreId(1);
    $add = function () use ($fixture): Mage_Sales_Model_Quote {
        $quote = Mage::getService('checkout/cart')->getById($this->cartId)->setIsSuperMode(true);
        Mage::getModel('adminhtml/sales_order_create')->setQuote($quote)
            ->addProduct($fixture['bundle'], $fixture['buyRequest'])
            ->saveQuote();
        return Mage::getService('checkout/cart')->getById($this->cartId);
    };

    try {
        $add();
        sameChoiceSetPrice($fixture['products'][0], 12.0);
        $quote = $add();
    } finally {
        Mage::getSingleton('adminhtml/session_quote')->setStoreId(null);
    }

    expect(sameChoiceLines($quote))->toBe([['qty' => 2.0, 'children' => sameChoiceChildren($fixture)]])
        ->and((float) $quote->getBaseSubtotal())->toBe(40.0);
});

it('merges the guest cart into the customer cart', function (bool $sameChoice, int $lineCount): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_DYNAMIC);
    sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);
    sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame');
    $guestId = (int) Mage::getService('checkout/cart')->create(null, 1)->getId();
    $guestRequest = $fixture['buyRequest'];
    if (!$sameChoice) {
        $guestRequest['bundle_option'][$fixture['options']['frame']] = $fixture['frameSelections'][1];
    }
    $guest = sameChoiceAdd($guestId, $fixture['bundle'], $guestRequest);

    $quote = Mage::getService('checkout/cart')->getById($this->cartId);
    $quote->merge($guest);
    Mage::getService('checkout/cart')->collectAndSave($quote);
    // The merged line still takes one more of the same choice
    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);

    $lines = sameChoiceLines($quote);
    expect($lines)->toHaveCount($lineCount)
        ->and(array_sum(array_column($lines, 'qty')))->toBe(3.0);
    foreach ($lines as $line) {
        expect($line['children'])->toHaveCount(2)
            ->and(array_map(count(...), array_values($line['children'])))->toBe([1, 1]);
    }
})->with([
    'the same choice' => [true, 1],
    'another choice' => [false, 2],
]);

it('keeps the qty of the child items when the cart is saved after two adds of', function (int $priceType, Closure $change, float $unitPrice): void {
    $fixture = sameChoiceBundle($priceType);
    $service = Mage::getService('checkout/cart');
    $quote = $service->getById($this->cartId);
    $add = static fn() => $service
        ->addProduct($quote, $service->getProductById($fixture['bundle'], 1), new \Maho\DataObject($fixture['buyRequest']), save: false);

    $add();
    $change($fixture);
    $add();
    $service->collectAndSave($quote);

    $quote = $service->getById($this->cartId);
    expect(sameChoiceLines($quote))->toBe([['qty' => 2.0, 'children' => sameChoiceChildren($fixture)]])
        ->and((float) $quote->getBaseSubtotal())->toBe(2 * $unitPrice);
})->with([
    'a bundle' => [SAME_CHOICE_DYNAMIC, static function (array $fixture): void {}, 18.0],
    'a fixed price bundle' => [SAME_CHOICE_FIXED, static function (array $fixture): void {}, 38.0],
    'a bundle with a new price' => [
        SAME_CHOICE_DYNAMIC,
        static fn(array $fixture) => sameChoiceSetPrice($fixture['products'][0], 12.0),
        20.0,
    ],
]);

it('uses the new price when the same quote object gets the choice again', function (): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_DYNAMIC);
    $service = Mage::getService('checkout/cart');
    $quote = $service->getById($this->cartId);
    foreach ([10.0, 12.0] as $price) {
        sameChoiceSetPrice($fixture['products'][0], $price);
        $service->addProduct($quote, $service->getProductById($fixture['bundle'], 1), new \Maho\DataObject($fixture['buyRequest']));
    }

    expect(sameChoiceLines($quote))->toBe([['qty' => 2.0, 'children' => sameChoiceChildren($fixture)]])
        ->and((float) $quote->getBaseSubtotal())->toBe(40.0)
        ->and((float) $service->getById($this->cartId)->getBaseSubtotal())->toBe(40.0);
});

it('orders each selected product once per bundle', function (): void {
    $fixture = sameChoiceBundle(SAME_CHOICE_DYNAMIC);
    sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);
    sameChoiceSetPrice($fixture['products'][0], 12.0);
    sameChoiceSetOptionTitle($fixture['options']['frame'], 0, 'Choose a frame');
    $quote = sameChoiceAdd($this->cartId, $fixture['bundle'], $fixture['buyRequest']);

    $service = Mage::getService('checkout/cart');
    $address = \Mage\Checkout\Api\CartRequest::mapAddress([
        'firstName' => 'Test', 'lastName' => 'Buyer', 'street' => ['123 Test St'], 'city' => 'Los Angeles',
        'region' => 'California', 'postcode' => '90210', 'countryId' => 'US', 'telephone' => '5550100',
    ]);
    $service->applyBillingAddress($quote, $address);
    $service->applyShippingAddress($quote, $address);
    $quote->getShippingAddress()->setShippingMethod('flatrate_flatrate');
    $service->collectAndVerifyTotals($quote);
    $service->importPaymentData($quote, 'checkmo', null, Mage_Payment_Model_Method_Abstract::checksForCurrentScope());
    $quote->save();
    $order = Mage::getService('sales/order')->place($quote, 'buyer@example.com')['order'];

    $ordered = [];
    $shown = [];
    foreach (Mage::getModel('sales/order')->load($order->getId())->getAllItems() as $item) {
        $ordered[] = [(int) $item->getProductId(), (float) $item->getQtyOrdered()];
        $attributes = $item->getProductOptions()['bundle_selection_attributes'] ?? null;
        if ($attributes !== null) {
            $shown[] = sameChoiceShown($attributes);
        }
    }
    [$frame, , $pedals] = $fixture['products'];
    expect($ordered)->toBe([[$fixture['bundle'], 2.0], [$frame, 2.0], [$pedals, 4.0]])
        ->and($shown)->toBe([['Choose a frame', 12.0], ['Pedals', 8.0]])
        ->and((float) $order->getBaseSubtotal())->toBe(40.0);

    $stock = static fn(int $productId): float => (float) Mage::getModel('cataloginventory/stock_item')->loadByProduct($productId)->getQty();
    expect([$stock($frame), $stock($pedals)])->toBe([98.0, 96.0]);
});
