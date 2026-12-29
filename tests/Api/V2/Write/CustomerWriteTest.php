<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Customer Write Tests
 *
 * Covers the extended customer/address DTO fields (name parts, gender, dob,
 * taxvat, groupId, isActive, websiteId, vatId) and the admin-only gating:
 * admin/service tokens may write the restricted fields, a customer's own
 * token via /customers/me may not.
 *
 * @group write
 */

const CUSTOMER_WRITE_EMAIL_PREFIX = 'pest-customer-write-';

function createTestCustomer(array $extra = []): array
{
    $email = CUSTOMER_WRITE_EMAIL_PREFIX . uniqid() . '@example.test';
    $response = apiPost('/api/rest/v2/customers', array_merge([
        'email' => $email,
        'password' => 'PestWrite1234!',
        'firstname' => 'Pest',
        'lastname' => 'Writer',
    ], $extra), adminToken());

    return [$response, $email];
}

afterAll(function (): void {
    try {
        \Mage::app();
        $write = \Mage::getSingleton('core/resource')->getConnection('core_write');
        // Addresses cascade via the customer_address_entity.parent_id FK
        $write->query(
            'DELETE FROM customer_entity WHERE email LIKE ?',
            [CUSTOMER_WRITE_EMAIL_PREFIX . '%'],
        );
    } catch (\Throwable) {
        // DB not available; nothing to clean
    }
});

describe('POST /api/rest/v2/customers (extended fields)', function (): void {

    it('lets an admin create a customer with dob, taxvat, gender and prefix, and read them back', function (): void {
        [$create, $email] = createTestCustomer([
            'prefix' => 'Dr.',
            'middlename' => 'Q.',
            'suffix' => 'Jr.',
            'gender' => 1,
            'dob' => '1990-04-15',
            'taxvat' => 'IT12345678901',
            'groupId' => 2,
        ]);

        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        expect($id)->toBeGreaterThan(0);

        $read = apiGet("/api/rest/v2/customers/{$id}", adminToken());
        expect($read['status'])->toBe(200);
        $customer = $read['json'];
        expect($customer['email'])->toBe($email);
        expect($customer['prefix'])->toBe('Dr.');
        expect($customer['middlename'])->toBe('Q.');
        expect($customer['suffix'])->toBe('Jr.');
        expect($customer['gender'])->toBe(1);
        expect($customer['dob'])->toBe('1990-04-15');
        expect($customer['taxvat'])->toBe('IT12345678901');
        expect($customer['groupId'])->toBe(2);
        expect($customer['isActive'])->toBeTrue();
        expect($customer['websiteId'])->toBeInt();
        expect($customer['storeId'])->toBeInt();
        expect($customer['isConfirmed'])->toBeTrue();
        expect($customer)->not->toHaveKey('confirmation');
    });

    it('ignores admin-only fields on anonymous registration', function (): void {
        $email = CUSTOMER_WRITE_EMAIL_PREFIX . uniqid() . '@example.test';
        $response = apiPost('/api/rest/v2/customers', [
            'email' => $email,
            'password' => 'PestWrite1234!',
            'firstname' => 'Anon',
            'lastname' => 'User',
            'groupId' => 2,
            'taxvat' => 'IT12345678901',
        ]);

        // The admin-only properties carry a securityPostDenormalize gate, so an
        // unprivileged caller's values are reset before the processor sees them:
        // registration succeeds, on the default group, with no tax id.
        expect($response['status'])->toBeSuccessful();

        $read = apiGet('/api/rest/v2/customers/' . (int) $response['json']['id'], adminToken());
        expect($read['json']['groupId'])->toBe(1)
            ->and($read['json']['taxvat'] ?? null)->toBeNull();
    });

    it('rejects a non-existent groupId', function (): void {
        [$response] = createTestCustomer(['groupId' => 999999]);

        expect($response['status'])->toBe(422);
    });

    it('rejects a non-existent websiteId', function (): void {
        [$response] = createTestCustomer(['websiteId' => 999999]);

        expect($response['status'])->toBe(422);
    });

    it('rejects an invalid dob', function (): void {
        [$response] = createTestCustomer(['dob' => 'not-a-date']);

        expect($response['status'])->toBe(422);
    });

    it('rejects a dob that is not a Y-m-d calendar date', function (): void {
        // '1990' would be read as a unix timestamp, 'tomorrow' as a relative date
        foreach (['1990', '0', 'tomorrow', '15/04/1990', '1990-13-45'] as $dob) {
            [$response] = createTestCustomer(['dob' => $dob]);
            expect($response['status'])->toBe(422, "dob '{$dob}' should be rejected");
        }
    });

    it('rejects a dob in the future', function (): void {
        [$response] = createTestCustomer(['dob' => date('Y-m-d', strtotime('+1 day'))]);

        expect($response['status'])->toBe(422);
    });

    it('rejects a gender that is not an option of the gender attribute', function (): void {
        [$response] = createTestCustomer(['gender' => 999]);

        expect($response['status'])->toBe(422);
    });

});

