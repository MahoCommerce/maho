<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use Mage\Customer\Api\Address as AddressDto;
use Mage\Customer\Api\AddressProcessor;
use Mage\Customer\Api\Customer as CustomerDto;
use Mage\Customer\Api\CustomerProcessor;
use Maho\ApiPlatform\Security\ApiUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Tests\Helpers\TransportParity;

uses(Tests\MahoFrontendTestCase::class);

/**
 * The storefront and the API register customers, log them in, change their passwords and save their addresses
 * through Mage_Customer_Service_Customer, Mage_Customer_Service_Authentication and Mage_Customer_Service_Address
 * (#1348). Each test gives the same
 * input to the transports and compares the outcome.
 */

const CUSTOMER_PARITY_PASSWORD = 'Password123!';

/**
 * Post $params to $action of a storefront controller of the customer module, as the browser does.
 *
 * @param class-string<Mage_Core_Controller_Front_Action> $controllerClass
 * @param array<string, int|string|array<int|string, string>> $params
 * @return array{success: list<string>, errors: list<string>}
 */
function customerParityWeb(string $controllerClass, string $controller, string $action, array $params): array
{
    $params['form_key'] = Mage::getSingleton('core/session')->getFormKey();
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create("/customer/$controller/$action", 'POST', $params));
    $request->setPathInfo("/customer/$controller/$action");
    $request->setRouteName('customer');
    $request->setControllerName($controller);
    $request->setActionName($action);
    $request->setControllerModule('Mage_Customer');
    $request->setDispatched(true);
    Mage::app()->setRequest($request);

    new $controllerClass($request, new Mage_Core_Controller_Response_Http())->{$action . 'Action'}();

    $messages = ['success' => [], 'errors' => []];
    foreach (Mage::getSingleton('customer/session')->getMessages(true)->getItems() as $message) {
        $messages[$message->getType() === Mage_Core_Model_Message::SUCCESS ? 'success' : 'errors'][] = $message->getText();
    }
    return $messages;
}

function customerParitySecurity(int $customerId): Security
{
    $storage = new TokenStorage();
    $user = new ApiUser('customer', ['ROLE_CUSTOMER'], $customerId);
    $storage->setToken(new UsernamePasswordToken($user, 'api', $user->getRoles()));

    return new Security(new readonly class ($storage) implements \Psr\Container\ContainerInterface {
        public function __construct(private TokenStorage $storage) {}

        #[\Override]
        public function get(string $id): mixed
        {
            return $id === 'security.authorization_checker'
                ? new AuthorizationChecker($this->storage, new AccessDecisionManager([new RoleVoter()]))
                : $this->storage;
        }

        #[\Override]
        public function has(string $id): bool
        {
            return in_array($id, ['security.token_storage', 'security.authorization_checker'], true);
        }
    });
}

function customerParityEmail(): string
{
    return 'customer-parity-' . bin2hex(random_bytes(4)) . '@example.com';
}

function customerParityCustomer(): Mage_Customer_Model_Customer
{
    $customer = Mage::getModel('customer/customer')
        ->setForceConfirmed()
        ->setWebsiteId(Mage::app()->getStore()->getWebsiteId())
        ->setStoreId((int) Mage::app()->getStore()->getId())
        ->setEmail(customerParityEmail())
        ->setFirstname('Parity')
        ->setLastname('Customer')
        ->setPassword(CUSTOMER_PARITY_PASSWORD);
    $customer->save();
    return $customer;
}

function customerParityReload(Mage_Customer_Model_Customer $customer): Mage_Customer_Model_Customer
{
    return Mage::getModel('customer/customer')->load($customer->getId());
}

/**
 * @return array<string, mixed>
 */
function customerParityAddress(): array
{
    return [
        'firstname' => 'Parity',
        'lastname' => 'Customer',
        'street' => ['10 Market Street'],
        'city' => 'San Francisco',
        'postcode' => '94105',
        'country_id' => 'US',
        'region_id' => (string) Mage::getModel('directory/region')->loadByCode('CA', 'US')->getId(),
        'telephone' => '555 0100',
    ];
}

