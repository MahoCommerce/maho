<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 attributes, attribute sets and group labels of every entity type (#1773).
 *
 * @group write
 */

const ETYPE_ATTRIBUTES = '/api/rest/v2/attributes';
const ETYPE_SETS = '/api/rest/v2/attribute-sets';

afterAll(function (): void {
    foreach (etypeIds('set') as $id) {
        $set = Mage::getModel('eav/entity_attribute_set')->load($id);
        if ($set->getId()) {
            $set->delete();
        }
    }
    foreach (etypeIds('attribute') as $id) {
        try {
            Mage::getService('eav/attribute')->getManagedById($id)->delete();
        } catch (Mage_Core_Exception_NoSuchEntity) {
            // The test deleted it
        }
    }
    cleanupTestData();
});

function &etypeIds(string $kind): array
{
    static $ids = ['set' => [], 'attribute' => []];
    return $ids[$kind];
}

function etypeCreate(string $entityType, array $fields = [], ?string $token = null): array
{
    $response = apiPost(ETYPE_ATTRIBUTES, $fields + [
        'entityType' => $entityType,
        'attributeCode' => 'pest_' . strtolower(substr(uniqid(), -8)),
        'frontendLabel' => 'Pest attribute',
    ], $token ?? adminToken());
    if (isset($response['json']['id'])) {
        etypeIds('attribute')[] = (int) $response['json']['id'];
    }
    return $response;
}

function etypeCreateSet(string $entityType, ?string $token = null): array
{
    $response = apiPost(ETYPE_SETS, ['entityType' => $entityType, 'name' => 'Pest set ' . uniqid()], $token ?? adminToken());
    if (isset($response['json']['id'])) {
        etypeIds('set')[] = (int) $response['json']['id'];
    }
    return $response;
}

function etypeFields(array $response): array
{
    return array_values(array_unique(array_column($response['json']['details']['errors'] ?? [], 'field')));
}

function etypeGroup(array $response, string $name): array
{
    return array_column($response['json']['groups'] ?? [], null, 'name')[$name] ?? [];
}

function etypeStoreId(): int
{
    return (int) Mage::app()->getDefaultStoreView()->getId();
}

function etypeDefaultSetId(string $entityType): int
{
    return (int) Mage::getSingleton('eav/config')->getEntityType($entityType)->getDefaultAttributeSetId();
}

dataset('managed entity types', ['catalog_product', 'catalog_category', 'customer', 'customer_address', 'cms_page', 'blog_post', 'blog_category']);
dataset('entity types with many sets', ['catalog_product', 'catalog_category', 'customer', 'customer_address', 'blog_post', 'blog_category']);

describe('Attributes of every entity type', function (): void {

    it('creates, reads, lists, changes and deletes an attribute', function (string $entityType): void {
        $token = serviceToken(["attributes/{$entityType}.read", "attributes/{$entityType}.write", "attributes/{$entityType}.delete"]);
        $create = etypeCreate($entityType, ['frontendInput' => 'select', 'storeLabels' => [etypeStoreId() => 'Etichetta']], $token);
        expect($create['status'])->toBe(201)
            ->and($create['json']['entityType'])->toBe($entityType)
            ->and($create['json']['isUserDefined'])->toBeTrue()
            ->and($create['json']['storeLabels'])->toBe([etypeStoreId() => 'Etichetta']);
        $path = ETYPE_ATTRIBUTES . '/' . (int) $create['json']['id'];

        $option = apiPost("{$path}/options", ['label' => 'Red', 'isDefault' => true], $token);
        expect($option['status'])->toBe(201)
            ->and($option['json']['options'][0]['value'])->toBeInt()
            ->and($option['json']['defaultValue'])->toBe($option['json']['options'][0]['value']);

        // null removes one label, and the fields outside the body do not change
        $patch = apiPatch($path, ['isRequired' => true, 'storeLabels' => [etypeStoreId() => null]], $token);
        expect($patch['status'])->toBe(200)
            ->and($patch['json']['isRequired'])->toBeTrue()
            ->and($patch['json']['frontendLabel'])->toBe('Pest attribute')
            ->and($patch['json'])->not->toHaveKey('storeLabels');

        // A client can send back what it read, and a list entry has the fields of the item
        expect(apiPatch($path, $patch['json'], $token)['status'])->toBe(200);
        $readOnly = apiPatch($path, ['backendType' => 'datetime', 'options' => [], 'isRequired' => false], $token);
        expect($readOnly['status'])->toBe(400)
            ->and(etypeFields($readOnly))->toBe(['backendType', 'options'])
            ->and(etypeFields(apiPatch($path, ['backendType' => true, 'options' => true], $token)))->toBe(['backendType', 'options'])
            ->and(apiPatch($path, ['options' => array_map(array_reverse(...), $patch['json']['options'])], $token)['status'])->toBe(200);
        $list = apiGet(ETYPE_ATTRIBUTES . "?entityType={$entityType}&code={$create['json']['attributeCode']}", $token);
        expect(getItems($list))->toHaveCount(1)
            ->and(getItems(apiGet(ETYPE_ATTRIBUTES . "?entityType={$entityType}&search={$create['json']['attributeCode']}", $token))[0])
            ->toEqual(array_diff_key(apiGet($path, $token)['json'], ['@context' => true]));

        expect(apiDelete($path, $token)['status'])->toBe(204)
            ->and(apiGet($path, $token)['status'])->toBe(404);
    })->with('managed entity types');

    it('refuses a setting of another entity type and names it', function (string $entityType, string $field, mixed $value): void {
        $response = etypeCreate($entityType, [$field => $value]);
        expect($response['status'])->toBe(422)
            ->and(etypeFields($response))->toBe([$field]);
    })->with([
        ['customer', 'isSearchable', true],
        ['customer', 'multilineCount', 2],
        ['customer', 'scope', 'store'],
        ['cms_page', 'isWysiwygEnabled', true],
        ['catalog_category', 'usedInForms', ['adminhtml_customer']],
        ['catalog_product', 'dependsOn', ['status' => ['1']]],
    ]);

    it('needs an entity type that the admin manages', function (): void {
        expect(apiGet(ETYPE_SETS, adminToken())['status'])->toBe(400);
        foreach ([ETYPE_ATTRIBUTES, ETYPE_SETS] as $path) {
            $missing = apiPost($path, [], adminToken());
            expect($missing['status'])->toBe(422)
                ->and(etypeFields($missing))->toBe(['entityType']);
        }
        $create = etypeCreate('customer');
        $change = apiPatch(ETYPE_ATTRIBUTES . '/' . (int) $create['json']['id'], ['entityType' => 'cms_page'], adminToken());
        expect($change['status'])->toBe(422)
            ->and(etypeFields($change))->toBe(['entityType']);
    });

    it('hides the system attributes of every entity type except products', function (): void {
        $customerId = (int) Mage::getSingleton('eav/config')->getAttribute('customer', 'firstname')->getId();
        $productId = (int) Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'name')->getId();
        expect(apiGet(ETYPE_ATTRIBUTES . "/{$customerId}", adminToken())['status'])->toBe(404)
            ->and(apiPatch(ETYPE_ATTRIBUTES . "/{$customerId}", ['note' => 'x'], adminToken())['status'])->toBe(404)
            ->and(apiGet(ETYPE_ATTRIBUTES . "/{$productId}", adminToken())['json']['isUserDefined'])->toBeFalse();
    });

    it('keeps the default date of an attribute when another field changes', function (): void {
        $create = etypeCreate('blog_post', ['frontendInput' => 'date', 'defaultValue' => '2026-12-24']);
        expect($create['json']['defaultValue'])->toBe('2026-12-24');
        $patch = apiPatch(ETYPE_ATTRIBUTES . '/' . (int) $create['json']['id'], ['note' => 'Pest'], adminToken());
        expect($patch['status'])->toBe(200)
            ->and($patch['json']['defaultValue'])->toBe('2026-12-24');
    });
});

