<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Usa
 */

declare(strict_types=1);

use Tests\Helpers\PackageCarrierStub;
use Tests\Helpers\ShippingStub;

uses(Tests\MahoBackendTestCase::class);

function decimalPackageRequest(
    float $weight,
    float $qty,
    bool $divisible,
    ?float $increment,
    array $extraWeights = [],
    ?float $bundleQty = null,
): Mage_Shipping_Model_Rate_Request {
    $item = decimalPackageItem($weight, $qty, $divisible, $increment);
    $items = [$item];
    if ($bundleQty !== null) {
        $parent = new Mage_Sales_Model_Quote_Item([
            'product' => new Mage_Catalog_Model_Product()
                ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)
                ->setShipmentType(Mage_Catalog_Model_Product_Type_Abstract::SHIPMENT_SEPARATELY),
            'product_type' => Mage_Catalog_Model_Product_Type::TYPE_BUNDLE,
            'qty' => $bundleQty,
            'weight' => $weight * $qty,
        ]);
        $item->setParentItem($parent);
        $items = [$parent, $item];
    }
    foreach ($extraWeights as $extraWeight) {
        $items[] = new Mage_Sales_Model_Quote_Item([
            'product' => new Mage_Catalog_Model_Product()->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE),
            'product_type' => Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
            'qty' => 1,
            'weight' => $extraWeight,
        ]);
    }
    return new Mage_Shipping_Model_Rate_Request()
        ->setAllItems($items)
        ->setPackageWeight($weight * $item->getTotalQty() + array_sum($extraWeights));
}

function decimalPackageItem(float $weight, float $qty, bool $divisible, ?float $increment): Mage_Sales_Model_Quote_Item
{
    $stock = new Mage_CatalogInventory_Model_Stock_Item([
        'is_qty_decimal' => true,
        'is_decimal_divided' => $divisible,
        'use_config_enable_qty_increments' => false,
        'enable_qty_increments' => $increment !== null,
        'use_config_qty_increments' => false,
        'qty_increments' => $increment,
    ]);
    $product = new Mage_Catalog_Model_Product()->setStockItem($stock);
    return new Mage_Sales_Model_Quote_Item([
        'product' => $product,
        'product_type' => Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
        'is_qty_decimal' => true,
        'qty' => $qty,
        'weight' => $weight,
    ]);
}

$decimalPackageCases = [
    'fractional quantity below one' => [8.0, 0.5, true, null, [4.0]],
    'fractional quantity above one' => [8.0, 1.5, true, null, [12.0]],
    'weight at the package limit' => [40.0, 1.75, true, null, [70.0]],
    'weight above the package limit' => [50.0, 1.5, true, null, [70.0, 5.0]],
    'weight just below two package limits' => [93.332, 1.5, true, null, [70.0, 69.998]],
    'two packages of the same weight' => [80.0, 1.75, true, null, [70.0, 70.0]],
    'weight just above two package limits' => [93.334, 1.5, true, null, [70.0, 70.0, 0.001]],
    'quantity increments' => [8.0, 1.5, true, 0.5, [12.0]],
    'quantity increments in tenths' => [20.0, 0.3, true, 0.1, [6.0]],
    'quantity increments over one fill several packages' => [30.0, 4.5, true, 1.5, [45.0, 45.0, 45.0]],
    'indivisible quantity' => [8.0, 0.5, false, null, [4.0]],
];

