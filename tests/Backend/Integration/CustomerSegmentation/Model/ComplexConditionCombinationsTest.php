<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Complex Condition Combinations', function (): void {
    beforeEach(function (): void {
        $this->customers = createComplexTestCustomers();
        createComplexTestOrders($this->customers);
    });

    test('can handle deeply nested conditions', function (): void {
        $segment = createComplexTestSegment('Deeply Nested Test', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'any',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'all',
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_combine',
                            'aggregator' => 'any',
                            'value' => 1,
                            'conditions' => [
                                [
                                    'type' => 'customersegmentation/segment_condition_customer_attributes',
                                    'attribute' => 'firstname',
                                    'operator' => '==',
                                    'value' => 'John',
                                ],
                                [
                                    'type' => 'customersegmentation/segment_condition_customer_attributes',
                                    'attribute' => 'firstname',
                                    'operator' => '==',
                                    'value' => 'Jane',
                                ],
                            ],
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'email',
                            'operator' => '{}',
                            'value' => '@test.com',
                        ],
                    ],
                ],
                [
                    'type' => 'customersegmentation/segment_condition_order_attributes',
                    'attribute' => 'grand_total',
                    'operator' => '>=',
                    'value' => '200',
                ],
            ],
        ]);

        $matchedCustomers = $segment->getMatchingCustomerIds();

        expect($matchedCustomers)->toBeArray();

        // Verify complex logic:
        // ((John OR Jane) AND email contains @test.com) OR has order >= $200
        foreach ($matchedCustomers as $customerId) {
            $customer = Mage::getModel('customer/customer')->load($customerId);

            // Check first nested condition
            $firstNameMatch = in_array($customer->getFirstname(), ['John', 'Jane']);
            $emailMatch = strpos($customer->getEmail(), '@test.com') !== false;
            $firstCondition = $firstNameMatch && $emailMatch;

            // Check second condition
            $orders = Mage::getResourceModel('sales/order_collection')
                ->addFieldToFilter('customer_id', $customerId);
            $secondCondition = false;
            foreach ($orders as $order) {
                if ($order->getGrandTotal() >= 200) {
                    $secondCondition = true;
                    break;
                }
            }

            expect($firstCondition || $secondCondition)->toBeTrue();
        }
    });

    test('can combine customer, order, and cart conditions', function (): void {
        $segment = createComplexTestSegment('Multi-Entity Conditions', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_customer_attributes',
                    'attribute' => 'group_id',
                    'operator' => '==',
                    'value' => '1',
                ],
                [
                    'type' => 'customersegmentation/segment_condition_order_attributes',
                    'attribute' => 'status',
                    'operator' => '==',
                    'value' => 'pending',
                ],
                [
                    'type' => 'customersegmentation/segment_condition_cart_items',
                    'attribute' => 'qty',
                    'operator' => '>',
                    'value' => '0',
                ],
            ],
        ]);

        [$john, $jane] = $this->customers;
        $quote = Mage::getModel('sales/quote')->setStoreId(1);
        $quote->setCustomerId((int) $john->getId())->setCustomerGroupId(1)->setIsActive();
        $quote->addProduct(loadSimplePricedProduct(), 1);
        $quote->save();

        $matchedCustomers = $segment->getMatchingCustomerIds();

        expect($matchedCustomers)->toContain((int) $john->getId())
            ->and($matchedCustomers)->not->toContain((int) $jane->getId());

        foreach ($matchedCustomers as $customerId) {
            $customer = Mage::getModel('customer/customer')->load($customerId);

            // Verify customer group
            expect((int) $customer->getGroupId())->toBe(1);

            // Verify has pending orders
            $orders = Mage::getResourceModel('sales/order_collection')
                ->addFieldToFilter('customer_id', $customerId)
                ->addFieldToFilter('status', 'pending');
            expect($orders->getSize())->toBeGreaterThan(0);
        }
    });

    test('can handle mixed aggregators correctly', function (): void {
        $segment = createComplexTestSegment('Mixed Aggregators', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'all', // Main: ALL conditions must match
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'any', // Sub: ANY of these can match
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'firstname',
                            'operator' => '==',
                            'value' => 'John',
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'firstname',
                            'operator' => '==',
                            'value' => 'Jane',
                        ],
                    ],
                ],
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'all', // Sub: ALL of these must match
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'email',
                            'operator' => '{}',
                            'value' => '@test.com',
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'group_id',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
        ]);

        $matchedCustomers = $segment->getMatchingCustomerIds();

        expect($matchedCustomers)->toBeArray();

        foreach ($matchedCustomers as $customerId) {
            $customer = Mage::getModel('customer/customer')->load($customerId);

            // Must match: (John OR Jane) AND (@test.com AND group_id=1)
            $firstNameMatch = in_array($customer->getFirstname(), ['John', 'Jane']);
            $emailMatch = strpos($customer->getEmail(), '@test.com') !== false;
            $groupMatch = (int) $customer->getGroupId() === 1;

            expect($firstNameMatch)->toBeTrue();
            expect($emailMatch && $groupMatch)->toBeTrue();
        }
    });

    test('can handle time-based conditions with other criteria', function (): void {
        $segment = createComplexTestSegment('Time-Based Complex', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_customer_timebased',
                    'attribute' => 'days_since_first_order',
                    'operator' => '<=',
                    'value' => '365',
                ],
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'any',
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_order_attributes',
                            'attribute' => 'grand_total',
                            'operator' => '>=',
                            'value' => '100',
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'group_id',
                            'operator' => '==',
                            'value' => '2',
                        ],
                    ],
                ],
            ],
        ]);

        [$john, $jane, $bob, $alice] = $this->customers;
        $matchedCustomers = $segment->getMatchingCustomerIds();

        expect($matchedCustomers)->toContain((int) $jane->getId(), (int) $bob->getId(), (int) $alice->getId())
            ->and($matchedCustomers)->not->toContain((int) $john->getId());
    });

    test('can handle customer lifetime value conditions', function (): void {
        $segment = createComplexTestSegment('CLV Complex', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_customer_clv',
                    'attribute' => 'lifetime_sales',
                    'operator' => '>=',
                    'value' => '500',
                ],
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'any',
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'email',
                            'operator' => '{}',
                            'value' => '@test.com',
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_customer_newsletter',
                            'attribute' => 'subscriber_status',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
        ]);

        $matchedCustomers = $segment->getMatchingCustomerIds();

        expect($matchedCustomers)->toBeArray();
        expect(count($matchedCustomers))->toBeGreaterThan(0);

        // Verify each matched customer meets the conditions:
        // lifetime_sales >= 500 AND (email contains @test.com OR newsletter subscriber)
        foreach ($matchedCustomers as $customerId) {
            $customer = Mage::getModel('customer/customer')->load($customerId);

            // Calculate lifetime sales
            $orders = Mage::getResourceModel('sales/order_collection')
                ->addFieldToFilter('customer_id', $customerId)
                ->addFieldToFilter('status', ['nin' => ['canceled', 'closed']]);

            $lifetimeSales = 0.0;
            foreach ($orders as $order) {
                $lifetimeSales += (float) $order->getGrandTotal();
            }

            // First condition: lifetime_sales >= 500
            expect($lifetimeSales)->toBeGreaterThanOrEqual(500.0);

            // Second condition: email contains @test.com OR newsletter subscriber
            $emailMatch = strpos($customer->getEmail(), '@test.com') !== false;

            $subscriber = Mage::getModel('newsletter/subscriber')->loadByEmail($customer->getEmail());
            $newsletterMatch = $subscriber->isSubscribed();

            $secondCondition = $emailMatch || $newsletterMatch;
            expect($secondCondition)->toBeTrue();
        }
    });

    test('can handle product-based conditions with customer criteria', function (): void {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_write');
        $categoryProduct = $adapter->fetchRow(
            $adapter->select()
                ->from($resource->getTableName('catalog/category_product'), ['category_id', 'product_id'])
                ->order(['category_id', 'product_id'])
                ->limit(1),
        );
        if (!$categoryProduct) {
            $this->markTestSkipped('No product is assigned to a category');
        }

        [$john, , $bob] = $this->customers;
        $adapter->insertOnDuplicate(
            $resource->getTableName('reports/viewed_product_index'),
            [
                'visitor_id' => null,
                'customer_id' => (int) $john->getId(),
                'product_id' => (int) $categoryProduct['product_id'],
                'store_id' => 1,
                'added_at' => Mage::app()->getLocale()->formatDateForDb('now'),
            ],
            ['added_at'],
        );

        $segment = createComplexTestSegment('Product-Customer Complex', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_product_viewed',
                    'attribute' => 'category_id',
                    'operator' => '()',
                    'value' => (string) $categoryProduct['category_id'],
                ],
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'any',
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_product_wishlist',
                            'attribute' => 'wishlist_items_count',
                            'operator' => '>',
                            'value' => '0',
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'group_id',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
        ]);

        $matchedCustomers = $segment->getMatchingCustomerIds();

        expect($matchedCustomers)->toContain((int) $john->getId())
            ->and($matchedCustomers)->not->toContain((int) $bob->getId());
    });

    test('handles invalid nested structures gracefully', function (): void {
        $segment = createComplexTestSegment('Invalid Structure Test', [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'invalid_condition_type',
                    'attribute' => 'test',
                    'operator' => '==',
                    'value' => 'test',
                ],
                [
                    'type' => 'customersegmentation/segment_condition_customer_attributes',
                    'attribute' => 'email',
                    'operator' => '{}',
                    'value' => '@test.com',
                ],
            ],
        ]);

        $emailOnly = createComplexTestSegment('Email Only Test', [
            'type' => 'customersegmentation/segment_condition_customer_attributes',
            'attribute' => 'email',
            'operator' => '{}',
            'value' => '@test.com',
        ]);

        $matched = $segment->getMatchingCustomerIds();
        $expected = $emailOnly->getMatchingCustomerIds();
        sort($matched);
        sort($expected);

        expect($matched)->toContain((int) $this->customers[0]->getId())
            ->and($matched)->toBe($expected);
    });

    test('can export and import complex nested conditions', function (): void {
        $complexConditions = [
            'type' => 'customersegmentation/segment_condition_combine',
            'aggregator' => 'any',
            'value' => 1,
            'conditions' => [
                [
                    'type' => 'customersegmentation/segment_condition_combine',
                    'aggregator' => 'all',
                    'value' => 1,
                    'conditions' => [
                        [
                            'type' => 'customersegmentation/segment_condition_customer_attributes',
                            'attribute' => 'firstname',
                            'operator' => '==',
                            'value' => 'John',
                        ],
                        [
                            'type' => 'customersegmentation/segment_condition_order_attributes',
                            'attribute' => 'grand_total',
                            'operator' => '>=',
                            'value' => '100',
                        ],
                    ],
                ],
                [
                    'type' => 'customersegmentation/segment_condition_customer_attributes',
                    'attribute' => 'group_id',
                    'operator' => '==',
                    'value' => '2',
                ],
            ],
        ];

        $segment = createComplexTestSegment('Export Import Test', $complexConditions);

        // Export conditions
        $conditionsModel = $segment->getConditions();
        $exportedArray = $conditionsModel->asArray();

        expect($exportedArray)->toBeArray();
        expect($exportedArray['type'])->toBe('customersegmentation/segment_condition_combine');
        expect($exportedArray['aggregator'])->toBe('any');
        expect($exportedArray['conditions'])->toHaveCount(2);

        // Import conditions to new segment
        $newSegment = Mage::getModel('customersegmentation/segment');
        $newSegment->setName('Import Test Segment');
        $newSegment->setIsActive();

        $newConditionsModel = $newSegment->getConditions();
        $newConditionsModel->loadArray($exportedArray);

        $reimportedArray = $newConditionsModel->asArray();

        expect($reimportedArray['type'])->toBe($exportedArray['type']);
        expect($reimportedArray['aggregator'])->toBe($exportedArray['aggregator']);
        expect($reimportedArray['conditions'])->toHaveCount(count($exportedArray['conditions']));
    });

    // Helper methods
    /**
     * @return list<Mage_Customer_Model_Customer>
     */
    function createComplexTestCustomers(): array
    {
        $uniqueId = uniqid('complex_', true);
        $customers = [
            [
                'firstname' => 'John',
                'lastname' => 'Doe',
                'email' => "john.doe.{$uniqueId}@test.com",
                'group_id' => 1,
                'website_id' => 1,
            ],
            [
                'firstname' => 'Jane',
                'lastname' => 'Smith',
                'email' => "jane.smith.{$uniqueId}@test.com",
                'group_id' => 1,
                'website_id' => 1,
            ],
            [
                'firstname' => 'Bob',
                'lastname' => 'Johnson',
                'email' => "bob.johnson.{$uniqueId}@example.org",
                'group_id' => 2,
                'website_id' => 1,
            ],
            [
                'firstname' => 'Alice',
                'lastname' => 'Brown',
                'email' => "alice.brown.{$uniqueId}@test.com",
                'group_id' => 2,
                'website_id' => 1,
            ],
        ];

        $created = [];
        foreach ($customers as $customerData) {
            $customer = Mage::getModel('customer/customer');
            $customer->setData($customerData);
            $customer->save();
            $created[] = $customer;
        }
        return $created;
    }

    /**
     * @param list<Mage_Customer_Model_Customer> $customers
     */
    function createComplexTestOrders(array $customers): void
    {
        $orderData = [
            ['grand_total' => 75.50, 'status' => 'pending'],
            ['grand_total' => 650.00, 'status' => 'pending'],  // High value for CLV test
            ['grand_total' => 125.00, 'status' => 'processing'],
            ['grand_total' => 800.00, 'status' => 'pending'],  // High value for CLV test
        ];

        foreach ($customers as $index => $customer) {
            $order = Mage::getModel('sales/order');
            $order->setCustomerId($customer->getId());
            $order->setCustomerEmail($customer->getEmail());
            $order->setGrandTotal($orderData[$index]['grand_total']);
            $order->setBaseGrandTotal($orderData[$index]['grand_total']);
            $order->setStoreId(1);
            $order->setData('state', orderStateForStatus($orderData[$index]['status']));
            $order->setStatus($orderData[$index]['status']);
            $order->save();
        }
    }

    function createComplexTestSegment(string $name, array $conditions): Maho_CustomerSegmentation_Model_Segment
    {
        // Wrap single condition in combine structure if needed
        if (isset($conditions['type']) && $conditions['type'] !== 'customersegmentation/segment_condition_combine') {
            $conditions = [
                'type' => 'customersegmentation/segment_condition_combine',
                'aggregator' => 'all',
                'value' => 1,
                'conditions' => [$conditions],
            ];
        }

        $segment = Mage::getModel('customersegmentation/segment');
        $segment->setName($name);
        $segment->setDescription('Complex test segment for ' . $name);
        $segment->setIsActive();
        $segment->setWebsiteIds([1]);
        $segment->setCustomerGroupIds([0, 1, 2, 3]);
        $segment->setConditionsSerialized(Mage::helper('core')->jsonEncode($conditions));
        $segment->setRefreshMode('manual');
        $segment->setRefreshStatus('pending');
        $segment->setPriority(10);
        $segment->save();

        return $segment;
    }
});
