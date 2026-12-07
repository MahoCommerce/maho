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
    name: 'log:clean',
    description: 'Clean log tables in the database',
)]
class LogClean extends BaseMahoCommand
{
    public function __invoke(OutputInterface $output): int
    {
        $this->initMaho();

        $output->write('Cleaning log tables in the database... ');
        Mage::getModel('log/log')->clean();
        $output->writeln('<info>done!</info>');

        return Command::SUCCESS;
    }
}
