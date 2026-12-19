<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform;

use ApiPlatform\State\ProviderInterface;
use Maho\ApiPlatform\Discovery\ModuleApiDiscovery;
use Maho\ApiPlatform\EventListener\CurrencyContextListener;
use Maho\ApiPlatform\EventListener\StoreContextListener;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

class Kernel extends BaseKernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    private bool $moduleAutoloaderRegistered = false;

    private const string BUILD_LOCK = 'api_platform_container';

    /**
     * Seconds that a process waits for the build of another process
     */
    private const int BUILD_LOCK_WAIT = 120;

    private static int $activeRequests = 0;

    private ?string $cacheRoot = null;

    public function __construct(string $environment = 'prod', bool $debug = false)
    {
        $this->resolveEnvironmentVars();
        parent::__construct($environment, $debug);
    }

    /**
     * Tell if a kernel in this process handles a request now. Its compiled container then
     * still loads service files from var/cache/api_platform.
     */
    public static function isHandlingRequest(): bool
    {
        return self::$activeRequests > 0;
    }

    #[\Override]
    public function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $catch = true): Response
    {
        self::$activeRequests++;
        try {
            return parent::handle($request, $type, $catch);
        } finally {
            self::$activeRequests--;
        }
    }

    /**
     * Resolve env vars from Maho config so they're available when
     * configureContainer() runs `%env(APP_SECRET)%` / `%env(CORS_ALLOW_ORIGIN)%`.
     * Mage must already be initialized before constructing the kernel.
     */
    private function resolveEnvironmentVars(): void
    {
        $_ENV['APP_SECRET'] ??= \Maho\ApiPlatform\Service\JwtService::resolveSecret();

        if (!isset($_ENV['CORS_ALLOW_ORIGIN'])) {
            $corsOrigins = (string) \Mage::getStoreConfig('apiplatform/general/cors_origins');
            if ($corsOrigins === '') {
                // Fall back to the store's own origin, but only when base_url
                // parses to a real host. Never synthesize a guessable default
                // like 'localhost'. Failing closed (empty allowlist, no
                // cross-origin access) is safer than trusting a fabricated one.
                $baseUrl = (string) \Mage::getStoreConfig('web/secure/base_url');
                $parsed = parse_url($baseUrl);
                $corsOrigins = empty($parsed['host'])
                    ? ''
                    : ($parsed['scheme'] ?? 'https') . '://' . $parsed['host']
                        . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
            }
            // NelmioCors expects an array of origins. Encode as JSON so the
            // env() resolver can split a comma-separated config value into
            // multiple entries instead of treating the whole string as one
            // (broken) origin literal.
            $origins = array_values(array_filter(
                array_map(trim(...), explode(',', $corsOrigins)),
                static fn(string $o): bool => $o !== '',
            ));
            // Reject `*` in the allowlist. NelmioCors echoes a wildcard origin
            // back to any caller, which combined with allow_credentials creates
            // a CSRF vector, and even without credentials it bypasses the
            // operator's intent of pinning origins. Operators must enumerate
            // the origins they actually trust.
            $origins = array_values(array_filter(
                $origins,
                static fn(string $o): bool => $o !== '*',
            ));
            if (in_array('*', explode(',', $corsOrigins), true)) {
                \Mage::log(
                    'apiplatform/general/cors_origins contains a "*" wildcard; '
                    . 'wildcards are dropped, list explicit origins instead.',
                    \Mage::LOG_WARNING,
                );
            }
            $_ENV['CORS_ALLOW_ORIGIN'] = \Mage::helper('core')->jsonEncode($origins);
        }
    }

    #[\Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    /**
     * Symfony writes its compiled container/route/metadata cache here on first
     * request. The directory must be writable by the web user; deployment
     * scripts should pre-warm it (see https://mahocommerce.com/api/v2/extending/
     * → Deployment Notes) so the
     * first /api/* request after a release doesn't pay container-compile cost.
     */
    #[\Override]
    public function getCacheDir(): string
    {
        return ($this->cacheRoot ?? self::cacheRoot()) . '/' . $this->environment;
    }

    public static function cacheRoot(): string
    {
        return BP . '/var/cache/api_platform';
    }

    public static function hasCompiledContainer(): bool
    {
        return is_dir(self::cacheRoot() . '/prod');
    }

    /**
     * Build the prod container, its routes and its resource metadata in a new directory, then
     * put that directory in place of the cache root. Requests use the old container until the
     * rename, so the API never runs without a container.
     *
     * One build runs at a time on this server. With $onlyIfMissing, a process that waited for
     * another build uses the container of that build and does not build again.
     *
     * The tree that the rename replaces stays until the next rebuild, because requests that
     * started before the rename still load service files from it. A failed build throws and
     * leaves the current container in place.
     */
    public static function rebuildCache(bool $onlyIfMissing = false): void
    {
        $root = self::cacheRoot();
        if (!is_dir(dirname($root))) {
            mkdir(dirname($root), 0777, true);
        }

        $lock = \Mage::getSingleton('core/lock');
        $giveUpAt = time() + self::BUILD_LOCK_WAIT;
        while (!$lock->acquire(self::BUILD_LOCK, machineLocal: true)) {
            if ($onlyIfMissing && self::hasCompiledContainer()) {
                return;
            }
            if (time() >= $giveUpAt) {
                throw new \RuntimeException('Another process builds the API container');
            }
            usleep(250_000);
        }

        try {
            if ($onlyIfMissing && self::hasCompiledContainer()) {
                return;
            }

            // Only one rebuild holds the lock, so every tree that matches is left over
            foreach (glob($root . '.{old,new}.*', GLOB_BRACE | GLOB_ONLYDIR) ?: [] as $leftover) {
                \Maho\Io\File::rmdirRecursive($leftover);
            }

            $build = $root . '.new.' . uniqid();
            try {
                ModuleApiDiscovery::clearCache();
                $kernel = new self('prod', false);
                $kernel->cacheRoot = $build;
                $kernel->boot();

                // The kernel runs only the required warmers when it compiles. The optional
                // ones include the router, which builds the metadata of every resource.
                $warmer = $kernel->getContainer()->get('cache_warmer');
                $warmer->enableOptionalWarmers();
                $warmer->warmUp($kernel->getCacheDir(), $kernel->getBuildDir());
                $kernel->shutdown();
            } catch (\Throwable $e) {
                \Maho\Io\File::rmdirRecursive($build);
                throw $e;
            }

            if (is_dir($root) && !rename($root, $root . '.old.' . uniqid())) {
                \Maho\Io\File::rmdirRecursive($build);
                throw new \RuntimeException('Cannot move ' . $root . ' away');
            }
            // A request that booted before the first rename can compile its own container
            // into $root. That one is as fresh as the build, so the build is dropped.
            if (!@rename($build, $root)) {
                \Maho\Io\File::rmdirRecursive($build);
            }
        } finally {
            $lock->release(self::BUILD_LOCK);
        }
    }

    /**
     * Without a prod container, the first process builds it and the others wait for it. Each
     * process would otherwise build the metadata of every resource again: Symfony locks the
     * compile of the container, but API Platform does not lock the metadata.
     */
    #[\Override]
    protected function initializeContainer(): void
    {
        if ($this->cacheRoot === null && $this->environment === 'prod' && !$this->debug && !self::hasCompiledContainer()) {
            self::rebuildCache(onlyIfMissing: true);
        }

        parent::initializeContainer();
    }

    /**
     * The CLI can compile the container that the web server then runs, so the test switch
     * MAHO_GRAPHQL_INTROSPECTION is read when the GraphQL executor is created, not at compile time.
     */
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$this->isDebug() && $container->hasDefinition('api_platform.graphql.executor')) {
            $container->getDefinition('api_platform.graphql.executor')
                ->replaceArgument(0, '%env(bool:MAHO_GRAPHQL_INTROSPECTION)%');
        }
    }

    #[\Override]
    public function getLogDir(): string
    {
        return BP . '/var/log';
    }

    /** @return list<\Symfony\Component\HttpKernel\Bundle\Bundle> */
    #[\Override]
    public function registerBundles(): array
    {
        $bundles = [
            new \Symfony\Bundle\FrameworkBundle\FrameworkBundle(),
            new \Symfony\Bundle\SecurityBundle\SecurityBundle(),
            new \ApiPlatform\Symfony\Bundle\ApiPlatformBundle(),
            new \Nelmio\CorsBundle\NelmioCorsBundle(),
        ];

        // symfony/twig-bundle is a `suggest`-only dependency. Inlining the
        // class_exists guard (rather than hiding it behind a helper) lets
        // PHPStan narrow the type and accept the `new` below.
        if (class_exists(\Symfony\Bundle\TwigBundle\TwigBundle::class)) {
            $bundles[] = new \Symfony\Bundle\TwigBundle\TwigBundle();
        }

        // API Platform's Mcp namespace only loads when this bundle is present.
        // ProtocolToggleListener is what gates /api/mcp beyond that.
        if ($this->isMcpAvailable()) {
            $bundles[] = new \Symfony\AI\McpBundle\McpBundle();
        }

        return $bundles;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        // Decode CORS_ALLOW_ORIGIN here rather than relying on Symfony's
        // %env(json:...)% resolver. Extension load() callbacks (e.g.
        // NelmioCorsExtension) run before env placeholders are expanded,
        // so the placeholder string reaches in_array() unresolved and
        // trips a TypeError. resolveEnvironmentVars() has already
        // populated $_ENV['CORS_ALLOW_ORIGIN'] with the JSON-encoded list.
        $corsAllowOrigin = ((array) \Mage::helper('core')->jsonDecode($_ENV['CORS_ALLOW_ORIGIN'] ?? '[]')) ?: [];

        $container->extension('framework', [
            'secret' => '%env(APP_SECRET)%',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'serializer' => ['enabled' => true],
            'property_access' => ['enabled' => true],
            'property_info' => ['enabled' => true],
            'validation' => ['enabled' => true],
        ]);

        // The Swagger UI / ReDoc / GraphiQL HTML pages are rendered by Twig.
        // GraphiQL specifically hard-throws at container compile time when
        // enabled without TwigBundle, so this flag must reflect availability.
        // symfony/twig-bundle is a `suggest`-only dependency; check directly.
        $twigAvailable = class_exists(\Symfony\Bundle\TwigBundle\TwigBundle::class);
        $mcpAvailable = $this->isMcpAvailable();

        $docsFormats = [
            'jsonld' => ['application/ld+json'],
            'json' => ['application/json'],
        ];
        if ($twigAvailable) {
            $docsFormats['html'] = ['text/html'];
        }

        $container->extension('api_platform', [
            'title' => 'Maho Commerce API',
            'version' => '2.0.0',
            'description' => 'Modern REST and GraphQL API for Maho Commerce',
            'enable_swagger_ui' => $twigAvailable,
            'enable_re_doc' => $twigAvailable,
            'enable_scalar' => $twigAvailable,
            'enable_entrypoint' => true,
            'enable_docs' => true,
            'formats' => [
                'jsonld' => ['application/ld+json'],
                'json' => ['application/json'],
            ],
            'docs_formats' => $docsFormats,
            'defaults' => [
                'route_prefix' => '/rest/v2',
                'pagination_enabled' => true,
                'pagination_items_per_page' => 20,
                'pagination_maximum_items_per_page' => 100,
                'cache_headers' => [
                    'vary' => ['Accept', 'Authorization', StoreContextListener::HEADER, CurrencyContextListener::HEADER],
                ],
                // Maho's API is body-first: resources are computed DTOs returned by
                // custom providers/processors, and many mutation responses live at
                // action sub-URIs (…/items/{itemId}/gift-message, …/giftcards/{code})
                // or are non-addressable altogether (media upload, auth token). For
                // JSON-LD the item normalizer tries to build an `@id` for every one
                // of these, resolving the operation's URI variables against the DTO —
                // and throws "Unable to generate an IRI" (HTTP 500) whenever a path
                // variable (itemId, code, path) has no matching DTO property or no
                // item GET exists. Clients read the JSON body, not the `@id`, so we
                // disable IRI generation globally rather than annotate every action
                // operation. Hydra collections keep their `member`/`totalItems`
                // shape; nested relations (addresses, etc.) embed as objects.
                'normalization_context' => [
                    'gen_id' => false,
                    // gen_id alone isn't enough: the JSON-LD ItemNormalizer gates
                    // the root `@id` on output.gen_id (a per-property/child flag)
                    // and on force_iri_generation, which it reads straight from the
                    // serialization context. Set force_iri_generation:false so the
                    // root `@id` is never emitted and IriConverter is never called
                    // for an unaddressable action response.
                    'force_iri_generation' => false,
                ],
            ],
            'graphql' => [
                'enabled' => true,
                'graphiql' => ['enabled' => $twigAvailable && $this->isDebug()],
                // Introspection lets any unauthenticated client enumerate the
                // full schema. Enable it in dev (kernel debug) and under the test
                // harness (MAHO_GRAPHQL_INTROSPECTION, see process()) so GraphQL
                // tooling and the integration suite work, but keep it off in
                // production to minimise the attack surface.
                'introspection' => ['enabled' => $this->isDebug()],
                'max_query_depth' => 12,
                'max_query_complexity' => 500,
            ],
            'swagger' => [
                'versions' => [3],
                'api_keys' => [
                    'Bearer' => [
                        'name' => 'Authorization',
                        'type' => 'header',
                    ],
                ],
            ],
            // 'mapping' is injected dynamically in build() from ModuleApiDiscovery.
            // The static path that used to live here (%kernel.project_dir%/ApiResource)
            // referenced the pre-refactor layout when all API resources lived in a single
            // symfony/ApiResource/ directory. After the move to per-module Mage/*/Api/
            // dirs, the static path is dead config and its target directory does not
            // exist, which causes Symfony ApiPlatformExtension::getResourcesToWatch()
            // to fatal at container compile time on any composer-starter install.
            'patch_formats' => [
                'json' => ['application/merge-patch+json'],
            ],
            'mcp' => ['enabled' => $mcpAvailable],
        ]);

        // The `mcp` extension only exists while McpBundle is registered.
        if ($mcpAvailable) {
            $container->extension('mcp', [
                'servers' => [
                    'maho' => [
                        'version' => \Mage::getVersion(),
                        'description' => 'Maho Commerce store data and operations',
                        // The store name is free text, and the container reads %name% as a parameter.
                        'instructions' => str_replace('%', '%%', $this->mcpInstructions()),
                        'transports' => ['http' => true, 'stdio' => false],
                        'http' => [
                            // Under /api so the `^/api` firewall gives it bearer auth for free.
                            'path' => '/api/mcp',
                            'allowed_hosts' => $this->mcpAllowedHosts(),
                            'allowed_origins' => $this->mcpAllowedOrigins(),
                        ],
                        'session' => ['store' => 'cache'],
                        'registry' => '*',
                    ],
                ],
            ]);
        }

        // allow_credentials is pinned to false in both blocks: combined with a
        // reflected origin (which NelmioCors does when `*` is present, even
        // though we filter it out at env-resolution time) it produces a
        // cross-site credentialed-request vector. The API is bearer-token
        // authenticated, no cookies/credentials need to flow cross-origin.
        $container->extension('nelmio_cors', [
            'defaults' => [
                'origin_regex' => false,
                'allow_origin' => $corsAllowOrigin,
                'allow_credentials' => false,
                'allow_methods' => ['GET', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE', 'QUERY'],
                'allow_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-Idempotency-Key'],
                'expose_headers' => ['Link', 'Deprecation', 'Sunset'],
                'max_age' => 3600,
            ],
            'paths' => [
                '^/api/' => [
                    'allow_origin' => $corsAllowOrigin,
                    'allow_credentials' => false,
                    'allow_headers' => ['Content-Type', 'Authorization', 'Accept', 'X-Requested-With', StoreContextListener::HEADER, CurrencyContextListener::HEADER, 'X-Idempotency-Key', 'X-Order-Token', 'If-None-Match'],
                    'allow_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'QUERY', 'OPTIONS'],
                    'max_age' => 3600,
                ],
            ],
        ]);

        $container->extension('security', [
            // No role hierarchy: authorization uses exactly two roles in the
            // operation `security:` expressions — ROLE_CUSTOMER (customer, own data)
            // and ROLE_ADMIN (admin, then gated per-resource by AdminAclListener
            // via ADMIN_RESOURCE). API service accounts carry no roles and are not
            // matched by role at all; they're authorized by their granular
            // `resource/op` permissions in ApiUserVoter. Admins are deliberately
            // not granted ROLE_CUSTOMER, so customer-only `/me` endpoints stay out
            // of reach (AdminAclListener also default-denies them).
            'password_hashers' => [
                \Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface::class => 'auto',
            ],
            'providers' => [
                'maho_customer' => [
                    'id' => \Maho\ApiPlatform\Security\CustomerUserProvider::class,
                ],
                'maho_admin' => [
                    'id' => \Maho\ApiPlatform\Security\AdminUserProvider::class,
                ],
                'maho_chain' => [
                    'chain' => [
                        'providers' => ['maho_admin', 'maho_customer'],
                    ],
                ],
            ],
            'firewalls' => [
                'dev' => [
                    'pattern' => '^/(_(profiler|wdt)|css|images|js)/',
                    'security' => false,
                ],
                'api_docs' => [
                    'pattern' => '^/api/docs',
                    'security' => false,
                ],
                'api_admin' => [
                    'pattern' => '^/api/admin/',
                    'stateless' => true,
                    'provider' => 'maho_admin',
                    'custom_authenticators' => [
                        \Maho\ApiPlatform\Security\AdminSessionAuthenticator::class,
                    ],
                ],
                'api_graphql' => [
                    'pattern' => '^/api/graphql',
                    'stateless' => true,
                    'provider' => 'maho_customer',
                    'custom_authenticators' => [
                        \Maho\ApiPlatform\Security\OAuth2Authenticator::class,
                    ],
                ],
                'api' => [
                    'pattern' => '^/api',
                    'stateless' => true,
                    'provider' => 'maho_chain',
                    'custom_authenticators' => [
                        \Maho\ApiPlatform\Security\OAuth2Authenticator::class,
                    ],
                ],
            ],
            'access_control' => [
                ['path' => '^/api/docs', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/api/graphql', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/api/admin/', 'roles' => 'IS_AUTHENTICATED_FULLY'],
                ['path' => '^/api', 'roles' => 'PUBLIC_ACCESS'],
            ],
        ]);

        $container->parameters()->set('env(MAHO_GRAPHQL_INTROSPECTION)', '0');

        $services = $container->services();

        $services->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

        $excluded = ['%kernel.project_dir%/Kernel.php', '%kernel.project_dir%/config/'];
        if (!$mcpAvailable) {
            // The classes the MCP block below wires by hand: each type-hints an
            // mcp/sdk class or takes a `$decorated` the skipped decoration supplies.
            // Mcp/OperationRequestFactory and Mcp/SourceOperationResolver stay in,
            // TolerantIriConverter needs the latter either way.
            foreach ([
                'Mcp/PermissionElementAccessChecker.php',
                'Mcp/ToolSchemaFactory.php',
                'State/McpDispatchProvider.php',
                'State/McpDispatchProcessor.php',
                'State/McpWriteProcessor.php',
                'Metadata/McpToolResourceMetadataCollectionFactory.php',
                'EventListener/McpErrorSanitizerListener.php',
            ] as $file) {
                $excluded[] = '%kernel.project_dir%/' . $file;
            }
        }

        $services->load('Maho\\ApiPlatform\\', '%kernel.project_dir%/')
            ->exclude($excluded);

        $services->set(EventListener\ApiExceptionListener::class)
            ->arg('$debug', '%kernel.debug%')
            ->tag('kernel.event_subscriber');

        // Priority 140: outside every metadata factory but the cache, like the
        // MCP factory at 150, so operations arrive fully resolved.
        $services->set(Metadata\SelfResolvingWriteResourceMetadataCollectionFactory::class)
            ->decorate('api_platform.metadata.resource.metadata_collection_factory', null, 140)
            ->arg('$decorated', new Reference(Metadata\SelfResolvingWriteResourceMetadataCollectionFactory::class . '.inner'));

        $services->set(Metadata\OperationDescriptionResourceMetadataCollectionFactory::class)
            ->decorate('api_platform.metadata.resource.metadata_collection_factory', null, 145)
            ->arg('$decorated', new Reference(Metadata\OperationDescriptionResourceMetadataCollectionFactory::class . '.inner'));

        $services->set(Metadata\StrictBodyResourceMetadataCollectionFactory::class)
            ->decorate('api_platform.metadata.resource.metadata_collection_factory', null, 140)
            ->arg('$decorated', new Reference(Metadata\StrictBodyResourceMetadataCollectionFactory::class . '.inner'));

        $services->set('api_platform.state.denormalization_violation_factory', Validation\SerializerErrorPassthrough::class);

        // Publishes has_backend_access('<resource>') to every security expression,
        // including the per-property ones the serializer evaluates. Tagged by
        // hand: FrameworkBundle autoconfigures ExpressionFunctionProviderInterface
        // onto the generic `expression_language_provider` tag, which the security
        // expression language does not read.
        $services->set(Security\BackendAccess::class)
            ->tag('security.expression_language_provider');

        // Row-level counterpart: is_owner(object, '<property>') for the item
        // operations of mahoCustomerScoped resources.
        $services->set(Security\CustomerOwnership::class)
            ->tag('security.expression_language_provider');

        // -780 is the priority of the GraphQL exception normalizers of API Platform
        $services->set(GraphQl\MageExceptionNormalizer::class)
            ->autoconfigure(false)
            ->tag('serializer.normalizer', ['priority' => -780]);

        // Before the RuntimeExceptionNormalizer of API Platform (-780), which shows the message of a server fault
        $services->set(GraphQl\InternalErrorNormalizer::class)
            ->autoconfigure(false)
            ->tag('serializer.normalizer', ['priority' => -775]);

        $services->set(GraphQl\CustomQueryResolver::class)
            ->arg('$providerLocator', tagged_locator('maho.api.state_provider'))
            ->tag('api_platform.graphql.query_resolver');

        // Tolerate un-generatable self-IRIs during serialization. Action
        // operations return computed DTOs at sub-URIs whose path variables
        // (itemId, code, path) don't map to a DTO property, so the core
        // normalizer's unconditional getIriFromResource() throws and 500s an
        // otherwise-successful response. The decorator downgrades that to a
        // null IRI (the interface already allows it). See the class docblock.
        $services->set(Serializer\TolerantIriConverter::class)
            ->decorate('api_platform.iri_converter')
            ->arg('$inner', new Reference(Serializer\TolerantIriConverter::class . '.inner'));

        // A string property with an EnumSource gets a GraphQL enum type; see the class docblock.
        $services->set(GraphQl\EnumSourceTypeConverter::class)
            ->decorate('api_platform.graphql.type_converter')
            ->arg('$decorated', new Reference(GraphQl\EnumSourceTypeConverter::class . '.inner'))
            ->arg('$typesContainer', new Reference('api_platform.graphql.types_container'));

        // The admin ACL for each GraphQL operation; see the class docblock. Priority 50 (below
        // ResolverProvider's 190) makes it outermost, so the check precedes the read and the resolver.
        $services->set(GraphQl\AdminAclProvider::class)
            ->autoconfigure(false)
            ->decorate('api_platform.graphql.state_provider', null, 50)
            ->arg('$inner', new Reference(GraphQl\AdminAclProvider::class . '.inner'));

        // Translate IriConverter input errors (bare `id: 1` instead of an IRI)
        // into proper GraphQL null-results / 404s instead of HTTP 500. See the
        // class docblock for the full rationale.
        $services->set(GraphQl\IriToleranceProvider::class)
            ->decorate('api_platform.graphql.state_provider.read')
            ->arg('$inner', new Reference(GraphQl\IriToleranceProvider::class . '.inner'));

        // Convert row-level ownership denials on item queries into null results
        // (see the class docblock). Priority -10: decoration priority is
        // higher-is-innermost, and this MUST wrap the vendor
        // AccessCheckerProvider (priority 0 on the same service) to catch what
        // it throws; at 0 the registration-order tie-break would nest it inside,
        // like IriToleranceProvider above.
        $services->set(GraphQl\OwnershipDenialProvider::class)
            ->decorate('api_platform.graphql.state_provider.read', null, -10)
            ->arg('$inner', new Reference(GraphQl\OwnershipDenialProvider::class . '.inner'));

        // DefaultDenyListener is wired via its #[AsEventListener(priority: 5)]
        // attribute (autoconfigured by the services loader above) so it runs
        // after the security firewall (priority 8). It must NOT be re-tagged
        // here: a second registration at a pre-firewall priority would see an
        // empty token and 401 every authenticated request.

        // Priority 400 sits between DeserializeProvider (300) and ReadProvider (500):
        // ParameterProvider (180) has already parsed the QUERY body by then, and
        // ReadProvider has not yet built the filters.
        $services->set(State\QueryBodyFiltersProvider::class)
            ->autoconfigure(false)
            ->decorate('api_platform.state_provider.main', null, 400)
            ->arg('$decorated', new Reference(State\QueryBodyFiltersProvider::class . '.inner'));

        // A property that names an EnumSource gets its live values as an enum, in the
        // OpenAPI document and in every JSON schema. The MCP factory below gets the same.
        $services->set(JsonSchema\EnumSourceSchemaFactory::class)
            ->decorate('api_platform.json_schema.schema_factory')
            ->arg('$decorated', new Reference(JsonSchema\EnumSourceSchemaFactory::class . '.inner'));

        if (!$mcpAvailable) {
            return;
        }

        // Priority 150: outside every metadata factory but the cache, so operations
        // arrive fully resolved.
        $services->set(Metadata\McpToolResourceMetadataCollectionFactory::class)
            ->decorate('api_platform.metadata.resource.metadata_collection_factory', null, 150)
            ->arg('$decorated', new Reference(Metadata\McpToolResourceMetadataCollectionFactory::class . '.inner'));

        // Priority 50 (below ContentNegotiationProvider's 100) makes it outermost, so
        // the gates and the operation swap precede the read and the security check.
        // autoconfigure off: tagging a ProviderInterface api_platform.state_provider
        // would put it in the locator it decorates, i.e. a circular reference.
        $services->set(State\McpDispatchProvider::class)
            ->autoconfigure(false)
            ->decorate('api_platform.state_provider.main', null, 50)
            ->arg('$decorated', new Reference(State\McpDispatchProvider::class . '.inner'))
            ->arg('$serializer', new Reference('api_platform.serializer'))
            ->arg('$serializerContextBuilder', new Reference('api_platform.serializer.context_builder'));

        $services->set(State\McpDispatchProcessor::class)
            ->autoconfigure(false)
            ->decorate('api_platform.mcp.state_processor')
            ->arg('$decorated', new Reference(State\McpDispatchProcessor::class . '.inner'));

        $services->set(State\McpWriteProcessor::class)
            ->autoconfigure(false)
            ->decorate('api_platform.mcp.state_processor.write')
            ->arg('$decorated', new Reference(State\McpWriteProcessor::class . '.inner'))
            ->arg('$objectMapper', new Reference('api_platform.object_mapper', ContainerInterface::NULL_ON_INVALID_REFERENCE));

        $services->set(Mcp\ToolSchemaFactory::class)
            ->decorate('api_platform.mcp.json_schema.schema_factory')
            ->arg('$decorated', new Reference(Mcp\ToolSchemaFactory::class . '.inner'));

        // Priority 10 puts this inside the tool schema factory, which copies the body
        // properties, enums included, into the create and update tool arguments.
        $services->set(JsonSchema\EnumSourceSchemaFactory::class . '.mcp', JsonSchema\EnumSourceSchemaFactory::class)
            ->decorate('api_platform.mcp.json_schema.schema_factory', null, 10)
            ->arg('$decorated', new Reference(JsonSchema\EnumSourceSchemaFactory::class . '.mcp.inner'));

        $services->set(Mcp\PermissionElementAccessChecker::class)
            ->decorate('api_platform.mcp.security.expression_access_checker')
            ->arg('$decorated', new Reference(Mcp\PermissionElementAccessChecker::class . '.inner'))
            ->arg('$operationMetadataFactory', new Reference('api_platform.mcp.metadata.operation.mcp_factory'));

        // Tagged by its own #[AsEventListener]; registered here only for $debug.
        $services->set(EventListener\McpErrorSanitizerListener::class)
            ->arg('$debug', '%kernel.debug%');
    }

    /**
     * MCP ships as `suggest`-only packages. The PSR-17 check is by virtual package
     * because any implementation will do, and because php-http/discovery only fails
     * on first use, not at compile time.
     *
     * symfony/object-mapper stays a hard require: api-platform gates its own MCP
     * services on ContainerBuilder::willBeAvailable(), which reports a dev-only
     * package as unavailable while symfony/framework-bundle is a prod require, so
     * making it optional disables MCP even where it is installed.
     *
     * Result is baked into the compiled container: flush the cache storage
     * after you install or remove any of them.
     */
    private function isMcpAvailable(): bool
    {
        return \Mage::helper('apiplatform')->isMcpAvailable();
    }

    /**
     * Orientation text the model reads before touching any tool, see
     * {@see \Maho_ApiPlatform_Helper_Data::mcpInstructions()}.
     */
    private function mcpInstructions(): string
    {
        return \Mage::helper('apiplatform')->mcpInstructions();
    }

    /**
     * The SDK's DNS-rebinding protection defaults to localhost only, rejecting every
     * remote call, so the store's hosts are listed explicitly. Baked in at compile
     * time like the CORS allowlist: flush the cache storage after a base-URL
     * change. Null, not [], when nothing can be derived, since an empty allowlist
     * rejects even localhost.
     *
     * @return list<string>|null
     */
    private function mcpAllowedHosts(): ?array
    {
        $hosts = [];
        foreach ($this->storeBaseUrls() as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $hosts[$host] = true;
            }
        }

        return $hosts === [] ? null : array_keys($hosts);
    }

    /**
     * The DNS-rebinding protection accepts a request with an Origin header only when it is
     * same-origin or its origin is in this list. List the origin of each store base URL, so
     * a page of one store can call the MCP endpoint of another store.
     *
     * @return list<string>
     */
    private function mcpAllowedOrigins(): array
    {
        $origins = [];
        foreach ($this->storeBaseUrls() as $url) {
            $origin = Security\SameOriginGuard::originOf($url);
            if ($origin !== null) {
                $origins[$origin] = true;
            }
        }

        return array_keys($origins);
    }

    /** @return list<string> */
    private function storeBaseUrls(): array
    {
        $urls = [];
        foreach (\Mage::app()->getStores(true) as $store) {
            foreach ([\Mage_Core_Model_Store::URL_TYPE_WEB, \Mage_Core_Model_Store::URL_TYPE_LINK] as $urlType) {
                foreach ([true, false] as $secure) {
                    $urls[] = $store->getBaseUrl($urlType, $secure);
                }
            }
        }

        return array_values(array_unique($urls));
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'api_platform')->prefix('/api');
        if ($this->isMcpAvailable()) {
            // McpBundle emits the endpoint at the configured absolute path, so no prefix.
            $routes->import('.', 'mcp');
        }
        $routes->import($this->getProjectDir() . '/Controller/', 'attribute');
        // A module controller under Api/ declares its routes with #[Route] like the
        // project ones; the admin firewall covers it when its path starts with /api/admin/.
        foreach (ModuleApiDiscovery::discover()['namespaces'] as $baseDir) {
            $routes->import($baseDir, 'attribute');
        }
    }

    /**
     * Boot the kernel, register module autoloader on every request.
     *
     * build() only runs during container compilation. The SPL autoloader
     * must be registered on every request so the Serializer can find
     * module API resource classes when deserializing.
     */
    #[\Override]
    public function boot(): void
    {
        $discovery = ModuleApiDiscovery::discover();
        $this->registerModuleAutoloader($discovery['namespaces']);

        parent::boot();
    }

    /**
     * Register module API resource paths and services.
     *
     * Called only during container compilation. Services must be registered
     * here (not in a compiler pass) so API Platform's own compilation
     * passes can see them when building service locators.
     */
    #[\Override]
    protected function build(ContainerBuilder $container): void
    {
        $discovery = ModuleApiDiscovery::discover();

        // Inject module Resource paths into API Platform mapping
        if (!empty($discovery['paths'])) {
            $container->prependExtensionConfig('api_platform', [
                'mapping' => [
                    'paths' => $discovery['paths'],
                ],
            ]);
        }

        // Register module services
        foreach ($discovery['namespaces'] as $namespace => $baseDir) {
            $this->registerModuleServices($container, $namespace, $baseDir);
        }
    }

    /**
     * Scan a module's Api directory and register all classes as services.
     *
     * Uses require_once to load files directly (the SPL autoloader from
     * boot() isn't reliable during container compilation since class_exists()
     * may fail to resolve cross-dependencies between module classes).
     */
    private function registerModuleServices(ContainerBuilder $container, string $namespace, string $baseDir): void
    {
        if (!is_dir($baseDir)) {
            return;
        }

        // Phase 1: Collect all PHP files and their class names
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = substr($file->getPathname(), strlen($baseDir) + 1);
            $class = $namespace . str_replace('/', '\\', substr($relativePath, 0, -4));
            $files[$class] = $file->getPathname();
        }

        // Phase 2: Load all files
        // Sort so DTO classes (no Provider/Processor suffix) load before Provider/Processor classes
        uksort($files, function (string $a, string $b): int {
            $aIsHandler = str_ends_with($a, 'Provider') || str_ends_with($a, 'Processor');
            $bIsHandler = str_ends_with($b, 'Provider') || str_ends_with($b, 'Processor');
            if (!$aIsHandler && $bIsHandler) {
                return -1;
            }
            if ($aIsHandler && !$bIsHandler) {
                return 1;
            }
            return strcmp($a, $b);
        });

        foreach ($files as $class => $filePath) {
            if (!class_exists($class, false) && !interface_exists($class, false) && !trait_exists($class, false)) {
                try {
                    require_once $filePath;
                } catch (\Throwable $e) {
                    \Mage::log('ApiPlatform: failed to load ' . $filePath . ': ' . $e->getMessage(), \Mage::LOG_ERROR);
                    if ($this->isDebug()) {
                        // In debug, surface module load failures instead of
                        // silently dropping them, a broken Api class would
                        // otherwise yield "no resources found" with no clue.
                        throw $e;
                    }
                    continue;
                }
            }
        }

        // Phase 3: Register all loaded classes as services
        foreach (array_keys($files) as $class) {
            if (!class_exists($class, false)) {
                continue;
            }

            if ($container->hasDefinition($class)) {
                continue;
            }

            $definition = new Definition($class);
            $definition->setAutowired(true);
            $definition->setAutoconfigured(true);

            $ref = new \ReflectionClass($class);

            // Skip abstract classes and interfaces
            if ($ref->isAbstract() || $ref->isInterface()) {
                continue;
            }

            // Tag providers for CustomQueryResolver's tagged locator
            if ($ref->implementsInterface(ProviderInterface::class)) {
                $definition->addTag('maho.api.state_provider', ['key' => $class]);
            }

            $container->setDefinition($class, $definition);
        }
    }

    /**
     * Register a PSR-4 autoloader for module Api namespaces.
     * This allows zero-config deployment, no composer dumpautoload needed.
     *
     * @param array<string, string> $namespaces
     */
    private function registerModuleAutoloader(array $namespaces): void
    {
        if (empty($namespaces) || $this->moduleAutoloaderRegistered) {
            return;
        }

        spl_autoload_register(function (string $class) use ($namespaces): void {
            foreach ($namespaces as $prefix => $baseDir) {
                $prefixLen = strlen($prefix);
                if (strncmp($prefix, $class, $prefixLen) === 0) {
                    $relativeClass = substr($class, $prefixLen);
                    $file = $baseDir . '/' . str_replace('\\', '/', $relativeClass) . '.php';
                    if (file_exists($file)) {
                        require $file;
                        return;
                    }
                }
            }
        });

        $this->moduleAutoloaderRegistered = true;
    }
}
