<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The customer exports never write the tokens and secrets of an account: the password reset token, the
 * confirmation key and the 2FA secret. They still write the password hash, which moves an account to another store.
 */
const CUSTOMER_EXPORT_TOKEN_CODES = ['rp_token', 'rp_token_created_at', 'rp_customer_id', 'confirmation', 'twofa_secret'];

/**
 * @return list<string>
 */
function customerExportAttributeCodes(Mage_Eav_Model_Resource_Entity_Attribute_Collection $collection): array
{
    $codes = [];
    foreach ($collection as $attribute) {
        $codes[] = (string) $attribute->getAttributeCode();
    }
    return $codes;
}

it('writes the columns that the customer import accepts, with the password hash', function () {
    $export = Mage::getModel('importexport/export_entity_customer');

    $codes = new ReflectionMethod($export, '_getExportAttrCodes')->invoke($export);

    expect($codes)->toContain('email', 'firstname', 'lastname', 'password_hash')
        ->and(array_intersect($codes, CUSTOMER_EXPORT_TOKEN_CODES))->toBe([]);
});

it('offers no token as an export filter', function () {
    $export = Mage::getModel('importexport/export_entity_customer');

    $codes = customerExportAttributeCodes($export->filterAttributeCollection($export->getAttributeCollection()));

    expect($codes)->toContain('email', 'password_hash')
        ->and(array_intersect($codes, CUSTOMER_EXPORT_TOKEN_CODES))->toBe([]);
});

it('removes the tokens by code when somebody changed the flags of their attributes', function () {
    $export = Mage::getModel('importexport/export_entity_customer');
    $all = Mage::getResourceModel('customer/attribute_collection');
    expect(array_intersect(customerExportAttributeCodes($all), CUSTOMER_EXPORT_TOKEN_CODES))->not->toBe([]);

    $codes = customerExportAttributeCodes($export->filterAttributeCollection(Mage::getResourceModel('customer/attribute_collection')));

    expect($codes)->toContain('email', 'password_hash')
        ->and(array_intersect($codes, CUSTOMER_EXPORT_TOKEN_CODES))->toBe([]);
});

it('skips the tokens in the Dataflow customer export and keeps the password hash', function () {
    $parser = Mage::getModel('customer/convert_parser_customer');

    $skipped = new ReflectionMethod($parser, '_getUnparseSkippedFields')->invoke($parser);

    expect($skipped)->toContain(...CUSTOMER_EXPORT_TOKEN_CODES)
        ->and($skipped)->toContain('entity_id')
        ->and($skipped)->not->toContain('password_hash')
        ->and($skipped)->not->toContain('email')
        ->and($skipped)->not->toContain('firstname');
});
