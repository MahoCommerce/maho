<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\Helpers\ApiV2Helper;

// Autoload module API classes (Mage\Foo\Api\Bar, Maho\Foo\Api\Bar) in tests.
// At runtime the Symfony API kernel registers this PSR-4-style mapping; the
// plain Mage bootstrap used by Backend/Frontend tests does not, so without this
// model-level integration tests cannot instantiate API services/processors.
// Namespace mirrors the path under app/code/core/. Maho\ApiPlatform\* base
// classes are composer-PSR-4 and are intentionally not matched here.
spl_autoload_register(function (string $class): void {
    if (!preg_match('#^(Mage|Maho)\\\\[A-Za-z0-9_]+\\\\Api\\\\#', $class)) {
        return;
    }
    $file = dirname(__DIR__) . '/app/code/core/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// For frontend tests:
// uses(Tests\MahoFrontendTestCase::class);

// For backend tests:
// uses(Tests\MahoBackendTestCase::class);

// For installation tests:
// uses(Tests\MahoInstallTestCase::class);

/*
|--------------------------------------------------------------------------
| API v2 Helper Functions
|--------------------------------------------------------------------------
|
| Global functions wrapping ApiV2Helper for concise test syntax.
| Used by tests in tests/Api/V2/
|
*/

function apiGet(string $path, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::get($path, $token, $extraHeaders);
}

function apiGetRaw(string $path, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::getRaw($path, $token, $extraHeaders);
}

function apiPost(string $path, array $data, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::post($path, $data, $token, $extraHeaders);
}

function apiPostRaw(string $path, string $body, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::postRaw($path, $body, $token, $extraHeaders);
}

function apiPut(string $path, array $data, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::put($path, $data, $token, $extraHeaders);
}

function apiPatch(string $path, array $data, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::patch($path, $data, $token, $extraHeaders);
}

function apiQuery(string $path, array $data, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::query($path, $data, $token, $extraHeaders);
}

function apiDelete(string $path, ?string $token = null, array $extraHeaders = []): array
{
    return ApiV2Helper::delete($path, $token, $extraHeaders);
}

function apiOptions(string $path, array $extraHeaders = []): array
{
    return ApiV2Helper::options($path, $extraHeaders);
}

function apiHeader(array $response, string $name): ?string
{
    return ApiV2Helper::headerValue($response, $name);
}

function apiPostMultipart(string $path, array $fields, array $files, ?string $token = null): array
{
    return ApiV2Helper::postMultipart($path, $fields, $files, $token);
}

function gqlQuery(string $query, array $variables = [], ?string $token = null): array
{
    return ApiV2Helper::graphql($query, $variables, $token);
}

/**
 * Mirrors Maho\ApiPlatform\Kernel::isMcpAvailable(). Without the packages the
 * endpoint is never routed, so the tests would report 404s, not a missing feature.
 */
function mcpPackagesInstalled(): bool
{
    return class_exists(\Symfony\AI\McpBundle\McpBundle::class)
        && \Composer\InstalledVersions::isInstalled('psr/http-factory-implementation');
}

function mcpSession(?string $token = null): ?string
{
    return ApiV2Helper::mcpSession($token);
}

function mcpCall(array $payload, ?string $token = null, ?string $sessionId = null): array
{
    return ApiV2Helper::mcp($payload, $token, $sessionId);
}

function mcpTool(string $name, array $arguments, ?string $token, ?string $sessionId, array $extraHeaders = []): array
{
    return ApiV2Helper::mcpTool($name, $arguments, $token, $sessionId, $extraHeaders);
}

function mcpRefusal(array $response): ?string
{
    return ApiV2Helper::mcpRefusal($response);
}

function mcpTools(?string $token, ?string $sessionId): array
{
    return ApiV2Helper::mcpTools($token, $sessionId);
}

function customerToken(?int $customerId = null): string
{
    return ApiV2Helper::generateCustomerToken($customerId);
}

function adminToken(): string
{
    return ApiV2Helper::generateAdminToken();
}

/**
 * Create an admin role granting only the listed ACL paths, plus an admin
 * user assigned to that role. Returns a JWT for the user.
 *
 * @param list<string> $allowedAclPaths e.g. ['admin/catalog/products', 'admin/sales'], or ['all']
 */
function adminTokenWithAcl(array $allowedAclPaths, string $username): string
{
    ApiV2Helper::ensureMahoBootstrapped();

    // The JWT secret is auto-generated on the kernel's first HTTP boot.
    // Trigger it with a public no-auth request before issuing tokens,
    // mirrors what apiGet/apiPost do implicitly in other tests, but those
    // tests issue tokens after their first HTTP call.
    static $kernelBooted = false;
    if (!$kernelBooted) {
        apiGet('/api/rest/v2/store-config');
        Mage::app()->getCache()->cleanType('config');
        Mage::app()->reinitStores();
        $kernelBooted = true;
    }

    /** @var Mage_Admin_Model_Role $role */
    $role = Mage::getModel('admin/role');
    $role->setData([
        'role_name' => $username . '_role',
        'role_type' => Mage_Admin_Model_Acl::ROLE_TYPE_GROUP,
        'parent_id' => 0,
    ])->save();
    trackCreated('admin_role', (int) $role->getId());

    Mage::getModel('admin/rules')
        ->setRoleId($role->getId())
        ->setResources($allowedAclPaths)
        ->saveRel();

    /** @var Mage_Admin_Model_User $user */
    $user = Mage::getModel('admin/user');
    $user->setData([
        'username' => $username,
        'firstname' => 'Pest',
        'lastname' => 'Acl',
        'email' => $username . '@example.test',
        'password' => 'pest-acl-password-1234',
        'is_active' => 1,
    ])->save();
    trackCreated('admin_user', (int) $user->getId());

    Mage::getModel('admin/user')
        ->setRoleId($role->getId())
        ->setUserId($user->getId())
        ->add();

    return ApiV2Helper::generateToken([
        'sub' => 'admin_' . $user->getId(),
        'admin_id' => (int) $user->getId(),
        'email' => $user->getEmail(),
        'type' => 'admin',
        'roles' => ['ROLE_ADMIN'],
    ]);
}

function expiredToken(): string
{
    return ApiV2Helper::generateExpiredToken();
}

function invalidToken(): string
{
    return ApiV2Helper::generateInvalidToken();
}

/**
 * Generate a service account JWT with specific permissions.
 * Used for testing permission enforcement on write endpoints.
 *
 * @param array $permissions e.g. ['cms-pages/write', 'cms-pages/delete'] or ['all']
 * @param array|null $storeIds Allowed store IDs, null for all stores
 */
function serviceToken(array $permissions = ['all'], ?array $storeIds = null): string
{
    return ApiV2Helper::generateServiceToken($permissions, $storeIds);
}

/**
 * Like serviceToken(), but with an explicit caller identity (JWT `sub`). Two
 * calls with different identities are two distinct API callers — used to prove
 * per-caller scoping (e.g. idempotency replay isolation).
 */
function serviceTokenAs(string $identity, array $permissions = ['all'], ?array $storeIds = null): string
{
    return ApiV2Helper::generateServiceToken($permissions, $storeIds, $identity);
}

function fixtures(string $key): mixed
{
    return ApiV2Helper::fixtures($key);
}

function trackCreated(string $type, int $id): void
{
    ApiV2Helper::trackCreated($type, $id);
}

function cleanupTestData(): void
{
    ApiV2Helper::cleanup();
}

/**
 * Helper to extract items from API Platform collection responses.
 * Handles both JSON-LD (hydra:member / member) and plain array formats.
 *
 * @param array{json: array{member?: list<array{id?: int|string|null, ...}>, ...}|list<array{id?: int|string|null, ...}>, ...} $response
 */
function getItems(array $response): array
{
    $json = $response['json'] ?? [];
    if (isset($json['member'])) {
        return $json['member'];
    }
    if (isset($json['hydra:member'])) {
        return $json['hydra:member'];
    }
    if (is_array($json) && ($json === [] || isset($json[0]))) {
        return $json;
    }
    return [];
}

/*
|--------------------------------------------------------------------------
| API Test Availability Check
|--------------------------------------------------------------------------
|
| Api/V2 and Api/Soap tests need an API server. A run that started one
| (API_BASE_URL is set) fails when it does not answer. Other runs skip.
|
*/


uses()
    // API protocols default to disabled (opt-in security model). Tests need them
    // on, so flip every flag once at suite start. Writes to core_config_data
    // persist for the test run; the suite assumes an ephemeral test database.
    //
    // This runs in beforeAll (setUpBeforeClass), not beforeEach, on purpose:
    // Mage::app() registers a custom error handler via _initEnvironment(), and
    // PHPUnit's per-test snapshot flags a test as risky if the error-handler
    // stack changes during setUp/test/tearDown. beforeAll runs outside that
    // snapshot, so the one-time bootstrap doesn't leak into any single test.
    ->beforeAll(function (): void {
        static $protocolsEnabled = false;
        if ($protocolsEnabled) {
            return;
        }
        // Frontend/Backend tearDown calls Mage::reset(), so re-bootstrap before DB writes.
        \Mage::app();
        $config = \Mage::getModel('core/config');

        $protocols = ['rest_v2', 'graphql', 'admin_graphql', 'mcp', 'legacy_rest', 'soap', 'v2_soap', 'xmlrpc', 'jsonrpc'];
        foreach ($protocols as $protocol) {
            $config->saveConfig('apiplatform/protocols/' . $protocol, '1', 'default', 0);
        }

        // Enable a minimal offline checkout path (free shipping + cash on
        // delivery) so the order-placement / credit-memo / shipment write tests
        // can drive a real checkout instead of skipping. These default off.
        $checkout = [
            'carriers/freeshipping/active' => '1',
            'carriers/flatrate/active' => '1',
            'payment/cashondelivery/active' => '1',
            'payment/checkmo/active' => '1',
        ];
        foreach ($checkout as $path => $value) {
            $config->saveConfig($path, $value, 'default', 0);
        }

        \Mage::app()->getCache()->cleanType('config');
        $protocolsEnabled = true;
    })
    ->beforeEach(function (): void {
        if (ApiV2Helper::isServerAvailable()) {
            return;
        }
        if (ApiV2Helper::isServerRequired()) {
            $this->fail('API server at ' . ApiV2Helper::getBaseUrlPublic() . ' did not answer within 15 seconds');
        }
        $this->markTestSkipped('API server not reachable - skipping API integration tests');
    })
    ->in('Api/V2', 'Api/Soap');

uses()
    ->beforeEach(function (): void {
        if (!mcpPackagesInstalled()) {
            $this->markTestSkipped('MCP packages not installed - run composer require symfony/mcp-bundle nyholm/psr7');
        }
    })
    ->in('Api/V2/Mcp');

uses()
    // The Api/V2 suite above runs before this one in the same test database and
    // enables extra carriers, payment methods and gift options for its checkout
    // write tests (see its beforeAll and GiftMessageTest). The storefront one-step
    // checkout auto-selects the shipping method only when exactly one rate comes
    // back, so a leaked freeshipping carrier leaves two unselected methods and the
    // payment step never loads. Delete the default-scope overrides so the real
    // storefront drives on install defaults again.
    ->beforeAll(function (): void {
        static $reverted = false;
        if ($reverted) {
            return;
        }
        \Mage::app();
        $config = \Mage::getModel('core/config');
        $leaked = [
            'carriers/freeshipping/active',
            'carriers/flatrate/active',
            'payment/cashondelivery/active',
            'payment/checkmo/active',
            'sales/gift_options/allow_order',
            'sales/gift_options/allow_items',
        ];
        foreach ($leaked as $path) {
            $config->deleteConfig($path, 'default', 0);
        }
        \Mage::app()->getCache()->cleanType('config');
        $reverted = true;
    })
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Custom Expectations
|--------------------------------------------------------------------------
*/

expect()->extend('toBeUnauthorized', function () {
    return $this->toBe(401);
});

expect()->extend('toBeForbidden', function () {
    return $this->toBe(403);
});

expect()->extend('toBeNotFound', function () {
    return $this->toBeIn([404, 410]);
});

expect()->extend('toBeSuccessful', function () {
    return $this->toBeGreaterThanOrEqual(200)->toBeLessThan(300);
});

/**
 * Whether the real-browser (Pest browser plugin / Playwright) toolchain is available.
 * The browser test suite runs as part of the normal pest run, but skips cleanly anywhere
 * Playwright isn't installed (e.g. CI matrix jobs that don't provision it), so it never
 * fails those environments. The plugin launches ./node_modules/.bin/playwright.
 */
function browserTestsReady(): bool
{
    return is_file(dirname(__DIR__) . '/node_modules/.bin/playwright');
}

/**
 * Block until the browser has finished loading the page $selector belongs to.
 *
 * The plugin's own waits are no-ops (waitForEvent/waitForFunction never iterate the generator
 * Client::execute() returns) and navigate() can return on the previous navigation's load event.
 * $selector has to belong to the awaited page and not the one being left, since about:blank and
 * the previous page both report readyState 'complete'; a bare tag name reads as link text.
 */
function waitForPageLoad(object $page, string $selector): object
{
    $page->text($selector);

    $deadline = microtime(true) + 5;
    while ($page->script('document.readyState') !== 'complete') {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException("The page holding [{$selector}] did not finish loading within 5s");
        }
        usleep(50_000);
    }

    return $page;
}

/**
 * Run $script in the page until it returns true, for at most $seconds.
 */
function waitForScript(object $page, string $script, int $seconds = 5): void
{
    $deadline = microtime(true) + $seconds;
    while ($page->script($script) !== true) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException("[{$script}] did not become true within {$seconds}s");
        }
        usleep(50_000);
    }
}

