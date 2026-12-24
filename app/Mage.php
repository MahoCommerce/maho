<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage
 */

declare(strict_types=1);

use Monolog\Level;

/**
 * Main Mage hub class
 */
final class Mage
{
    /**
     * Log level constants
     */
    public const Level LOG_EMERGENCY = Level::Emergency;
    public const Level LOG_ALERT     = Level::Alert;
    public const Level LOG_CRITICAL  = Level::Critical;
    public const Level LOG_ERROR     = Level::Error;
    public const Level LOG_WARNING   = Level::Warning;
    public const Level LOG_NOTICE    = Level::Notice;
    public const Level LOG_INFO      = Level::Info;
    public const Level LOG_DEBUG     = Level::Debug;

    #[\Deprecated(message: 'Use LOG_EMERGENCY instead')]
    public const Level LOG_EMERG = self::LOG_EMERGENCY;

    #[\Deprecated(message: 'Use LOG_CRITICAL instead')]
    public const Level LOG_CRIT = self::LOG_CRITICAL;

    #[\Deprecated(message: 'Use LOG_ERROR instead')]
    public const Level LOG_ERR = self::LOG_ERROR;

    #[\Deprecated(message: 'Use LOG_WARNING instead')]
    public const Level LOG_WARN = self::LOG_WARNING;

    /**
     * Registry collection
     *
     * @var array<string, mixed>
     */
    private static array $_registry = [];

    /**
     * Application root absolute path
     */
    private static ?string $_appRoot = null;

    /**
     * Application model
     */
    private static ?\Mage_Core_Model_App $_app = null;

    /**
     * Config Model
     */
    private static ?\Mage_Core_Model_Config $_config = null;

    /**
     * Event Collection Object
     */
    private static ?\Maho\Event\Collection $_events = null;

    /**
     * Object cache instance
     */
    private static ?\Maho\DataObject\Cache $_objects = null;

    /**
     * Is developer mode flag
     */
    private static bool $_isDeveloperMode = false;

    /**
     * Is allow throw Exception about headers already sent
     */
    public static bool $headersSentThrowsException = true;

    /**
     * Is installed flag
     */
    private static ?bool $_isInstalled = null;

    /**
     * OpenTelemetry tracer instance (lazy loaded)
     * - null = not initialized yet
     * - false = module not installed or disabled
     * - Tracer = tracer active and ready
     *
     * @var Maho_OpenTelemetry_Model_Tracer|false|null
     */
    private static bool|\Maho_OpenTelemetry_Model_Tracer|null $_tracer = null;

    /**
     * Flag to prevent infinite recursion during tracer initialization
     */
    private static bool $_tracerInitializing = false;

    /**
     * Gets the current Maho version string
     */
    public static function getVersion(): string
    {
        return '27.1.0';
    }

    /**
     * Set all my static data to defaults
     *
     * Connections are closed explicitly: dropping the registry only makes an
     * adapter unreachable, and it holds its connection until PHP's cycle
     * collector happens to run, so a process that resets repeatedly (the test
     * suite, once per test) piles up connections until the server refuses more.
     */
    public static function reset(): void
    {
        \Maho\Queue\QueueManager::reset();
        $resource = self::$_registry['_singleton/core/resource'] ?? null;
        if ($resource instanceof Mage_Core_Model_Resource) {
            $resource->closeConnections();
        }

        self::$_registry        = [];
        self::$_appRoot         = null;
        self::$_app             = null;
        self::$_config          = null;
        self::$_events          = null;
        self::$_objects         = null;
        self::$_isDeveloperMode = false;
        self::$_isInstalled     = null;
        self::$_tracer          = null;
        self::$_tracerInitializing = false;
        // Cached loggers hold references to the old tracer (trace-context
        // processor and OTLP handler) — drop them so they are rebuilt
        try {
            Mage_Core_Model_Logger::flushLoggerCache();
        } catch (\Throwable) {
            // Logger may not be available this early in bootstrap
        }
        \Maho\Storage\MountRegistry::reset();
        // do not reset $headersSentThrowsException
    }

