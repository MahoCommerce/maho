<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoBackendTestCase::class);

const PASSWORD_SESSIONS_OLD_PASSWORD = 'OldPassword123!';
const PASSWORD_SESSIONS_NEW_PASSWORD = 'NewPassword123!';
const PASSWORD_SESSIONS_OWNER_AGENT = 'OwnerBrowser/1.0';
const PASSWORD_SESSIONS_OTHER_AGENT = 'OtherBrowser/1.0';

function passwordSessionsNamespace(): string
{
    $namespace = 'customer';
    if (Mage::getSingleton('customer/config_share')->isWebsiteScope()) {
        $namespace .= '_' . Mage::app()->getStore()->getWebsite()->getCode();
    }
    return $namespace;
}

/**
 * @param array<string, mixed> $data
 */
function passwordSessionsPrepareRequest(
    string $namespace,
    array $data,
    int $lastUsed,
    ?string $sessionId = null,
    string $userAgent = '',
): Session {
    $_SERVER['HTTP_USER_AGENT'] = $userAgent;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_VIA'] = '';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '';

    $_SESSION = [
        Mage_Core_Model_Session_Abstract::VALIDATOR_KEY => [
            Mage_Core_Model_Session_Abstract::VALIDATOR_REMOTE_ADDR_KEY => '',
            Mage_Core_Model_Session_Abstract::VALIDATOR_HTTP_VIA_KEY => '',
            Mage_Core_Model_Session_Abstract::VALIDATOR_HTTP_X_FORVARDED_FOR_KEY => '',
            Mage_Core_Model_Session_Abstract::VALIDATOR_HTTP_USER_AGENT_KEY => $userAgent,
        ],
        $namespace => $data,
    ];

    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $storage = new MockArraySessionStorage(Mage_Core_Controller_Front_Action::SESSION_NAMESPACE);
    if ($sessionId !== null) {
        $storage->setId($sessionId);
    }
    $storage->setSessionData([
        '_sf2_meta' => ['c' => max(1, $lastUsed - 60), 'u' => $lastUsed, 'l' => 86400],
    ]);
    $session = new Session($storage);
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);

    (new ReflectionProperty(Mage_Core_Model_Session_Abstract::class, 'isValidated'))->setValue(null, false);
    Mage::unregister('_singleton/customer/session');
    Mage::unregister('_singleton/core/session');
    Mage::unregister('_singleton/adminhtml/session');

    return $session;
}

function passwordSessionsOpenCustomerRequest(
    ?array $snapshot = null,
    ?int $lastUsed = null,
    ?string $sessionId = null,
    string $userAgent = '',
): Mage_Customer_Model_Session {
    $snapshot ??= ['data' => [], 'lastUsed' => time(), 'id' => null];
    $symfony = passwordSessionsPrepareRequest(
        passwordSessionsNamespace(),
        $snapshot['data'],
        $lastUsed ?? $snapshot['lastUsed'],
        $sessionId ?? $snapshot['id'],
        $userAgent,
    );
    $session = new Mage_Customer_Model_Session();
    Mage::register('_singleton/customer/session', $session, true);
    return $session;
}

/**
 * @return array{data: array<string, mixed>, lastUsed: int, id: string}
 */