/** A salable, priced, visible simple product page URL, with stock guaranteed for the run. */
function salableProductUrl(): string
{
    $product = Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', 'simple')
        ->addAttributeToFilter('status', 1)
        ->addAttributeToFilter('visibility', ['in' => [3, 4]])
        ->addAttributeToFilter('price', ['gt' => 0])
        ->setPageSize(1)
        ->getFirstItem();

    Mage::getModel('cataloginventory/stock_item')->loadByProduct((int) $product->getId())
        ->setData('use_config_manage_stock', 0)
        ->setData('manage_stock', 0)
        ->setData('is_in_stock', 1)
        ->setData('qty', 1000)
        ->save();

    return '/catalog/product/view/id/' . (int) $product->getId() . '/';
}

/** Fill the billing step, using $firstname to tell one save apart from the next. */
function fillCheckoutBilling(object $page, string $firstname): object
{
    return $page->fill('#billing\\:firstname', $firstname)
        ->fill('#billing\\:lastname', 'Buyer')
        ->fill('#billing\\:email', 'checkout@example.test')
        ->fill('#billing\\:street1', '1 Infinite Loop')
        ->fill('#billing\\:city', 'Cupertino')
        ->select('#billing\\:region_id', 'California')
        ->fill('#billing\\:postcode', '95014')
        ->fill('#billing\\:telephone', '5551234567');
}