    /**
     * Register a new variable
     *
     * @throws Mage_Core_Exception
     */
    public static function register(string $key, mixed $value, bool $graceful = false): void
    {
        if (isset(self::$_registry[$key])) {
            if ($graceful) {
                return;
            }
            self::throwException("Mage registry key $key already exists");
        }
        self::$_registry[$key] = $value;
    }

    /**
     * Unregister a variable from register by key
     */
    public static function unregister(string $key): void
    {
        if (isset(self::$_registry[$key])) {
            if (is_object(self::$_registry[$key]) && (method_exists(self::$_registry[$key], '__destruct'))) {
                self::$_registry[$key]->__destruct();
            }
            unset(self::$_registry[$key]);
        }
    }

    /**
     * Retrieve a value from registry by a key
     */
    public static function registry(string $key): mixed
    {
        return self::$_registry[$key] ?? null;
    }

    /**
     * Set application root absolute path
     *
     * @param string $appRoot
     * @throws Mage_Core_Exception
     */
    public static function setRoot(?string $appRoot = ''): void
    {
        if (self::$_appRoot) {
            return ;
        }

        if ($appRoot === '') {
            // automagically find application root by __DIR__ constant of Mage.php
            $appRoot = dirname((string) getcwd());
        }

        $appRoot = realpath((string) $appRoot);

        if ($appRoot !== false && is_dir($appRoot) && is_readable($appRoot)) {
            self::$_appRoot = $appRoot;
        } else {
            self::throwException("$appRoot is not a directory or not readable by this user");
        }
    }

    /**
     * Retrieve application root absolute path
     *
     * @return string
     */
    public static function getRoot(): ?string
    {
        return self::$_appRoot;
    }

    /**
     * Retrieve Events Collection
     *
     * @return \Maho\Event\Collection $collection
     */
    public static function getEvents(): ?\Maho\Event\Collection
    {
        return self::$_events;
    }

    /**
     * Varien Objects Cache
     *
     * @param string $key optional, if specified will load this key
     * @return \Maho\DataObject\Cache
     */
    public static function objects(?string $key = null): object
    {
        if (!self::$_objects) {
            self::$_objects = new \Maho\DataObject\Cache();
        }
        if (is_null($key)) {
            return self::$_objects;
        }
        return self::$_objects->load($key);
    }

    /**
     * Retrieve application root absolute path
     */
    public static function getBaseDir(string $type = 'base'): string
    {
        return self::getConfig()->getOptions()->getDir($type);
    }

    /**
     * Find an executable by bare name or explicit path, returning its
     * absolute path or null when it cannot be found. Cross-platform,
     * spawns no shell, and is not defeated by disable_functions - use
     * this instead of shell probes.
     *
     * Beyond PATH, only the Homebrew dir is searched: PATH covers the
     * standard bin dirs even under PHP-FPM.
     *
     * @param list<string> $extraDirs additional directories to search
     */
    public static function findExecutable(string $name, array $extraDirs = []): ?string
    {
        if (str_contains($name, '/') || str_contains($name, DIRECTORY_SEPARATOR)) {
            return is_file($name) && is_executable($name) ? $name : null;
        }
        return new \Symfony\Component\Process\ExecutableFinder()
            ->find($name, null, [...$extraDirs, '/opt/homebrew/bin']);
    }

    /**
     * Retrieve module absolute path by directory type
     */
    public static function getModuleDir(string $type, string $moduleName): string
    {
        return self::getConfig()->getModuleDir($type, $moduleName);
    }

    /**
     * Retrieve config value for store by path
     *
     * @return array<string, mixed>|false|string|null
     */
    public static function getStoreConfig(string $path, Mage_Core_Model_Store|bool|int|string|null $store = null): array|false|string|null
    {
        return self::app()->getStore($store)->getConfig($path);
    }

    public static function getStoreConfigAsFloat(string $path, Mage_Core_Model_Store|bool|int|string|null $store = null): float
    {
        return (float) self::getStoreConfig($path, $store);
    }

    public static function getStoreConfigAsInt(string $path, string|bool|int|Mage_Core_Model_Store|null $store = null): int
    {
        return (int) self::getStoreConfig($path, $store);
    }

