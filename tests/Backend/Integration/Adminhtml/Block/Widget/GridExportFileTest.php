<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Make a grid of the countries that exports 50 rows for each page.
 * When $failAfter is not null, the export of the row after $failAfter rows throws.
 */
function countryExportGrid(?int $failAfter = null): Mage_Adminhtml_Block_Widget_Grid
{
    $grid = new class extends Mage_Adminhtml_Block_Widget_Grid {
        public ?int $failAfter = null;

        protected int $_exportPageSize = 50;

        private int $exported = 0;

        #[\Override]
        protected function _prepareCollection(): static
        {
            $this->setCollection(Mage::getResourceModel('directory/country_collection'));
            return parent::_prepareCollection();
        }

        #[\Override]
        protected function _prepareColumns(): static
        {
            $this->addColumn('country_id', ['header' => 'Country', 'index' => 'country_id']);
            return parent::_prepareColumns();
        }

        #[\Override]
        protected function _exportCsvItem(\Maho\DataObject $item, \Maho\Io\File $adapter): void
        {
            $this->failWhenAsked();
            parent::_exportCsvItem($item, $adapter);
        }

        #[\Override]
        protected function _exportExcelItem(\Maho\DataObject $item, \Maho\Io\File $adapter, ?\Maho\Convert\Parser\Xml\Excel $parser = null): void
        {
            $this->failWhenAsked();
            parent::_exportExcelItem($item, $adapter, $parser);
        }

        private function failWhenAsked(): void
        {
            if ($this->failAfter !== null && $this->exported++ >= $this->failAfter) {
                throw new RuntimeException('export failed');
            }
        }
    };
    $grid->setLayout(Mage::app()->getLayout());
    $grid->setId('country_export_test_grid');
    $grid->failAfter = $failAfter;
    return $grid;
}

/** @return list<string> */
function exportDirectoryFiles(): array
{
    return glob(Mage::getBaseDir('var') . DS . 'export' . DS . '*') ?: [];
}

describe('grid export files', function (): void {
    it('counts the rows of a report collection without the limit of its page', function (): void {
        $makeCollection = function (?int $pageSize): Mage_Sales_Model_Resource_Report_Order_Collection {
            $collection = Mage::getResourceModel('sales/report_order_collection');
            $collection->setPeriod('day')->setDateRange('2020-01-01', '2026-12-31');
            if ($pageSize !== null) {
                $collection->setPageSize($pageSize)->setCurPage(1);
            }
            return $collection->load();
        };

        expect($makeCollection(1)->getSelectCountSql()->assemble())
            ->toBe($makeCollection(null)->getSelectCountSql()->assemble());
    });

    it('puts the number of rows in the name of the export file', function (string $method, string $fileName): void {
        [$name, $data] = countryExportGrid()->{$method}($fileName, -1);
        unlink($data['value']);
        $count = count(Mage::getResourceModel('directory/country_collection')->getAllIds());

        expect($name)->toStartWith('countries-' . $count . '-');
    })->with([['getCsvFile', 'countries.csv'], ['getExcelFile', 'countries.xml']]);

    it('exports each row of the grid once to the CSV file, not the first grid page again for each export page', function (): void {
        $file = countryExportGrid()->getCsvFile();
        $lines = file($file['value'], FILE_IGNORE_NEW_LINES);
        unlink($file['value']);

        $countries = Mage::getResourceModel('directory/country_collection')->getAllIds();
        sort($countries);
        $exported = array_slice($lines, 1);
        sort($exported);

        expect(count($countries))->toBeGreaterThan(50)
            ->and($exported)->toBe($countries);
    });

    it('exports a report grid whose collection builds its select when it loads', function (string $method): void {
        $grid = Mage::app()->getLayout()->createBlock('adminhtml/report_sales_sales_grid');
        $grid->setFilterData(new \Maho\DataObject([
            'from' => '2020-01-01',
            'to' => '2026-12-31',
            'period_type' => 'month',
            'report_type' => 'created_at_order',
        ]));

        $file = $grid->{$method}();
        $contents = (string) file_get_contents($file['value']);
        unlink($file['value']);

        expect($contents)->toContain('Period');
    })->with(['getCsvFile', 'getExcelFile']);

    it('deletes the partial file and throws the error when a row cannot be exported', function (string $method): void {
        $before = exportDirectoryFiles();

        expect(fn() => countryExportGrid(failAfter: 5)->{$method}())
            ->toThrow(RuntimeException::class, 'export failed')
            ->and(exportDirectoryFiles())->toBe($before);
    })->with(['getCsvFile', 'getExcelFile']);
});
