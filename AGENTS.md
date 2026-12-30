# AGENTS.md

Maho is an open-source ecommerce platform forked from OpenMage. It keeps the Magento 1
MVC/module/layout architecture but has replaced the entire Zend/Varien legacy with PHP 8.5+,
Symfony components, Doctrine DBAL, and Monolog.

## Essential Commands

```bash
composer lint                      # All linters (cs-fixer, rector, phpstan) in dry-run; lint:* runs one
vendor/bin/php-cs-fixer fix        # Apply code style fixes to .php (writes changes)
vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.phtml.php   # Same, for .phtml
vendor/bin/rector                  # Apply rector fixes (writes changes)

composer test                      # Full suite. SLOW and battery-hungry; see Testing before running
composer test -- --testsuite=Backend   # One suite: Install|Backend|Frontend|Api|Browser
composer test:pgsql                # Same, against PostgreSQL (also: test:sqlite)

./maho cache:flush                 # Flush all caches
./maho index:reindex:all           # Reindex all indexes
./maho db:query "QUERY"            # One-shot SQL query

./maho dev:frontend:theme:build    # Compile the Tailwind skins (--theme, --watch)
./maho dev:admin:theme:build       # Compile the Tailwind admin skin (--watch)
./maho dev:frontend:theme:create   # Scaffold a new theme
./maho dev:frontend:theme:export   # Write the admin theme settings out as a theme.css
npm install                        # Build toolchain, also copies the pinned JS libs into public/js

./maho import:sample-data          # Install a whole sample data package
./maho list import                 # One importer per entity (products, customers, cms, ...)
```

## Architecture

### Key paths

- `app/code/core/Mage/`: legacy core modules. `app/code/core/Maho/`: new modules go here
- `lib/Maho/`: `Maho\*` library code (DBAL adapter, config attributes)
- `lib/Maho/Import/`: CSV importers behind the `import:*` commands and the sample data installer
- `lib/MahoCLI/Commands/`: `./maho` CLI commands
- `public/skin/frontend/`: Tailwind theme sources under `base/default/src/`, compiled bundles
  committed next to them; see the README in that folder
- `public/skin/adminhtml/default/default/src/`: Tailwind and daisyUI sources of the admin skin; see
  Admin theme below
- `.claude/skills/`: project skills, such as `assistant-benchmark`, which measures the answers of the
  admin assistant before and after a change to its prompt, its tools or the docs

### Database access (Doctrine DBAL)

Replaces all Zend_Db components. Adapter: `Maho\Db\Adapter\AdapterInterface`.
Query builder: `Maho\Db\Select` (wraps Doctrine QueryBuilder).

```php
$adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
$select = $adapter->select()
    ->from(['p' => 'catalog_product'], ['entity_id', 'sku'])
    ->where('status = ?', 1)
    ->order('created_at DESC');

// Raw SQL expressions
$select->columns(['total' => new Maho\Db\Expr('COUNT(*)')]);

// Direct queries
$result = $adapter->fetchAll($select);
$adapter->insert('table_name', ['column' => 'value']);
$adapter->update('table_name', ['column' => 'new_value'], 'id = 1');
$adapter->delete('table_name', 'id = 1');
```

**Portability matters**: the test suite runs against MySQL, PostgreSQL, and SQLite. Prefer the
query builder and adapter helpers over raw SQL strings; avoid MySQL-only syntax and functions.

### Schema changes

**Never modify historical install or upgrade scripts**: they are immutable snapshots of the
schema at a given version. To change the schema, bump the module version in `etc/config.xml`
and add a new `upgrade-X.Y.Z-A.B.C.php` (or `maho-X.Y.Z.php`) script. Fresh installs run
install plus every upgrade in sequence, so the new script repairs both fresh and existing
installs. This applies even to "obvious cleanups" (e.g. adding a missing explicit `default`).

**Declarative tables**: `sql/schema.php` returns a closure that takes a DBAL `SchemaEditor`. Add a
table with `$schema->addTable(Table::editor()->...->create())`. Extend a table of another module
with `$schema->modifyTableByUnquotedName()`. Add a column with `Maho\Db\Schema::column()`: it takes
the name, the type, and named arguments for the `ColumnEditor` setters. Do not use the DBAL `Schema`,
`Table` or `Column` mutators: DBAL 4.5 deprecates them. Leave index and foreign key names unset, and pass the
`Index::editor()` itself (not its `create()`): DBAL names the index, `Collector` names the foreign key.

**Renames** are invisible to a structural diff, so declare them in `sql/schema.php` on the
table the rename produced. Rename the object as usual, then record what it used to be called:

```php
Table::editor()
    ->setUnquotedName('sales_flat_order')
    ->setOptions(Schema::renamed(from: 'sales_order', columns: ['customer_email' => 'customer_mail']))
```

`from:` and each `columns:` value take one name or a newest-first list: a column renamed `a` to
`b` to `c` declares `['b', 'a']`. The `Renamer` class docblock describes when a rename runs.
Drop entries once upgrades from that release are no longer supported.

**Never use a vendor prefix in an identifier.** A table, a store-config section, a cron id and an
observer id take the name of the module or the domain, not `maho` or `mage`: `blog_post_entity`,
`feedmanager_feed`, `paypal_webhook_event`, section `feedmanager`. A former name recorded through
`Schema::renamed()` is the one exception, since it must stay verbatim.
`tests/Backend/Unit/Maho/NamingConventionTest.php` enforces this for core modules.

### Typed accessors

Accessors are real typed methods, not `@method` lines; `#1283` tracks the conversion, wave by wave.
Raw data lives in `_data`, and the accessor is where the type applies:

