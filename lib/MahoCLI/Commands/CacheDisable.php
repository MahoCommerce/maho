<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Mage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'cache:disable',
    description: 'Disable all caches',
)]
class CacheDisable extends BaseMahoCommand
{
    public function __invoke(OutputInterface $output): int
    {
        $this->initMaho();

        /** @var \Mage_Core_Service_Cache $service */
        $service = Mage::getService('core/cache');
        $service->disable(array_keys($service->getTypes()));

        $output->writeln('Caches disabled successfully!');
        return Command::SUCCESS;
    }
}
