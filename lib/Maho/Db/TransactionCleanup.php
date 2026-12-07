<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db;

use Maho\Db\Adapter\AdapterInterface;

final class TransactionCleanup
{
    public static function assertIdle(\Mage_Core_Model_Resource $resource): void
    {
        if (self::hasOpenTransactions($resource)) {
            throw new \LogicException('A job must start outside a database transaction');
        }
    }

    public static function hasOpenTransactions(\Mage_Core_Model_Resource $resource): bool
    {
        return array_any(self::connections($resource), static fn(AdapterInterface $adapter): bool => $adapter->getTransactionLevel() > 0);
    }

    public static function rollBackOpenTransactions(\Mage_Core_Model_Resource $resource): void
    {
        $error = null;
        foreach (self::connections($resource) as $adapter) {
            try {
                self::rollBack($adapter);
            } catch (\Throwable $e) {
                $error ??= $e;
                self::logFailure($e);
            }
        }
        if ($error !== null) {
            throw $error;
        }
    }

    /** @return array<int, AdapterInterface> */
    private static function connections(\Mage_Core_Model_Resource $resource): array
    {
        $connections = [];
        $resources = [$resource];
        $current = \Mage::registry('_singleton/core/resource');
        if ($current instanceof \Mage_Core_Model_Resource && $current !== $resource) {
            $resources[] = $current;
        }
        foreach ($resources as $instance) {
            foreach ((array) $instance->getConnections() as $adapter) {
                if ($adapter instanceof AdapterInterface) {
                    $connections[spl_object_id($adapter)] = $adapter;
                }
            }
        }
        return $connections;
    }

    private static function rollBack(AdapterInterface $adapter): void
    {
        try {
            while (($level = $adapter->getTransactionLevel()) > 0) {
                $adapter->rollBack();
                if ($adapter->getTransactionLevel() >= $level) {
                    throw new \RuntimeException('Rollback did not reduce the transaction level');
                }
            }
        } catch (\Throwable $e) {
            try {
                $adapter->closeConnection();
            } catch (\Throwable $closeError) {
                self::logFailure($closeError);
            }
            throw $e;
        }
    }

    private static function logFailure(\Throwable $error): void
    {
        try {
            \Mage::logException($error);
        } catch (\Throwable) {
            // Logging must not prevent cleanup of the other connections.
        }
    }
}