```php
public function getStoreId(): ?int
{
    $value = $this->getData('store_id');
    return $value === null ? null : (int) $value;
}

public function setStoreId(?int $value): static
{
    return $this->setData('store_id', $value);
}

public function setIsActive(?bool $value = true): static
{
    return $this->setData('is_active', $value);
}
```

- The type comes from the column in `sql/schema.php`. Without a table, it comes from what the
  callers write, and the old annotation is checked against them, not trusted.
- A SMALLINT column that holds only 0 and 1 is `?bool` in the accessor: the getter casts `(bool)`,
  the setter takes `?bool`, and the adapter stores 0/1. A column with more states stays `?int`.
- A setter whose only parameter is `?bool` defaults it to `true`, so `setIsActive()` reads as the
  sentence it is and only the negative case spells its argument. A union that mixes a flag with a
  value, such as `bool|float`, takes no default. A parent and its overrides carry the same default,
  or PHP rejects the signature.
- Getters are nullable, since a new model holds no data. Bodies call `getData()`, never
  `_getData()`: some models decrypt or override in `getData()`.
- Setters take the narrow type (a union for polymorphic values, never `mixed`) and return `static`.
- `has` and `uns` stay on `__call`. A session getter keeps `bool $clear = false` and forwards it
  to `getData()`.
- Read every call site: a `getFoo(true)` that `__call` forwarded becomes an `arguments.count`
  error. Fix the method: Maho has no PHPStan baseline, so CI fails on every new error.
- A parent and its subclasses convert in one commit when a subclass overrides the accessor.

### Configuration via PHP attributes

Observers, cron jobs, routes, message handlers, Tailwind sources, and API resources are declared
with PHP attributes in `lib/Maho/Config/`, **not** in XML. They are compiled into
`vendor/composer/maho_*.php`, so **run `composer dump-autoload` after any change**. See each
attribute class's docblock for the full parameter list.

```php
#[Maho\Config\Observer('catalog_product_save_after')]
public function handleEvent(\Maho\Event\Observer $observer) {}

#[Maho\Config\Observer('event_name', area: 'frontend')]
public function handleFrontendEvent(\Maho\Event\Observer $observer) {}

#[Maho\Config\CronJob('my_cron_job', schedule: '0 2 * * *')]
public function runJob(Mage_Cron_Model_Schedule $schedule) {}

#[Maho\Config\MessageHandler]
public function __invoke(My_Module_Model_SomeMessage $message): void {}

// Storefront HTML in the database, whose classes the Tailwind content build compiles
#[Maho\Config\TailwindSource('my_entity', model: My_Module_Model_Entity::class, fields: ['content'])]
public function getTailwindContent(): iterable {}
```

- Prefer the global area (default, omit `area:`) unless the observer must be area-restricted
- REST/GraphQL resources use `#[Maho\Config\ApiResource]`, a drop-in subclass of API Platform's
  `ApiResource` that adds Maho permission metadata (`mahoLabel`, `mahoSection`, `mahoOperations`,
  `mahoCustomerScoped`). Most `maho*` fields are auto-derived; set them only when the default is
  wrong. See `app/code/core/Mage/Core/Api/Store.php` for a worked example.
- A property whose valid values live in the store (a layout code, a store view code, a customer
  group) names its source with `extraProperties: [EnumSource::KEY => 'page/source_layout']` on
  `#[ApiProperty]`. The schema factories turn the live list into an `enum` for OpenAPI and the
  MCP tools, so a client picks from a closed list. The source is a model alias with
  `toOptionArray()`, an `alias::method` pair, a `Class::method` callable or an inline list for a set
  that code defines; see `Maho\ApiPlatform\Metadata\EnumSource` and `ValueLists`. Never use
  `openapiContext: ['enum' => …]`: it reaches the OpenAPI document only.
- Writes follow HTTP. PATCH (`application/merge-patch+json`) changes a record: only the fields in the
  body change, and `null` resets a field to the value of a new record. Do not give a record a PUT: a
  PUT replaces the record, so it erases each field that the client leaves out. Use PUT only when the
  body is always complete, such as a list of tier prices or one configuration value. A
  processor that writes from the DTO needs `read: false` on the `Patch`: the serializer then builds a
  DTO with the sent values only.
- A `null` in a PATCH gives the value that a POST without the field gives: the default value, or empty when there is
  no default, or an error when the field is required. A 200 that ignores a `null` is a defect. The property default does
  this for a resource that the serializer reads (`PropertyDefaults`). A processor that reads the body itself takes the
  value from the new model of the service (`newRule()`, `newOption()`). The service holds the default values of a new
  record, never the processor: another transport needs them too. An empty text always means empty
- Every REST write refuses an unknown field, a read-only field and a value of the wrong type with one
  400 that names each field (`StrictBodyResourceMetadataCollectionFactory`). Do not set
  `allow_extra_attributes` in a core resource. A read-only property with a writable twin names it with
  `extraProperties: ['writeAs' => 'isActive']`, so that the error tells the client what to write. A
  body that is not the resource (an action such as `/orders/{id}/comments`) takes `deserialize: false`
  and an inline `openapi:` request body, and the processor checks its keys with
  `rejectUnknownFields()` and a constant list. Never add an input class for it. `OPEN_BODIES` lists the
  older actions that still skip the check: it only shrinks
- A REST list refuses an unknown query parameter with a 400. Declare each filter that the provider reads with
  `parameters: ['state' => new ListFilter('...')]` on the `GetCollection`. The args of the GraphQL `collection_query`
  are filters of the list on the base path already. The filters reach OpenAPI and the MCP tool from there