/**
 * Turn an admin path into one carrying the secret key its GET validation expects.
 *
 * Admin urls always validate a per-action secret key derived from the session's form key,
 * which the logged-in admin page exposes as window.FORM_KEY. Minting the key from the page
 * lets a test navigate straight to any admin action, which no plain deep link can do.
 *
 * $page must already be on a logged-in admin page. $path is "/frontName/controller/action"
 * with optional extra "/param/value" segments and query string; the controller and action
 * default to "index" exactly like the router, and the key segment is appended after the
 * params, matching the shape the url generator emits.
 */
function adminPathWithSecretKey(object $page, string $path): string
{
    $formKey = (string) $page->script('window.FORM_KEY');
    if ($formKey === '') {
        throw new RuntimeException('window.FORM_KEY is empty; is the page a logged-in admin page?');
    }

    [$pathPart, $query] = array_pad(explode('?', $path, 2), 2, null);
    $segments = explode('/', trim($pathPart, '/'));
    $front = $segments[0];
    $controller = $segments[1] ?? 'index';
    $action = $segments[2] ?? 'index';
    $extra = array_slice($segments, 3);

    $secretKey = Mage::getSingleton('adminhtml/url')->getSecretKey($controller, $action, $formKey);

    $keySegments = [Mage_Adminhtml_Model_Url::SECRET_KEY_PARAM_NAME, $secretKey];
    $path = '/' . implode('/', array_merge([$front, $controller, $action], $extra, $keySegments)) . '/';
    return $path . ($query !== null ? '?' . $query : '');
}