    /**
     * Retrieve config flag for store by path
     */
    public static function getStoreConfigFlag(string $path, bool|int|Mage_Core_Model_Store|string|null $store = null): bool
    {
        $flag = self::getStoreConfig($path, $store);
        $flag = is_string($flag) ? strtolower($flag) : $flag;
        if (!empty($flag) && $flag !== 'false') {
            return true;
        }
        return false;
    }

    /**
     * Get base URL path by type
     *
     * @param Mage_Core_Model_Store::URL_TYPE_* $type
     */
    public static function getBaseUrl(string $type = Mage_Core_Model_Store::URL_TYPE_LINK, ?bool $secure = null): string
    {
        return self::app()->getStore()->getBaseUrl($type, $secure);
    }

    /**
     * Generate url by route and parameters
     *
     * @param   array<string, mixed> $params
     */
    public static function getUrl(?string $route = '', array $params = []): string
    {
        return self::getModel('core/url')->getUrl($route, $params);
    }

    /**
     * Get design package singleton
     */
    public static function getDesign(): Mage_Core_Model_Design_Package
    {
        return self::getSingleton('core/design_package');
    }

    /**
     * Retrieve a config instance
     */
    public static function getConfig(): ?\Mage_Core_Model_Config
    {
        return self::$_config;
    }

    /**
     * Add observer to events object
     *
     * @param array{object|class-string, string} $callback
     * @param array<string, mixed> $data
     * @param class-string|'' $observerClass
     * @throws Mage_Core_Exception
     */
    public static function addObserver(string $eventName, array|callable $callback, array $data = [], string $observerName = '', string $observerClass = ''): \Maho\Event\Collection
    {
        if ($observerClass == '') {
            $observerClass = \Maho\Event\Observer::class;
        }
        if (!class_exists($observerClass)) {
            self::throwException("Invalid observer class: $observerClass");
        }
        $observer = new $observerClass();
        $observer->setName($observerName)->addData($data)->setEventName($eventName)->setCallback($callback);
        return self::getEvents()->addObserver($observer);
    }

    /**
     * Calls all observer callbacks registered for this event
     * and multiple observers matching event name pattern
     *
     * @param array<string, mixed> $data
     */
    public static function dispatchEvent(string $name, array $data = []): Mage_Core_Model_App
    {
        \Maho\Profiler::start('DISPATCH EVENT:' . $name);
        $result = self::app()->dispatchEvent($name, $data);
        \Maho\Profiler::stop('DISPATCH EVENT:' . $name);
        return $result;
    }

    /**
     * Retrieve model instance by alias
     *
     * ```php
     * $model = Mage::getModel('core/store'); // Mage_Core_Model_Store
     * ```
     *
     * @param array<mixed>|object|string $arguments The one argument of the model constructor.
     */
    public static function getModel(string $modelAlias, array|object|string $arguments = []): object|false
    {
        return self::getConfig()->getModelInstance($modelAlias, $arguments);
    }

    /**
     * Retrieve model singleton by alias
     *
     * ```php
     * $model = Mage::getModel('core/session'); // Mage_Core_Model_Session
     * ```
     *
     * @param array<mixed>|object|string $arguments The one argument of the model constructor.
     */
    public static function getSingleton(string $modelAlias, array|object|string $arguments = []): object|false
    {
        $registryKey = "_singleton/$modelAlias";
        if (!isset(self::$_registry[$registryKey])) {
            // A constructor can re-enter its own alias and register it first; that
            // instance wins. Arguments still fail loudly, the caller wants its own.
            self::register($registryKey, self::getModel($modelAlias, $arguments), $arguments === []);
        }
        return self::$_registry[$registryKey];
    }

    /**
     * Retrieve a named storage mount (a Flysystem filesystem) by name
     *
     * Mounts are declared under `<global><storage><mounts>` and local.xml can
     * point any of them at a remote adapter. Only files shared between nodes go
     * through a mount: cache, session, log, tmp and locks stay local.
     *
     * ```php
     * $media = Mage::getStorage('media');
     * $media->write('catalog/product/a.jpg', $bytes);
     * $url = $media->publicUrl('catalog/product/a.jpg');
     * ```
     *
     * @throws \Maho\Storage\UnknownMountException
     */
    public static function getStorage(string $name): \Maho\Storage\Mount
    {
        return \Maho\Storage\MountRegistry::get($name);
    }