it('quotes the actual package weights for decimal quantities', function (
    float $weight,
    float $qty,
    bool $divisible,
    ?float $increment,
    array $expected,
    float $maxWeight = 70,
    array $extraWeights = [],
    ?float $bundleQty = null,
): void {
    $request = decimalPackageRequest($weight, $qty, $divisible, $increment, $extraWeights, $bundleQty);
    $carrier = new PackageCarrierStub(
        fn(float $packageWeight): Mage_Shipping_Model_Rate_Result => new Mage_Shipping_Model_Rate_Result()->append(
            new Mage_Shipping_Model_Rate_Result_Method(['method' => 'test', 'price' => $packageWeight]),
        ),
        $maxWeight,
    );
    $shipping = new ShippingStub(['test' => $carrier]);
    $shipping->collectCarrierRates('test', $request);

    $packages = $shipping->composePackagesForCarrier($carrier, $request);
    $uniqueWeights = array_values(array_unique($expected, SORT_NUMERIC));
    $roundWeight = static fn(float|int|string $weight): float => round((float) $weight, 8);
    expect(array_map($roundWeight, array_keys($packages)))->toBe($uniqueWeights)
        ->and(array_map($roundWeight, $carrier->getRequestedWeights()))->toBe($uniqueWeights)
        ->and($shipping->getResult()->getCheapestRate()?->getPrice())->toBe(round(array_sum($expected), 2));
    if ($maxWeight > 0) {
        expect(max($carrier->getRequestedWeights()))->toBeLessThanOrEqual($maxWeight);
    }
})->with([
    ...$decimalPackageCases,
    'no package weight limit' => [8.0, 1.5, true, null, [12.0], 0],
    'decimal package limit with no remainder' => [140.8, 1.75, true, null, array_fill(0, 11, 22.4), 22.4],
    'indivisible decimal quantity at the limit' => [0.1, 3.0, false, null, [0.3], 0.3],
    'two quantity increments at the limit' => [0.1, 6.0, true, 3.0, [0.3, 0.3], 0.3],
    'a weightless line with quantity increments ships with a weighted item' => [0.0, 1.5, true, 0.5, [6.0], 70, [6.0]],
    'bundle selection increments include the selected quantity and the bundle quantity' => [8.0, 1.5, true, 0.5, [20.0, 4.0], 20, [], 2.0],
    'bundle selection quantities can reach a whole increment across bundles' => [8.0, 0.75, true, 0.5, [12.0], 70, [], 2.0],
    'bundle selection quantities outside the product increment keep their weight' => [8.0, 0.67, true, 0.5, [10.72], 70, [], 2.0],
]);

it('leaves items that really exceed the carrier limit unsplit', function (
    float $weight,
    float $qty,
    bool $divisible,
    ?float $increment,
    float $maxWeight,
    ?float $bundleQty = null,
): void {
    $request = decimalPackageRequest($weight, $qty, $divisible, $increment, bundleQty: $bundleQty);
    $carrier = new PackageCarrierStub(fn(): Mage_Shipping_Model_Rate_Result => new Mage_Shipping_Model_Rate_Result(), $maxWeight);
    $shipping = new ShippingStub(['test' => $carrier]);

    expect($shipping->composePackagesForCarrier($carrier, $request))->toBe([]);
    $shipping->collectCarrierRates('test', $request);
    expect($carrier->getRequestedWeights())->toBe([$request->getPackageWeight()]);
})->with([
    'indivisible decimal quantity' => [0.1001, 3.0, false, null, 0.3],
    'divisible decimal quantity with an increment' => [0.1001, 3.0, true, 3.0, 0.3],
    'bundle selection increment above the carrier limit' => [50.0, 1.5, true, 1.5, 70.0, 2.0],
]);