describe('PUT /api/rest/v2/customers/{id}', function (): void {

    it('lets an admin change groupId and isActive', function (): void {
        [$create] = createTestCustomer();
        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];

        $update = apiPatch("/api/rest/v2/customers/{$id}", [
            'groupId' => 3,
            'isActive' => false,
            'disableAutoGroupChange' => true,
        ], adminToken());

        expect($update['status'])->toBeSuccessful();
        expect($update['json']['groupId'])->toBe(3);
        expect($update['json']['isActive'])->toBeFalse();
        expect($update['json']['disableAutoGroupChange'])->toBeTrue();

        $read = apiGet("/api/rest/v2/customers/{$id}", adminToken());
        expect($read['json']['groupId'])->toBe(3);
        expect($read['json']['isActive'])->toBeFalse();
    });

    it('rejects changing websiteId after creation', function (): void {
        [$create] = createTestCustomer();
        $id = (int) $create['json']['id'];
        $currentWebsiteId = (int) $create['json']['websiteId'];

        $update = apiPatch("/api/rest/v2/customers/{$id}", [
            'websiteId' => $currentWebsiteId + 1,
        ], adminToken());

        expect($update['status'])->toBe(422);
    });

    it('denies the admin update endpoint to a service token without customers/write', function (): void {
        [$create] = createTestCustomer();
        $id = (int) $create['json']['id'];

        $update = apiPatch("/api/rest/v2/customers/{$id}", [
            'groupId' => 3,
        ], serviceToken(['customers/read']));

        expect($update['status'])->toBeForbidden();

        $read = apiGet("/api/rest/v2/customers/{$id}", adminToken());
        expect($read['json']['groupId'])->not->toBe(3);
    });

    it('denies the admin update endpoint to a customer token', function (): void {
        [$create] = createTestCustomer();
        $id = (int) $create['json']['id'];

        $update = apiPatch("/api/rest/v2/customers/{$id}", [
            'groupId' => 3,
        ], customerToken($id));

        expect($update['status'])->toBe(403);
    });

    it('refuses a field that the update does not write with a 400 that names it, and changes nothing', function (array $field): void {
        [$create] = createTestCustomer();
        $id = (int) $create['json']['id'];

        $update = apiPatch("/api/rest/v2/customers/{$id}", ['firstname' => 'Changed'] + $field, adminToken());

        expect($update['status'])->toBe(400)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(array_keys($field));
        expect(apiGet("/api/rest/v2/customers/{$id}", adminToken())['json']['firstname'])->toBe('Pest');
    })->with([
        'read-only' => [['createdAt' => '2020-01-01 00:00:00']],
        'password' => [['password' => 'NewPassword1234!']],
    ]);

});