    /**
     * Retrieve resource model by alias
     *
     * ```php
     * $model = Mage::getResourceModel('core/store_collection'); // Mage_Core_Model_Resource_Store_Collection
     * ```
     *
     * @param array<mixed>|object|string $arguments The one argument of the resource model constructor.
     */
    public static function getResourceModel(string $modelAlias, array|object|string $arguments = []): object|false
    {
        return self::getConfig()->getResourceModelInstance($modelAlias, $arguments);
    }

    /**
     * Retrieve Controller instance by ClassName
     *
     * @param class-string<Mage_Core_Controller_Varien_Action> $class
     * @throws Mage_Core_Exception
     */
    public static function getControllerInstance(
        string $class,
        Mage_Core_Controller_Request_Http $request,
        Mage_Core_Controller_Response_Http $response,
    ): Mage_Core_Controller_Varien_Action {
        if (!class_exists($class)) {
            self::throwException("Invalid controller class: $class");
        }
        return new $class($request, $response);
    }

    /**
     * Retrieve resource model singleton by alias
     *
     * ```php
     * $model = Mage::getResourceSingleton('core/session'); // Mage_Core_Model_Resource_Session
     * ```
     *
     * @param array<mixed>|object|string $arguments The one argument of the resource model constructor.
     */
    public static function getResourceSingleton(string $modelAlias, array|object|string $arguments = []): object|false
    {
        $registryKey = "_resource_singleton/$modelAlias";
        if (!isset(self::$_registry[$registryKey])) {
            self::register($registryKey, self::getResourceModel($modelAlias, $arguments), $arguments === []);
        }
        return self::$_registry[$registryKey];
    }

    /**
     * @return object|false
     */
    public static function getBlockSingleton(string $type): object|false
    {
        $action = self::app()->getFrontController()->getAction();
        return $action ? $action->getLayout()->getBlockSingleton($type) : false;
    }

    /**
     * Retrieve helper singleton by alias
     *
     * ```php
     * $helper = Mage::helper('core'); // Mage_Core_Helper_Data
     * $helper = Mage::helper('core/url'); // Mage_Core_Helper_Url
     * ```
     */
    public static function helper(string $helperAlias): Mage_Core_Helper_Abstract|false
    {
        $registryKey = "_helper/$helperAlias";
        if (!isset(self::$_registry[$registryKey])) {
            self::register($registryKey, self::getConfig()->getHelperInstance($helperAlias), true);
        }
        return self::$_registry[$registryKey];
    }

    /**
     * Return the service singleton of $serviceAlias. A service holds the rules of a flow that more
     * than one transport starts: a controller, the API or a CLI command. Each transport reads its
     * input, calls the service and renders the result.
     *
     * ```php
     * $service = Mage::getService('customersegmentation/segment'); // Maho_CustomerSegmentation_Service_Segment
     * ```
     *
     * @throws RuntimeException when the alias gives no class
     */
    public static function getService(string $serviceAlias): object
    {
        $registryKey = "_service/$serviceAlias";
        if (!isset(self::$_registry[$registryKey])) {
            if (!str_contains($serviceAlias, '/')) {
                throw new RuntimeException("Service alias '$serviceAlias' must have the form group/name.");
            }
            $className = self::getConfig()->getServiceClassName($serviceAlias);
            if (!class_exists($className)) {
                throw new RuntimeException("Service class '$className' (alias: '$serviceAlias') could not be loaded.");
            }
            self::register($registryKey, new $className(), true);
        }
        return self::$_registry[$registryKey];
    }

    /**
     * Retrieve resource helper model singleton
     *
     * ```php
     * $model = Mage::getResourceHelper('core'); // Mage_Core_Model_Resource_Helper_Mysql4
     * ```
     */
    public static function getResourceHelper(string $moduleAlias): Mage_Core_Model_Resource_Helper_Abstract|false
    {
        $registryKey = "_resource_helper/$moduleAlias";
        if (!isset(self::$_registry[$registryKey])) {
            self::register($registryKey, self::getConfig()->getResourceHelperInstance($moduleAlias), true);
        }
        return self::$_registry[$registryKey];
    }

