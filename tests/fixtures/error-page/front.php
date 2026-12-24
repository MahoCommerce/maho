<?php

/**
 * Front script of tests/Backend/Integration/Core/ErrorPageTest.php. It starts the app as public/index.php does, and
 * fails as the query string asks. On the command line, the first argument holds the query string.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

define('MAHO_ROOT_DIR', dirname(__DIR__, 3));
define('MAHO_PUBLIC_DIR', MAHO_ROOT_DIR . '/public');

chdir(MAHO_PUBLIC_DIR);
if (PHP_SAPI === 'cli') {
    parse_str($argv[1] ?? '', $_GET);
}

require MAHO_ROOT_DIR . '/vendor/autoload.php';

final class ErrorPageFixture
{
    public static function param(string $name): string
    {
        return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
    }

    public static function failAt(string $step): void
    {
        if (self::param('step') !== $step) {
            return;
        }
        if (self::param('output') === 'buffered') {
            ob_start();
            echo 'START OF THE PAGE';
        } elseif (self::param('output') === 'sent') {
            echo 'START OF THE PAGE';
            flush();
        }
        match (self::param('throw')) {
            'Exception' => throw new RuntimeException('A private exception message'),
            'Error' => throw new Error('A private error message'),
            'TypeError' => strlen([]),
            default => null,
        };
    }
}

final class ErrorPageConfig extends Mage_Core_Model_Config
{
    #[\Override]
    public function loadBase(): static
    {
        ErrorPageFixture::failAt('config');
        return parent::loadBase();
    }

    #[\Override]
    public function getEventConfig(string $area, string $eventName): ?Mage_Core_Model_Config_Element
    {
        if ($area !== 'global' || $eventName !== 'mage_run_installed_exception' || ErrorPageFixture::param('observer') !== '1') {
            return parent::getEventConfig($area, $eventName);
        }
        return new Mage_Core_Model_Config_Element(
            '<event><observers><test><class>ErrorPageObserver</class><method>log</method></test></observers></event>',
        );
    }
}

final class ErrorPageObserver
{
    public function log(\Maho\Event\Observer $observer): void
    {
        error_log('The observer got ' . $observer->getEvent()->getException()::class);
    }
}

final class ErrorPageResponse extends Mage_Core_Controller_Response_Http
{
    #[\Override]
    public function sendResponse(): void
    {
        ErrorPageFixture::failAt('dispatch');
        parent::sendResponse();
    }
}

if (ErrorPageFixture::param('developer') === '1') {
    Mage::setIsDeveloperMode(true);
}

$options = ['config_model' => ErrorPageConfig::class, 'response' => new ErrorPageResponse()];
if (ErrorPageFixture::param('installed') === '0') {
    $options['is_installed'] = false;
}
if (ErrorPageFixture::param('entry') === 'init') {
    Mage::init(options: $options);
} else {
    Mage::run(options: $options);
}
echo 'END OF THE PAGE';