describe('PUT /api/rest/v2/customers/me (self-service gating)', function (): void {

    it('changes only the fields of a PATCH, and null resets a field', function (): void {
        [$create, $email] = createTestCustomer(['prefix' => 'Dr.', 'gender' => 1, 'dob' => '1990-04-15', 'taxvat' => 'IT123', 'groupId' => 2, 'disableAutoGroupChange' => true]);
        $path = '/api/rest/v2/customers/' . (int) $create['json']['id'];
        $read = apiGet($path, adminToken())['json'];

        $patched = apiPatch($path, ['firstname' => 'Changed', 'gender' => null, 'taxvat' => null], adminToken());
        $expected = array_diff_key(['firstname' => 'Changed', 'fullName' => 'Changed Writer'] + $read, ['gender' => 0, 'taxvat' => 0, 'updatedAt' => 0]);
        expect($patched['status'])->toBe(200)
            ->and(array_diff_key(apiGet($path, adminToken())['json'], ['updatedAt' => 0]))->toEqual($expected);

        $reset = apiPatch($path, ['groupId' => null, 'disableAutoGroupChange' => null], adminToken());
        expect($reset['status'])->toBe(200)
            ->and($reset['json']['groupId'])->toBe((int) Mage::getStoreConfig(Mage_Customer_Model_Group::XML_PATH_DEFAULT_ID, $read['storeId']))
            ->and($reset['json']['disableAutoGroupChange'])->toBeFalse();

        $missing = apiPatch($path, ['lastname' => null], adminToken());
        expect($missing['status'])->toBe(422)
            ->and(apiGet($path, adminToken())['json']['lastname'])->toBe('Writer');
    });

    it('clears an own profile field with null and keeps the fields that a customer cannot write', function (): void {
        [$create, $email] = createTestCustomer(['prefix' => 'Dr.', 'taxvat' => 'IT123', 'groupId' => 2]);
        $id = (int) $create['json']['id'];

        $replaced = apiPatch('/api/rest/v2/customers/me', ['firstname' => 'Self', 'prefix' => null, 'taxvat' => null, 'groupId' => null], customerToken($id));

        $read = apiGet("/api/rest/v2/customers/{$id}", adminToken())['json'];
        expect($replaced['status'])->toBe(200)
            ->and($read['firstname'])->toBe('Self')
            ->and($read['prefix'] ?? null)->toBeNull()
            ->and($read['taxvat'])->toBe('IT123')
            ->and($read['groupId'])->toBe(2);
    });

    it('ignores groupId, isActive and taxvat on a self-service update', function (): void {
        [$create] = createTestCustomer();
        expect($create['status'])->toBeSuccessful();
        $id = (int) $create['json']['id'];
        $originalGroupId = (int) $create['json']['groupId'];

        $update = apiPatch('/api/rest/v2/customers/me', [
            'firstname' => 'SelfEdited',
            'groupId' => 3,
            'isActive' => false,
            'taxvat' => 'FORGED123',
            'disableAutoGroupChange' => true,
        ], customerToken($id));

        // The self-service handler never reads admin-only fields: the write
        // succeeds but only the profile fields are applied.
        expect($update['status'])->toBeSuccessful();

        $read = apiGet("/api/rest/v2/customers/{$id}", adminToken());
        expect($read['json']['firstname'])->toBe('SelfEdited');
        expect($read['json']['groupId'])->toBe($originalGroupId);
        expect($read['json']['isActive'])->toBeTrue();
        // Null properties are omitted from the response (skip_null_values)
        expect($read['json']['taxvat'] ?? null)->toBeNull();
        expect($read['json']['disableAutoGroupChange'])->toBeFalse();
    });

    it('lets a customer update their own name parts and dob', function (): void {
        [$create] = createTestCustomer();
        $id = (int) $create['json']['id'];

        $update = apiPatch('/api/rest/v2/customers/me', [
            'prefix' => 'Ms.',
            'middlename' => 'X.',
            'suffix' => 'Sr.',
            'gender' => 2,
            'dob' => '1985-12-01',
        ], customerToken($id));

        expect($update['status'])->toBeSuccessful();
        expect($update['json']['prefix'])->toBe('Ms.');
        expect($update['json']['middlename'])->toBe('X.');
        expect($update['json']['suffix'])->toBe('Sr.');
        expect($update['json']['gender'])->toBe(2);
        expect($update['json']['dob'])->toBe('1985-12-01');
    });

});