it('quotes real package weights and charges once for each package at the carrier limit', function (
    array $lines,
    float $limit,
    array $expectedWeights,
): void {
    $items = [];
    $orderWeight = 0.0;
    foreach ($lines as [$weight, $qty]) {
        $items[] = decimalPackageItem($weight, $qty, true, null);
        $orderWeight += $weight * $qty;
    }
    $request = new Mage_Shipping_Model_Rate_Request()->setAllItems($items)->setPackageWeight($orderWeight);
    $carrier = new PackageCarrierStub(
        fn(): Mage_Shipping_Model_Rate_Result => new Mage_Shipping_Model_Rate_Result()->append(
            new Mage_Shipping_Model_Rate_Result_Method(['method' => 'test', 'price' => 10.0]),
        ),
        $limit,
    );
    $shipping = new ShippingStub(['test' => $carrier]);
    $shipping->collectCarrierRates('test', $request);

    $weights = $carrier->getRequestedWeights();
    expect(array_map(static fn(float $weight): float => round($weight, 8), $weights))->toBe($expectedWeights)
        ->and(max($weights))->toBeLessThanOrEqual($limit)
        ->and(array_sum($weights))->toEqualWithDelta($orderWeight, 0.000000001)
        ->and($shipping->getResult()->getCheapestRate()?->getPrice())->toBe(10.0 * count($expectedWeights));
})->with([
    'the sum of two decimal lines reaches the limit' => [[[0.2, 0.5], [0.4, 0.5]], 0.3, [0.3]],
    'the sum of two decimal lines exceeds the limit' => [[[0.2, 0.5], [0.4002, 0.5]], 0.3, [0.2001, 0.1]],
    'a remainder stays below the configured limit' => [[[0.3, 1.0005]], 0.15009, [0.15009, 0.15006]],
    'a real remainder smaller than 0.0001 is quoted' => [[[0.1, 1.0004]], 0.1, [0.1, 0.00004]],
    'one hundred hundredths fill one package' => [array_fill(0, 100, [0.01, 1.0]), 1.0, [1.0]],
    'one hundred tenths fill one package' => [array_fill(0, 100, [0.1, 1.0]), 10.0, [10.0]],
    'a small real excess after one hundred lines still needs another package' => [
        [...array_fill(0, 99, [0.01, 1.0]), [0.01, 1.0001]],
        1.0,
        [0.990001, 0.01],
    ],
]);