    /**
     * Return new exception by module to be thrown
     *
     * @return Mage_Core_Exception
     */
    public static function exception(string $moduleName = 'Mage_Core', string $message = '', int $code = 0): object
    {
        $className = "{$moduleName}_Exception";
        if (!class_exists($className)) {
            $className = 'Mage_Core_Exception';
        }
        return new $className($message, $code);
    }

    /**
     * @param string $message
     * @param string $messageStorage
     * @return never
     * @throws Mage_Core_Exception
     */
    public static function throwException(?string $message, ?string $messageStorage = null): void
    {
        if ($messageStorage && ($storage = self::getSingleton($messageStorage)) instanceof Mage_Core_Model_Session_Abstract) {
            $storage->addError($message);
        }
        throw new Mage_Core_Exception($message);
    }

    public static function addBootupWarning(string $message): void
    {
        self::$_registry['bootup_warnings'] ??= [];
        self::$_registry['bootup_warnings'][] = $message;
    }

    /**
     * Get initialized application object.
     *
     * @param array<string, mixed> $options
     */
    public static function app(string $code = '', string $type = 'store', array $options = []): Mage_Core_Model_App
    {
        if (self::$_app === null) {
            self::$_app = new Mage_Core_Model_App();
            self::setRoot();
            self::$_events = new \Maho\Event\Collection();
            self::_setIsInstalled($options);
            self::_setConfigModel($options);

            \Maho\Profiler::start('self::app::init');
            self::$_app->init($code, $type, $options);
            \Maho\Profiler::stop('self::app::init');
            self::$_app->loadAreaPart(Mage_Core_Model_App_Area::AREA_GLOBAL, Mage_Core_Model_App_Area::PART_EVENTS);
        }
        return self::$_app;
    }

    /**
     * @param array<string, mixed> $options
     * @param string|list<string> $modules
     */
    public static function init(string $code = '', string $type = 'store', array $options = [], array|string $modules = []): void
    {
        try {
            self::setRoot();
            self::$_app = new Mage_Core_Model_App();
            self::_setIsInstalled($options);
            self::_setConfigModel($options);

            if (!empty($modules)) {
                self::$_app->initSpecified($code, $type, $options, $modules);
            } else {
                self::$_app->init($code, $type, $options);
            }
        } catch (Mage_Core_Model_Session_Exception) {
            header('Location: ' . self::getBaseUrl());
            die;
        } catch (Mage_Core_Model_Store_Exception $e) {
            self::printException($e, '', 404);
        } catch (Throwable $e) {
            self::printException($e);
        }
    }

    /**
     * Front end main entry point
     *
     * @param array<string, mixed> $options
     */
    public static function run(string $code = '', string $type = 'store', array $options = []): void
    {
        try {
            \Maho\Profiler::start('mage');
            self::setRoot();
            self::$_app = new Mage_Core_Model_App();
            if (isset($options['request'])) {
                self::$_app->setRequest($options['request']);
            }
            if (isset($options['response'])) {
                self::$_app->setResponse($options['response']);
            }
            self::$_events = new \Maho\Event\Collection();
            self::_setIsInstalled($options);
            self::_setConfigModel($options);
            self::$_app->run([
                'scope_code' => $code,
                'scope_type' => $type,
                'options'    => $options,
            ]);
            \Maho\Profiler::stop('mage');
        } catch (Mage_Core_Model_Session_Exception) {
            header('Location: ' . self::getBaseUrl());
            die();
        } catch (Mage_Core_Model_Store_Exception $e) {
            self::printException($e, '', 404);
        } catch (Throwable $e) {
            if (self::$_config === null) {
                // The events below need the configuration
                self::printException($e);
            }
            if (self::isInstalled()) {
                try {
                    self::dispatchEvent('mage_run_installed_exception', ['exception' => $e]);
                } catch (Throwable $ne) {
                    self::_logUncaught($ne);
                }
                self::printException($e);
            }
            try {
                self::dispatchEvent('mage_run_exception', ['exception' => $e]);
                // Redirecting a request that already targets the installer would loop. The command line has no redirect.
                $path = self::$_app?->getRequest()->getOriginalPathInfo() ?? '';
                if (PHP_SAPI !== 'cli' && !headers_sent() && !str_starts_with($path . '/', '/install/')) {
                    $installUrl = self::getUrl('install');
                    if ($e instanceof Error) {
                        self::_logUncaught($e);
                    }
                    header('Location:' . $installUrl);
                } else {
                    self::printException($e);
                }
            } catch (Throwable $ne) {
                self::_logUncaught($ne);
                self::printException($e);
            }
        }
    }