describe('Customer service errors', function (): void {

    it('returns 409 when a customer changes their email to the email of another customer', function (): void {
        [$first] = createTestCustomer();
        [, $secondEmail] = createTestCustomer();
        $firstId = (int) $first['json']['id'];

        $response = apiPatch('/api/rest/v2/customers/me', ['email' => $secondEmail, 'currentPassword' => 'PestWrite1234!'], customerToken($firstId));

        expect($response['status'])->toBe(409);
        expect($response['json']['message'])->toBe('This email is already in use.');
    });

    it('returns 422 when a customer changes their email without the current password', function (): void {
        [$create, $email] = createTestCustomer();
        $id = (int) $create['json']['id'];

        $response = apiPatch('/api/rest/v2/customers/me', ['email' => 'new-' . $email], customerToken($id));

        expect($response['status'])->toBe(422);
        expect($response['json']['details']['errors'])->toBe([
            ['field' => 'currentPassword', 'message' => 'Enter your current password to change your email.'],
        ]);
        expect(apiGet("/api/rest/v2/customers/{$id}", adminToken())['json']['email'])->toBe($email);
    });

    it('returns 422 for a wrong current password', function (): void {
        [$create] = createTestCustomer();
        $id = (int) $create['json']['id'];

        // One call only: the endpoint has a rate limit for each IP
        $response = apiPost('/api/rest/v2/customers/me/password', [
            'currentPassword' => 'WrongPass1234!',
            'newPassword' => 'PestNew12345!',
        ], customerToken($id));

        expect($response['status'])->toBe(422);
        expect($response['json']['message'])->toBe('Current password is incorrect.');
    });

    it('returns 422 for a wrong reset token', function (): void {
        [, $email] = createTestCustomer();

        // One call only: the endpoint has a rate limit for each IP
        $response = apiPost('/api/rest/v2/customers/reset-password', [
            'email' => $email,
            'resetToken' => 'pest-wrong-token',
            'newPassword' => 'PestNew12345!',
        ]);

        expect($response['status'])->toBe(422);
        expect($response['json']['message'])->toBe('Invalid or expired reset token.');
    });

});

