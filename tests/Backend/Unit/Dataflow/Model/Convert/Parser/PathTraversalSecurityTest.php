<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use League\Flysystem\Local\LocalFilesystemAdapter;
use Maho\Storage\Mount;
use Maho\Storage\MountRegistry;

uses(Tests\MahoBackendTestCase::class);

describe('Dataflow Parser Path Traversal Security', function (): void {
    beforeEach(function (): void {
        $this->root = sys_get_temp_dir() . '/maho_dataflow_parser_' . uniqid();
        mkdir($this->root . '/import', 0777, true);
        file_put_contents($this->root . '/outside.csv', "sku\nA\n");
        MountRegistry::register(new Mount('imports', new LocalFilesystemAdapter($this->root . '/import'), $this->root . '/import'));
        $this->imports = Mage::getStorage('imports');
        $this->imports->write('valid.csv', "sku\nB\n");
        $this->batchFile = Mage::getSingleton('dataflow/batch')->getIoAdapter()->getFile(true);

        $this->parse = function (string $model, string $files): void {
            Mage::app()->getRequest()->setParam('files', $files);
            Mage::getModel($model)
                ->setVar('adapter', 'catalog/convert_adapter_product')
                ->setVar('method', 'saveRow')
                ->parse();
        };
    });

    afterEach(function (): void {
        Mage::app()->getRequest()->setParam('files', null);
        MountRegistry::reset();
        if (is_file($this->batchFile)) {
            unlink($this->batchFile);
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    });

    it('refuses a file that is not on the imports mount', function (string $model, string $files): void {
        expect(fn() => ($this->parse)($model, $files))
            ->toThrow(Mage_Core_Exception::class, 'Invalid file path.');
    })->with([
        'csv' => 'dataflow/convert_parser_csv',
        'excel' => 'dataflow/convert_parser_xml_excel',
    ])->with([
        'a file next to the import folder' => '../outside.csv',
        'two levels up' => '../../etc/passwd',
        'a dot segment bypass' => '..././etc/passwd',
        'a double slash bypass' => '....//....//etc/passwd',
        'an encoded traversal' => '%2e%2e%2foutside.csv',
        'a double encoded traversal' => '%252e%252e%252foutside.csv',
        'an absolute path' => '/etc/passwd',
        'a phar stream' => 'phar://malicious.phar',
        'an http stream' => 'http://evil.com/file',
        'a missing file' => 'missing.csv',
    ]);

    it('copies a file of the imports mount into the batch file', function (): void {
        $helper = Mage::helper('dataflow');
        $path = $helper->getUploadPath('valid.csv');

        $helper->copyToBatchFile($helper->getUploadMount(), (string) $path, 'valid.csv');

        expect($path)->toBe('valid.csv')
            ->and(file_get_contents($this->batchFile))->toBe("sku\nB\n");
    });

    it('refuses a symlink that leaves the imports mount', function (): void {
        if (!@symlink('/etc', $this->root . '/import/link')) {
            $this->markTestSkipped('Unable to create a symlink');
        }

        expect(Mage::helper('dataflow')->getUploadPath('link/passwd'))->toBeNull();
    });
})->group('security');
