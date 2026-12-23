<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/** Start Maho again, as the next request does, with the caches that the previous one filled. */
function storeConfigCacheNextRequest(): void
{
    Mage::reset();
    restore_error_handler();
    Mage::setRoot(dirname(__DIR__, 5));
    Mage::register('isSecureArea', true);
    Mage::app();
}

/** @return list<string> the store view sections of the configuration cache that this request loaded */
function storeConfigCacheLoadedSections(): array
{
    $sections = new ReflectionProperty(Mage_Core_Model_Config::class, '_cacheLoadedSections')->getValue(Mage::getConfig());
    return array_values(array_filter(array_keys($sections), fn(string $name): bool => str_starts_with($name, 'stores_')));
}

function storeConfigCacheSessionLifetime(string $sessionName = Mage_Core_Controller_Front_Action::SESSION_NAMESPACE): int
{
    return new ReflectionMethod(Mage_Core_Model_Session_Abstract::class, 'resolveStoredSessionLifetime')
        ->invoke(null, $sessionName);
}

beforeEach(function () {
    if (!Mage::app()->useCache('config')) {
        $this->markTestSkipped('Needs the configuration cache');
    }
    $this->storeId = (int) Mage::app()->getDefaultStoreView()->getId();
});

afterEach(function () {
    foreach (['web/cookie/cookie_lifetime', 'general/locale/code', 'web/unsecure/base_url'] as $path) {
        Mage::getService('core/config')->delete($path, 'stores', $this->storeId);
    }
    Mage::getService('core/config')->delete('web/cookie/cookie_lifetime', 'default', 0);
});

describe('a storefront page', function () {
    it('starts a session without the configuration of each store view', function (?string $lifetime) {
        if ($lifetime !== null) {
            Mage::getService('core/config')->save('web/cookie/cookie_lifetime', $lifetime);
        }
        storeConfigCacheNextRequest(); // fills the cache
        storeConfigCacheNextRequest();
        $before = storeConfigCacheLoadedSections();

        expect(storeConfigCacheSessionLifetime())->toBeGreaterThan(0)
            ->and(storeConfigCacheLoadedSections())->toBe($before);
    })->with(['shipped lifetime' => null, 'empty lifetime' => '']);

    it('starts a session of another module without the configuration of each store view', function () {
        storeConfigCacheNextRequest(); // fills the cache
        storeConfigCacheNextRequest();
        $before = storeConfigCacheLoadedSections();

        expect(storeConfigCacheSessionLifetime('third_party_session'))->toBeGreaterThan(0)
            ->and(storeConfigCacheLoadedSections())->toBe($before);
    });

    it('links to the other store views without their configuration', function () {
        storeConfigCacheNextRequest(); // fills the cache
        storeConfigCacheNextRequest();
        Mage::app()->setCurrentStore($this->storeId);
        Mage::getStoreConfig('design/theme/default');
        $before = storeConfigCacheLoadedSections();

        $others = array_filter(
            Mage::app()->getWebsite()->getStores(),
            fn(Mage_Core_Model_Store $store): bool => $store->getIsActive() && $store->getId() !== $this->storeId,
        );
        if ($others === []) {
            $this->markTestSkipped('Needs a second store view');
        }

        $links = Mage::app()->getLayout()->createBlock('page/html_head')->getHreflang();
        expect(substr_count($links, 'rel="alternate"'))->toBe(count($others))
            ->and(storeConfigCacheLoadedSections())->toBe($before);
    });

    it('does not link to an inactive store view', function () {
        Mage::app()->setCurrentStore($this->storeId);
        $others = array_filter(
            Mage::app()->getWebsite()->getStores(),
            fn(Mage_Core_Model_Store $store): bool => $store->getIsActive() && $store->getId() !== $this->storeId,
        );
        if ($others === []) {
            $this->markTestSkipped('Needs a second store view');
        }
        array_first($others)->setIsActive(false);

        $links = Mage::app()->getLayout()->createBlock('page/html_head')->getHreflang();
        expect(substr_count($links, 'rel="alternate"'))->toBe(count($others) - 1);
    });
});

describe('a setting that Maho keeps for all store views', function () {
    it('applies to the session lifetime as soon as it is saved', function () {
        storeConfigCacheNextRequest();
        Mage::getService('core/config')->save('web/cookie/cookie_lifetime', '7654321', 'stores', $this->storeId);
        expect(storeConfigCacheSessionLifetime())->toBe(7654321);

        storeConfigCacheNextRequest();
        expect(storeConfigCacheSessionLifetime())->toBe(7654321);
    });

    it('applies to the locale as soon as it is saved, and as soon as it is deleted', function () {
        $shipped = Mage::getStoreConfig('general/locale/code', $this->storeId);
        Mage::getService('core/config')->save('general/locale/code', 'nl_NL', 'stores', $this->storeId);
        expect(Mage::getStoreConfig('general/locale/code', $this->storeId))->toBe('nl_NL');

        storeConfigCacheNextRequest();
        expect(Mage::getStoreConfig('general/locale/code', $this->storeId))->toBe('nl_NL');

        Mage::getService('core/config')->delete('general/locale/code', 'stores', $this->storeId);
        storeConfigCacheNextRequest();
        expect(Mage::getStoreConfig('general/locale/code', $this->storeId))->toBe($shipped);
    });

    it('keeps the host of one request out of the cache for all requests', function () {
        Mage::getService('core/config')->save('web/unsecure/base_url', '{{base_url}}', 'stores', $this->storeId);
        $code = Mage::app()->getStore($this->storeId)->getCode();
        $cached = Mage::app()->loadCache(Mage_Core_Model_Resource_Store_Collection::CONFIG_CACHE_ID);

        expect($cached[$code]['web/unsecure/base_url'])->toBe('{{base_url}}')
            ->and(Mage::getStoreConfig('web/unsecure/base_url', $this->storeId))
            ->toBe(Mage::getConfig()->substDistroServerVars('{{base_url}}'));
    });

    it('applies when a module writes it and reloads the configuration', function () {
        Mage::getConfig()->saveConfig('general/locale/code', 'nl_NL', 'stores', $this->storeId)->reinit();
        storeConfigCacheNextRequest();

        expect(Mage::getStoreConfig('general/locale/code', $this->storeId))->toBe('nl_NL');
    });
});