describe('Customer address extended fields', function (): void {

    it('round-trips vatId and name parts on an admin-created address', function (): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];

        $addressData = [
            'firstname' => 'Pest',
            'lastname' => 'Writer',
            'prefix' => 'Dr.',
            'middlename' => 'Q.',
            'suffix' => 'Jr.',
            'vatId' => 'IT98765432109',
            'street' => ['Via Roma 1'],
            'city' => 'Milano',
            'postcode' => '20121',
            'countryId' => 'IT',
            'telephone' => '+39 02 1234567',
        ];

        $created = apiPost("/api/rest/v2/customers/{$customerId}/addresses", $addressData, adminToken());
        expect($created['status'])->toBeSuccessful();
        $addressId = (int) $created['json']['id'];
        expect($addressId)->toBeGreaterThan(0);
        expect($created['json']['vatId'])->toBe('IT98765432109');

        $read = apiGet("/api/rest/v2/addresses/{$addressId}", adminToken());
        expect($read['status'])->toBe(200);
        $address = $read['json'];
        expect($address['prefix'])->toBe('Dr.');
        expect($address['middlename'])->toBe('Q.');
        expect($address['suffix'])->toBe('Jr.');
        expect($address['vatId'])->toBe('IT98765432109');
        expect($address['createdAt'])->not->toBeEmpty();
        expect($address['updatedAt'])->not->toBeEmpty();
    });

    it('changes only the fields of a PATCH on an address', function (): void {
        [$create] = createTestCustomer();
        $token = customerToken((int) $create['json']['id']);
        $regions = array_column(apiGet('/api/rest/v2/countries/US')['json']['availableRegions'], 'id', 'code');
        $required = ['firstname' => 'Pest', 'lastname' => 'Writer', 'street' => ['1 Main St'], 'city' => 'Austin', 'postcode' => '73301', 'countryId' => 'US', 'regionId' => (int) $regions['TX'], 'telephone' => '555-0100'];
        $created = apiPost('/api/rest/v2/customers/me/addresses', $required + ['company' => 'Pest Ltd', 'prefix' => 'Dr.', 'fax' => '555-0101', 'vatId' => 'US1'], $token)['json'];
        $path = "/api/rest/v2/customers/me/addresses/{$created['id']}";
        $changing = ['updatedAt' => 0, 'region' => 0];

        // The first address of a customer is the default address
        $patched = apiPatch($path, ['region' => 'CA', 'fax' => null], $token);
        expect($patched['status'])->toBe(200)
            ->and($patched['json']['regionId'])->toBe((int) $regions['CA'])
            ->and($patched['json']['region'])->toBe('California')
            ->and(array_diff_key(apiGet($path, $token)['json'], $changing))->toEqual(array_diff_key(['regionId' => (int) $regions['CA']] + $created, $changing + ['fax' => 0]))
            ->and($patched['json']['isDefaultBilling'])->toBeTrue();

    });

    it('lets a customer update vatId on their own address', function (): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];

        $created = apiPost('/api/rest/v2/customers/me/addresses', [
            'firstname' => 'Pest',
            'lastname' => 'Writer',
            'street' => ['Via Roma 2'],
            'city' => 'Torino',
            'postcode' => '10121',
            'countryId' => 'IT',
            'telephone' => '+39 011 7654321',
        ], customerToken($customerId));
        expect($created['status'])->toBeSuccessful();
        $addressId = (int) $created['json']['id'];

        $updated = apiPatch("/api/rest/v2/customers/me/addresses/{$addressId}", [
            'firstname' => 'Pest',
            'lastname' => 'Writer',
            'vatId' => 'IT00000000001',
            'street' => ['Via Roma 2'],
            'city' => 'Torino',
            'postcode' => '10121',
            'countryId' => 'IT',
            'telephone' => '+39 011 7654321',
        ], customerToken($customerId));

        expect($updated['status'])->toBeSuccessful();
        expect($updated['json']['vatId'])->toBe('IT00000000001');
    });

});

describe('Customer address postcode', function (): void {

    it('saves an address without a postcode in a country where the postcode is optional', function (): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];

        $created = apiPost('/api/rest/v2/customers/me/addresses', [
            'firstname' => 'Pest',
            'lastname' => 'Writer',
            'street' => ['1 Grafton Street'],
            'city' => 'Dublin',
            'countryId' => 'IE',
            'telephone' => '+353 1 2345678',
        ], customerToken($customerId));

        expect($created['status'])->toBeSuccessful();
        expect($created['json']['postcode'] ?? null)->toBeEmpty();
    });

    it('still requires a postcode in other countries', function (): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];

        $created = apiPost('/api/rest/v2/customers/me/addresses', [
            'firstname' => 'Pest',
            'lastname' => 'Writer',
            'street' => ['Via Roma 2'],
            'city' => 'Torino',
            'countryId' => 'IT',
            'telephone' => '+39 011 7654321',
        ], customerToken($customerId));

        expect($created['status'])->toBe(422);
        expect($created['json']['message'])->toContain('Please enter the zip/postal code.');
    });

});

