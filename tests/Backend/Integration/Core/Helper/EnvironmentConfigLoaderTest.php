<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The database copies its default values into each website and store view before the loader runs.
 * A DEFAULT or WEBSITES variable must replace them there, or the storefront never reads it.
 */
const ENV_TEST_PATH = 'envtest/group/field';

function envLoader(array $env): Mage_Core_Helper_EnvironmentConfigLoader
{
    $loader = Mage::helper('core/environmentConfigLoader');
    $loader->setEnvStore($env);

    return $loader;
}

function envSeedDatabaseValues(): void
{
    $config = Mage::getConfig();
    $config->setNode('default/' . ENV_TEST_PATH, 'database');
    foreach (Mage::app()->getWebsites(true) as $website) {
        $config->setNode('websites/' . $website->getCode() . '/' . ENV_TEST_PATH, 'database');
    }
    foreach (Mage::app()->getStores(true) as $store) {
        $config->setNode('stores/' . $store->getCode() . '/' . ENV_TEST_PATH, 'database');
    }
}

it('applies a DEFAULT variable to every website and store view, over the database values', function (): void {
    envSeedDatabaseValues();

    envLoader(['MAHO_CONFIG__DEFAULT__ENVTEST__GROUP__FIELD' => 'env'])->overrideEnvironment(Mage::getConfig());

    expect((string) Mage::getConfig()->getNode('default/' . ENV_TEST_PATH))->toBe('env');
    foreach (Mage::app()->getWebsites(true) as $website) {
        expect((string) Mage::getConfig()->getNode('websites/' . $website->getCode() . '/' . ENV_TEST_PATH))->toBe('env');
    }
    foreach (Mage::app()->getStores(true) as $store) {
        expect(Mage::getStoreConfig(ENV_TEST_PATH, $store))->toBe('env');
    }
});

it('applies a WEBSITES variable to every store view of the website and to no other', function (): void {
    envSeedDatabaseValues();

    envLoader(['MAHO_CONFIG__WEBSITES__BASE__ENVTEST__GROUP__FIELD' => 'env'])->overrideEnvironment(Mage::getConfig());

    foreach (Mage::app()->getStores(true) as $store) {
        $expected = $store->getWebsite()->getCode() === 'base' ? 'env' : 'database';
        expect(Mage::getStoreConfig(ENV_TEST_PATH, $store))->toBe($expected);
    }
});

it('lets a store view variable win over a website variable, and a website variable over a default one', function (): void {
    envSeedDatabaseValues();

    // The variables come in the wrong order on purpose: the environment has no order
    envLoader([
        'MAHO_CONFIG__STORES__DEFAULT__ENVTEST__GROUP__FIELD' => 'store',
        'MAHO_CONFIG__WEBSITES__BASE__ENVTEST__GROUP__FIELD' => 'website',
        'MAHO_CONFIG__DEFAULT__ENVTEST__GROUP__FIELD' => 'default',
    ])->overrideEnvironment(Mage::getConfig());

    expect(Mage::getStoreConfig(ENV_TEST_PATH, 'default'))->toBe('store')
        ->and(Mage::getStoreConfig(ENV_TEST_PATH, 'admin'))->toBe('default');
    foreach (Mage::app()->getStores() as $store) {
        if ($store->getCode() !== 'default') {
            $expected = $store->getWebsite()->getCode() === 'base' ? 'website' : 'default';
            expect(Mage::getStoreConfig(ENV_TEST_PATH, $store))->toBe($expected);
        }
    }
});

it('clears a value with an empty DEFAULT variable', function (): void {
    envSeedDatabaseValues();

    envLoader(['MAHO_CONFIG__DEFAULT__ENVTEST__GROUP__FIELD' => ''])->overrideEnvironment(Mage::getConfig());

    expect((string) Mage::getStoreConfig(ENV_TEST_PATH, 'default'))->toBe('');
});

it('ignores a variable for a website or a store view that does not exist', function (): void {
    envLoader([
        'MAHO_CONFIG__WEBSITES__NOWEBSITE__ENVTEST__GROUP__FIELD' => 'env',
        'MAHO_CONFIG__STORES__NOSTORE__ENVTEST__GROUP__FIELD' => 'env',
    ])->overrideEnvironment(Mage::getConfig());

    expect(Mage::getConfig()->getNode('websites/nowebsite'))->toBeFalse()
        ->and(Mage::getConfig()->getNode('stores/nostore'))->toBeFalse();
});

it('finds the variable that sets a path in a scope', function (): void {
    $loader = envLoader([
        'MAHO_CONFIG__STORES__DEFAULT__ENVTEST__GROUP__FIELD' => 'store',
        'MAHO_CONFIG__DEFAULT__ENVTEST__GROUP__FIELD' => 'default',
        'MAHO_CONFIG__WEBSITES__BASE__ENVTEST__GROUP__FIELD' => 'website',
    ]);

    expect($loader->findOverride(ENV_TEST_PATH))
        ->toBe(['variable' => 'MAHO_CONFIG__DEFAULT__ENVTEST__GROUP__FIELD', 'value' => 'default'])
        ->and($loader->findOverride(ENV_TEST_PATH, 'base')['value'])->toBe('website')
        ->and($loader->findOverride(ENV_TEST_PATH, 'base', 'default')['value'])->toBe('store')
        ->and($loader->findOverride(ENV_TEST_PATH, 'base', 'other')['value'])->toBe('website')
        ->and($loader->findOverride(ENV_TEST_PATH, 'other', 'other')['value'])->toBe('default')
        ->and($loader->findOverride('envtest/group/other'))->toBeNull();
});

it('locks a field that a variable sets in the admin configuration form', function (): void {
    envLoader(['MAHO_CONFIG__WEBSITES__BASE__ENVTEST__GROUP__FIELD' => 'website']);
    Mage::app()->getRequest()->setParam('website', 'base')->setParam('store', 'default');

    $form = new Mage_Adminhtml_Block_System_Config_Form();

    expect($form->getEnvOverride(ENV_TEST_PATH))
        ->toBe(['variable' => 'MAHO_CONFIG__WEBSITES__BASE__ENVTEST__GROUP__FIELD', 'value' => 'website'])
        ->and($form->getEnvOverride('envtest/group/other'))->toBeNull();
});

it('keeps a field with a dependency disabled in the admin configuration form', function (): void {
    envLoader(['MAHO_CONFIG__DEFAULT__CATALOG__LAYERED_NAVIGATION__PRICE_RANGE_STEP' => '20']);
    Mage::app()->loadArea('adminhtml');
    Mage::getDesign()->setArea('adminhtml');
    $request = Mage::app()->getRequest()->setParam('section', 'catalog');
    require_once Mage::getModuleDir('controllers', 'Mage_Adminhtml') . '/System/ConfigController.php';
    Mage::app()->getFrontController()->setAction(new Mage_Adminhtml_System_ConfigController($request, Mage::app()->getResponse()));

    // A met condition would enable the field, and a save would then post the value of the variable
    $form = Mage::app()->getLayout()->createBlock('adminhtml/system_config_form')->initForm();

    expect($form->getForm()->getElement('catalog_layered_navigation_price_range_step')->getDisabled())->toBeTruthy()
        ->and($form->getChild('element_dependense')->toHtml())
        ->toContain('"keep_disabled":["catalog_layered_navigation_price_range_step"]');
});