function passwordSessionsSnapshot(Mage_Customer_Model_Session $session): array
{
    $symfony = Mage::registry(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $namespace = passwordSessionsNamespace();
    return [
        'data' => $_SESSION[$namespace] ?? [],
        'lastUsed' => $symfony->getMetadataBag()->getLastUsed(),
        'id' => $symfony->getId(),
    ];
}

/**
 * @return array{data: array<string, mixed>, lastUsed: int, id: string}
 */
function passwordSessionsLogin(Mage_Customer_Model_Customer $customer, string $userAgent = ''): array
{
    $session = passwordSessionsOpenCustomerRequest(null, null, null, $userAgent);
    $session->setCustomerAsLoggedIn($customer);
    $snapshot = passwordSessionsSnapshot($session);
    Mage::unregister('_singleton/customer/session');
    return $snapshot;
}

function passwordSessionsCreateCustomer(bool $withPasswordTime = true): Mage_Customer_Model_Customer
{
    $customer = Mage::getModel('customer/customer')
        ->setWebsiteId(Mage::app()->getStore()->getWebsiteId())
        ->setEmail('password-sessions-' . bin2hex(random_bytes(4)) . '@example.com')
        ->setFirstname('Password')
        ->setLastname('Sessions')
        ->setForceConfirmed()
        ->setPassword(PASSWORD_SESSIONS_OLD_PASSWORD);
    $customer->save();
    if ($withPasswordTime) {
        $customer->setData('password_created_at', time() - 3600);
        $customer->getResource()->saveAttribute($customer, 'password_created_at');
    }
    return $customer;
}

function passwordSessionsLoad(int $customerId): Mage_Customer_Model_Customer
{
    return Mage::getModel('customer/customer')->load($customerId);
}

beforeEach(function (): void {
    $store = Mage::app()->getStore();
    $store->setConfig(
        Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE,
        (string) Mage_Customer_Model_Config_Share::SHARE_WEBSITE,
    );
    $store->setConfig(Mage_Core_Model_Session_Abstract::XML_PATH_USE_REMOTE_ADDR, '0');
    $store->setConfig(Mage_Core_Model_Session_Abstract::XML_PATH_USE_HTTP_VIA, '0');
    $store->setConfig(Mage_Core_Model_Session_Abstract::XML_PATH_USE_X_FORWARDED, '0');
    $store->setConfig(Mage_Core_Model_Session_Abstract::XML_PATH_USE_USER_AGENT, '0');
    $store->setConfig('system/log/enable_log', '0');
    $store->setConfig('system/smtp/enabled', '');
    $_SESSION = [];
});

afterEach(function (): void {
    $_SESSION = [];
});

it('signs out the other session of the customer and keeps the session that saved the new password', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionA = passwordSessionsLogin($customer);
        $sessionB = passwordSessionsLogin($customer);

        $changer = passwordSessionsOpenCustomerRequest($sessionA);
        $changedAt = time();
        $loaded = passwordSessionsLoad((int) $customer->getId());
        $loaded->setPassword(PASSWORD_SESSIONS_NEW_PASSWORD)->setPasswordCreatedAt($changedAt)->save();
        $changerSnapshot = passwordSessionsSnapshot($changer);
        $current = (int) Mage::helper('customer')->getPasswordTimestamp((int) $customer->getId());

        expect($current)->toBe($changedAt)
            ->and($changerSnapshot['data']['password_created_at'] ?? null)->toBe($current);

        expect(fn() => passwordSessionsOpenCustomerRequest($sessionB))
            ->toThrow(Mage_Core_Model_Session_Exception::class);

        $kept = passwordSessionsOpenCustomerRequest($changerSnapshot);
        expect($kept->getId())->toBe((int) $customer->getId())
            ->and($kept->getPasswordCreatedAt())->toBe($current);
    } finally {
        $customer->delete();
    }
});

it('keeps the session that changed the password through the resource changePassword', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionA = passwordSessionsLogin($customer);
        $changer = passwordSessionsOpenCustomerRequest($sessionA);
        $loaded = passwordSessionsLoad((int) $customer->getId());
        $loaded->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);
        $current = (int) Mage::helper('customer')->getPasswordTimestamp((int) $customer->getId());

        expect($changer->getPasswordCreatedAt())->toBe($current);

        $kept = passwordSessionsOpenCustomerRequest(passwordSessionsSnapshot($changer));
        expect($kept->getId())->toBe((int) $customer->getId())
            ->and($kept->getPasswordCreatedAt())->toBe($current);
    } finally {
        $customer->delete();
    }
});