describe('GraphQL address mutations', function (): void {

    $createAddress = function (int $customerId): int {
        $created = apiPost('/api/rest/v2/customers/me/addresses', [
            'firstname' => 'Pest',
            'lastname' => 'Writer',
            'street' => ['Via Roma 3'],
            'city' => 'Milano',
            'postcode' => '20121',
            'countryId' => 'IT',
            'telephone' => '+39 02 7654321',
        ], customerToken($customerId));
        expect($created['status'])->toBeSuccessful();

        return (int) $created['json']['id'];
    };

    it('updates an address that the id names as a plain ID', function () use ($createAddress): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];
        $addressId = $createAddress($customerId);

        $response = gqlQuery(
            'mutation { updateAddress(input: {id: "' . $addressId . '", city: "Torino"}) { address { city } } }',
            [],
            customerToken($customerId),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and($response['json']['data']['updateAddress']['address']['city'] ?? null)->toBe('Torino')
            ->and(Mage::getModel('customer/address')->load($addressId)->getCity())->toBe('Torino');
    });

    it('stores the new region ID when only the region of an address changes', function () use ($createAddress): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];
        $regions = array_column(apiGet('/api/rest/v2/countries/US')['json']['availableRegions'], 'id', 'code');
        $addressId = $createAddress($customerId);
        Mage::getModel('customer/address')->load($addressId)->setCountryId('US')->setRegionId((int) $regions['TX'])->save();

        gqlQuery(
            'mutation { updateAddress(input: {id: "' . $addressId . '", region: "CA"}) { address { city } } }',
            [],
            customerToken($customerId),
        );

        expect((int) Mage::getModel('customer/address')->load($addressId)->getRegionId())->toBe((int) $regions['CA']);
    });

    it('updates an address that the id names as an IRI', function () use ($createAddress): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];
        $addressId = $createAddress($customerId);

        $response = gqlQuery(
            'mutation { updateAddress(input: {id: "/api/rest/v2/addresses/' . $addressId . '", city: "Genova"}) { address { city } } }',
            [],
            customerToken($customerId),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and($response['json']['data']['updateAddress']['address']['city'] ?? null)->toBe('Genova');
    });

    it('refuses to update the address of another customer', function () use ($createAddress): void {
        [$owner] = createTestCustomer();
        $addressId = $createAddress((int) $owner['json']['id']);
        [$other] = createTestCustomer();

        $response = gqlQuery(
            'mutation { updateAddress(input: {id: "' . $addressId . '", city: "Torino"}) { address { city } } }',
            [],
            customerToken((int) $other['json']['id']),
        );

        expect($response['json']['errors'] ?? [])->not->toBeEmpty()
            ->and(Mage::getModel('customer/address')->load($addressId)->getCity())->toBe('Milano');
    });

    it('refuses to delete the address of another customer', function () use ($createAddress): void {
        [$owner] = createTestCustomer();
        $addressId = $createAddress((int) $owner['json']['id']);
        [$other] = createTestCustomer();

        $response = gqlQuery(
            'mutation { deleteAddress(input: {id: "' . $addressId . '"}) { address { id } } }',
            [],
            customerToken((int) $other['json']['id']),
        );

        expect($response['json']['errors'] ?? [])->not->toBeEmpty()
            ->and(Mage::getModel('customer/address')->load($addressId)->getId())->not->toBeNull();
    });

    it('deletes an address that the id names as an IRI', function () use ($createAddress): void {
        [$create] = createTestCustomer();
        $customerId = (int) $create['json']['id'];
        $addressId = $createAddress($customerId);

        $response = gqlQuery(
            'mutation { deleteAddress(input: {id: "/api/rest/v2/addresses/' . $addressId . '"}) { address { id } } }',
            [],
            customerToken($customerId),
        );

        expect($response['json']['errors'] ?? [])->toBeEmpty()
            ->and(Mage::getModel('customer/address')->load($addressId)->getId())->toBeNull();
    });

});
