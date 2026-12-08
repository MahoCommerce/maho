<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Queue;

use Maho\Queue\Stamp\DedupeKeyStamp;
use Maho\Queue\Stamp\QueueNameStamp;
use Maho\Queue\Stamp\TraceContextStamp;
use Maho\Queue\Transport\DbTransport;
use Maho\Queue\Transport\Serializer;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\AddBusNameStampMiddleware;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;

/**
 * Entry point of the Maho message queue: dispatch a message object and a
 * compiled `#[Maho\Config\MessageHandler]` method consumes it asynchronously.
 *
 * ```php
 * \Maho\Queue\QueueManager::dispatch(new My_Module_Model_SomeMessage(...));
 * ```
 *
 * Messages are stored in the queue_message table, so dispatching inside a
 * database transaction participates in it: the message becomes visible only on
 * commit.
 */
final class QueueManager
{
    /** The name this transport is registered under with Messenger. */
    public const string TRANSPORT_DB = 'db';

    public const string XML_PATH_MAX_RETRIES = 'system/queue/max_retries';
    public const string XML_PATH_RETRY_DELAY = 'system/queue/retry_delay';
    public const string XML_PATH_RETRY_MULTIPLIER = 'system/queue/retry_multiplier';
    public const string XML_PATH_RETRY_MAX_DELAY = 'system/queue/retry_max_delay';
    public const string XML_PATH_COMPLETED_RETENTION = 'system/queue/completed_retention';
    public const string XML_PATH_FAILED_RETENTION = 'system/queue/failed_retention';

    private static ?MessageBus $bus = null;
    private static ?DbTransport $dbTransport = null;
    private static ?Serializer $serializer = null;

    /**
     * Dispatch a message for asynchronous handling.
     *
     * @param object               $message      A flat DTO with a compiled `#[Maho\Config\MessageHandler]` handler
     * @param ?int                 $delaySeconds Earliest handling delay
     * @param string               $queue        Logical queue name, consumable in isolation via `queue:work --queue=<name>`
     * @param ?string              $dedupeKey    While a pending or processing message with this key exists, dispatch is a no-op (DB transport)
     * @param list<StampInterface> $stamps       Additional Messenger stamps
     */
    public static function dispatch(
        object $message,
        ?int $delaySeconds = null,
        string $queue = DbTransport::DEFAULT_QUEUE,
        ?string $dedupeKey = null,
        array $stamps = [],
    ): Envelope {
        $stamps[] = new QueueNameStamp($queue);
        if ($delaySeconds !== null && $delaySeconds > 0) {
            $stamps[] = new DelayStamp($delaySeconds * 1000);
        }
        if ($dedupeKey !== null) {
            $stamps[] = new DedupeKeyStamp($dedupeKey);
        }

        // No host is named, so only the trace context travels, never baggage
        $traceCarrier = \Mage::getTracer()?->getTracePropagationHeaders() ?? [];
        if ($traceCarrier !== []) {
            $stamps[] = new TraceContextStamp($traceCarrier);
        }

        return self::bus()->dispatch($message, $stamps);
    }

    public static function bus(): MessageBusInterface
    {
        return self::$bus ??= new MessageBus([
            new AddBusNameStampMiddleware('maho'),
            new SendMessageMiddleware(new SendersLocator(
                ['*' => [self::TRANSPORT_DB]],
                new ServiceLocator([self::TRANSPORT_DB => self::dbTransport()]),
            )),
            new TransactionCleanupMiddleware(),
            new HandleMessageMiddleware(HandlerRegistry::handlersLocator()),
        ]);
    }

    public static function dbTransport(): DbTransport
    {
        return self::$dbTransport ??= new DbTransport(
            self::writeAdapter(),
            self::tableName(),
            self::serializer(),
            (int) \Mage::getStoreConfig(self::XML_PATH_COMPLETED_RETENTION),
        );
    }