/**
 * Log in to the admin and navigate straight to $path with a minted secret key, returning
 * the page once $readySelector is present.
 */
function adminLoginAndVisit(string $username, string $password, string $path, string $readySelector): object
{
    $page = visit(MahoServer::baseUrl() . '/admin')
        ->fill('#username', $username)
        ->fill('#login', $password)
        ->click('#step1 [type="submit"]');

    waitForPageLoad($page, '.nav-bar:visible');
    $page->navigate(MahoServer::baseUrl() . adminPathWithSecretKey($page, $path));

    return waitForPageLoad($page, $readySelector);
}

/**
 * Create an active admin user with the first group role, so that a browser test can log in with $password.
 * Delete a user with the same name first, which a stopped run can leave.
 */
function createBrowserAdmin(string $username, string $password): void
{
    deleteBrowserAdmin($username);
    $user = Mage::getModel('admin/user')
        ->setUsername($username)
        ->setFirstname('Browser')
        ->setLastname('Test')
        ->setEmail($username . '@example.test')
        ->setPassword($password)
        ->setIsActive()
        ->save();
    $roleId = Mage::getModel('admin/role')->getCollection()
        ->addFieldToFilter('role_type', Mage_Admin_Model_Acl::ROLE_TYPE_GROUP)
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();
    Mage::getModel('admin/user')->load($user->getId())->setRoleIds([$roleId])->saveRelations();
}

/**
 * Delete the admin user $username, if it exists.
 */
