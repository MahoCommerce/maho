<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

namespace Mage\Tax\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoLabel: 'Tax Rules',
    mahoSection: 'Tax',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'TaxRule',
    description: 'Tax Rule resource',
    operations: [
        new Get(
            uriTemplate: '/tax-rules/{id}',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/read')",
            description: 'Get a tax rule by ID. A rule applies to the products of its product tax classes, for the customers of its customer tax classes. It uses the first of its tax rates that matches the address. The rates of rules with the same priority add up. A rule with a higher priority value is calculated on the price plus the tax of the lower ones, unless calculateSubtotal is true',
        ),
        new GetCollection(
            uriTemplate: '/tax-rules',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/read')",
            description: 'Get the tax rules. Each rule gives tax rates to pairs of a customer tax class and a product tax class',
        ),
        new Post(
            uriTemplate: '/tax-rules',
            processor: TaxRuleProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/write')",
            description: 'Creates a new tax rule',
        ),
        new Patch(
            uriTemplate: '/tax-rules/{id}',
            processor: TaxRuleProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/write')",
            description: 'Change some fields of a tax rule (JSON merge patch): only the fields in the body change, and null resets a field to its default. Each list of IDs in the body replaces the stored list',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/tax-rules/{id}',
            processor: TaxRuleProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/write')",
            description: 'Replace a tax rule: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/tax-rules/{id}',
            processor: TaxRuleProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/delete')",
            description: 'Deletes a tax rule',
        ),
    ],
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get a tax rule by ID. A rule applies to the products of its product tax classes, for the customers of its customer tax classes. It uses the first of its tax rates that matches the address. The rates of rules with the same priority add up. A rule with a higher priority value is calculated on the price plus the tax of the lower ones, unless calculateSubtotal is true',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/read')",
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get the tax rules. Each rule gives tax rates to pairs of a customer tax class and a product tax class',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-rules/read')",
            extraArgs: [
                'search' => ['type' => 'String', 'description' => 'Partial match on the rule code'],
            ],
        ),
    ],
    provider: TaxRuleProvider::class,
    processor: TaxRuleProcessor::class,
)]
class TaxRule extends CrudResource
{
    public const string MODEL = 'tax/calculation_rule';

    public const string PRIMARY_KEY = 'tax_calculation_rule_id';

    /** Admin ACL gate. Mirrors backend Mage_Adminhtml_Tax_RuleController. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Tax_RuleController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    public string $code = '';

    public int $priority = 0;

    public int $position = 0;

    #[ApiProperty(extraProperties: ['modelField' => 'calculate_subtotal'])]
    public bool $calculateSubtotal = false;

    /**
     * Customer tax class IDs linked to this rule. Stored through the rule's
     * resource (the tax_calculation link table), not as a plain column.
     *
     * @var int[]
     */
    #[ApiProperty(extraProperties: [EnumSource::KEY => 'tax/class_source_customer', 'modelField' => 'tax_customer_class'])]
    public array $customerTaxClassIds = [];

    /** @var int[] */
    #[ApiProperty(extraProperties: [EnumSource::KEY => 'tax/class_source_product', 'modelField' => 'tax_product_class'])]
    public array $productTaxClassIds = [];

    /** @var int[] */
    #[ApiProperty(extraProperties: ['modelField' => 'tax_rate'])]
    public array $taxRateIds = [];

    /**
     * Populate the association arrays after model data is mapped.
     *
     * These links live in the tax_calculation table, not on the rule row, so
     * they're read back through the rule model's resource-backed accessors
     * (which delegate to tax/calculation::getDistinct). Done here rather than
     * in the provider so create/update responses are enriched too — the
     * processor's buildResponse() reloads the model and calls fromModel(),
     * which invokes this hook.
     */
    public static function afterLoad(self $dto, object $model): void
    {
        if (!$model->getId()) {
            return;
        }

        // KNOWN N+1: getCustomerTaxClasses/getProductTaxClasses/getRates each run a
        // getDistinct() query, so a collection read costs 3 queries per rule. A true
        // fix means eager-loading the tax_calculation links for every rule id up
        // front, but afterLoad() is a per-model static hook with no batch context —
        // eliminating the N+1 would require threading the collection's id set through
        // the shared CrudProvider iteration, out of scope here. Left as-is for now.

        /** @var \Mage_Tax_Model_Calculation_Rule $model */
        $dto->customerTaxClassIds = $model->getCustomerTaxClasses();
        $dto->productTaxClassIds = $model->getProductTaxClasses();
        $dto->taxRateIds = $model->getRates();
    }
}