- A `POST` that creates a record answers 201 (the default). A `POST` that runs an action on a record that exists takes
  `status: 200`
- Pick the status code by what went wrong (RFC 9110). 400: the request cannot be read, such as
  invalid JSON, a value of the wrong type or shape, or a bad query string or header. 401: the client
  did not prove who it is. 403: the client is known and may not do the action. 404: the record in
  the URL does not exist. 409: the state of the record does not allow the action. 422: any other
  problem in the body, such as a missing field, a value out of range or an unknown ID. An API class
  outside `Maho_ApiPlatform` throws only two exceptions of its own, both for a request that it
  cannot read: `BadRequestHttpException` and `ValidationException::requiredField()`. Every other
  status comes from a `Mage_Core_Exception` subclass (see Services), which `ApiExceptionListener`
  maps. The OAuth token endpoints keep the 400 of RFC 6749. Never catch an exception only to throw
  it again with another status, and an unexpected exception must stay a 500
- A processor reads a value that the serializer does not type (an alias, a key that no property declares, an entry of an
  array, a GraphQL variable) through `Maho\ApiPlatform\Http\RequestInput`, never with an `(int)` or `(bool)` cast. A value of
  the wrong type then answers 400 with the name of the field
- A resource whose writes go through a service maps to its model with the Symfony ObjectMapper: a
  class `#[Map(target: Model::class)]` and a `#[Map]` on each DTO property (a model keeps its data
  in `_data`, so implicit mapping finds nothing and writes nothing). A read-only property takes
  `#[Map(if: new TargetClass(self::class))]`. The provider returns models (a `Post` sets `read: true`
  and gets the new model from the service), and the processor receives the model and calls the
  service. `Maho\CustomerSegmentation\Api\CustomerSegment` is the worked example
- An HTTP QUERY collection operation (`ApiPlatform\Metadata\Query`, RFC 10008) receives its body as
  `$context['filters']` through `Maho\ApiPlatform\State\QueryBodyFiltersProvider`, so a provider
  serves GET and QUERY with one code path. Import it as `HttpQuery` next to the GraphQL `Query`.

### Routing

Routes are declared with `#[Maho\Config\Route]` on controller action methods. The attribute is
repeatable: stack multiple attributes for multiple paths or method lists.

```php
#[Maho\Config\Route('/catalog/product/view/{id}', name: 'catalog.product.view', methods: ['GET'], requirements: ['id' => '\d+'])]
public function viewAction() { ... }
```

`area` is auto-detected from the controller base class: descendants of
`Mage_Adminhtml_Controller_Action` / `Maho\Controller\AdminAction` → `adminhtml`;
`Mage_Install_Controller_Action` / `Maho\Controller\InstallAction` → `install`; everything
else → `frontend`. Override only when needed.

**Admin routes**: the compiler resolves the admin frontName at runtime (`use_custom_admin_path`),
so never hard-code it. Both forms compile to the same route: a bare path
(`#[Route('/catalog/product/edit/{id}')]`, compiler prepends `{_adminFrontName}/`) and an
`/admin`-prefixed path (compiler substitutes the leading `/admin`). Core admin controllers use
the `/admin`-prefixed form for visual continuity with the URL.

### Overriding controllers

**Subclass the controller you want to override.** The compiler repoints the routes of the base
at any subclass that declares no `#[Route]` of its own. This works in every area, with no XML.

```php
class My_Module_Checkout_CartController extends Mage_Checkout_CartController { /* override actions */ }
```

- Several overrides of one controller form a single chain (B extends A extends Core), and the
  most-derived class wins. Two sibling subclasses of one base are a conflict: make one extend
  the other.
- A subclass that adds **new** actions needs its own `#[Route]` for them. In the admin area, keep
  the controller segment of the path equal to the base's: the admin secret key is keyed on it.
- A legacy XML `<routers>` chain still wins over the compiled override. Migrate it with
  `./maho legacy:migrate-routes`.

### Other key systems

- **CLI commands**: one class per command under `lib/MahoCLI/Commands/`, extending `BaseMahoCommand`. Declare
  the input on `__invoke()` with `#[Argument]` and `#[Option]` parameters; there is no `configure()` and no
  `execute()`. A parameter named `$jobCode` maps to `--job-code` unless `name:` is set. Inject
  `OutputInterface`, `InputInterface` or `SymfonyStyle` as plain parameters when needed:

  ```php
  public function __invoke(
      OutputInterface $output,
      #[Argument(description: 'Job code', name: 'job_code')] ?string $jobCode = null,
      #[Option(description: 'Unlock every schedule', name: 'all')] bool $unlockAll = false,
  ): int {
  ```

  Every input of a command is an argument or an option, so that a script runs it in one line with `-n`. A
  person in a terminal gets a question for each required argument that is missing: put `#[Ask]` on a typed
  value (`hidden: true` for a password), and ask a choice from the store in an `#[Interact]` method that
  calls `initMaho()` first. `__invoke()` asks only a question that depends on the data it loaded, and only
  when `$input->isInteractive()`. A confirmation before a change takes `--force` (`-f`).
