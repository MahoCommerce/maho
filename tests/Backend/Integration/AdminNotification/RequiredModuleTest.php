<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The admin inbox is required: the background admin actions send their result there. A store
 * that disables the module must get the dependency error at startup, not a blank admin page.
 */

/** Modules that use the inbox but cannot declare the dependency, because Mage_AdminNotification depends on them. */
const INBOX_DEPENDENCY_CYCLE = ['Mage_AdminNotification', 'Mage_Adminhtml', 'Mage_Core'];

const FEED_LAST_CHECK_CACHE_ID = 'admin_notifications_lastcheck';

/**
 * @return list<string> the names of the modules whose code calls the admin inbox
 */
function inboxCallerModules(): array
{
    $root = Mage::getBaseDir() . '/app/code/core/';
    $modules = [];
    foreach (glob($root . '{Mage,Maho}/*', GLOB_BRACE | GLOB_ONLYDIR) ?: [] as $moduleDir) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            if (!str_ends_with($path, '.php') && !str_ends_with($path, '.phtml')) {
                continue;
            }
            $code = (string) file_get_contents($path);
            if (preg_match("#'adminnotification(/|')|Mage_AdminNotification_#", $code)) {
                $modules[] = str_replace('/', '_', substr($moduleDir, strlen($root)));
                break;
            }
        }
    }
    sort($modules);
    return $modules;
}

function feedWithFrequency(string $hours): Mage_AdminNotification_Model_Feed
{
    Mage::app()->getStore()->setConfig(Mage_AdminNotification_Model_Feed::XML_FREQUENCY_PATH, $hours);
    Mage::app()->removeCache(FEED_LAST_CHECK_CACHE_ID);

    return new class extends Mage_AdminNotification_Model_Feed {
        public bool $fetched = false;

        #[\Override]
        public function getFeedData()
        {
            $this->fetched = true;
            return false;
        }
    };
}

afterEach(function () {
    Mage::app()->removeCache(FEED_LAST_CHECK_CACHE_ID);
});

it('declares Mage_AdminNotification in the depends of every module that calls the inbox', function () {
    $missing = [];
    foreach (inboxCallerModules() as $module) {
        if (in_array($module, INBOX_DEPENDENCY_CYCLE, true)) {
            continue;
        }
        if (!Mage::getConfig()->getNode("modules/{$module}/depends/Mage_AdminNotification") instanceof SimpleXMLElement) {
            $missing[] = $module;
        }
    }

    expect($missing)->toBe([]);
});

it('does not read the news feed when the frequency is Never', function () {
    $feed = feedWithFrequency('0');

    $feed->checkUpdate();

    expect($feed->fetched)->toBeFalse();
});

it('reads the news feed when the frequency is set and the last check is older', function () {
    $feed = feedWithFrequency('1');

    $feed->checkUpdate();

    expect($feed->fetched)->toBeTrue();
});

it('offers Never as an update frequency', function () {
    $options = Mage::getModel('adminhtml/system_config_source_notification_frequency')->toOptionArray();

    expect($options)->toHaveKey(0);
});