it('destroys the session id when validation fails', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionB = passwordSessionsLogin($customer);
        $beforeId = $sessionB['id'];
        $loaded = passwordSessionsLoad((int) $customer->getId());
        $loaded->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);

        $symfony = passwordSessionsPrepareRequest(
            passwordSessionsNamespace(),
            $sessionB['data'],
            $sessionB['lastUsed'],
            $beforeId,
        );
        expect(fn() => new Mage_Customer_Model_Session())
            ->toThrow(Mage_Core_Model_Session_Exception::class);
        expect($symfony->getId())->not->toBe($beforeId);

        $replay = passwordSessionsOpenCustomerRequest(
            ['data' => [], 'lastUsed' => time(), 'id' => $beforeId],
        );
        expect($replay->getId())->toBeFalsy();
    } finally {
        $customer->delete();
    }
});

it('signs out a session that was active in the same second as the password change', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionB = passwordSessionsLogin($customer);
        $loaded = passwordSessionsLoad((int) $customer->getId());
        $loaded->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);
        $current = (int) Mage::helper('customer')->getPasswordTimestamp((int) $customer->getId());

        expect(fn() => passwordSessionsOpenCustomerRequest($sessionB, $current))
            ->toThrow(Mage_Core_Model_Session_Exception::class);
    } finally {
        $customer->delete();
    }
});

it('does not sign out guests, admin sessions or other customers', function (): void {
    $customer = passwordSessionsCreateCustomer();
    $other = passwordSessionsCreateCustomer();
    try {
        $sessionB = passwordSessionsLogin($customer);
        $otherSession = passwordSessionsLogin($other);

        $adminSymfony = passwordSessionsPrepareRequest('adminhtml', ['user_id' => 7], time());
        $adminSession = new Mage_Adminhtml_Model_Session();
        $adminSnapshot = [
            'data' => $_SESSION['adminhtml'],
            'lastUsed' => $adminSymfony->getMetadataBag()->getLastUsed(),
            'id' => $adminSymfony->getId(),
        ];
        expect($adminSession->getData('user_id'))->toBe(7);

        $guest = passwordSessionsOpenCustomerRequest(['data' => [], 'lastUsed' => time(), 'id' => null]);
        expect($guest->getId())->toBeFalsy();

        passwordSessionsLoad((int) $customer->getId())->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);

        expect(fn() => passwordSessionsOpenCustomerRequest($sessionB))
            ->toThrow(Mage_Core_Model_Session_Exception::class);

        $keptOther = passwordSessionsOpenCustomerRequest($otherSession);
        expect($keptOther->getId())->toBe((int) $other->getId());

        $keptGuest = passwordSessionsOpenCustomerRequest(['data' => [], 'lastUsed' => time(), 'id' => null]);
        expect($keptGuest->getId())->toBeFalsy();

        $adminSymfony = passwordSessionsPrepareRequest(
            'adminhtml',
            $adminSnapshot['data'],
            $adminSnapshot['lastUsed'],
            $adminSnapshot['id'],
        );
        $adminSession = new Mage_Adminhtml_Model_Session();
        expect($adminSession->getData('user_id'))->toBe(7)
            ->and($adminSymfony->getId())->toBe($adminSnapshot['id']);
    } finally {
        $customer->delete();
        $other->delete();
    }
});

it('ends a signed-in session without a stored password time', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionB = passwordSessionsLogin($customer);
        unset($sessionB['data']['password_created_at']);

        expect(fn() => passwordSessionsOpenCustomerRequest($sessionB))
            ->toThrow(Mage_Core_Model_Session_Exception::class);
    } finally {
        $customer->delete();
    }
});

