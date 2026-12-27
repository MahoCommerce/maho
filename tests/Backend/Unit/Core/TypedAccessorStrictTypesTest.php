<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Wave 8 adds declare(strict_types=1) to every file that waves 1 to 7 converted.
 * A typed accessor only holds its promise in a strict file: in a weak file the
 * engine still coerces, so setCustomerId(true) stores 1 and a ByteBuffer reaches
 * a string parameter as its hex form.
 *
 * The scan is the tripwire for the next converted class. Only core modules and
 * lib/Maho are read, so a third-party module on a customer install cannot fail
 * `composer test`.
 */

/**
 * A file holds a real typed accessor when it declares a get or set method with
 * a return type whose body reads or writes model data, and whose signature has a
 * scalar type. Only a scalar is coerced in a weak file: mixed, an object type and
 * static keep their value, so strict types change nothing for them.
 */
function holdsTypedAccessor(string $code): bool
{
    // The lookahead lets the windows overlap, so a short method does not hide the next one
    $pattern = '/public function (?:get|set)[A-Z]\w*\(([^)]*)\)\s*:\s*([^{;]+)\{(?=(.{0,400}))/s';
    if (!preg_match_all($pattern, $code, $matches, PREG_SET_ORDER)) {
        return false;
    }

    foreach ($matches as [, $parameters, $returnType, $body]) {
        if (preg_match('/\b(?:int|float|string|bool)\b/', $parameters . ' ' . $returnType) !== 1) {
            continue;
        }

        // The window can run past a short method, so it stops at the next method declaration
        $body = preg_split('/(?:public|protected|private)\s+(?:static\s+)?function\s/', $body)[0];
        if (str_contains($body, '->getData(') || str_contains($body, '->setData(')) {
            return true;
        }
    }

    return false;
}

it('flags only an accessor with a scalar type, also right after a short method', function (): void {
    $scalar = '<?php class A { public function setFlag(): static { return $this; }'
        . ' public function setCustomerId(?int $id): static { return $this->setData("customer_id", $id); } }';
    $mixed = '<?php class A { public function setData(mixed $data): static { $this->getProfile()->setData($data); return $this; }'
        . ' public function getData(): mixed { return $this->getProfile()->getData(); } }';

    expect(holdsTypedAccessor($scalar))->toBeTrue()
        ->and(holdsTypedAccessor($mixed))->toBeFalse();
});

/**
 * @return list<string>
 */
function typedAccessorFiles(): array
{
    $root = Mage::getBaseDir();
    $files = [];

    foreach ([$root . '/app/code/core', $root . '/lib/Maho'] as $dir) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);
    return $files;
}

it('declares strict types in every file that holds a typed accessor', function (): void {
    $offenders = [];

    foreach (typedAccessorFiles() as $file) {
        $code = file_get_contents($file);
        if ($code === false || str_contains($code, 'declare(strict_types=1)')) {
            continue;
        }
        if (holdsTypedAccessor($code)) {
            $offenders[] = substr($file, strlen(Mage::getBaseDir()) + 1);
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps the new customer flag off the customer id', function (): void {
    $quote = Mage::getModel('sales/quote');

    expect($quote->getCustomerIsNew())->toBeNull();

    $quote->setCustomerIsNew();

    expect($quote->getCustomerIsNew())->toBeTrue()
        ->and($quote->getCustomerId())->toBeNull();
});

it('accepts a float and a percentage on a credit memo adjustment', function (): void {
    $order = Mage::getModel('sales/order');
    $order->setStoreId(1)
        ->setStoreToOrderRate(1.0)
        ->setGrandTotal(200.0);

    $creditmemo = Mage::getModel('sales/order_creditmemo');
    $creditmemo->setOrder($order);

    $creditmemo->setAdjustmentPositive(12.5);
    expect($creditmemo->getBaseAdjustmentPositive())->toBe(12.5);

    $creditmemo->setAdjustmentNegative('10%');
    expect($creditmemo->getBaseAdjustmentNegative())->toBe(20.0);
});

it('returns the session save path as a string', function (): void {
    // Not a session singleton: the value comes from config and starting a session
    // in a unit test would leak state into the next one.
    expect((new Mage_Core_Model_Session_Abstract())->getSessionSavePath())->toBeString();
});

it('reads the stock availability column as a flag', function (): void {
    $item = Mage::getModel('cataloginventory/stock_item');
    $item->setData('manage_stock', 1);

    expect($item->getIsInStock())->toBeNull();

    $item->setData('is_in_stock', 1);
    expect($item->getIsInStock())->toBeTrue();

    $item->setData('is_in_stock', 0);
    expect($item->getIsInStock())->toBeFalse();
});

it('reads a tax rate value as a number', function (): void {
    $calculation = Mage::getModel('tax/calculation');

    expect($calculation->getRateValue())->toBeNull();

    $calculation->setRateValue(8.25);
    expect($calculation->getRateValue())->toBe(8.25);
});

it('reads the quote customer group id as an int', function (): void {
    $quote = Mage::getModel('sales/quote')->setData('customer_group_id', '1');

    expect($quote->getCustomerGroupId())->toBe(1);
});

it('passes the rendered value to a grid frame callback as a string', function (): void {
    $layout = Mage::app()->getLayout();
    $column = $layout->createBlock('adminhtml/widget_grid_column')
        ->setGrid($layout->createBlock('adminhtml/widget_grid'))
        ->addData([
            'index' => 'value',
            'frame_callback' => fn(string $value, Maho\DataObject $row, $column, bool $isExport): string => "[$value]",
        ]);

    expect($column->getRowField(new Maho\DataObject(['value' => 42.5])))->toBe('[42.5]')
        ->and($column->getRowField(new Maho\DataObject(['value' => true])))->toBe('[1]');
});