it('writes the actual package weights into the DHL quote XML', function (
    float $weight,
    float $qty,
    bool $divisible,
    ?float $increment,
    array $expected,
    string $storeUnit = 'K',
    string $originCountry = 'IT',
    string $expectedUnit = 'KG',
    array $extraWeights = [],
    ?float $bundleQty = null,
    float $weightMultiplier = 1.0,
): void {
    $request = decimalPackageRequest($weight, $qty, $divisible, $increment, $extraWeights, $bundleQty)
        ->setOrigCountryId($originCountry)
        ->setOrigCity('Rome')
        ->setOrigPostcode('00100')
        ->setDestCountryId('IT')
        ->setDestPostcode('20121')
        ->setDestCity('Milan')
        ->setDestStreet('1 Example Street')
        ->setPackageValue(10.0);
    $carrier = new class ($storeUnit, $weightMultiplier) extends Mage_Usa_Model_Shipping_Carrier_Dhl_International {
        public ?string $quoteRequest = null;

        public function __construct(
            private readonly string $storeUnit,
            private readonly float $weightMultiplier,
        ) {
            parent::__construct();
        }

        #[\Override]
        protected function _getWeight($weight, $maxWeight = false, $configWeightUnit = null): float
        {
            $convertedWeight = parent::_getWeight($weight, $maxWeight, $configWeightUnit);
            return $maxWeight ? $convertedWeight : $convertedWeight * $this->weightMultiplier;
        }

        #[\Override]
        public function getConfigFlag(mixed $field): bool
        {
            return $field === 'active';
        }

        #[\Override]
        public function getConfigData(string $field): ?string
        {
            return match ($field) {
                'unit_of_measure' => $this->storeUnit,
                'divide_order_weight' => '1',
                default => null,
            };
        }

        #[\Override]
        protected function _getQuotesFromServer(mixed $request): string
        {
            $this->quoteRequest = $request;
            return '<r/>';
        }
    };

    $carrier->collectRates($request);

    expect($carrier->quoteRequest)->not->toBeNull();
    $details = new SimpleXMLElement($carrier->quoteRequest)->GetQuote->BkgDetails;
    $weights = [];
    foreach ($details->Pieces->Piece as $piece) {
        $weights[] = (float) $piece->Weight;
    }
    expect((string) $details->WeightUnit)->toBe($expectedUnit)
        ->and($weights)->toBe($expected);
})->with([
    ...$decimalPackageCases,
    'US origin converts 140 kilograms across two pieces' => [80.0, 1.75, true, null, [154.324, 154.323], 'K', 'US', 'LB'],
    'converted item weights fill the US package limit' => [0.07, 1.0, false, null, [154.324], 'K', 'US', 'LB', array_fill(0, 999, 0.07)],
    'converted item weights exceed the US package limit' => [0.07, 1.0, false, null, [154.324, 0.154], 'K', 'US', 'LB', array_fill(0, 1000, 0.07)],
    'converted quantity increments exceed the US package limit' => [0.14, 500.5, true, 0.5, [154.324, 0.154], 'K', 'US', 'LB'],
    'indivisible product over the limit remains one piece' => [70.07, 1.0, false, null, [154.478], 'K', 'US', 'LB'],
    'pounds converted to kilograms once' => [5.0, 0.5, true, null, [1.134], 'L'],
    'small converted item weights add up to a nonzero piece' => [0.001, 1.0, false, null, [0.454], 'L', 'IT', 'KG', array_fill(0, 999, 0.001)],
    'pounds converted to kilograms across the package limit' => [100.0, 2.0, true, null, [70.0, 20.718], 'L'],
    'combined lines at the limit' => [139.996, 0.5, true, null, [70.0], 'K', 'IT', 'KG', [0.001, 0.001]],
    'combined lines exceeding the limit' => [139.998, 0.5, true, null, [70.0, 0.001], 'K', 'IT', 'KG', [0.001, 0.001]],
    'one hundred lines fill one package' => [0.7, 1.0, true, null, [70.0], 'K', 'IT', 'KG', array_fill(0, 99, 0.7)],
    'one thousand lines fill one package' => [0.07, 1.0, true, null, [70.0], 'K', 'IT', 'KG', array_fill(0, 999, 0.07)],
    'a weightless line with quantity increments ships with a weighted item' => [0.0, 1.5, true, 0.5, [6.0], 'K', 'IT', 'KG', [6.0]],
    'a line with no weight ships with a weighted item' => [8.0, 1.5, true, null, [12.0], 'K', 'IT', 'KG', [null]],
    'bundle selection increments include the selected quantity and the bundle quantity' => [8.0, 1.5, true, 0.5, [24.0], 'K', 'IT', 'KG', [], 2.0],
    'bundle selection quantities can reach a whole increment across bundles' => [8.0, 0.75, true, 0.5, [12.0], 'K', 'IT', 'KG', [], 2.0],
    'bundle selection quantities outside the product increment keep their weight' => [8.0, 0.67, true, 0.5, [10.72], 'K', 'IT', 'KG', [], 2.0],
    'a bundle selection increment above the carrier limit uses the whole request' => [50.0, 1.5, true, 1.5, [150.0], 'K', 'IT', 'KG', [], 2.0],
    'a carrier conversion override applies before packing' => [30.0, 1.0, false, null, [60.0, 60.0], 'K', 'IT', 'KG', [30.0], null, 2.0],
]);