- **Async queue**: `\Maho\Queue\QueueManager::dispatch($messageDto)` queues a flat DTO for a
  `#[Maho\Config\MessageHandler]` method (message class inferred from the first parameter type);
  cron keeps a detached `queue:work` worker alive per pool, with retries/backoff and an admin
  grid under System > Message Queue. Worker pools split latency classes: `fast` is resident,
  `slow` is the on-demand catch-all. Pass `queue:` to `dispatch()`, then route that queue with
  `<global><queue><routing><yourqueue>fast</yourqueue></routing></queue></global>`; anything
  unrouted lands in the catch-all, so a long-running handler never blocks short ones. Pool
  resourcing (count, memory/time limits, idle timeout) lives under `global/queue/pools`. A crash
  parks a claimed message for an operator instead of redelivering it: retry or discard it in the
  grid. A handler may run as long as it needs: the worker refreshes its claim on Symfony's
  keepalive alarm, so only a worker that actually died is reported as abandoned (the refresh
  needs pcntl and cannot land while the handler holds an open transaction on the shared
  connection, so such a worker can be misreported after 5 minutes). Worker startup
  failures land in `var/log/queue-worker.log`; production installs should prefer supervisord or
  systemd over the cron watchdog
- **Storage mounts**: `Mage::getStorage('media')` returns a `\Maho\Storage\Mount`, a Flysystem
  filesystem with a name. A file that must be shared between nodes (media, sitemaps, Dataflow
  profile files, import and export working files, feed batch state) goes through a mount; cache,
  session, log, tmp and locks stay on plain PHP filesystem calls. A module declares its mount
  under `<global><storage><mounts>` in its `config.xml`, and it declares only a directory that it
  writes itself: `<dir>` names a directory Maho already knows, such as `var` or `media`, and an
  optional `<path>` is the directory below it. A private file, such as a customer upload or a
  paid download, goes to its own mount with no `<url_type>`, never to `media`: a `media` bucket
  is public. `local.xml` overrides any mount by name with an
  `<adapter>` block (see `local.xml.template`). Maho builds `local`, `s3`, `gcs` and `azure`, and
  installs only `local`: every remote type needs the Composer package that Maho suggests.
  Cloud semantics are not hidden: `move()` on S3 is copy plus delete, a deep `listContents()`
  returns folders on some adapters only (use `listFiles()` for the files), and there are no
  locks, no seek and no partial reads, so review each migrated call site. `moveAtomic()` writes a file that a web server or a crawler can read at
  any moment: temp key plus rename on disk, one put on S3. An upload never touches a local
  directory: `$uploader->saveToStorage(Mage::getStorage('media'), 'catalog/category')` streams
  the PHP temp file to the mount with the same name rules as `save()`, and a model that later
  reads or deletes that file checks the stored name with `\Maho\Io::getPathWithinMount()` first
- **Services** (#1348): a flow that two or more transports start (an admin controller, the API, a CLI
  command) keeps its rules in one service class under `<Module>/Service/`, declared under
  `<global><services>` and resolved with `Mage::getService('group/name')`, never `new`. A write that
  the API offers as an operation of its own (a tier price, a bundle option, a downloadable link) gets
  a service too, when the API is its only transport. No interface,
  no base class, no constructor and no property: a `<rewrite>` extends the service, so the class is
  the contract, and one instance serves every call. Name the methods `getById()` (it throws when the
  record does not exist), `save()`, `delete()`, plus one verb for each other action (`refresh()`). A
  service takes and returns models, never a request or a session: the transport writes its input into
  the model through the typed setters, and the service checks and saves it. A service does not know
  which transport calls it: no `isAdmin()`, no enum of transports, no helper of the API module. A rule
  that depends on the role of the caller takes `Mage_Checkout_Model_Actor` (`Customer`, `Staff`). A
  gate takes the fields that the client sent and runs for every transport, never a value that is
  null "when the transport already did the check": `Mage::helper('core')->assertCaptcha($fields)`,
  `isHoneypotTriggered($fields)`. The switch that turns one endpoint on or off stays in its transport.
  Put each rule in its layer. A model or a resource model holds an invariant of one record, so that
  an importer that saves the model gets it. A service holds a gate, a rule over several models and a
  side effect (an email, an event, a reindex). A rule of the admin form, such as a list of values
  that an extension can add to, stays out of `_beforeSave()`: read the list from the configuration.
  Use the shared code, not a copy: `load()` of a model finds no row for an ID that the column cannot
  hold, so a service needs no guard; `Mage_Core_Exception_Input::assertValid()` and
  `addValidationResult()` turn the result of `validate()` into field errors; `attemptOrThrow()` and
  `throwIfTooManyAttempts()` of the rate limiter throw the 429. A service never throws an HTTP
  exception. Pick the exception by what went wrong (RFC 9110):
  `Mage_Core_Exception_Unauthorized` (401, with an error code) when the client did not prove who it
  is (a wrong password, a missing second factor),
  `Mage_Core_Exception_NoSuchEntity` (404) when the record that the URL names does not exist,
  `Mage_Core_Exception_Conflict` (409) when the current state of the record does not allow the action
  (an order that is already canceled, an email that another customer uses, a lock that another request
  holds), `Mage_Core_Exception_Forbidden` (403) when the store does not allow this client to do the action
  (a guest where only customers can subscribe), `Mage_Core_Exception_Input` (422 with `details.errors`)
  for errors of named fields,
  `Mage_Core_Exception_TooManyRequests` (429 with `Retry-After`) when a rate limit refuses the client, and a
  plain `Mage_Core_Exception` (422) for any other content that the service cannot accept, such as an
  unknown SKU in the body. 400 is for a malformed request only, which the transport detects. A
  `\RuntimeException` is a server fault (500), so a transport never turns it into a client error, and
  a transport never catches a `Mage_Core_Exception` only to throw it again with another status.
  `ApiExceptionListener` maps these for REST and `MageExceptionNormalizer` for GraphQL, with the same
  `details` and retry delay. Code that reads the request (a path, a body, the API Platform context)
  stays in the transport, as `Mage\Checkout\Api\CartRequest` does. The store restriction of an API
  token is checked at the API edge, and a service that needs the allowed stores takes them as data.
  `tests/Backend/Unit/Maho/ServiceLayoutTest.php` enforces the layout. `LayeringConventionTest.php`
  beside it fails on a status that a transport decides (an HTTP exception outside the API), on a
  `save()` or a `delete()` of a model in a transport, on a rate limit or a honeypot check in a
  transport, and on the request, the session, the area or the API module in a service. Each rule has
  two lists. The allowlist is debt and only shrinks: the pull request that fixes a file lowers or
  removes the entry of that file. The permanent list holds what stays, each entry with its reason,
  and a new entry needs a decision of a maintainer. A flow that only one transport starts can keep
  its write in that transport, with an entry in the list
