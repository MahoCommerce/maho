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

it('declares Mage_AdminNotification in the depends of every module that calls the inbox', function (): void {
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

it('does not read the news feed when the frequency is Never', function (): void {
    Mage::app()->getStore()->setConfig(Mage_AdminNotification_Model_Feed::XML_FREQUENCY_PATH, '0');
    Mage::app()->removeCache('admin_notifications_lastcheck');
    $feed = new class extends Mage_AdminNotification_Model_Feed {
        public bool $fetched = false;

        #[\Override]
        public function getFeedData(): SimpleXMLElement|false
        {
            $this->fetched = true;
            return false;
        }
    };

    $feed->checkUpdate();

    expect($feed->fetched)->toBeFalse();
});
