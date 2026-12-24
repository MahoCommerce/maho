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

// The query string sets the developer mode, not the environment of the test run
unset($_SERVER['MAGE_IS_DEVELOPER_MODE'], $_ENV['MAGE_IS_DEVELOPER_MODE']);

require MAHO_ROOT_DIR . '/vendor/autoload.php';

final class ErrorPageFixture
{
    public static function param(string $name, string $default = ''): string
    {
        return is_string($_GET[$name] ?? null) ? $_GET[$name] : $default;
    }

    public static function failAt(string $step): void
    {
        if (self::param('step') !== $step) {
            return;
        }
        if (self::param('output') === 'buffered') {
            ob_start();
            echo 'START OF THE PAGE';
        } elseif (self::param('output') === 'locked') {
            // PHP code cannot remove this buffer
            ob_start(null, 0, PHP_OUTPUT_HANDLER_STDFLAGS ^ PHP_OUTPUT_HANDLER_REMOVABLE);
            echo 'START OF THE PAGE';
        } elseif (self::param('output') === 'sent') {
            echo 'START OF THE PAGE';
            flush();
            // PHP must show its warnings on the page, where the test sees them
            set_error_handler(null);
        }
        match (self::param('throw')) {
            'Exception' => throw new RuntimeException('A private exception message'),
            'Error' => throw new Error('A private error message'),
            'TypeError' => strlen([]),
            'Store' => throw new Mage_Core_Model_Store_Exception('A private store message'),
            'Markup' => throw new Error('<script>alert(1)</script>'),
            default => null,
        };
    }
}

final class ErrorPageConfig extends Mage_Core_Model_Config
{
    /**
     * @param array<string, mixed>|null $sourceData
     */
    public function __construct(?array $sourceData = null)
    {
        ErrorPageFixture::failAt('construct');
        parent::__construct($sourceData);
    }

    #[\Override]
    public function loadBase(): static
    {
        ErrorPageFixture::failAt('config');
        return parent::loadBase();
    }

    /**
     * @param list<string>|null $tags
     */
    #[\Override]
    public function saveCache(?array $tags = []): static
    {
        // The store of the test run must not read the configuration of a store that is not installed
        return ErrorPageFixture::param('installed') === '0' ? $this : parent::saveCache($tags);
    }

    #[\Override]
    public function getEventConfig(string $area, string $eventName): ?Mage_Core_Model_Config_Element
    {
        $method = ErrorPageFixture::param('observer');
        if ($area !== 'global' || !str_starts_with($eventName, 'mage_run_') || $method === '') {
            return parent::getEventConfig($area, $eventName);
        }
        return new Mage_Core_Model_Config_Element(
            "<event><observers><test><class>ErrorPageObserver</class><method>{$method}</method></test></observers></event>",
        );
    }
}

final class ErrorPageObserver
{
    public function log(\Maho\Event\Observer $observer): void
    {
        error_log("{$observer->getEvent()->getName()} got " . $observer->getEvent()->getException()::class);
    }

    public function fail(\Maho\Event\Observer $observer): never
    {
        throw new RuntimeException('The observer failed');
    }

    public function takeException(\Maho\Event\Observer $observer): void
    {
        (static fn(Exception $exception): string => $exception->getMessage())($observer->getEvent()->getException());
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

ini_set('display_errors', ErrorPageFixture::param('display_errors', '1'));
ini_set('log_errors', ErrorPageFixture::param('log_errors', '1'));
set_time_limit(10);
Mage::setIsDeveloperMode(ErrorPageFixture::param('developer') === '1');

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