- **Docs**: a module keeps the pages about its feature in its own folder and declares them in its
  `config.xml`, one folder for each audience: `<global><docs><user>docs/user</user></docs></global>`.
  `user` is the person who works in the admin, `developer` writes code, `sysadmin` runs the
  server, and `api` calls the API of the store. Maho stores the declaration under the module name when it loads the module, so a disabled
  module has no pages. A page is a `.md` file with a `description:` in its front matter and one `#`
  title, in the format of mahocommerce.com. An `admin_pages: [catalog_product/edit, cms_page]` line in
  the front matter names the admin pages that the page explains, as `controller/action` or as a
  controller for all its actions: on those pages, the admin assistant names the page to the model. The admin assistant reads the `user` and `sysadmin`
  pages through `docs_read`, so a page gives the rules, the order in which the store picks a value,
  and the labels of the admin. A change to a documented feature updates its page in the same pull
  request. `Maho\Docs\Library` lists the pages. A page that no single module owns goes in
  `docs/user-guide`, `docs/developer`, `docs/api` or `docs/hosting`. mahocommerce.com builds these
  folders and the module folders from `main`: it puts a `user` page in `user-guide/`, a `developer`
  page in `developer/`, a `sysadmin` page in `hosting/` and an `api` page in `api/`. So write each link as a path on the
  site, list each new page in the `.nav.yml` of its site folder, and put an image in an `images/`
  folder next to the page. The Docs workflow builds the site with `--strict`, so a broken link or
  a page that is not in a `.nav.yml` fails the check
- **Errors**: `Mage::throwException()` for user-facing errors (`Mage_Core_Exception`),
  `Mage::log()` / `Mage::logException()` for logging

## Development Guidelines

### Removed components (never use in new code)

All Zend Framework and Varien components have been deleted:

- **Zend_\*** (Zend_Log, Zend_Date, Zend_Db, Zend_Json, Zend_Validate, Zend_Filter, Zend_Http,
  Zend_Cache, Zend_Pdf, Zend_Exception); see Modernized APIs below for replacements.
  `Zend_Http` → Symfony HttpClient
- **Varien_\*** → `Maho\*`. Mechanical rename `Varien_X_Y` → `Maho\X\Y`, except
  `Varien_Object` → `Maho\DataObject`, `Varien_Filter_Array` → `Maho\Filter\ArrayFilter`,
  `Varien_Filter_Object` → `Maho\Filter\ObjectFilter`
- **TinyMCE** → TipTap 3.x (`public/js/mage/adminhtml/wysiwyg/tiptap/`)
- **prototypejs / jQuery** → modern vanilla JS

### General

- Use `declare(strict_types=1)` (placed *after* the file-level docblock), PHP 8.5+ features,
  and the `#[\Override]` attribute on overridden methods
- Type everything that can be typed: parameter, return, property, and class constant types
  (including `void`, `never`, nullable, union, and intersection types). A class constant takes the
  one type of its value (`public const string XML_PATH_ENABLED = '...'`), never a union. Reserve docblock `@param`/`@return` for what
  the type system can't express (array shapes, generics, `@throws`); don't restate a native type
- An override never narrows a parameter of its parent, not even in PHPDoc: PHPStan fails on it. When
  a subclass works with one class, the parent declares `@template TModel of X = X` (X is the bound
  and the default) and the subclass declares `@extends Parent<Model>`. Name the parameter after what
  it holds: `TItem` (a collection item), `TModel`, `TRow` (a grid row), `TCollection`. An abstract
  class between them forwards it with `@extends Parent<TModel>`
- Default to **no comments**. Add one only when the code can't carry the information itself: a
  non-obvious *why*, a workaround, a subtle invariant. Keep it to one line where possible. Never
  narrate what the code already says, and don't leave section banners, changelog notes, or
  commentary about the edit itself
- **Never use em dashes** (`—`) in anything you write, rephrase, or use a comma, colon, or parentheses
- CSS: modern features, no IE/legacy browser support
- JS AJAX: always use `mahoFetch()` instead of native `fetch()`
- New tools/libraries: always use the latest available version
- Feel free to modify core files directly; avoid creating a new module unless asked. When you do
  need one, declare it in `app/etc/modules/`
- Before committing, ensure new translatable strings (`$this->__()`,
  `Mage::helper()->__()`) exist in `app/locale/en_US/`

### Admin theme (Tailwind 4 + daisyUI 5)

- `./maho dev:admin:theme:build` compiles `src/` into `css/styles.css`, which is committed. Rebuild
  after you change a source or a template.
- daisyUI classes carry the `d-` prefix (`d-btn`, `d-select`), because the admin markup already
  uses `.grid`, `.label`, `.tabs` and other Tailwind names.