    /**
     * Set application isInstalled flag based on given options
     *
     * @param array<string, mixed> $options
     */
    protected static function _setIsInstalled(array $options = []): void
    {
        if (isset($options['is_installed'])) {
            self::$_isInstalled = (bool) $options['is_installed'];
        }
    }

    /**
     * Set application Config model
     *
     * @param array<string, mixed> $options
     */
    protected static function _setConfigModel(array $options = []): void
    {
        if (isset($options['config_model']) && class_exists($options['config_model'])) {
            $alternativeConfigModelName = $options['config_model'];
            unset($options['config_model']);
            $alternativeConfigModel = new $alternativeConfigModelName($options);
        } else {
            $alternativeConfigModel = null;
        }

        if (!is_null($alternativeConfigModel) && ($alternativeConfigModel instanceof Mage_Core_Model_Config)) {
            self::$_config = $alternativeConfigModel;
        } else {
            self::$_config = new Mage_Core_Model_Config($options);
        }
    }

    /**
     * Retrieve application installation flag
     *
     * @param string|array<string, mixed> $options
     */
    public static function isInstalled(array|string $options = []): bool
    {
        if (self::$_isInstalled === null) {
            self::setRoot();

            if (is_string($options)) {
                $options = ['etc_dir' => $options];
            }
            $etcDir = self::getRoot() . DS . 'app' . DS . 'etc';
            if (!empty($options['etc_dir'])) {
                $etcDir = $options['etc_dir'];
            }
            $localConfigFile = $etcDir . DS . 'local.xml';

            self::$_isInstalled = false;

            $localXmlContent = $_ENV['MAHO_LOCAL_XML'] ?? $_SERVER['MAHO_LOCAL_XML'] ?? null;
            if (!empty($localXmlContent) && !file_exists($localConfigFile)) {
                @mkdir($etcDir, 0750, true);
                $result = file_put_contents($localConfigFile, $localXmlContent, LOCK_EX);
                if ($result === false) {
                    throw new Exception("Failed to write $localConfigFile.");
                }

                chmod($localConfigFile, 0640);
            }

            if ($localConfig = @simplexml_load_file($localConfigFile)) {
                date_default_timezone_set(Mage_Core_Model_Locale::DEFAULT_TIMEZONE);
                if (($date = $localConfig->global->install->date) && strtotime((string) $date)) {
                    self::$_isInstalled = true;
                }
            }
        }
        return self::$_isInstalled;
    }

    /**
     * log facility (??)
     *
     * @param array<mixed>|object|string $message
     */
    public static function log(array|object|string $message, Level|int|null $level = null, ?string $file = '', bool $forceLog = false): void
    {
        if (!self::getConfig()) {
            return;
        }

        try {
            $logger = self::getModel('core/logger');
            if ($logger !== false) {
                $logger->log($message, $level, $file, $forceLog);
            }
        } catch (Exception) {
            // Silently fail to avoid logging loops
        }
    }

    /**
     * Write exception to log
     */
    public static function logException(Throwable $e): void
    {
        if (!self::getConfig()) {
            return;
        }

        // Record exception in active span if tracer available
        self::getTracer()?->recordException($e);

        self::log("\n" . $e->__toString(), self::LOG_ERROR, 'exception.log');
    }