describe('Settings of customer attributes', function (): void {

    it('saves the forms, the website modes and the input rules, and changes one of them', function (): void {
        $websiteId = Mage::app()->getDefaultStoreView()->getWebsiteId();
        $create = etypeCreate('customer', [
            'isVisible' => false,
            'usedInForms' => ['customer_account_create'],
            'websiteModes' => [$websiteId => 'required'],
            'inputFilter' => 'striptags',
            'validateRules' => ['min_text_length' => 2, 'max_text_length' => 9],
        ]);
        expect($create['status'])->toBe(201)
            ->and($create['json']['isVisible'])->toBeFalse()
            ->and($create['json']['usedInForms'])->toBe(['customer_account_create'])
            ->and($create['json']['websiteModes'])->toBe([$websiteId => 'required']);
        $path = ETYPE_ATTRIBUTES . '/' . (int) $create['json']['id'];

        $rules = apiPatch($path, ['validateRules' => ['min_text_length' => null]], adminToken());
        expect($rules['json']['validateRules'])->toBe(['max_text_length' => 9])
            ->and($rules['json']['websiteModes'])->toBe([$websiteId => 'required'])
            ->and($rules['json']['usedInForms'])->toBe(['customer_account_create']);

        expect(apiPatch($path, ['websiteModes' => [$websiteId => null]], adminToken())['json'])->not->toHaveKey('websiteModes');
    });

    it('returns the store labels and the website modes with their IDs in GraphQL', function (): void {
        $websiteId = Mage::app()->getDefaultStoreView()->getWebsiteId();
        $create = etypeCreate('customer', [
            'storeLabels' => [etypeStoreId() => 'Etichetta'],
            'websiteModes' => [$websiteId => 'required'],
        ]);
        expect($create['status'])->toBe(201);

        $response = gqlQuery(
            'query ($code: String!) { attributes(entityType: "customer", code: $code) { edges { node { storeLabels websiteModes } } } }',
            ['code' => $create['json']['attributeCode']],
            adminToken(),
        );
        expect($response['json'])->not->toHaveKey('errors')
            ->and($response['json']['data']['attributes']['edges'][0]['node'])->toBe([
                'storeLabels' => [etypeStoreId() => 'Etichetta'],
                'websiteModes' => [$websiteId => 'required'],
            ]);
    });

    it('gives a new attribute the form of the admin, as the admin page does', function (): void {
        expect(etypeCreate('customer')['json']['usedInForms'])->toBe(['adminhtml_customer'])
            ->and(etypeCreate('customer_address')['json']['usedInForms'])->toBe(['adminhtml_customer_address']);
    });

    it('names every wrong setting in one answer', function (): void {
        $response = etypeCreate('customer', [
            'usedInForms' => ['no_such_form'],
            'websiteModes' => [999999 => 'required'],
            'inputFilter' => 'rot13',
            'validateRules' => ['min_text_length' => 9, 'max_text_length' => 2],
            'sortOrder' => -1,
        ]);
        expect($response['status'])->toBe(422)
            ->and(etypeFields($response))->toEqualCanonicalizing(['usedInForms', 'websiteModes', 'inputFilter', 'validateRules', 'sortOrder']);
    });
});