- New admin markup uses daisyUI classes directly. Older markup keeps its classes, which
  `_components.css` maps onto daisyUI with `@apply`.
- daisyUI puts the classes that markup uses in the utilities layer. A rule that adjusts them goes in
  the `@layer utilities` block at the end of `_components.css`.
- `base.css` and `form.css` are outside the cascade layers, so they win over every layered rule.
  Delete or narrow the legacy rule when you restyle an element. Use a layered `!important` only
  when the legacy rule must stay for other pages, with a comment that says so.
- Tailwind scans the admin templates, layouts and scripts, not `app/code`. A class that only PHP
  writes needs `@source inline()` in `tailwind.css`.
- Button labels are short and generic: "Save", "Delete", "Add", "Submit", "Save and Continue".
  Keep the noun only when one page has two buttons with the same verb. Give a button whose label
  repeats on the page an `aria_labelledby` that names its field.

### File headers (SPDX)

Dual-licensed, as in Magento: all PHP under `OSL-3.0`, including the attribute classes in
`lib/Maho/Config/`; PHTML templates, XML configuration and front-end assets (HTML, JS, CSS)
under `AFL-3.0`.

New PHP files get a single `SPDX-FileCopyrightText` line with the current year and Maho as
holder. Add a short class description on the first line ending with a period (it becomes the
phpDocumentor summary); omit it if the class name is self-explanatory rather than writing filler:

```php
/**
 * Short class description ending with a period.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Module
 */
```

- The SPDX block is tight (no blank lines inside); `@package` follows with no blank line above.
  The phpDocumentor CI workflow strips ` * SPDX-` lines before generating docs.
- Non-PHP files: XML/HTML use `<!-- ... -->`, JS uses `//` line comments, CSS uses `/* ... */`
  (not `//`), each with `SPDX-FileCopyrightText:` and `SPDX-License-Identifier:` lines.
- A `.phtml` template declares its block type in its own docblock below the SPDX block, never
  inside it. PHPStan analyses templates, so an untyped `$this` hides every error in the file:

  ```php
  /**
   * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
   * SPDX-License-Identifier: AFL-3.0
   * @package base_default
   */

  /** @var Mage_Catalog_Block_Product_View $this */
  ```
- **Existing files**: preserve inherited Magento/OpenMage copyright lines verbatim; don't add
  yourself (git history is the attribution log). Update the Maho year range only on files you're
  already modifying. Translate an existing `@license` URL to its SPDX identifier
  (`osl-3.0` → `OSL-3.0`, `afl-3.0` → `AFL-3.0`) rather than reassigning by extension.
- With multiple holders, order newest-maintainer-first: Maho, then OpenMage, then Magento, then
  other third parties (by copyright year, newest first). Keep the priority among those present.
- Use the `spdx-headers` skill to migrate a file or directory from the legacy
  `@copyright`/`@license` format.

## Modernized APIs

### Logging (Monolog)

`Mage::LOG_*` constants follow standard syslog levels (EMERGENCY through DEBUG):

```php
Mage::log('Error occurred', Mage::LOG_ERROR);
Mage::log('Debug info', Mage::LOG_DEBUG, 'custom.log');
Mage::logException($e); // Logs to exception.log at ERROR level
```

### JSON, validation, filtering

`Mage::helper('core')` holds the replacements: `jsonEncode()` and `jsonDecode()` (both throw
`\JsonException`), the `isValid*()` validators (`isValidEmail()`, `isValidUrl()`, ...) and the
`filter*()` filters (`filterEmail()`, `filterInt()`, ...). For numbers and money, use
`Mage::app()->getLocale()->normalizeNumber()` and `formatCurrency()`.

### Dates (native PHP DateTime)

**Mental model:** DB columns always store UTC as `'Y-m-d H:i:s'`. Never store store-local
strings, they're ambiguous across stores. Convert on the way in (`storeToUtc`) and on the way out
(`utcToStore`). Pick the helper by destination, not by output: `formatDateForDb()` for DB-bound
strings, `nowUtc()`/`todayUtc()` for non-DB UTC strings (logs, CSV, API payloads),
`utcToStore()->format(...)` for display. The first two produce identical output; the call site
announces which one it means, so keep them separate.

```php
$locale = Mage::app()->getLocale();

// DB-bound strings: the only entry point for anything headed to a DB column
$locale->formatDateForDb('now');                               // 'Y-m-d H:i:s' (UTC), current time
$locale->formatDateForDb($date, withTime: false);              // normalize arbitrary input to 'Y-m-d'

// Non-DB UTC strings (static methods)
Mage_Core_Model_Locale::nowUtc();                              // 'Y-m-d H:i:s' (UTC)
Mage_Core_Model_Locale::todayUtc();                            // 'Y-m-d' (UTC)

// Conversions: always return DateTimeImmutable; caller formats explicitly
$locale->utcToStore();                                         // "now" in store TZ
$locale->utcToStore($store, $utcInput);                        // store TZ
$locale->storeToUtc($store, $storeInput);                      // UTC

$dt->format(Mage_Core_Model_Locale::DATETIME_FORMAT);          // 'Y-m-d H:i:s'
$dt->format(Mage_Core_Model_Locale::DATE_FORMAT);              // 'Y-m-d'
$dt->format(Mage_Core_Model_Locale::HTML5_DATETIME_FORMAT);    // 'Y-m-d\TH:i'
```

**Pitfalls:**

- Don't pass `nowUtc()` to a store-local field; it's UTC. For store-local now, use
  `$locale->utcToStore()` and format from the `DateTimeImmutable`.
