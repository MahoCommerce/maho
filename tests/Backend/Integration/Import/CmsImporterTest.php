<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

use Maho\Import\Importer\AbstractCmsImporter;
use Maho\Import\Importer\CmsBlocks;
use Maho\Import\Importer\CmsPages;
use Maho\Import\RowException;

uses(Tests\MahoBackendTestCase::class);

/**
 * @param list<list<string>> $rows
 */
function cmsCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'cms') . '.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, escape: '\\');
    }
    fclose($handle);
    return $path;
}

function cmsCleanup(): void
{
    foreach (Mage::getModel('cms/page')->getCollection()->addFieldToFilter('identifier', ['like' => 'imp-%']) as $page) {
        $page->delete();
    }
    foreach (Mage::getModel('cms/block')->getCollection()->addFieldToFilter('identifier', ['like' => 'imp-%']) as $block) {
        $block->delete();
    }
    Mage::getModel('core/config')->deleteConfig('web/default/cms_home_page', 'stores', 1);
    Mage::app()->getCache()->cleanType('config');
}

beforeEach(fn() => cmsCleanup());
afterEach(fn() => cmsCleanup());

it('creates pages and blocks with bodies from files, sets the home page and reruns without duplicates', function (): void {
    $store = Mage::app()->getStore(1)->getCode();
    $contentDir = sys_get_temp_dir() . '/imp-cms-' . uniqid();
    mkdir($contentDir);
    file_put_contents($contentDir . '/block.html', '<p>Block body</p>');
    file_put_contents($contentDir . '/home.html', '<h1>Home body</h1>');
    $options = [AbstractCmsImporter::OPTION_CONTENT_DIR => $contentDir];

    $blocks = cmsCsv([
        ['identifier', 'stores', 'title', 'content_file'],
        ['imp-block', '', 'Imp Block', 'block.html'],
    ]);
    $pages = cmsCsv([
        ['identifier', 'stores', 'title', 'content_file', 'content', 'is_home', 'root_template'],
        ['imp-home', $store, 'Imp Home', 'home.html', '', '1', 'one_column'],
        ['imp-inline', '', 'Imp Inline', '', '<p>Inline {{cms_block_id:imp-block}} {{store_id:' . $store . '}}</p>', '0', ''],
    ]);

    expect((new CmsBlocks())->import($blocks, $options)->created)->toBe(1);
    expect((new CmsPages())->import($pages, $options)->created)->toBe(2);

    $block = Mage::getModel('cms/block')->load('imp-block', 'identifier');
    expect($block->getContent())->toBe('<p>Block body</p>');
    expect(array_map('intval', $block->getStores()))->toBe([0]);
    $home = Mage::getModel('cms/page')->setStoreId(1)->load('imp-home', 'identifier');
    expect($home->getContent())->toBe('<h1>Home body</h1>');
    expect($home->getRootTemplate())->toBe('one_column');
    expect(Mage::getModel('cms/page')->load('imp-inline', 'identifier')->getContent())->toBe('<p>Inline ' . $block->getId() . ' 1</p>');
    Mage::app()->getCache()->cleanType('config');
    Mage::app()->reinitStores();
    expect(Mage::getStoreConfig('web/default/cms_home_page', 1))->toBe('imp-home');

    expect((new CmsBlocks())->import($blocks, $options)->updated)->toBe(1);
    expect((new CmsPages())->import($pages, $options)->updated)->toBe(2);
    expect(Mage::getModel('cms/page')->getCollection()->addFieldToFilter('identifier', 'imp-home')->count())->toBe(1);
    expect(Mage::getModel('cms/block')->getCollection()->addFieldToFilter('identifier', 'imp-block')->count())->toBe(1);

    unlink($blocks);
    unlink($pages);
    array_map('unlink', glob($contentDir . '/*'));
    rmdir($contentDir);
});