describe('Attribute sets of every entity type', function (): void {

    it('creates and renames a set, and changes and deletes a group with its labels', function (string $entityType): void {
        $token = serviceToken(["attribute-sets/{$entityType}.read", "attribute-sets/{$entityType}.write", "attribute-sets/{$entityType}.delete"]);
        $storeId = etypeStoreId();
        $create = etypeCreateSet($entityType, $token);
        expect($create['status'])->toBe(201)
            ->and($create['json']['entityType'])->toBe($entityType);
        $path = ETYPE_SETS . '/' . (int) $create['json']['id'];
        expect(array_column(getItems(apiGet(ETYPE_SETS . "?entityType={$entityType}&itemsPerPage=100", $token)), 'id'))->toContain($create['json']['id']);

        $added = apiPost("{$path}/groups", ['name' => 'Pest group', 'labels' => [$storeId => 'Gruppo']], $token);
        $group = etypeGroup($added, 'Pest group');
        expect($added['status'])->toBe(201)
            ->and($group['labels'])->toBe([$storeId => 'Gruppo']);
        $groupPath = "{$path}/groups/{$group['id']}";

        // The labels stay when the body does not have them, and null removes one
        $renamed = apiPatch($groupPath, ['name' => 'Pest renamed'], $token);
        expect(etypeGroup($renamed, 'Pest renamed')['labels'])->toBe([$storeId => 'Gruppo'])
            ->and(etypeGroup($renamed, 'Pest renamed')['sortOrder'])->toBe($group['sortOrder']);
        $cleared = apiPatch($groupPath, ['labels' => [$storeId => null]], $token);
        expect($cleared['status'])->toBe(200)
            ->and($cleared['raw'])->toContain('"labels":{}');

        $wrong = apiPatch($groupPath, ['labels' => [999999 => 'x', $storeId => str_repeat('x', 256)]], $token);
        expect($wrong['status'])->toBe(422)
            ->and(etypeFields($wrong))->toBe(['labels']);

        $attribute = etypeCreate($entityType);
        $assign = apiPost("{$path}/attributes", ['attributeId' => $attribute['json']['id'], 'groupId' => $group['id']], $token);
        expect($assign['json']['attributeCodes'])->toContain($attribute['json']['attributeCode']);

        // The attribute leaves the set with its group
        expect(apiDelete($groupPath, $token)['status'])->toBe(204)
            ->and(apiDelete($groupPath, $token)['status'])->toBe(404)
            ->and(apiGet($path, $token)['json']['attributeCodes'])->not->toContain($attribute['json']['attributeCode']);

        $name = 'Pest renamed ' . uniqid();
        expect(apiPatch($path, ['name' => $name], $token)['json']['attributeSetName'])->toBe($name)
            ->and(apiDelete($path, $token)['status'])->toBe(204)
            ->and(apiGet($path, $token)['status'])->toBe(404);
    })->with('entity types with many sets');

    it('refuses to delete a group with a system attribute, and a group of another set', function (): void {
        $set = etypeCreateSet('customer');
        $other = etypeCreateSet('customer');
        $path = ETYPE_SETS . '/' . (int) $set['json']['id'];
        $hasSystem = array_values(array_filter($set['json']['groups'], static fn(array $group): bool => in_array('firstname', array_column($group['attributes'], 'code'), true)));

        expect(apiDelete("{$path}/groups/{$hasSystem[0]['id']}", adminToken())['status'])->toBe(409)
            ->and(apiDelete("{$path}/groups/{$other['json']['groups'][0]['id']}", adminToken())['status'])->toBe(404)
            ->and(apiPatch("{$path}/groups/{$other['json']['groups'][0]['id']}", ['name' => 'x'], adminToken())['status'])->toBe(404);
    });

    it('keeps the one set of the CMS pages', function (): void {
        expect(etypeCreateSet('cms_page')['status'])->toBe(409)
            ->and(apiDelete(ETYPE_SETS . '/' . etypeDefaultSetId('cms_page'), adminToken())['status'])->toBe(409);

        $path = ETYPE_SETS . '/' . etypeDefaultSetId('cms_page') . '/groups';
        $group = etypeGroup(apiPost($path, ['name' => 'Pest CMS group'], adminToken()), 'Pest CMS group');
        expect(apiDelete("{$path}/{$group['id']}", adminToken())['status'])->toBe(204);
    });
});

