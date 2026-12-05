<?php

/**
 * Queue message that writes an export file. $parameters holds the entity, the file format and
 * the filters of the export form. Handled by Mage_ImportExport_Model_MessageHandler, which sends
 * a link to the file to the inbox of $adminUserId.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ExportFilter from Mage_ImportExport_Model_Export_Entity_Abstract
 */
final readonly class Mage_ImportExport_Model_ExportMessage
{
    public const string QUEUE_NAME = 'importexport';

    /**
     * @param array{entity?: string, file_format?: string, export_filter?: ExportFilter, skip_attr?: list<int>} $parameters the parameters of the export, as Mage_ImportExport_Model_Export::queueExport() takes them
     */
    public function __construct(
        public array $parameters,
        public ?int $adminUserId = null,
    ) {}
}