    /**
     * Get OpenTelemetry tracer instance (lazy loaded, cached statically)
     *
     * Returns the tracer if the Maho_OpenTelemetry module is installed and enabled.
     * Returns null if module is not installed or telemetry is disabled.
     *
     * Performance: First call ~100μs, subsequent calls ~0.01μs (null check only)
     */
    public static function getTracer(): ?Maho_OpenTelemetry_Model_Tracer
    {
        // Fast path: Already initialized (null check + static variable access = ~0.01μs)
        if (self::$_tracer !== null) {
            return self::$_tracer ?: null;
        }

        // Prevent infinite recursion
        if (self::$_tracerInitializing) {
            return null;
        }

        // Slow path: Initialize tracer (happens once per request)
        // Check if config is loaded and OpenTelemetry module exists
        if (!self::getConfig()) {
            // Don't cache false — config isn't loaded yet, retry on next call
            return null;
        }

        try {
            self::$_tracerInitializing = true;

            // Check if module is installed and active
            $modules = self::getConfig()->getNode('modules');
            if (!$modules) {
                // Don't cache false — modules not loaded yet
                return null;
            }

            $moduleConfig = $modules->Maho_OpenTelemetry;
            if (!$moduleConfig || !isset($moduleConfig->active) || (string) $moduleConfig->active !== 'true') {
                // Module genuinely not active — cache permanently
                self::$_tracer = false;
                return null;
            }

            // Initialize tracer from module
            $tracer = self::getSingleton('opentelemetry/tracer');
            if (!$tracer || !($tracer instanceof Maho_OpenTelemetry_Model_Tracer)) {
                self::$_tracer = false;
                return null;
            }

            $initialized = $tracer->initialize();
            if ($initialized) {
                self::$_tracer = $initialized;
                // Loggers created before/during tracer init lack the trace-context
                // processor and OTLP log handler — drop them so they are rebuilt
                try {
                    Mage_Core_Model_Logger::flushLoggerCache();
                } catch (\Throwable) {
                    // Never let logging wiring break tracer availability
                }
                return self::$_tracer;
            }

            // initialize() declined. If the store config is readable, that decision
            // is final for this request (disabled, no endpoint, SDK missing) — cache
            // it so hot paths (every DB query, block render) don't re-run the init
            // and re-log its warnings. If the store config isn't loaded yet
            // (early bootstrap), leave the cache empty and retry on a later call.
            try {
                if (self::getStoreConfig('dev/opentelemetry/enabled') !== null) {
                    self::$_tracer = false;
                }
            } catch (\Throwable $e) {
                // Store config not ready yet — retry later
            }
            return null;
        } catch (\Throwable $e) {
            // Use error_log() because Mage::log() may not be available during early bootstrap
            error_log('Maho OpenTelemetry initialization error: ' . $e->getMessage());
            return null;
        } finally {
            self::$_tracerInitializing = false;
        }
    }

    /**
     * Start a new span (convenience method)
     *
     * Shorthand for Mage::getTracer()?->startSpan($name, $attributes)
     *
     * @param string $name Span name (e.g., 'SELECT catalog_product', 'GET')
     * @param array<string, string|int|float|bool|null> $attributes Initial span attributes
     * @param string|null $kind Span kind: 'server', 'client', 'producer', 'consumer' or null for internal
     */
    public static function startSpan(string $name, array $attributes = [], ?string $kind = null): ?Maho_OpenTelemetry_Model_Span
    {
        return self::getTracer()?->startSpan($name, $attributes, $kind);
    }

    /**
     * Set enabled developer mode
     */
    public static function setIsDeveloperMode(bool $mode): bool
    {
        self::$_isDeveloperMode = (bool) $mode;
        return self::$_isDeveloperMode;
    }

    /**
     * Retrieve enabled developer mode
     */
    public static function getIsDeveloperMode(): bool
    {
        return self::$_isDeveloperMode;
    }

