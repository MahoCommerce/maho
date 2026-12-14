<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

use MahoCLI\CommandDiscoverer;

uses(Tests\MahoBackendTestCase::class);

// A project that installs Maho with Composer has no PSR-4 entry for its own lib/MahoCLI
it('finds a project command that the autoloader cannot load', function (): void {
    $root = sys_get_temp_dir() . '/maho-discoverer-' . bin2hex(random_bytes(4));
    $class = 'DiscovererProbe' . bin2hex(random_bytes(4)) . 'Command';
    mkdir("{$root}/lib/MahoCLI/Commands/Probe", 0755, true);
    file_put_contents("{$root}/lib/MahoCLI/Commands/Probe/{$class}.php", <<<PHP
        <?php

        namespace MahoCLI\\Commands\\Probe;

        #[\\Symfony\\Component\\Console\\Attribute\\AsCommand(name: 'probe:run')]
        class {$class} extends \\MahoCLI\\Commands\\BaseMahoCommand
        {
            public function __invoke(): int
            {
                return 0;
            }
        }
        PHP);

    try {
        $names = array_map(fn($command) => $command->getName(), new CommandDiscoverer()->discover($root));
    } finally {
        unlink("{$root}/lib/MahoCLI/Commands/Probe/{$class}.php");
        rmdir("{$root}/lib/MahoCLI/Commands/Probe");
        rmdir("{$root}/lib/MahoCLI/Commands");
        rmdir("{$root}/lib/MahoCLI");
        rmdir("{$root}/lib");
        rmdir($root);
    }

    expect($names)->toBe(['probe:run']);
});
