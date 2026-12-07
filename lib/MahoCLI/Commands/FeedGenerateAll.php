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
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'feed:generate:all',
    description: 'Generate all enabled feeds',
)]
class FeedGenerateAll extends BaseMahoCommand
{
    #[\Override]
    public function isEnabled(): bool
    {
        return $this->isModuleActive('Maho_FeedManager');
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'Also generate disabled feeds')]
        bool $includeDisabled = false,
    ): int {
        $this->initMaho();

        $collection = Mage::getResourceModel('feedmanager/feed_collection');

        if (!$includeDisabled) {
            $collection->addFieldToFilter('is_enabled', 1);
        }

        if ($collection->getSize() === 0) {
            $output->writeln('<comment>No feeds to generate.</comment>');
            return Command::SUCCESS;
        }

        $output->writeln(sprintf('Generating <info>%d</info> feed(s)...', $collection->getSize()));
        $output->writeln('');

        $totalStartTime = microtime(true);
        $successCount = 0;
        $failureCount = 0;
        $skippedCount = 0;
        /** @var \Maho_FeedManager_Service_Feed $service */
        $service = Mage::getService('feedmanager/feed');

        foreach ($collection as $feed) {
            $output->write(sprintf('  [%d] %s... ', $feed->getId(), $feed->getName()));
            $startTime = microtime(true);

            try {
                $log = $service->generate($feed);

                $duration = round(microtime(true) - $startTime, 2);

                if ($log->getStatus() === Maho_FeedManager_Model_Log::STATUS_COMPLETED) {
                    $output->writeln(sprintf(
                        '<info>done!</info> (%d products, %s, %.2fs)',
                        $log->getProductCount(),
                        $this->humanReadableSize((int) $feed->getLastFileSize()),
                        $duration,
                    ));
                    $successCount++;
                } else {
                    $output->writeln('<error>failed!</error>');
                    $errors = $log->getErrorMessagesArray();
                    if (!empty($errors)) {
                        foreach ($errors as $error) {
                            $output->writeln('      - ' . $error);
                        }
                    }
                    $failureCount++;
                }
            } catch (\Mage_Core_Exception_Conflict $e) {
                $output->writeln('<comment>skipped</comment>');
                $output->writeln('      - ' . $e->getMessage());
                $skippedCount++;
            } catch (\Exception $e) {
                $output->writeln('<error>error!</error>');
                $output->writeln('      - ' . $e->getMessage());
                $failureCount++;
            }
        }

        $totalDuration = round(microtime(true) - $totalStartTime, 2);
        $output->writeln('');

        if ($failureCount === 0 && $skippedCount === 0) {
            $output->writeln(sprintf('<info>All %d feeds generated successfully in %.2fs</info>', $successCount, $totalDuration));
        } else {
            $output->writeln(sprintf(
                '<comment>Completed: %d successful, %d skipped, %d failed (%.2fs)</comment>',
                $successCount,
                $skippedCount,
                $failureCount,
                $totalDuration,
            ));
        }

        return $failureCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
