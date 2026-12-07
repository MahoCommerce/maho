<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Queue;

use Maho\Db\TransactionCleanup;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/** Restore the connection before the worker records the result of a message. */
final class TransactionCleanupMiddleware implements MiddlewareInterface
{
    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $resource = \Mage::getSingleton('core/resource');
        TransactionCleanup::assertIdle($resource);
        $handlerError = null;
        try {
            $result = $stack->next()->handle($envelope, $stack);
            if (TransactionCleanup::hasOpenTransactions($resource)) {
                throw new \RuntimeException('The message handler left a transaction open');
            }
            return $result;
        } catch (\Throwable $e) {
            $handlerError = $e;
            throw $e;
        } finally {
            try {
                TransactionCleanup::rollBackOpenTransactions($resource);
            } catch (\Throwable $e) {
                if ($handlerError === null) {
                    throw $e;
                }
                // The cleanup error was logged by TransactionCleanup. Preserve the handler's classification.
            }
        }
    }
}
