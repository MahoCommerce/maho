<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * Test Bootstrap
 *
 * Loads Composer autoloader and registers test case classes.
 */


// Load Composer autoloader
require_once dirname(__DIR__) . '/vendor/autoload.php';

// Register test case classes
spl_autoload_register(function ($class): void {
    // Only handle Tests\ namespace
    if (!str_starts_with($class, 'Tests\\')) {
        return;
    }

    // Convert namespace to file path
    $file = dirname(__DIR__) . '/tests/' . str_replace('\\', '/', substr($class, 6)) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});