function deleteBrowserAdmin(string $username): void
{
    $user = Mage::getModel('admin/user')->loadByUsername($username);
    if ($user->getId()) {
        $user->delete();
    }
}

/*
|--------------------------------------------------------------------------
| Message Queue Helper Functions
|--------------------------------------------------------------------------
|
| Shared by tests in tests/Backend/Integration/Queue/.
|
*/

function queueAdapter(): \Maho\Db\Adapter\AdapterInterface
{
    return Mage::getSingleton('core/resource')->getConnection('core_write');
}

function clearQueueTable(): void
{
    queueAdapter()->delete(\Maho\Queue\QueueManager::tableName());
}

function makeEmailMessage(string $subject = 'Test subject'): Mage_Core_Model_Email_SendMessage
{
    return new Mage_Core_Model_Email_SendMessage(
        subject: $subject,
        body: '<p>Body</p>',
        isPlain: false,
        fromEmail: 'from@example.com',
        fromName: 'From',
        recipients: [['to@example.com', 'To', Mage_Core_Model_Email_Queue::EMAIL_TYPE_TO]],
    );
}

function fetchQueueRows(): array
{
    return queueAdapter()->fetchAll(
        queueAdapter()->select()->from(\Maho\Queue\QueueManager::tableName())->order('message_id ASC'),
    );
}

function agoUtc(int $seconds): string
{
    return gmdate(Mage_Core_Model_Locale::DATETIME_FORMAT, time() - $seconds);
}

/*
|--------------------------------------------------------------------------
| Tax Quote Helpers
|--------------------------------------------------------------------------
|
| Shared by the tax rounding tests in tests/Backend/Integration/Tax/.
|
*/

/**
 * Build a quote with one product for each price, taxed at $rate with $algorithm, with every cart price rule off.
 * With $shippingPrice, the quote ships by flat rate at that price, taxed like the products.
 * The caller starts and rolls back the transaction.
 *
 * @param list<float> $prices
 * @return array{Mage_Checkout_Service_Cart, Mage_Sales_Model_Quote, list<string>, int, string}
 */
function taxedQuote(
    bool $priceIncludesTax,
    float $rate,
    array $prices,
    string $algorithm = Mage_Tax_Model_Calculation::CALC_TOTAL_BASE,
    string $productType = Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL,
    ?float $shippingPrice = null,
): array {
    $store = setStoreDisplayCurrency('USD', 'USD');
    $storeId = (int) $store->getId();
    $websiteId = $store->getWebsiteId();
    Mage::app()->setCurrentStore($storeId);
    foreach ([
        Mage_Weee_Helper_Data::XML_PATH_FPT_ENABLED => '0',
        Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_AFTER_DISCOUNT => '1',
        Mage_Tax_Model_Config::CONFIG_XML_PATH_DISCOUNT_TAX => '1',
        Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX => $priceIncludesTax ? '1' : '0',
        Mage_Tax_Model_Config::XML_PATH_ALGORITHM => $algorithm,
        Mage_Tax_Model_Config::CONFIG_XML_PATH_DEFAULT_COUNTRY => 'US',
    ] as $path => $value) {
        $store->setConfig($path, $value);
    }
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->update(Mage::getSingleton('core/resource')->getTableName('salesrule/rule'), ['is_active' => 0]);

    $name = 'Tax rounding ' . uniqid();
    $productClass = Mage::getModel('tax/class')->setClassType(Mage_Tax_Model_Class::TAX_CLASS_TYPE_PRODUCT)->setClassName($name)->save();
    $productClassId = (int) $productClass->getId();
    $customerClassId = (int) Mage::getModel('customer/group')->getTaxClassId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
    $taxRate = Mage::getService('tax/rate')->save(Mage::getModel('tax/calculation_rate')
        ->setCode($name)->setTaxCountryId('US')->setTaxPostcode('*')->setRate($rate));
    Mage::getService('tax/rule')->save(Mage::getModel('tax/calculation_rule')->setCode($name)
        ->setPriority(0)->setPosition(0)->setTaxCustomerClass([$customerClassId])
        ->setTaxProductClass([$productClassId])->setTaxRate([(int) $taxRate->getId()]));

    $cart = Mage::getService('checkout/cart');
    $quote = $cart->create(null, $storeId)->setCustomerGroupId(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);
    $taxAddress = ['country_id' => 'US', 'region_id' => 12, 'postcode' => '90210'];
    $quote->getBillingAddress()->addData($taxAddress);
    $quote->getShippingAddress()->addData($taxAddress);
    $skus = [];
    foreach ($prices as $price) {
        $product = Mage::getModel('catalog/product')->setStoreId(0);
        $product->setAttributeSetId($product->getDefaultAttributeSetId())
            ->setTypeId($productType)->setWeight(1)
            ->setSku('tax-rounding-' . uniqid())->setName($name)->setPrice($price)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
            ->setTaxClassId($productClassId)->setWebsiteIds([$websiteId])
            ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 20])
            ->save();
        $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($product->getId());
        $skus[] = $product->getSku();
        $cart->addProduct($quote, $product, new Maho\DataObject(['qty' => 1]), save: false);
    }
    if ($shippingPrice !== null) {
        foreach ([
            Mage_Tax_Model_Config::CONFIG_XML_PATH_SHIPPING_INCLUDES_TAX => $priceIncludesTax ? '1' : '0',
            Mage_Tax_Model_Config::CONFIG_XML_PATH_SHIPPING_TAX_CLASS => (string) $productClassId,
            'carriers/flatrate/active' => '1',
            'carriers/flatrate/type' => 'O',
            'carriers/flatrate/price' => (string) $shippingPrice,
            'carriers/flatrate/sallowspecific' => '0',
        ] as $path => $value) {
            $store->setConfig($path, $value);
        }
        $quote->getShippingAddress()->setCollectShippingRates(true)->setShippingMethod('flatrate_flatrate');
    }
    return [$cart, $quote, $skus, $websiteId, $name];
}