function customerParityAddressDto(): AddressDto
{
    $fields = customerParityAddress();
    $dto = new AddressDto();
    $dto->firstname = $fields['firstname'];
    $dto->lastname = $fields['lastname'];
    $dto->street = $fields['street'];
    $dto->city = $fields['city'];
    $dto->postcode = $fields['postcode'];
    $dto->countryId = $fields['country_id'];
    $dto->regionId = (int) $fields['region_id'];
    $dto->telephone = $fields['telephone'];
    return $dto;
}

beforeEach(function (): void {
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);
    Mage::getSingleton('customer/session')->logout();
    // A message that an earlier test left in the session is not an outcome of this test
    Mage::getSingleton('customer/session')->getMessages(true);

    $store = Mage::app()->getStore();
    $store->setConfig('customer/account/enabled_in_frontend', '1');
    $store->setConfig('system/smtp/enabled', '');
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);
});

afterEach(function (): void {
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);
    Mage::getSingleton('customer/session')->logout();
    Mage::register('isSecureArea', true, true);
    $customers = Mage::getResourceModel('customer/customer_collection')->addAttributeToFilter('email', ['like' => 'customer-parity-%@example.com']);
    foreach ($customers as $customer) {
        $customer->delete();
    }
    Mage::unregister('isSecureArea');
});

describe('registration', function (): void {
    it('creates the account on the storefront and the API, and counts both against one registration limit', function (): void {
        Mage::app()->getStore()->setConfig(Mage_Customer_Service_Customer::XML_PATH_REGISTER_RATE_LIMIT, '1');

        $email = customerParityEmail();
        $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'createPost', [
            'firstname' => 'Parity',
            'lastname' => 'Customer',
            'email' => $email,
            'password' => CUSTOMER_PARITY_PASSWORD,
            'confirmation' => CUSTOMER_PARITY_PASSWORD,
        ]);
        $customer = Mage::getService('customer/customer')->getByEmail($email);

        $dto = new CustomerDto();
        $dto->email = customerParityEmail();
        $dto->firstname = 'Parity';
        $dto->lastname = 'Customer';
        $dto->password = CUSTOMER_PARITY_PASSWORD;
        $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor()->process($dto, new Post()));

        expect($web['errors'])->toBe([])
            ->and($customer?->getData('password_created_at'))->not->toBeNull()
            ->and($api['status'])->toBe(429)
            ->and(Mage::getService('customer/customer')->getByEmail($dto->email))->toBeNull();
    });

    it('refuses a customer without a last name on the storefront and the API', function (): void {
        $email = customerParityEmail();
        $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'createPost', [
            'firstname' => 'Parity',
            'email' => $email,
            'password' => CUSTOMER_PARITY_PASSWORD,
            'confirmation' => CUSTOMER_PARITY_PASSWORD,
        ]);

        $dto = new CustomerDto();
        $dto->email = customerParityEmail();
        $dto->firstname = 'Parity';
        $dto->password = CUSTOMER_PARITY_PASSWORD;
        $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor()->process($dto, new Post()));

        expect($web['errors'])->not->toBe([])
            ->and(Mage::getService('customer/customer')->getByEmail($email))->toBeNull()
            ->and($api['status'])->toBe(422)
            ->and($api['message'])->toContain('The last name cannot be empty.')
            ->and(Mage::getService('customer/customer')->getByEmail($dto->email))->toBeNull();
    });

    it('asks a VAT customer who confirms the account for the address that the tax calculation uses', function (string $addressType, string $expected): void {
        $store = Mage::app()->getStore();
        $store->setConfig(Mage_Customer_Helper_Address::XML_PATH_VAT_VALIDATION_ENABLED, '1');
        $store->setConfig(Mage_Customer_Helper_Address::XML_PATH_VIV_TAX_CALCULATION_ADDRESS_TYPE, $addressType);

        $email = customerParityEmail();
        customerParityWeb(Mage_Customer_AccountController::class, 'account', 'createPost', [
            'firstname' => 'Parity',
            'lastname' => 'Customer',
            'email' => $email,
            'password' => CUSTOMER_PARITY_PASSWORD,
            'confirmation' => CUSTOMER_PARITY_PASSWORD,
        ]);
        $customer = Mage::getService('customer/customer')->getByEmail($email);
        $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'confirm', [
            'id' => (int) $customer->getId(),
            'key' => (string) $customer->getConfirmation(),
        ]);

        expect($web['errors'])->toBe([])
            ->and($web['success'])->toContain($expected);
    })->with([
        'billing' => ['billing', 'If you are a registered VAT customer, please click here to enter your billing address for proper VAT calculation'],
        'shipping' => ['shipping', 'If you are a registered VAT customer, please click here to enter your shipping address for proper VAT calculation'],
    ]);
});

