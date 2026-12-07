<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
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
    name: 'cache:minify:flush',
    description: 'Flush minified CSS/JS cache',
)]
class CacheMinifyFlush extends BaseMahoCommand
{
    public function __invoke(OutputInterface $output): int
    {
        $this->initMaho();

        /** @var \Mage_Core_Service_Cache $service */
        $service = Mage::getService('core/cache');
        $service->flushMinified();

        $output->writeln('Minified CSS/JS cache flushed successfully!');
        return Command::SUCCESS;
    }
}