/*
|--------------------------------------------------------------------------
| Display Currency Helpers
|--------------------------------------------------------------------------
|
| Shared by the display-currency regression tests (issue #1238) in
| tests/Backend/Integration/.
|
*/

/**
 * Reset per-process currency state Mage::reset() misses: the code a store
 * session may hold in $_SESSION, and the rate lookups memoised in a class
 * static, which otherwise leak between tests in both directions (a cached
 * "no rate" mis-converts a later test; a cached rate silently skips these).
 */
function resetCurrencyState(): void
{
    foreach (array_keys($_SESSION ?? []) as $namespace) {
        if (is_string($namespace) && str_starts_with($namespace, 'store_') && is_array($_SESSION[$namespace])) {
            unset($_SESSION[$namespace]['currency_code']);
        }
    }

    // The admin order-create session is a separate namespace and carries a
    // currency of its own; left behind it gives a later test an unexplained
    // order currency and store.
    unset($_SESSION['adminhtml_quote']);

    // StoreContext holds the resolved store and requested currency in class statics, which
    // Symfony resets between requests and one long test process does not
    (new Maho\ApiPlatform\Service\StoreContext())->reset();

    Mage_Directory_Model_Resource_Currency::clearRateCache();
}

/** Point a store at a display currency in-memory, clearing the stale memos and session code. */
function setStoreDisplayCurrency(string $default, string $allowed, int $storeId = 1): Mage_Core_Model_Store
{
    $store = Mage::app()->getStore($storeId);

    resetCurrencyState();
    $store->setConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_ALLOW, $allowed);
    $store->setConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_DEFAULT, $default);
    foreach (['available_currency_codes', 'disallowed_base_currency_code_index', 'serveable_currency_rates', 'current_currency', 'requested_currency_code', 'default_currency', 'base_currency'] as $memo) {
        $store->unsetData($memo);
    }

    return $store;
}

/**
 * A website of its own with one store group and one store, for the price derivation tests. Each
 * file passes a code of its own, so a website one file leaks never collides with another's.
 */
function createPriceWebsite(string $code, int $sortOrder = 90): Mage_Core_Model_Website
{
    /** @var Mage_Core_Model_Website $website */
    $website = Mage::getModel('core/website')->load($code, 'code');
    if ($website->getId()) {
        return $website;
    }

    $name = ucwords(str_replace('_', ' ', $code));
    $website = Mage::getModel('core/website')
        ->setCode($code)
        ->setName($name . ' Website')
        ->setSortOrder($sortOrder)
        ->save();

    $group = Mage::getModel('core/store_group')
        ->setWebsiteId((int) $website->getId())
        ->setName($name . ' Group')
        ->setRootCategoryId(Mage::app()->getStore(1)->getRootCategoryId())
        ->save();

    $store = Mage::getModel('core/store')
        ->setCode($code)
        ->setWebsiteId((int) $website->getId())
        ->setGroupId((int) $group->getId())
        ->setName($name . ' Store')
        ->setIsActive()
        ->setSortOrder($sortOrder)
        ->save();

    $website->setDefaultGroupId((int) $group->getId())->save();
    $group->setDefaultStoreId((int) $store->getId())->save();
    Mage::app()->reinitStores();

    return Mage::getModel('core/website')->load($code, 'code');
}