it('quotes USPS packages using the same unit for validation and packing', function (
    string $unit,
    float $itemWeight,
    array $otherWeights,
    ?array $expectedWeights,
): void {
    $store = Mage::app()->getStore(1);
    $admin = Mage::app()->getStore(Mage_Core_Model_Store::ADMIN_CODE);
    $previousWeightUnit = $store->getConfig(Mage_Core_Model_Locale::XML_PATH_WEIGHT_UNIT);
    $previousAdminWeightUnit = $admin->getConfig(Mage_Core_Model_Locale::XML_PATH_WEIGHT_UNIT);
    $previousStoreCode = Mage::app()->getStore()->getCode();
    $store->setConfig(Mage_Core_Model_Locale::XML_PATH_WEIGHT_UNIT, $unit);
    // The carrier must read the unit of its own store, not the unit of the current store.
    $admin->setConfig(Mage_Core_Model_Locale::XML_PATH_WEIGHT_UNIT, 'lbs');
    Mage::app()->setCurrentStore(Mage_Core_Model_Store::ADMIN_CODE);

    try {
        $request = decimalPackageRequest($itemWeight, 1.0, false, null, $otherWeights)
            ->setStoreId($store->getId())->setOrigCountryId('US')->setOrigPostcode('90210')
            ->setDestCountryId('US')->setDestPostcode('98101');
        foreach ($request->getAllItems() as $index => $item) {
            $product = $item->getProduct()->setId($index + 1)->setWeight($item->getWeight());
            if (!$item->getIsQtyDecimal()) {
                $product->setStockItem(new Mage_CatalogInventory_Model_Stock_Item());
            }
        }
        $carrier = new class extends Mage_Usa_Model_Shipping_Carrier_Usps {
            public readonly ArrayObject $weights;

            public function __construct()
            {
                parent::__construct();
                $this->weights = new ArrayObject();
            }

            #[\Override]
            public function getConfigFlag(mixed $field): bool
            {
                return $field === 'active';
            }

            #[\Override]
            public function getConfigData(string $field): ?string
            {
                return match ($field) {
                    'shipment_requesttype', 'size', 'showmethod' => '1',
                    'max_package_weight' => '70',
                    'allowed_methods' => '1',
                    default => null,
                };
            }

            #[\Override]
            protected function _getQuotes(): Mage_Shipping_Model_Rate_Result
            {
                $weight = $this->buildShippingOptionsRequest($this->_rawRequest)['packageDescription']['weight'];
                $this->weights->append($weight);

                return $this->_parseRestResponse([
                    'pricingOptions' => [
                        ['shippingOptions' => [
                            ['rateOptions' => [
                                [
                                    'totalBasePrice' => $weight >= 60.0 ? 30.0 : 10.0,
                                    'rates' => [['description' => 'Priority Mail']],
                                ],
                            ]],
                        ]],
                    ],
                ]);
            }
        };
        $carrier->setStore($store);
        $shipping = new ShippingStub(['usps' => $carrier]);
        $shipping->collectCarrierRates('usps', $request);

        if ($expectedWeights === null) {
            expect($carrier->weights)->toHaveCount(0)
                ->and($shipping->getResult()->getAllRates()[0])->toBeInstanceOf(Mage_Shipping_Model_Rate_Result_Error::class);
            return;
        }
        expect($carrier->weights->getArrayCopy())->toBe($expectedWeights)
            ->and($shipping->getResult()->getCheapestRate()?->getPrice())->toBe(count($expectedWeights) === 1 ? 30.0 : 40.0);
    } finally {
        Mage::app()->setCurrentStore($previousStoreCode);
        $store->setConfig(Mage_Core_Model_Locale::XML_PATH_WEIGHT_UNIT, $previousWeightUnit);
        $admin->setConfig(Mage_Core_Model_Locale::XML_PATH_WEIGHT_UNIT, $previousAdminWeightUnit);
    }
})->with([
    'unequal metric items' => ['kgs', 30.0, [10.0], [66.1375, 22.04375]],
    'unequal imperial items' => ['lbs', 66.1387, [22.0462], [66.1375, 22.04375]],
    'indivisible item under the limit' => ['kgs', 30.0, [], [66.1375]],
    'indivisible item over the limit' => ['kgs', 40.0, [], null],
]);

it('does not refuse a bundle selection outside its quantity increments for the weight of one increment', function (): void {
    $request = decimalPackageRequest(8.0, 1.5, true, 20.0, [], 1.0)
        ->setDestCountryId('US')->setDestPostcode('90210');
    foreach ($request->getAllItems() as $index => $item) {
        $item->getProduct()->setId($index + 1)->setWeight($item->getWeight());
    }
    $carrier = new class extends Mage_Usa_Model_Shipping_Carrier_Fedex {
        #[\Override]
        public function getConfigData(string $field): ?string
        {
            return match ($field) {
                'max_package_weight' => '150',
                'specificerrmsg' => 'Package exceeds the weight limit.',
                'showmethod' => '1',
                default => null,
            };
        }
    };

    expect($carrier->proccessAdditionalValidation($request))->toBe($carrier);
});
