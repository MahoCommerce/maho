<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Queue;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/** Restore the connection before the worker records the result of a message. */
final class TransactionCleanupMiddleware implements MiddlewareInterface
{
    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $connection = \Mage::getSingleton('core/resource')->getConnection('core_write');
        $entryLevel = $connection->getTransactionLevel();
        try {
            $result = $stack->next()->handle($envelope, $stack);
            if ($connection->getTransactionLevel() > $entryLevel) {
                throw new \RuntimeException('The message handler left a transaction open');
            }
            return $result;
        } finally {
            try {
                while ($connection->getTransactionLevel() > $entryLevel) {
                    $connection->rollBack();
                }
            } catch (\Throwable $e) {
                $connection->closeConnection();
                throw $e;
            }
        }
    }
}
