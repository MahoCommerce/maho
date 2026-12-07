<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Mage;
use Maho_FeedManager_Model_Log;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'feed:generate',
    description: 'Generate a specific feed',
)]
class FeedGenerate extends BaseMahoCommand
{
    #[\Override]
    public function isEnabled(): bool
    {
        return $this->isModuleActive('Maho_FeedManager');
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The ID of the feed to generate', name: 'feed_id')]
        int $feedId,
    ): int {
        $this->initMaho();

        $feed = Mage::getModel('feedmanager/feed')->load($feedId);

        if (!$feed->getId()) {
            $output->writeln('<error>Feed not found with ID: ' . $feedId . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf('Generating feed: <info>%s</info> (ID: %d)', $feed->getName(), $feed->getId()));
        $output->writeln('Platform: ' . ($feed->getPlatform() ?: 'custom') . ', Format: ' . ($feed->getFileFormat() ?: 'xml'));

        $startTime = microtime(true);

        try {
            /** @var \Maho_FeedManager_Service_Feed $service */
            $service = Mage::getService('feedmanager/feed');
            $log = $service->generate($feed);

            $duration = round(microtime(true) - $startTime, 2);

            if ($log->getStatus() === Maho_FeedManager_Model_Log::STATUS_COMPLETED) {
                $output->writeln('');
                $output->writeln(sprintf('<info>Feed generated successfully!</info>'));
                $output->writeln(sprintf('  Products: %d', $log->getProductCount()));
                $output->writeln(sprintf('  File size: %s', $this->humanReadableSize((int) $feed->getLastFileSize())));
                $output->writeln(sprintf('  Duration: %.2fs', $duration));
                if ($log->getUploadStatus()) {
                    $output->writeln(sprintf('  Upload: %s (%s)', $log->getUploadStatus(), $log->getUploadMessage()));
                }

                // Show any warnings
                $errors = $log->getErrorMessagesArray();
                if (!empty($errors)) {
                    $output->writeln('');
                    $output->writeln('<comment>Warnings:</comment>');
                    foreach ($errors as $error) {
                        if (str_contains($error, 'Warning')) {
                            $output->writeln('  - ' . $error);
                        }
                    }
                }

                return Command::SUCCESS;
            }
            $output->writeln('');
            $output->writeln('<error>Feed generation failed!</error>');
            $errors = $log->getErrorMessagesArray();
            if (!empty($errors)) {
                foreach ($errors as $error) {
                    $output->writeln('  - ' . $error);
                }
            }
            return Command::FAILURE;
        } catch (\Exception $e) {
            $output->writeln('');
            $output->writeln('<error>Error: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
    }
}
