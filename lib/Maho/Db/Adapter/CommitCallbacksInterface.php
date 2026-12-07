<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db\Adapter;

interface CommitCallbacksInterface
{
    /** Run $callback after the outer transaction commits, or now when no transaction is open. */
    public function addCommitCallback(callable $callback): void;
}