    /**
     * Display exception
     */
    public static function printException(Throwable $e, string $extra = '', ?int $httpResponseCode = null): never
    {
        $httpResponseCode ??= $e instanceof Error ? 500 : 503;
        $trace = "{$e->getFile()}({$e->getLine()})\n{$e->getTraceAsString()}";

        $isCli = PHP_SAPI === 'cli';

        if (!$isCli && !headers_sent()) {
            // Without this, the developer mode and an error that PHP displays give status 200
            http_response_code($httpResponseCode);
        }

        if (!$isCli && self::$_config === null && !self::$_isDeveloperMode) {
            // The report needs the configuration to find its folder
            throw $e;
        }

        // On the command line, the PHP log is STDERR when error_log is not set, and STDERR gets the message below
        if ($e instanceof Error && (!$isCli || (string) ini_get('error_log') !== '')) {
            self::_logUncaught($e);
        }

        if ($isCli) {
            // STDOUT may be an active output buffer whose content exit() would silently
            // discard (e.g. under Pest/PHPUnit), so report on STDERR and exit non-zero.
            $message = (empty($extra) ? '' : $extra . "\n\n")
                . $e->getMessage() . "\n\n"
                . $trace . "\n";
            file_put_contents('php://stderr', $message);
            exit(1);
        }

        if (self::$_isDeveloperMode) {
            print '<pre>';

            if (!empty($extra)) {
                print $extra . "\n\n";
            }

            print $e->getMessage() . "\n\n";
            print $trace;
            print '</pre>';
        } else {
            $reportData = [
                (empty($extra) ? '' : $extra . "\n\n") . $e->getMessage(),
                $trace,
            ];

            // retrieve server data
            if (isset($_SERVER['REQUEST_URI'])) {
                $reportData['url'] = $_SERVER['REQUEST_URI'];
            }
            if (isset($_SERVER['SCRIPT_NAME'])) {
                $reportData['script_name'] = $_SERVER['SCRIPT_NAME'];
            }

            Maho::errorReport($reportData, $httpResponseCode);
        }

        // Deliver any buffered output before terminating, so the error page
        // cannot be discarded by an open output buffer.
        // PHP itself delivers a buffer that cannot be removed.
        while (ob_get_level() > 0 && @ob_end_flush()) {
        }
        die();
    }

    /**
     * Write an error to the PHP log, as PHP does for an error that nothing catches
     */
    private static function _logUncaught(Throwable $e): void
    {
        if (filter_var(ini_get('log_errors'), FILTER_VALIDATE_BOOLEAN)) {
            error_log("PHP Fatal error:  Uncaught {$e}");
        }
    }

    /**
     * Define system folder directory url by virtue of running script directory name
     * Try to find requested folder by shifting to domain root directory
     */
    public static function getScriptSystemUrl(string $folder, bool $exitIfNot = false): string
    {
        $runDirUrl  = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        $runDir     = rtrim(dirname($_SERVER['SCRIPT_FILENAME']), DS);

        $baseUrl    = null;
        if (is_dir($runDir . '/' . $folder)) {
            $baseUrl = str_replace(DS, '/', $runDirUrl);
        } else {
            $runDirUrlArray = explode('/', $runDirUrl);
            $runDirArray    = explode('/', $runDir);
            $count          = count($runDirArray);

            for ($i = 0; $i < $count; $i++) {
                array_pop($runDirUrlArray);
                array_pop($runDirArray);
                $_runDir = implode('/', $runDirArray);
                if (!empty($_runDir)) {
                    $_runDir .= '/';
                }

                if (is_dir($_runDir . $folder)) {
                    $_runDirUrl = implode('/', $runDirUrlArray);
                    $baseUrl    = str_replace(DS, '/', $_runDirUrl);
                    break;
                }
            }
        }

        if (is_null($baseUrl)) {
            $errorMessage = "Unable detect system directory: $folder";
            if ($exitIfNot) {
                // exit because of infinity loop
                exit($errorMessage);
            }
            self::printException(new Exception(), $errorMessage);
        }

        return $baseUrl;
    }

    public static function getEncryptionKeyAsHex(): string
    {
        return (string) Mage::getConfig()->getNode('global/crypt/key');
    }

    public static function getEncryptionKeyAsBinary(): string
    {
        return sodium_hex2bin(self::getEncryptionKeyAsHex());
    }

    public static function generateEncryptionKeyAsHex(): string
    {
        return sodium_bin2hex(sodium_crypto_secretbox_keygen());
    }
}
