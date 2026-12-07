<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db\Adapter;

interface CommitCallbacksInterface
{
    public function addCommitCallback(callable $callback): void;

    /** @return list<callable> Callbacks of committed transactions, removed from the adapter. */
    public function takeCommittedCallbacks(): array;
}