/**
 * Price scope and the website's base currency, in memory only: a test that wrote core_config_data
 * would leave the whole install on website price scope if it died mid-run. The eav config is
 * cleared because the price attribute's scope is decided by its backend when the attribute is built.
 */
function configurePriceWebsite(string $code, string $currency, int $scope = 1): void
{
    Mage::getConfig()->setNode('websites/' . $code . '/catalog/price/scope', $scope);
    Mage::getConfig()->setNode('websites/' . $code . '/currency/options/base', $currency);
    foreach (Mage::app()->getStores(true) as $store) {
        $store->setConfig('catalog/price/scope', $scope);
    }
    Mage::app()->getStore($code)->setConfig('currency/options/base', $currency);
    Mage::getSingleton('eav/config')->clear();
}

/** Price scope back to global, for every store, after configurePriceWebsite(). */
function restorePriceScope(string $code): void
{
    Mage::getConfig()->setNode('websites/' . $code . '/catalog/price/scope', 0);
    foreach (Mage::app()->getStores(true) as $store) {
        $store->setConfig('catalog/price/scope', 0);
    }
    Mage::getSingleton('eav/config')->clear();
}

/**
 * In afterEach, not afterAll: afterAll runs after Mage::reset(), so a delete there fatals and the
 * website leaks into every later test file.
 */
function deletePriceWebsite(string $code): void
{
    $website = Mage::getModel('core/website')->load($code, 'code');
    if (!$website->getId()) {
        return;
    }

    // A store, a group and a website refuse a delete outside the admin store
    $currentStoreCode = Mage::app()->getStore()->getCode();
    Mage::app()->setCurrentStore(Mage_Core_Model_Store::ADMIN_CODE);
    try {
        foreach ($website->getStores() as $store) {
            $store->delete();
        }
        foreach ($website->getGroups() as $group) {
            $group->delete();
        }
        $website->delete();
    } finally {
        Mage::app()->reinitStores();
        Mage::app()->setCurrentStore($currentStoreCode === $code ? Mage_Core_Model_Store::ADMIN_CODE : $currentStoreCode);
    }
}

/** Remove every stored rate into the given currencies and forget the memoised ones. */
function dropCurrencyRates(string ...$currencies): void
{
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->delete(
        $resource->getTableName('directory/currency_rate'),
        ['currency_to IN (?)' => $currencies],
    );
    Mage_Directory_Model_Resource_Currency::clearRateCache();
}

/**
 * An enabled, visible simple product priced at default scope and assigned to website 1 (plus the
 * given one, when passed); $data adds or overrides attributes before the save (e.g. stock_data,
 * group_price, tax_class_id).
 *
 * @param array<string, mixed> $data
 */
function createPriceWebsiteProduct(string $skuPrefix, float $price, ?Mage_Core_Model_Website $website = null, array $data = []): Mage_Catalog_Model_Product
{
    /** @var Mage_Catalog_Model_Product $product */
    $product = Mage::getModel('catalog/product');
    $product->addData($data)
        ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->setSku($skuPrefix . '-' . uniqid())
        ->setName(ucwords(str_replace('-', ' ', $skuPrefix)) . ' Product')
        ->setPrice($price)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds($website ? [1, (int) $website->getId()] : [1])
        ->save();

    return $product;
}

/** Skip unless the store's base currency is USD; returns the store. */
function requireUsdBaseStore(int $storeId = 1): Mage_Core_Model_Store
{
    $store = Mage::app()->getStore($storeId);
    if ($store->getBaseCurrencyCode() !== 'USD') {
        test()->markTestSkipped('Test expects USD base currency on store ' . $storeId);
    }
    return $store;
}

/** Switch to a display currency with no imported rate; skips when this install has one. */
function useNoRateDisplayCurrency(string $display = 'GBP', string $allowed = 'USD,GBP', int $storeId = 1): Mage_Core_Model_Store
{
    requireUsdBaseStore($storeId);
    $store = setStoreDisplayCurrency($display, $allowed, $storeId);

    if ((float) Mage::helper('directory')->getRate($store->getBaseCurrencyCode(), $display) > 0) {
        test()->markTestSkipped('This install has a USD to ' . $display . ' rate, so there is no fallback to observe');
    }

    return $store;
}