- `utcToStore()` / `storeToUtc()` return `DateTimeImmutable`: `->setTime()` / `->modify()` return
  new instances, so chain directly or reassign (`$d = $d->modify('-1 day')`).
- Maho forces PHP's default timezone to UTC at bootstrap, but pass DateTime objects with explicit
  TZ (or plain strings/ints) rather than bare `new DateTime('...')` when precision matters.
- For locale-aware display ("April 16, 2026" vs "16 avril 2026"), use
  `Mage::helper('core')->formatDate()`, not `DateTimeImmutable::format()`.
- There is deliberately no `nowInStoreTimezone()`: a store-local *string* has no TZ tag, so storing
  one breaks the "DB is always UTC" invariant.

### Other replacements

- **PDF generation**: DomPdf with HTML/CSS templates; extend `Mage_Core_Block_Pdf` (Zend_Pdf removed)
- **Cache**: native Maho cache system (Zend_Cache removed)

## Testing (Pest PHP)

**Do not run `composer test` by default. Leave it to CI**, which runs every suite on every PR
across seven DB backends (`.github/workflows/pest.yml`). Each local invocation rebuilds the test
database from scratch (reinstall with sample data, full reindex, API server), a multi-minute cost
paid even with `--filter`, so narrowing saves nothing. Run it locally only when asked, when
changing the test harness or install/upgrade scripts, or to reproduce a CI failure, and say so
first. `composer lint` is cheap; run it freely.

**Write tests regardless**, and prefer TDD for features and bugfixes alike: the failing test comes
first, so it encodes the requirement rather than the finished code. A bugfix test must fail against
the unfixed code. Ordering is free; the red/green loop isn't, so verify once at the end instead of
re-running after each edit.

**A red test is a disagreement, not a verdict.** Name what settles it before touching either side:
a spec, an RFC, a documented invariant. Fix the wrong side, and say which one it was.

Suites live in `tests/{Install,Backend,Frontend,Api,Browser}/` with base test cases
`Tests\Maho{Install,Backend,Frontend,Api}TestCase`. The `Browser` suite needs Playwright; when it
isn't installed, a plain `composer test` silently runs only `Install,Backend,Frontend`. The
comments in `.github/workflows/pest.yml` explain the CI shards and how to refresh them.

## Security Patterns

- **ALWAYS use `getParam()`** for request parameters in controllers; `getUserParam()` only checks
  route params and breaks query strings
- Define `public const ADMIN_RESOURCE` in admin controllers for ACL
- Storefront CSRF is automatic: `Mage_Core_Controller_Front_Action::preDispatch()` validates the
  form key on every request that is not GET, HEAD or OPTIONS. It also validates it on a GET, HEAD
  or OPTIONS request to an action whose route does not accept GET. A storefront action never calls
  `_validateFormKey()`. A refused request is logged, and gets a 403 JSON body when it is AJAX and a
  redirect to the referer with an error message otherwise. An action that changes state accepts
  POST only.
  A POST form renders `getBlockHtml('formkey')`; `js.js` adds the key only as a fallback.
  Put an action in `$_publicActions` only when a third party must reach it with its own
  credential (a payment webhook, an OAuth endpoint, an unsubscribe link). A POST-only action that
  changes no state can also go there, when a page that the browser restores calls it with the
  form key of an ended session (`paypal/checkout/clientToken`)
- Admin CSRF is automatic too: POST validates the form key, and for a logged-in admin GET
  validates the per-action secret key every admin url carries. An action that runs before login
  (see `Mage_Admin_Model_Observer::actionPreDispatchAdmin()`) gets the POST check as well, so it
  never calls `_validateFormKey()`. Admin `$_publicActions` skips only the GET secret key check,
  never the POST form key check: use it only for read-only endpoints
- Validate/sanitize user input at the model layer
- **Never pass user input as template text to a template filter** (`filter($userString)`). Pass it as a
  variable instead: `{{var}}` emits a value verbatim and never rescans it, so a directive inside a
  customer name stays inert text. Template text is code (`{{var obj.getName()}}` calls a method), so only
  admin-owned content may be filtered. `tests/Backend/Integration/Core/Model/EmailTemplateVariableInertTest.php`
  locks the invariant
- A template expression (`{{var}}`, `{{depend}}`, `{{if}}`, a `$` parameter) calls only a method whose name
  starts with `get`, `is` or `has`, with no arguments, and the methods under `global/template/variable_methods`.
  When a template of a module must call a method with arguments, the module declares the class and the method
  there in its `config.xml`. Each refused call goes to the system log. While an expression runs,
  `\Maho\Filter\Template::isProcessingVariable()` is true: `decrypt()` returns an empty string, a store
  config value that is encrypted reads as empty, and a model save or delete throws.
  `tests/Backend/Unit/Maho/Filter/TemplateShippedExpressionsTest.php` fails on a shipped template that calls a method that the list refuses
- Doctrine DBAL protects values only. An operator, a column name, a sort direction and a `Maho\Db\Expr` are
  SQL code: take them from a fixed list in the code, never from input, and throw on a value that is not in the list

### Rate limiting & honeypot (shared `core` helper)

Throttle public endpoints with `Mage::helper('core')->rateLimiter()` (scoped to the client) or
`rateLimiterBy()` (scoped to a value you hold, such as an email). Do not write a per-feature
limiter, and do not read the client IP or session id: name a `RateLimitScope` and core resolves
it. `ipRateLimiter()` is deprecated.

- A public endpoint reads its budget from `system/rate_limit/<key>`. Ship a non-zero default in
  `config.xml` and a field under "Per-endpoint Limits" in `system.xml`, or the limit is off.
