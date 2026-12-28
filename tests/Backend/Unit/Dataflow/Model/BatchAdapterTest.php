<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A class that is not a Dataflow adapter, with the methods that an import calls on an adapter.
 */
final class DataflowAdapterProbe
{
    public static bool $constructed = false;

    public static bool $finished = false;

    public function __construct()
    {
        self::$constructed = true;
    }

    public function saveRow(): bool
    {
        return true;
    }

    public function mapRow(): bool
    {
        return true;
    }

    public function finish(): void
    {
        self::$finished = true;
    }
}

beforeEach(function (): void {
    DataflowAdapterProbe::$constructed = false;
    DataflowAdapterProbe::$finished = false;
});

function dataflowSystemProfileAdapters(): array
{
    $script = (string) file_get_contents(
        dirname(__DIR__, 5) . '/app/code/core/Mage/Dataflow/data/dataflow_setup/data-install-1.6.0.0.php',
    );
    preg_match_all('#<var name="adapter">([^<]+)</var>#', $script, $matches);
    return array_values(array_unique($matches[1]));
}

describe('Dataflow batch adapter', function (): void {
    it('accepts the adapters of the system profiles and of the profile wizard', function (): void {
        $adapters = [
            ...dataflowSystemProfileAdapters(),
            ...array_values(Mage_Dataflow_Model_Profile::GUI_ADAPTERS),
            Mage_Catalog_Model_Convert_Adapter_Product::class,
            Mage_Customer_Model_Convert_Adapter_Customer::class,
        ];

        expect(dataflowSystemProfileAdapters())->not->toBeEmpty();
        foreach ($adapters as $adapter) {
            expect(Mage_Dataflow_Model_Batch::isAdapterAllowed($adapter))->toBeTrue($adapter);
        }
    });

    it('creates an adapter that is allowed', function (): void {
        expect(Mage_Dataflow_Model_Batch::createAdapter('dataflow/convert_adapter_io'))
            ->toBeInstanceOf(Mage_Dataflow_Model_Convert_Adapter_Io::class);
    });

    it('refuses a class that is not a Dataflow adapter before it creates the class', function (mixed $adapter): void {
        expect(Mage_Dataflow_Model_Batch::isAdapterAllowed($adapter))->toBeFalse();
        expect(fn(): Mage_Dataflow_Model_Convert_Adapter_Interface => Mage_Dataflow_Model_Batch::createAdapter($adapter))
            ->toThrow(Mage_Core_Exception::class, 'The declared adapter was not found or is not a Dataflow adapter.');
        expect(DataflowAdapterProbe::$constructed)->toBeFalse();
    })->with([
        'class with the import methods' => [DataflowAdapterProbe::class],
        'data object' => [Maho\DataObject::class],
        'model alias of another model' => ['core/store'],
        'abstract adapter' => ['dataflow/convert_adapter_abstract'],
        'adapter interface' => [Mage_Dataflow_Model_Convert_Adapter_Interface::class],
        'unknown alias' => ['nonexistent/model'],
        'path' => ['../../etc/passwd'],
        'empty' => [''],
        'blank' => ['  '],
        'array' => [['catalog/convert_adapter_product']],
        'null' => [null],
    ]);

    it('does not create or finish a stored class that is not a Dataflow adapter', function (): void {
        $batch = Mage::getModel('dataflow/batch')->setAdapter(DataflowAdapterProbe::class);

        expect(fn() => $batch->beforeFinish())
            ->toThrow(Mage_Core_Exception::class, 'The declared adapter was not found or is not a Dataflow adapter.');
        expect(DataflowAdapterProbe::$constructed)->toBeFalse();
        expect(DataflowAdapterProbe::$finished)->toBeFalse();
    });
});

describe('Dataflow parsers', function (): void {
    it('refuses an adapter that is not a Dataflow adapter before it creates the class', function (string $parserClass): void {
        $locale = setlocale(LC_ALL, '0');
        $profile = new Mage_Dataflow_Model_Convert_Profile();
        $parser = new $parserClass();
        $parser->setProfile($profile);
        $parser->setVar(['adapter' => DataflowAdapterProbe::class, 'method' => 'saveRow']);

        try {
            $parser->parse();
        } finally {
            if ($locale !== false) {
                setlocale(LC_ALL, $locale);
            }
        }

        expect(DataflowAdapterProbe::$constructed)->toBeFalse();
        $exceptions = $profile->getExceptions();
        expect($exceptions)->toHaveCount(1);
        expect($exceptions[0]->getLevel())->toBe(Mage_Dataflow_Model_Convert_Exception::FATAL);
        expect($exceptions[0]->getMessage())->toBe('The declared adapter was not found or is not a Dataflow adapter.');
    })->with([
        'CSV' => [Mage_Dataflow_Model_Convert_Parser_Csv::class],
        'Excel XML' => [Mage_Dataflow_Model_Convert_Parser_Xml_Excel::class],
    ]);
});

describe('Dataflow session iterator', function (): void {
    it('does not create a mapper or an adapter of a class that the profile chooses', function (string $method, string $interface): void {
        require_once dirname(__DIR__, 5) . '/app/code/core/Mage/Dataflow/Model/Convert/Iterator.php';
        $iterator = new Mage_Dataflow_Model_Session_Adapter_Iterator();

        $callback = (fn() => $this->_parseCallback(DataflowAdapterProbe::class, $method, $interface))->call($iterator);

        expect($callback)->toBeFalse();
        expect(DataflowAdapterProbe::$constructed)->toBeFalse();
    })->with([
        'mapper' => ['mapRow', Mage_Dataflow_Model_Convert_Mapper_Interface::class],
        'adapter' => ['saveRow', Mage_Dataflow_Model_Convert_Adapter_Interface::class],
    ]);

    it('creates an adapter that is a Dataflow adapter', function (): void {
        require_once dirname(__DIR__, 5) . '/app/code/core/Mage/Dataflow/Model/Convert/Iterator.php';
        $iterator = new Mage_Dataflow_Model_Session_Adapter_Iterator();

        $callback = (fn() => $this->_parseCallback(
            'dataflow/convert_adapter_io',
            'saveRow',
            Mage_Dataflow_Model_Convert_Adapter_Interface::class,
        ))->call($iterator);

        expect($callback[0])->toBeInstanceOf(Mage_Dataflow_Model_Convert_Adapter_Io::class);
        expect($callback[1])->toBe('saveRow');
    });
});
