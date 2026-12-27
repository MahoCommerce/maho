<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'maintenance:enable',
    description: 'Enable maintenance mode',
)]
class MaintenanceEnable extends Command
{
    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'Comma-separated list of IPs allowed to bypass maintenance mode', name: 'ip')]
        ?string $ipOption = null,
    ): int {
        $maintenanceFile = BP . '/maintenance.flag';
        $maintenanceIpFile = BP . '/maintenance.ip';

        if (file_put_contents($maintenanceFile, '') === false) {
            $output->writeln('<error>Failed to create maintenance.flag file</error>');
            return Command::FAILURE;
        }

        $output->writeln('<info>Maintenance mode enabled</info>');

        if ($ipOption !== null) {
            $ips = array_filter(array_map(trim(...), explode(',', $ipOption)), boolval(...));
            if ($ips !== []) {
                if (file_put_contents($maintenanceIpFile, implode("\n", $ips)) === false) {
                    $output->writeln('<error>Failed to create maintenance.ip file</error>');
                    return Command::FAILURE;
                }
                $output->writeln('<info>Allowed IPs: ' . implode(', ', $ips) . '</info>');
            }
        } elseif (file_exists($maintenanceIpFile)) {
            unlink($maintenanceIpFile);
        }

        return Command::SUCCESS;
    }
}