/**
 * Register one customer on the storefront and one on the API, each with $agreementIds.
 *
 * @param list<int> $agreementIds
 * @return array{0: array{success: list<string>, errors: list<string>}, 1: string, 2: array<string, mixed>, 3: string}
 */
function customerParityRegisterWithTerms(array $agreementIds): array
{
    $webEmail = customerParityEmail();
    $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'createPost', [
        'firstname' => 'Parity', 'lastname' => 'Customer', 'email' => $webEmail,
        'password' => CUSTOMER_PARITY_PASSWORD, 'confirmation' => CUSTOMER_PARITY_PASSWORD,
        'agreement' => array_fill_keys($agreementIds, '1'),
    ]);
    $dto = new CustomerDto();
    $dto->email = customerParityEmail();
    $dto->firstname = 'Parity';
    $dto->lastname = 'Customer';
    $dto->password = CUSTOMER_PARITY_PASSWORD;
    $dto->agreementIds = $agreementIds;
    $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor()->process($dto, new Post()));
    return [$web, $webEmail, $api, $dto->email];
}

describe('registration terms', function (): void {
    beforeEach(function (): void {
        $this->agreement = Mage::getModel('checkout/agreement')->setData([
            'name' => 'Pest terms', 'content' => 'Terms', 'checkbox_text' => 'I agree',
            'is_active' => 1, 'is_html' => 0, 'stores' => [0],
            'show_on_checkout' => 0, 'show_on_registration' => 1,
        ])->save();
        Mage::app()->getStore()->setConfig('checkout/options/enable_agreements', '1');
    });

    afterEach(function (): void {
        Mage::app()->getStore()->setConfig('checkout/options/enable_agreements', '0');
        $this->agreement->delete();
    });

    it('refuses a registration without them on the storefront and the API', function (): void {
        [$web, $webEmail, $api, $apiEmail] = customerParityRegisterWithTerms([]);

        expect($web['errors'])->not->toBe([])
            ->and(Mage::getService('customer/customer')->getByEmail($webEmail))->toBeNull()
            ->and($api['status'])->toBe(422)
            ->and(Mage::getService('customer/customer')->getByEmail($apiEmail))->toBeNull();
    });

    it('keeps the proof of the acceptance on the storefront and the API', function (): void {
        $agreementId = (int) $this->agreement->getId();
        [$web, $webEmail, , $apiEmail] = customerParityRegisterWithTerms([$agreementId]);

        expect($web['errors'])->toBe([]);
        foreach ([$webEmail, $apiEmail] as $email) {
            $customer = Mage::getService('customer/customer')->getByEmail($email);
            expect($customer)->not->toBeNull();
            $acceptance = Mage::getService('checkout/agreement')->getAcceptances((int) $customer->getId())->getFirstItem();
            expect($acceptance->getAgreementId())->toBe($agreementId)
                ->and($acceptance->getContext())->toBe(Mage_Checkout_Model_Agreement_Acceptance::CONTEXT_REGISTRATION);
        }
    });
});