it('rejects a missing body, an unknown store and a missing content file', function (): void {
    $importer = new CmsPages();
    $header = ['identifier', 'stores', 'title', 'content_file'];

    $path = cmsCsv([$header, ['imp-nobody', '', 'T', '']]);
    expect(fn() => $importer->validate($path))->toThrow(RowException::class, 'line 2');
    unlink($path);

    $path = cmsCsv([$header, ['imp-store', 'no_such_store', 'T', '']]);
    expect(fn() => $importer->validate($path))->toThrow(RowException::class, 'no_such_store');
    unlink($path);

    $path = cmsCsv([$header, ['imp-file', '', 'T', 'missing.html']]);
    expect(fn() => $importer->validate($path, [AbstractCmsImporter::OPTION_CONTENT_DIR => sys_get_temp_dir()]))->toThrow(RowException::class, 'missing.html');
    unlink($path);

    expect(Mage::getModel('cms/page')->getCollection()->addFieldToFilter('identifier', ['like' => 'imp-%'])->count())->toBe(0);
});
<<<<<<< HEAD
=======

it('refuses a content_file that leaves the content folder', function (): void {
    $base = sys_get_temp_dir() . '/imp-cms-' . uniqid();
    mkdir("$base/content", 0777, true);
    mkdir("$base/other");
    file_put_contents("$base/content/ok.html", '<p>ok</p>');
    file_put_contents("$base/other/x.html", '<p>secret</p>');
    $options = [AbstractCmsImporter::OPTION_CONTENT_DIR => "$base/content"];
    $header = ['identifier', 'stores', 'title', 'content_file'];
    $importer = new CmsPages();

    try {
        $path = cmsCsv([$header, ['imp-in', '', 'T', 'ok.html']]);
        $importer->validate($path, $options);
        unlink($path);

        $path = cmsCsv([$header, ['imp-out', '', 'T', '../other/x.html']]);
        expect(fn() => $importer->validate($path, $options))
            ->toThrow(RowException::class, "content_file '../other/x.html' not found");
        unlink($path);
    } finally {
        \Maho\Io\File::rmdirRecursive($base, true);
    }
});

it('imports the page attributes, with option labels for a dropdown, and refuses an unknown label', function (): void {
    $typeId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY)->getId();
    $code = 'pest_imp_season_' . substr(uniqid(), -6);
    $attribute = Mage::getModel('cms/attribute')->setData([
        'entity_type_id' => $typeId,
        'attribute_code' => $code,
        'backend_type' => 'static',
        'frontend_input' => 'select',
        'frontend_label' => 'Season',
        'is_user_defined' => 1,
        'option' => ['value' => ['o1' => ['Spring'], 'o2' => ['Summer']], 'order' => ['o1' => 1, 'o2' => 2]],
    ]);
    $attribute->save();
    Mage::getSingleton('eav/config')->clear();
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $table = Mage::getSingleton('core/resource')->getTableName('cms/page');

    try {
        $summer = (string) $attribute->getSource()->getOptionId('Summer');
        $path = cmsCsv([
            ['identifier', 'stores', 'title', 'content', $code],
            ['imp-field', '', 'Imp Field', '<p>Body</p>', 'Summer'],
        ]);
        expect((new CmsPages())->import($path)->created)->toBe(1)
            ->and((string) Mage::getModel('cms/page')->load('imp-field', 'identifier')->getData($code))->toBe($summer);
        unlink($path);

        $path = cmsCsv([
            ['identifier', 'stores', 'title', 'content', $code],
            ['imp-field-bad', '', 'Imp Field Bad', '<p>Body</p>', 'Winter'],
        ]);
        expect(fn() => (new CmsPages())->validate($path))->toThrow(RowException::class, 'Winter');
        unlink($path);
    } finally {
        cmsCleanup();
        $attribute->delete();
        if ($connection->tableColumnExists($table, $code)) {
            $connection->dropColumn($table, $code);
        }
        $connection->resetDdlCache($table);
        Mage::getSingleton('eav/config')->clear();
    }
});