it('keeps the record when a client with another User-Agent sends the session id', function (): void {
    Mage::app()->getStore()->setConfig(Mage_Core_Model_Session_Abstract::XML_PATH_USE_USER_AGENT, '1');
    $customer = passwordSessionsCreateCustomer();
    try {
        $owner = passwordSessionsLogin($customer, PASSWORD_SESSIONS_OWNER_AGENT);
        $wrongSymfony = passwordSessionsPrepareRequest(
            passwordSessionsNamespace(),
            $owner['data'],
            $owner['lastUsed'],
            $owner['id'],
            PASSWORD_SESSIONS_OWNER_AGENT,
        );
        $_SERVER['HTTP_USER_AGENT'] = PASSWORD_SESSIONS_OTHER_AGENT;
        expect(fn() => new Mage_Customer_Model_Session())
            ->toThrow(Mage_Core_Model_Session_Exception::class);
        expect($wrongSymfony->getId())->toBe($owner['id']);

        $leftData = $_SESSION[passwordSessionsNamespace()] ?? [];
        $ownerAgain = passwordSessionsOpenCustomerRequest(
            ['data' => $leftData, 'lastUsed' => $owner['lastUsed'], 'id' => $wrongSymfony->getId()],
            null,
            null,
            PASSWORD_SESSIONS_OWNER_AGENT,
        );
        expect($ownerAgain->getId())->toBe((int) $customer->getId())
            ->and($ownerAgain->getPasswordCreatedAt())->toBe($owner['data']['password_created_at']);
    } finally {
        $customer->delete();
    }
});

it('keeps the session when its save fails', function (): void {
    $customer = passwordSessionsCreateCustomer();
    $other = passwordSessionsCreateCustomer();
    try {
        $sessionA = passwordSessionsLogin($customer);
        $changer = passwordSessionsOpenCustomerRequest($sessionA);
        $stored = $changer->getPasswordCreatedAt();
        $loaded = passwordSessionsLoad((int) $customer->getId());
        $loaded->setEmail($other->getEmail())->setPasswordCreatedAt(time());

        expect(fn() => $loaded->save())->toThrow(Mage_Core_Exception_Conflict::class);

        $snapshot = passwordSessionsSnapshot($changer);
        expect($snapshot['data']['password_created_at'] ?? null)->toBe($stored);
        $kept = passwordSessionsOpenCustomerRequest($snapshot);
        expect($kept->getId())->toBe((int) $customer->getId());
    } finally {
        $customer->delete();
        $other->delete();
    }
});

it('keeps the session when an import moves created_at', function (): void {
    $customer = passwordSessionsCreateCustomer(false);
    try {
        $sessionA = passwordSessionsLogin($customer);
        expect($sessionA['data']['password_created_at'] ?? null)->toBe(0);

        // The customer import rewrites created_at on every row
        Mage::getSingleton('core/resource')->getConnection('core_write')->update(
            Mage::getSingleton('core/resource')->getTableName('customer/entity'),
            ['created_at' => '2030-01-01 00:00:00'],
            ['entity_id = ?' => (int) $customer->getId()],
        );

        $kept = passwordSessionsOpenCustomerRequest($sessionA);
        expect($kept->getId())->toBe((int) $customer->getId())
            ->and($kept->getPasswordCreatedAt())->toBe(0);
    } finally {
        $customer->delete();
    }
});

it('ends the other session when the request starts with core session', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionB = passwordSessionsLogin($customer);
        passwordSessionsLoad((int) $customer->getId())->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);

        $symfony = passwordSessionsPrepareRequest(
            passwordSessionsNamespace(),
            $sessionB['data'],
            $sessionB['lastUsed'],
            $sessionB['id'],
        );
        new Mage_Core_Model_Session();

        expect(fn() => new Mage_Customer_Model_Session())
            ->toThrow(Mage_Core_Model_Session_Exception::class);
        expect($symfony->getId())->not->toBe($sessionB['id']);
    } finally {
        $customer->delete();
    }
});

it('stores the new customer password time when the session switches to another customer', function (): void {
    $first = passwordSessionsCreateCustomer();
    $second = passwordSessionsCreateCustomer();
    try {
        $secondTime = time() - 7200;
        $second->setData('password_created_at', $secondTime);
        $second->getResource()->saveAttribute($second, 'password_created_at');
        $second = passwordSessionsLoad((int) $second->getId());

        $firstSession = passwordSessionsLogin($first);
        $session = passwordSessionsOpenCustomerRequest($firstSession);
        $session->setCustomer($second);

        expect($session->getPasswordCreatedAt())->toBe($secondTime);
        $kept = passwordSessionsOpenCustomerRequest(passwordSessionsSnapshot($session));
        expect($kept->getId())->toBe((int) $second->getId())
            ->and($kept->getPasswordCreatedAt())->toBe($secondTime);
    } finally {
        $first->delete();
        $second->delete();
    }
});