describe('registration with an address', function (): void {
    it('requires an address field that a condition on a customer field of the same form shows', function (): void {
        /** @var Mage_Eav_Service_Attribute $service */
        $service = Mage::getService('eav/attribute');
        $suffix = substr(uniqid(), -6);
        $kind = $service->newAttribute('customer')->addData([
            'attribute_code' => 'pest_kind_' . $suffix,
            'frontend_input' => 'select',
            'frontend_label' => ['Pest Kind'],
            'is_visible' => 1,
            'used_in_forms' => ['customer_account_create'],
        ]);
        $service->save($kind);
        $service->saveOptions($kind, ['option_0' => ['labels' => [0 => 'Private'], 'order' => 1], 'option_1' => ['labels' => [0 => 'Company'], 'order' => 2]]);
        $options = [];
        foreach ($service->getOptions($kind) as $id => $option) {
            $options[(string) $option['labels'][0]] = (string) $id;
        }
        $pec = $service->newAttribute('customer_address')->addData([
            'attribute_code' => 'pest_pec_' . $suffix,
            'frontend_input' => 'text',
            'frontend_label' => ['Pest PEC'],
            'is_visible' => 1,
            'is_required' => 1,
            'used_in_forms' => ['customer_register_address'],
        ]);
        $pec->setDependsOn(['customer.' . $kind->getAttributeCode() => [$options['Company']]]);
        $service->save($pec);
        Mage::getSingleton('eav/config')->clear();

        $register = fn(string $kindLabel, string $email): array => customerParityWeb(Mage_Customer_AccountController::class, 'account', 'createPost', [
            'firstname' => 'Parity',
            'lastname' => 'Customer',
            'email' => $email,
            'password' => CUSTOMER_PARITY_PASSWORD,
            'confirmation' => CUSTOMER_PARITY_PASSWORD,
            $kind->getAttributeCode() => $options[$kindLabel],
            'create_address' => '1',
        ] + customerParityAddress());

        try {
            $companyEmail = customerParityEmail();
            $company = $register('Company', $companyEmail);
            $privateEmail = customerParityEmail();
            $private = $register('Private', $privateEmail);

            expect(implode(' ', $company['errors']))->toContain('"Pest PEC" is a required value.')
                ->and(Mage::getService('customer/customer')->getByEmail($companyEmail))->toBeNull()
                ->and($private['errors'])->toBe([])
                ->and(Mage::getService('customer/customer')->getByEmail($privateEmail))->not->toBeNull();
        } finally {
            Mage::register('isSecureArea', true, true);
            $customers = Mage::getResourceModel('customer/customer_collection')->addAttributeToFilter('email', ['like' => 'customer-parity-%@example.com']);
            foreach ($customers as $customer) {
                $customer->delete();
            }
            Mage::unregister('isSecureArea');
            Mage::getSingleton('core/resource')->getConnection('core_write')->update(
                Mage::getSingleton('core/resource')->getTableName('eav/attribute'),
                ['depends_on' => null],
                ['attribute_id = ?' => (int) $pec->getId()],
            );
            Mage::getModel('customer/attribute')->load($pec->getId())->delete();
            Mage::getModel('customer/attribute')->load($kind->getId())->delete();
            Mage::getSingleton('eav/config')->clear();
        }
    });
});

describe('login', function (): void {
    it('counts the storefront and the GraphQL login against one limit for each email', function (): void {
        $customer = customerParityCustomer();
        Mage::app()->getStore()->setConfig(Mage_Customer_Service_Authentication::XML_PATH_LOGIN_RATE_LIMIT, '1');

        $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'loginPost', [
            'login' => ['username' => $customer->getEmail(), 'password' => 'wrong-password'],
        ]);
        $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor()->process(null, new Mutation(name: 'login'), [], [
            'args' => ['input' => ['email' => $customer->getEmail(), 'password' => CUSTOMER_PARITY_PASSWORD]],
        ]));

        expect($web['errors'])->toBe([Mage::helper('customer')->__('Invalid login or password.')])
            ->and($api['status'])->toBe(429);
    });

    it('answers a wrong password with an error on the storefront and a 401 on GraphQL', function (): void {
        $customer = customerParityCustomer();

        $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'loginPost', [
            'login' => ['username' => $customer->getEmail(), 'password' => 'wrong-password'],
        ]);
        $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor()->process(null, new Mutation(name: 'login'), [], [
            'args' => ['input' => ['email' => $customer->getEmail(), 'password' => 'wrong-password']],
        ]));

        expect($web['errors'])->toBe([Mage::helper('customer')->__('Invalid login or password.')])
            ->and(Mage::getSingleton('customer/session')->isLoggedIn())->toBeFalse()
            ->and($api['status'])->toBe(401);
    });

    it('does not find the account of another website on GraphQL, as the token endpoint does not', function (): void {
        $customer = customerParityCustomer();
        $customer->setWebsiteId(Mage::app()->getStore('fashion')->getWebsiteId())->save();
        $store = Mage::app()->getStore();
        $shareScope = (string) $store->getConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE);
        $store->setConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE, (string) Mage_Customer_Model_Config_Share::SHARE_WEBSITE);

        try {
            $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor()->process(null, new Mutation(name: 'login'), [], [
                'args' => ['input' => ['email' => $customer->getEmail(), 'password' => CUSTOMER_PARITY_PASSWORD]],
            ]));
        } finally {
            $store->setConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE, $shareScope);
        }

        expect($api['status'])->toBe(401);
    });
});