- To record only failures, check with `tooManyAttempts()` and call `hit()` on a failed attempt
  (see `Mage_Sales_Helper_Guest`).
- Counters live in the cache, so a cache flush resets them. Keep a counter that must persist
  (for example forgot-password) in durable storage.
- Honeypot: echo `getHoneypotFieldHtml()` in the form and check `isHoneypotTriggered()` on the
  server. Gate both behind a default-on `*/honeypot_enabled` flag of your module.

### Sanitizing rich content (template directives)

**Never call `filter()` on content whose `{{...}}` directives are still unresolved**: a directive
isn't valid HTML, so the filter mangles it into a broken `%7B%7B…` URL.

```php
// Persisted content → sanitize on save, in the resource model's _beforeSave().
// 2nd arg forces links to a new tab: true for article-style content (blog), off for CMS/catalog.
// 3rd arg is REQUIRED in practice: the processor that will actually render this content.
$object->setData('content', Mage::getSingleton('core/input_filter_maliciousCode')
    ->filterPreservingDirectives($object->getData('content'), false,
        Mage::helper('cms')->getPageTemplateProcessor()));

// Non-persisted preview → resolve first, then filter the resolved markup.
Mage::getSingleton('core/input_filter_maliciousCode')->filter($template->getProcessedTemplate());
```

A render path that cannot resolve directives must call
`Mage_Core_Model_Input_Filter_MaliciousCode::stripDirectives()` instead of emitting them (see
`Mage_Catalog_Helper_Output`). The masking pattern is a security boundary: whatever it matches is
restored **unsanitized**. Read the `MaliciousCode` docblocks before you change it.

## Git Conventions

**Commits** describe only the code change. **NEVER** add "Co-Authored-By: Claude", any other AI
attribution, or a mention of Claude, AI, or assistants.

**Pull requests** have two readers: the maintainer who reviews, and the author of the release
notes, who reads the titles and the `## Release notes` section. Write the
title and the opening of the body for the person who uses the change (a merchant, an admin user,
an API client), in their words. Code terms go in `## How it works`.

- Title: plain, past tense, with **no** conventional-commit prefix (`feat(...)`, `fix(...)`).
  A bug fix starts with "Fixed", never with "Stopped", "Prevented" or "Made".
  It names the result for that user and where it shows: "Fixed the REST API returning a price of
  0 for every variant of a configurable product", "Added items that are not in the catalog to
  admin order creation, with a free name, price and tax class"
- Body: the sections of `.github/pull_request_template.md`, in that order. Read the template
  before you write the body: each section holds its rules in an HTML comment. Delete the comments
- Screenshots: a change that shows on a page (admin, storefront, PDF, email) gets one or more
  screenshots in `## What it does`, under the sentences. An API, CLI or schema change gets none
  - Use a store with sample data (`./maho import:sample-data`), never real customer data. Pick a
    sample customer and product by name: the first row of a grid can be a real account
  - Take them with Playwright (`npm install` adds it) on `./maho serve`: light color scheme,
    1280x800 viewport, device scale factor 2. 1280 is the narrowest width where the admin layout
    does not wrap, so the text stays readable in the pull request column. Set the width of each
    `<img>` to half its pixel width
  - For an admin page, create a temporary admin user on the development store, log in with it in
    the same browser context, and delete it after
  - Show the path that the user takes: first the page and the control that starts the feature
    (a menu entry, a button), then each step, then the result. Number the captions in that order
  - Mark the control or the result in each screenshot with a 3px red (`#e11d48`) box that the
    script draws on the page. A dialog needs no box: its backdrop already shows it
  - Put each image in a macOS-style window frame: a title bar with the three window buttons and
    the page name, rounded corners and a soft shadow, on a light gray background. Render the
    frame as an HTML page with Playwright, at the same scale factor
  - Crop to the changed area, with enough of the page around it to show where it is. For a
    change to an existing page, show the page before and after, each with a one-line caption
  - `gh` cannot attach an image. Upload the files through the body editor on github.com (drag
    them in, or use its file input), then move each image link under the step that it shows
- These rules take priority over the template of any PR skill

## Write Simple Technical English

Applies to comments, docblocks, class and method names, messages, and commit messages. A reader
who is not a native English speaker must understand them on the first read.

- Short sentences, one fact each, active voice, present tense. No idioms, no clever phrasing
- One word for one thing. Do not rotate synonyms
- A name says what the thing is or the one action it does: `jsEscape()`, `deleteMessage()`
- Bad: "Backslash-escape one quote character in a value that a template places inside a quoted
  JavaScript string, so the value cannot close that string."
  Good: "Put a backslash before each $quote in $data. Use the result inside a JavaScript
  string that the template quotes with the same $quote."

## Long tasks

- When a step does not need a maintainer decision, keep going. Put status notes in the
  same message as the next action.
- Stop and ask only when you cannot continue without an answer, or before a destructive
  action: a force-push, a push to `main`, a delete of data in a real database, or a change
  outside this repository.
- Do not end a run with an offer to continue, or with a list of choices that do not block
  the work.

## Be Brief

Applies to issue bodies, review comments, replies on GitHub, and answers in chat. A pull request
body follows **Pull requests** under Git Conventions, and stays short the same way.

- Start with what you need from the maintainer: an open decision, or a change to approve
- Mark anything that you could not confirm, and say where you looked
- Say what changed and why, then stop. A few sentences or bullets beat a structured report
- No test-plan checklists, no "Summary/Changes/Impact" headings, no restating the diff
- Skip preamble, recap, and self-congratulation; don't pad with caveats already understood
- Answer the question that was asked, not the adjacent ones