it('requires a page attribute only when its condition shows it', function (): void {
    $code = 'pest_imp_dep_' . substr(uniqid(), -6);
    $attribute = Mage::getModel('cms/attribute')->setData([
        'entity_type_id' => (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY)->getId(),
        'attribute_code' => $code,
        'backend_type' => 'static',
        'frontend_input' => 'text',
        'frontend_label' => 'Campaign',
        'is_user_defined' => 1,
        'is_required' => 1,
        'depends_on' => '[{"operator":"AND","condition":{"is_active":["1"]}}]',
    ]);
    $attribute->save();
    Mage::getSingleton('eav/config')->clear();
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $table = Mage::getSingleton('core/resource')->getTableName('cms/page');
    $disabled = cmsCsv([['identifier', 'stores', 'title', 'content', 'is_active'], ['imp-dep-off', '', 'Imp Off', '<p>Body</p>', '0']]);
    $enabled = cmsCsv([['identifier', 'stores', 'title', 'content', 'is_active'], ['imp-dep-on', '', 'Imp On', '<p>Body</p>', '1']]);

    try {
        expect(fn() => new CmsPages()->validate($disabled))->not->toThrow(RowException::class)
            ->and(fn() => new CmsPages()->validate($enabled))->toThrow(RowException::class, "$code: \"Campaign\" is a required value.");
    } finally {
        unlink($disabled);
        unlink($enabled);
        $attribute->delete();
        if ($connection->tableColumnExists($table, $code)) {
            $connection->dropColumn($table, $code);
        }
        $connection->resetDdlCache($table);
        Mage::getSingleton('eav/config')->clear();
    }
});

it('counts the default value of a page attribute when it checks a condition', function (): void {
    $typeId = (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Cms_Model_Page::ENTITY)->getId();
    $suffix = substr(uniqid(), -6);
    $flag = 'pest_imp_defa_' . $suffix;
    $reason = 'pest_imp_defb_' . $suffix;
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $table = Mage::getSingleton('core/resource')->getTableName('cms/page');
    $flagAttribute = Mage::getModel('cms/attribute')->setData([
        'entity_type_id' => $typeId,
        'attribute_code' => $flag,
        'backend_type' => 'static',
        'frontend_input' => 'boolean',
        'frontend_label' => 'Flag',
        'is_user_defined' => 1,
        'default_value' => '1',
    ]);
    $flagAttribute->save();
    $reasonAttribute = Mage::getModel('cms/attribute')->setData([
        'entity_type_id' => $typeId,
        'attribute_code' => $reason,
        'backend_type' => 'static',
        'frontend_input' => 'text',
        'frontend_label' => 'Reason',
        'is_user_defined' => 1,
        'is_required' => 1,
        'depends_on' => '[{"operator":"AND","condition":{"' . $flag . '":["0"]}}]',
    ]);
    $reasonAttribute->save();
    Mage::getSingleton('eav/config')->clear();
    $path = cmsCsv([['identifier', 'stores', 'title', 'content', 'is_active'], ['imp-dep-def', '', 'Imp Def', '<p>Body</p>', '1']]);

    try {
        // The flag is 1 by default, so the condition hides Reason and the row needs no value for it
        expect(new CmsPages()->import($path)->created)->toBe(1);
    } finally {
        unlink($path);
        cmsCleanup();
        $reasonAttribute->delete();
        $flagAttribute->delete();
        foreach ([$reason, $flag] as $code) {
            if ($connection->tableColumnExists($table, $code)) {
                $connection->dropColumn($table, $code);
            }
        }
        $connection->resetDdlCache($table);
        Mage::getSingleton('eav/config')->clear();
    }
});
>>>>>>> 0f3d117a (Fixed the security issues that OpenMage 20.19.3 fixed: cart prices, child items in the cart, shipping rates at login, stock items, custom options, import paths, reset tokens and escaping (#2057))