describe('password change', function (): void {
    it('ends the other sessions and invalidates the reset link on the storefront and the API', function (string $transport): void {
        $customer = customerParityCustomer();
        $customer->setRpToken('parity-token')->setRpTokenCreatedAt(Mage_Core_Model_Locale::nowUtc())->setPasswordCreatedAt(1)->save();
        $newPassword = 'NewPassword456!';

        if ($transport === 'web') {
            Mage::getSingleton('customer/session')->setCustomerAsLoggedIn(customerParityReload($customer));
            $result = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'editPost', [
                'firstname' => 'Parity',
                'lastname' => 'Customer',
                'email' => $customer->getEmail(),
                'current_password' => CUSTOMER_PARITY_PASSWORD,
                'change_password' => '1',
                'password' => $newPassword,
                'confirmation' => $newPassword,
            ]);
            expect($result['errors'])->toBe([]);
        } else {
            $dto = new CustomerDto();
            $dto->currentPassword = CUSTOMER_PARITY_PASSWORD;
            $dto->newPassword = $newPassword;
            $result = TransportParity::api(fn(): CustomerDto => new CustomerProcessor(customerParitySecurity((int) $customer->getId()))
                ->process($dto, new Post(name: 'change_password')));
            expect($result['status'])->toBe(200);
        }

        $reloaded = customerParityReload($customer);
        expect($reloaded->validatePassword($newPassword))->toBeTrue()
            ->and((int) $reloaded->getData('password_created_at'))->toBeGreaterThan(1)
            ->and($reloaded->getRpToken())->toBeNull();
    })->with(['web', 'api']);

    it('refuses a wrong current password on the storefront and the API', function (): void {
        $customer = customerParityCustomer();

        Mage::getSingleton('customer/session')->setCustomerAsLoggedIn(customerParityReload($customer));
        $web = customerParityWeb(Mage_Customer_AccountController::class, 'account', 'editPost', [
            'firstname' => 'Parity',
            'lastname' => 'Customer',
            'email' => $customer->getEmail(),
            'current_password' => 'wrong-password',
        ]);

        $dto = new CustomerDto();
        $dto->currentPassword = 'wrong-password';
        $dto->newPassword = 'NewPassword456!';
        $api = TransportParity::api(fn(): CustomerDto => new CustomerProcessor(customerParitySecurity((int) $customer->getId()))
            ->process($dto, new Post(name: 'change_password')));

        expect($web['errors'])->toBe(['Current password is incorrect.'])
            ->and($api['status'])->toBe(422)
            ->and($api['message'])->toBe('Current password is incorrect.');
    });
});

