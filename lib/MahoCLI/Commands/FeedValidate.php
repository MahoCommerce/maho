<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Mage;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'feed:validate',
    description: 'Validate an existing feed file without regenerating',
)]
class FeedValidate extends BaseMahoCommand
{
    #[\Override]
    public function isEnabled(): bool
    {
        return $this->isModuleActive('Maho_FeedManager');
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The ID of the feed to validate', name: 'feed_id')]
        int $feedId,
    ): int {
        $this->initMaho();

        $feed = Mage::getModel('feedmanager/feed')->load($feedId);

        if (!$feed->getId()) {
            $output->writeln('<error>Feed not found with ID: ' . $feedId . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf('Validating feed: <info>%s</info> (ID: %d)', $feed->getName(), $feed->getId()));

        $format = $feed->getFileFormat() ?: 'xml';
        $path = $feed->getStoragePath();
        $mount = Mage::helper('feedmanager')->getOutputMount();

        if ($path === null || !$mount->fileExists($path)) {
            $output->writeln('<error>Feed file not found: ' . ($path ?? $feed->getOutputFilename()) . '</error>');
            $output->writeln('<comment>Generate the feed first using: ./maho feed:generate ' . $feedId . '</comment>');
            return Command::FAILURE;
        }

        $output->writeln('File: ' . $path);
        $output->writeln('Size: ' . $this->humanReadableSize($mount->fileSize($path)));
        $output->writeln('');

        // Validate the file
        $validator = new \Maho_FeedManager_Model_Validator();
        $csv = $format === 'csv' ? new \Maho_FeedManager_Model_Writer_Csv()->configureFromFeed($feed) : null;
        $isValid = $validator->validateStoredFile($mount, $path, $format, $csv?->getDelimiter(), $csv?->getEnclosure());

        $errors = $validator->getErrors();
        $warnings = $validator->getWarnings();

        if ($isValid && empty($errors)) {
            $output->writeln('<info>Feed is valid!</info>');

            if (!empty($warnings)) {
                $output->writeln('');
                $output->writeln('<comment>Warnings:</comment>');
                foreach ($warnings as $warning) {
                    $output->writeln('  - ' . $warning);
                }
            }

            return Command::SUCCESS;
        }
        $output->writeln('<error>Feed validation failed!</error>');
        $output->writeln('');
        if (!empty($errors)) {
            $output->writeln('<error>Errors:</error>');
            foreach ($errors as $error) {
                $output->writeln('  - ' . $error);
            }
        }
        if (!empty($warnings)) {
            $output->writeln('');
            $output->writeln('<comment>Warnings:</comment>');
            foreach ($warnings as $warning) {
                $output->writeln('  - ' . $warning);
            }
        }
        return Command::FAILURE;
    }
}