    /**
     * The transport a pool's worker consumes from: the shared one unless the
     * pool narrows what it sees, in which case it gets its own instance.
     */
    public static function workerTransport(?Pool $pool = null): DbTransport
    {
        if ($pool === null || $pool->excludedQueues === []) {
            return self::dbTransport();
        }

        return new DbTransport(
            self::writeAdapter(),
            self::tableName(),
            self::serializer(),
            (int) \Mage::getStoreConfig(self::XML_PATH_COMPLETED_RETENTION),
            $pool->excludedQueues,
        );
    }

    public static function serializer(): Serializer
    {
        return self::$serializer ??= new Serializer();
    }

    /**
     * Re-queue a stored message from the admin grid or CLI, flipping the row
     * back to pending with a fresh retry budget. Failed rows and claims old
     * enough to belong to a dead worker are both retryable; nothing else, since
     * a pending row needs no help and a completed one is done. Nothing re-queues
     * an abandoned claim automatically, so this is the only way one comes back.
     *
     * A fresh claim is refused on purpose: re-queueing a row a live worker is
     * still inside runs the handler a second time, the very thing dropping
     * timer-based redelivery was meant to make impossible. The age cut-off is
     * applied in the UPDATE, so a worker that claims the row between the read
     * and the write keeps it.
     *
     * A deduped row is refused while a newer copy of its key is in flight:
     * once an abandoned claim stops suppressing dispatches, the fresh copy
     * supersedes it and retrying the old one would run the job twice. Discard
     * is the way out for that row.
     */
    public static function retryStoredMessage(int $messageId): bool
    {
        $adapter = self::writeAdapter();
        $table = self::tableName();
        $row = $adapter->fetchRow(
            $adapter->select()->from($table, ['status', 'dedupe_key'])->where('message_id = ?', $messageId),
        );
        if ($row === false) {
            return false;
        }

        $where = ['message_id = ?' => $messageId];
        if ($row['status'] === DbTransport::STATUS_PROCESSING) {
            $where['status = ?'] = DbTransport::STATUS_PROCESSING;
            $where['claimed_at < ?'] = DbTransport::abandonedBefore();
        } elseif ($row['status'] === DbTransport::STATUS_FAILED) {
            $where['status = ?'] = DbTransport::STATUS_FAILED;
        } else {
            return false;
        }

        if ($row['dedupe_key'] !== null
            && self::dbTransport()->inFlightRowExists((string) $row['dedupe_key'], $messageId)
        ) {
            return false;
        }

        $now = \Mage_Core_Model_Locale::nowUtc();

        return $adapter->update($table, [
            'status' => DbTransport::STATUS_PENDING,
            'retries' => 0,
            'available_at' => $now,
            'claimed_at' => null,
            'claim_token' => null,
            'processed_at' => null,
            'updated_at' => $now,
        ], $where) === 1;
    }

    /**
     * Delete a stored message. A processing row is deleted only when its claim is abandoned: a live worker
     * still runs its handler, so the delete would not stop the job. The age cut-off is in the DELETE, so a
     * worker that claims the row between the read and the write keeps it.
     */
    public static function discardStoredMessage(int $messageId): bool
    {
        $adapter = self::writeAdapter();
        return $adapter->delete(self::tableName(), [
            'message_id = ?' => $messageId,
            '(' . $adapter->quoteInto('status <> ?', DbTransport::STATUS_PROCESSING)
                . ' OR ' . $adapter->quoteInto('claimed_at < ?', DbTransport::abandonedBefore()) . ')',
        ]) > 0;
    }

    public static function tableName(): string
    {
        return \Mage::getSingleton('core/resource')->getTableName('queue/message');
    }

    /**
     * Drop all memoised services, e.g. between tests or after a config change.
     */
    public static function reset(): void
    {
        self::$bus = null;
        self::$dbTransport = null;
        self::$serializer = null;
        HandlerRegistry::reset();
        PoolRegistry::reset();
    }

    private static function writeAdapter(): \Maho\Db\Adapter\AdapterInterface
    {
        return \Mage::getSingleton('core/resource')->getConnection('core_write');
    }
}
