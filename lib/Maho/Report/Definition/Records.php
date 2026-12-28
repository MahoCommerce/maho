<?php

/**
 * The rows behind the numbers of a dataset: the fields of each row, and where the admin shows one row.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Report\Definition;

final readonly class Records
{
    /**
     * @param list<string> $fields the field codes of a row, in the order of the columns
     * @param string $idField the field that identifies a row
     * @param string $aclResource the admin ACL resource that may read the rows, such as sales/order
     * @param string $apiPermission the API permission that may read the rows, such as orders
     * @param string|null $route the admin route that shows one row, such as adminhtml/sales_order/view
     * @param string|null $routeParam the parameter of $route that takes the ID, such as order_id
     * @param array<string, string> $routeQuery each query parameter of $route and the field that gives its value. A row
     *                                          gets no link when one of these fields is null.
     * @param string|null $routeAclResource the admin ACL resource that $route needs, when it is not $aclResource
     * @param string|null $routeTitle the title of the link, when the link does not open the row, such as "Redirect"
     */
    public function __construct(
        public array $fields,
        public string $idField,
        public string $aclResource,
        public string $apiPermission,
        public ?string $route = null,
        public ?string $routeParam = null,
        public array $routeQuery = [],
        public ?string $routeAclResource = null,
        public ?string $routeTitle = null,
    ) {}
}