it('takes the password time from the authenticated customer at login', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $oldTime = (int) $customer->getPasswordCreatedAt();
        $authenticated = passwordSessionsLoad((int) $customer->getId());

        $changed = passwordSessionsLoad((int) $customer->getId());
        $changed->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);

        $snapshot = passwordSessionsLogin($authenticated);
        expect($snapshot['data']['password_created_at'] ?? null)->toBe($oldTime);

        expect(fn() => passwordSessionsOpenCustomerRequest($snapshot))
            ->toThrow(Mage_Core_Model_Session_Exception::class);
    } finally {
        $customer->delete();
    }
});

it('keeps the session when a save commit observer throws', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionA = passwordSessionsLogin($customer);
        $changer = passwordSessionsOpenCustomerRequest($sessionA);
        $loaded = passwordSessionsLoad((int) $customer->getId());
        $changedAt = time();
        $loaded->setPassword(PASSWORD_SESSIONS_NEW_PASSWORD)->setPasswordCreatedAt($changedAt);

        $observerKey = 'password_sessions_throwing_observer';
        $observer = new class {
            public function fail(\Maho\Event\Observer $observer): never
            {
                throw new \RuntimeException('commit observer failed');
            }
        };
        Mage::register('_singleton/' . $observerKey, $observer, true);
        $app = Mage::app();
        $property = new ReflectionProperty($app, '_events');
        $before = $property->getValue($app);
        $events = $before;
        $events['global']['customer_save_commit_after'] = ['observers' => [
            $observerKey => ['type' => 'singleton', 'model' => $observerKey, 'method' => 'fail'],
        ]];
        foreach (array_keys($events) as $area) {
            if ($area !== 'global') {
                $events[$area]['customer_save_commit_after'] = false;
            }
        }
        $property->setValue($app, $events);
        try {
            expect(fn() => $loaded->save())->toThrow(RuntimeException::class, 'commit observer failed');
        } finally {
            $property->setValue($app, $before);
            Mage::unregister('_singleton/' . $observerKey);
        }

        $current = Mage::helper('customer')->getPasswordTimestamp((int) $customer->getId());
        expect($current)->toBe($changedAt)
            ->and($loaded->getPasswordCreatedAt())->toBe($changedAt);
        $snapshot = passwordSessionsSnapshot($changer);
        expect($snapshot['data']['password_created_at'] ?? null)->toBe($current);
        $kept = passwordSessionsOpenCustomerRequest($snapshot);
        expect($kept->getId())->toBe((int) $customer->getId());
    } finally {
        $customer->delete();
    }
});

it('ends a login that runs during the change for a customer without a password time', function (): void {
    $customer = passwordSessionsCreateCustomer(false);
    try {
        $authenticated = passwordSessionsLoad((int) $customer->getId());
        passwordSessionsLoad((int) $customer->getId())->changePassword(PASSWORD_SESSIONS_NEW_PASSWORD);

        $snapshot = passwordSessionsLogin($authenticated);
        expect(fn() => passwordSessionsOpenCustomerRequest($snapshot))
            ->toThrow(Mage_Core_Model_Session_Exception::class);
    } finally {
        $customer->delete();
    }
});

it('skips the password time check when the session class turns it off', function (): void {
    $customer = passwordSessionsCreateCustomer();
    try {
        $sessionB = passwordSessionsLogin($customer);
        unset($sessionB['data']['password_created_at']);
        passwordSessionsPrepareRequest(
            passwordSessionsNamespace(),
            $sessionB['data'],
            $sessionB['lastUsed'],
            $sessionB['id'],
        );

        $session = new class extends Mage_Customer_Model_Session {
            #[\Override]
            public function useValidateSessionPasswordTimestamp(): bool
            {
                return false;
            }
        };

        expect($session->getId())->toBe((int) $customer->getId());
    } finally {
        $customer->delete();
    }
});