/** Switch a store to EUR display currency in-memory and return the USD→EUR rate. */
function useEurDisplayCurrency(int $storeId = 1): float
{
    $store = requireUsdBaseStore($storeId);

    setStoreDisplayCurrency('EUR', 'USD,EUR', $storeId);

    $rate = (float) Mage::helper('directory')->getRate($store->getBaseCurrencyCode(), 'EUR');
    if ($rate <= 0 || $rate === 1.0) {
        test()->markTestSkipped('USD→EUR rate not available or trivially 1');
    }

    expect($store->getCurrentCurrencyCode())->toBe('EUR');

    return $rate;
}

/** Shared cart fixture. Price >= 10 so ten units always exceed the 50.00 gift card balance. */
function loadSimplePricedProduct(): Mage_Catalog_Model_Product
{
    $collection = Mage::getResourceModel('catalog/product_collection')
        ->addWebsiteFilter([1])
        ->addAttributeToFilter('type_id', 'simple')
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->addAttributeToFilter('price', ['gteq' => 10]);

    // The callers cart this product and restore its stock afterwards, so it needs a stock row.
    // The sort keeps the choice the same on every backend, where an unordered select does not.
    Mage::getSingleton('cataloginventory/stock')->addInStockFilterToCollection($collection);

    $productId = $collection
        ->addAttributeToSort('entity_id', 'ASC')
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();

    if (!$productId) {
        test()->markTestSkipped('No priced simple product available');
    }

    return Mage::getModel('catalog/product')->setStoreId(1)->load($productId);
}

/** Save a store-1 quote with a US shipping address; totals collect at the current display currency. */
function createPricedQuote(Mage_Catalog_Model_Product $product, int $qty = 2): Mage_Sales_Model_Quote
{
    $quote = Mage::getModel('sales/quote');
    $quote->setStoreId(1);
    $quote->addProduct($product, $qty);
    $quote->getShippingAddress()
        ->setCountryId('US')
        ->setRegionId(12)
        ->setPostcode('90210')
        ->setCollectShippingRates();
    $quote->collectTotals();
    $quote->save();

    return $quote;
}

/** A store-1 quote complete enough to be placed: both addresses, a shipping method and a payment. */
function createPlaceableQuote(Mage_Catalog_Model_Product $product, int $qty = 2): Mage_Sales_Model_Quote
{
    $quote = Mage::getModel('sales/quote');
    $quote->setStoreId(1);
    $quote->setIsActive();
    $quote->addProduct($product, $qty);

    foreach ([$quote->getBillingAddress(), $quote->getShippingAddress()] as $address) {
        $address->setCountryId('US')
            ->setRegionId(12)
            ->setPostcode('90210')
            ->setFirstname('Test')
            ->setLastname('Customer')
            ->setStreet('123 Test St')
            ->setCity('Beverly Hills')
            ->setTelephone('555-1234')
            ->setEmail('historical-rates@example.com');
    }
    $quote->getShippingAddress()->setCollectShippingRates()->setShippingMethod('flatrate_flatrate');
    $quote->getPayment()->importData(['method' => 'checkmo']);

    $quote->collectTotals();
    $quote->save();

    return $quote;
}

/**
 * Merge extra queue config the way another module's config.xml would, run the
 * assertions, then restore the original config exactly (a snapshot, so merging
 * into an existing node does not delete it on the way out).
 *
 * @param callable():void $body
 */
function withQueueConfig(string $xml, callable $body): void
{
    $node = Mage::getConfig()->getNode('global/queue');
    $snapshot = new Maho\Simplexml\Element($node->asXML());
    $node->extend(new Maho\Simplexml\Element($xml), true);
    \Maho\Queue\QueueManager::reset();

    try {
        $body();
    } finally {
        foreach (array_keys((array) $node->children()) as $child) {
            unset($node->{$child});
        }
        $node->extend($snapshot, true);
        \Maho\Queue\QueueManager::reset();
    }
}

/**
 * The state a fixture order must carry for a status: an order refuses a status that
 * is not assigned to its state, so a fixture derives one from the other.
 */
function orderStateForStatus(string $status): string
{
    foreach (Mage::getSingleton('sales/order_config')->getStatusStates($status) as $state) {
        return (string) $state->getState();
    }
    throw new InvalidArgumentException("No order state has the status \"$status\" assigned");
}

/**
 * Run $call with the E_USER_DEPRECATED notices silenced, for a test that calls a deprecated
 * method on purpose. Developer mode turns the notice of #[\Deprecated] into an exception.
 *
 * @template T
 * @param callable(): T $call
 * @return T
 */
function withoutDeprecations(callable $call): mixed
{
    $level = error_reporting(error_reporting() & ~E_USER_DEPRECATED);

    try {
        return $call();
    } finally {
        error_reporting($level);
    }
}
