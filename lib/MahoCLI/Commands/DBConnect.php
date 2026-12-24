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

#[AsCommand(
    name: 'db:connect',
    description: 'Opens the database command-line interface using credentials from your local.xml file',
)]
class DBConnect extends BaseMahoCommand
{
    use DatabaseCliTrait;

    public function __invoke(): int
    {
        $this->initMaho();

        $connConfig = Mage::getConfig()->getNode('global/resources/default_setup/connection');

        $engine = $this->getEngine($connConfig);

        return match ($engine) {
            'mysql' => $this->connectMysql($connConfig),
            'pgsql' => $this->connectPgsql($connConfig),
            'sqlite' => $this->connectSqlite($connConfig),
            default => $this->handleUnsupportedEngine($engine),
        };
    }

    private function connectMysql(\Maho\Simplexml\Element|false $connConfig): int
    {
        return $this->runInteractiveCommand($this->mysqlClientCommand($connConfig));
    }

    private function connectPgsql(\Maho\Simplexml\Element|false $connConfig): int
    {
        return $this->runInteractiveCommand($this->pgsqlClientCommand($connConfig));
    }

    private function connectSqlite(\Maho\Simplexml\Element|false $connConfig): int
    {
        $dbPath = BP . DS . 'var' . DS . 'db' . DS . (string) $connConfig->dbname;

        $command = sprintf(
            'sqlite3 %s',
            escapeshellarg($dbPath),
        );

        return $this->runInteractiveCommand($command);
    }

    private function handleUnsupportedEngine(string $engine): int
    {
        fwrite(STDERR, "Unsupported database engine: {$engine}\n");
        return Command::FAILURE;
    }
}