describe('Permissions of each entity type', function (): void {

    it('gives a service token only the entity types of its permissions', function (): void {
        $customer = etypeCreate('customer');
        $customerPath = ETYPE_ATTRIBUTES . '/' . (int) $customer['json']['id'];
        $token = serviceToken([
            'attributes/catalog_category.read', 'attributes/catalog_category.write', 'attributes/catalog_category.delete',
            'attribute-sets/catalog_category.read', 'attribute-sets/catalog_category.write', 'attribute-sets/catalog_category.delete',
        ]);

        expect(apiGet(ETYPE_ATTRIBUTES . '?entityType=catalog_category', $token)['status'])->toBe(200)
            ->and(apiGet(ETYPE_SETS . '?entityType=catalog_category', $token)['status'])->toBe(200);
        foreach ([
            apiGet(ETYPE_ATTRIBUTES . '?entityType=customer', $token),
            apiGet($customerPath, $token),
            etypeCreate('customer', [], $token),
            apiPatch($customerPath, ['note' => 'x'], $token),
            apiPost("{$customerPath}/options", ['label' => 'x'], $token),
            apiDelete($customerPath, $token),
            apiGet(ETYPE_SETS . '?entityType=customer', $token),
            apiGet(ETYPE_SETS . '/' . etypeDefaultSetId('customer'), $token),
            etypeCreateSet('customer', $token),
            apiPatch(ETYPE_SETS . '/' . etypeDefaultSetId('customer'), ['name' => 'x'], $token),
            apiPost(ETYPE_SETS . '/' . etypeDefaultSetId('customer') . '/groups', ['name' => 'x'], $token),
            apiDelete(ETYPE_SETS . '/' . etypeDefaultSetId('customer'), $token),
        ] as $response) {
            expect($response['status'])->toBe(403);
        }
        expect(apiGet($customerPath, serviceToken(['attributes/all']))['status'])->toBe(200);
    });

    it('lets a token with a store restriction read, but not write', function (): void {
        $path = ETYPE_ATTRIBUTES . '/' . (int) etypeCreate('customer')['json']['id'];
        $token = serviceToken(['attributes/all', 'attribute-sets/all'], [1]);

        expect(apiGet($path, $token)['status'])->toBe(200)
            ->and(apiPatch($path, ['note' => 'x'], $token)['status'])->toBe(403)
            ->and(etypeCreateSet('customer', $token)['status'])->toBe(403);
    });

    it('separates the read, the write and the delete of one entity type', function (): void {
        $path = ETYPE_ATTRIBUTES . '/' . (int) etypeCreate('customer')['json']['id'];
        // Each token has a write or a delete of another entity type, so the security expression lets it through
        $read = serviceToken(['attributes/customer.read', 'attributes/cms_page.write', 'attributes/cms_page.delete']);
        $write = serviceToken(['attributes/customer.write', 'attributes/cms_page.read', 'attributes/cms_page.delete']);

        expect(apiGet($path, $read)['status'])->toBe(200)
            ->and(apiPatch($path, ['note' => 'x'], $read)['status'])->toBe(403)
            ->and(apiGet($path, $write)['status'])->toBe(403)
            ->and(apiPatch($path, ['note' => 'x'], $write)['status'])->toBe(200)
            ->and(apiDelete($path, $write)['status'])->toBe(403);
    });

    it('checks the admin page of the entity type for an admin token', function (): void {
        $products = adminTokenWithAcl(['admin/catalog/attributes/sets'], 'pest_etype_sets');
        $customers = adminTokenWithAcl(['admin/system/attributes/customer'], 'pest_etype_customer');

        expect(apiGet(ETYPE_SETS . '?entityType=catalog_product', $products)['status'])->toBe(200)
            ->and(apiGet(ETYPE_SETS . '?entityType=customer', $products)['status'])->toBe(403)
            ->and(apiGet(ETYPE_ATTRIBUTES . '?entityType=catalog_product', $products)['status'])->toBe(403)
            ->and(apiGet(ETYPE_SETS . '?entityType=customer', $customers)['status'])->toBe(200)
            ->and(apiGet(ETYPE_ATTRIBUTES . '?entityType=customer', $customers)['status'])->toBe(200)
            ->and(apiGet(ETYPE_SETS . '?entityType=catalog_product', $customers)['status'])->toBe(403)
            ->and(apiGet(ETYPE_ATTRIBUTES . '?entityType=customer_address', $customers)['status'])->toBe(403);
    });
});