describe('email change', function (): void {
    it('needs the current password on the API, as the storefront form does, and waits for the link', function (): void {
        $customer = customerParityCustomer();
        $oldEmail = $customer->getEmail();
        $update = fn(?string $currentPassword): array => TransportParity::api(function () use ($customer, $currentPassword): CustomerDto {
            $dto = new CustomerDto();
            $dto->email = 'changed-' . $customer->getEmail();
            $dto->currentPassword = $currentPassword;
            return new CustomerProcessor(customerParitySecurity((int) $customer->getId()))
                ->process($dto, new Put(name: 'update_profile'));
        });

        $refused = $update(null);
        expect($refused['status'])->toBe(422)
            ->and($refused['fields'])->toBe(['currentPassword'])
            ->and(customerParityReload($customer)->getEmail())->toBe($oldEmail);

        $accepted = $update(CUSTOMER_PARITY_PASSWORD);
        expect($accepted['status'])->toBe(200)
            ->and($accepted['result']->pendingEmail)->toBe('changed-' . $oldEmail)
            ->and(customerParityReload($customer)->getEmail())->toBe($oldEmail);
    });
});

describe('addresses', function (): void {
    it('makes the first address of a customer the default billing and shipping address', function (string $transport): void {
        $customer = customerParityCustomer();

        if ($transport === 'web') {
            Mage::getSingleton('customer/session')->setCustomerAsLoggedIn(customerParityReload($customer));
            $result = customerParityWeb(Mage_Customer_AddressController::class, 'address', 'formPost', customerParityAddress());
            expect($result['errors'])->toBe([]);
        } else {
            $result = TransportParity::api(fn(): ?AddressDto => new AddressProcessor(customerParitySecurity((int) $customer->getId()))
                ->process(customerParityAddressDto(), new Post(name: 'create_me_address')));
            expect($result['status'])->toBe(200);
        }

        $reloaded = customerParityReload($customer);
        $addressIds = array_values(array_map(fn(Mage_Customer_Model_Address $address): int => (int) $address->getId(), $reloaded->getAddresses()));
        expect($addressIds)->toHaveCount(1)
            ->and((int) $reloaded->getDefaultBilling())->toBe($addressIds[0])
            ->and((int) $reloaded->getDefaultShipping())->toBe($addressIds[0]);
    })->with(['web', 'api']);

    it('answers for the address of another customer as for an address that does not exist', function (): void {
        $owner = customerParityCustomer();
        $address = Mage::getModel('customer/address')->addData(customerParityAddress())->setCustomerId((int) $owner->getId());
        Mage::getService('customer/address')->save($address);
        $other = customerParityCustomer();

        Mage::getSingleton('customer/session')->setCustomerAsLoggedIn(customerParityReload($other));
        $web = customerParityWeb(Mage_Customer_AddressController::class, 'address', 'delete', ['id' => $address->getId()]);
        $api = TransportParity::api(fn(): ?AddressDto => new AddressProcessor(customerParitySecurity((int) $other->getId()))
            ->process(null, new Delete(name: 'delete_me_address'), ['id' => (int) $address->getId()]));

        expect($web['errors'])->toBe(['Address not found'])
            ->and($api['status'])->toBe(404)
            ->and($api['message'])->toBe('Address not found')
            ->and(Mage::getModel('customer/address')->load($address->getId())->getId())->not->toBeNull();
    });

    it('removes a deleted default address from the customer on the storefront and the API', function (string $transport): void {
        $customer = customerParityCustomer();
        $address = Mage::getModel('customer/address')->addData(customerParityAddress())->setCustomerId((int) $customer->getId());
        Mage::getService('customer/address')->save($address);

        if ($transport === 'web') {
            Mage::getSingleton('customer/session')->setCustomerAsLoggedIn(customerParityReload($customer));
            $result = customerParityWeb(Mage_Customer_AddressController::class, 'address', 'delete', ['id' => $address->getId()]);
            expect($result['errors'])->toBe([]);
        } else {
            $result = TransportParity::api(fn(): ?AddressDto => new AddressProcessor(customerParitySecurity((int) $customer->getId()))
                ->process(null, new Delete(name: 'delete_me_address'), ['id' => (int) $address->getId()]));
            expect($result['status'])->toBe(200);
        }

        $reloaded = customerParityReload($customer);
        expect($reloaded->getData('default_billing'))->toBeNull()
            ->and($reloaded->getData('default_shipping'))->toBeNull();
    })->with(['web', 'api']);
});
