<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Routing;

use Mage;
use Mage_Core_Controller_Request_Http;
use Mage_Core_Controller_Response_Http;

/**
 * Dispatches controllers from Symfony UrlMatcher results.
 *
 * Route/controller resolution uses the compiled reverse-lookup maps, so each
 * dispatch is an O(1) hash lookup plus a `class_exists` check. The only scan
 * that remains is the admin module override chain, which is unavoidable for
 * third-party admin extensions without `#[Route]` attributes.
 */
class ControllerDispatcher
{
    /**
     * Cached admin module chain for this dispatcher instance.
     * The chain is invariant per dispatcher, so subsequent resolveControllerClass /
     * resolveAttributeControllerClass calls within one dispatch flow reuse it.
     *
     * @var string[]|null
     */
    private ?array $adminModuleChain = null;

    /**
     * Cache of frontend module chains keyed by lowercase frontName.
     * Each chain is the ordered list of override module class prefixes from
     * <frontend><routers><X><args><modules> for that frontName.
     *
     * @var array<string, string[]>
     */
    private array $frontendModuleChains = [];

    /**
     * Dispatch an internally-forwarded request.
     *
     * Called when another router (CMS, URL rewrite, _forward()) has set
     * module/controller/action on the request but hasn't dispatched it.
     */
    public function dispatchForward(
        Mage_Core_Controller_Request_Http $request,
        Mage_Core_Controller_Response_Http $response,
    ): bool {
        $moduleName = $request->getModuleName();
        $controllerName = $request->getControllerName();
        $actionName = $request->getActionName();

        if (!$moduleName || !$controllerName || !$actionName) {
            return false;
        }

        $controllerClass = $this->resolveControllerClass($moduleName, $controllerName);
        if (!$controllerClass || !class_exists($controllerClass)) {
            return false;
        }

        $controllerInstance = Mage::getControllerInstance($controllerClass, $request, $response);
        if (!$controllerInstance->hasAction($actionName)) {
            return false;
        }

        // M1 BC: the standard router recorded the resolving module's class prefix (e.g.
        // 'Mage_Adminhtml' or 'Buddy_LogViewer_Adminhtml') via setControllerModule(), and
        // third-party code dispatched through this path may read it back. Set only after all
        // checks pass, like M1's standard router — a dispatch that bails must not leak a
        // module onto a request that falls through to another handler. Every resolution
        // branch assembles or stores the class as <modulePrefix>_<UcWordsController>Controller,
        // so the prefix is recovered by stripping the suffix (case-insensitively — PHP class
        // names are case-insensitive, so the URL casing may differ from the declared one).
        $suffix = '_' . uc_words($controllerName) . 'Controller';
        if (strcasecmp(substr($controllerClass, -strlen($suffix)), $suffix) === 0) {
            $request->setControllerModule(substr($controllerClass, 0, -strlen($suffix)));
        }

        // Set routeName for event dispatching (controller_action_predispatch_<routeName>).
        // Map frontName to routeName so the admin frontName resolves to 'adminhtml', matching
        // what setAdminRequestNames() does for Symfony-matched routes. Without this, legacy
        // admin URLs (no #[Route] attribute, dispatched via the fallback path) end up with
        // routeName='admin', which breaks getFullActionName() (yields 'admin_*' instead of
        // 'adminhtml_*'), causing layout handles and predispatch observers to miss.
        if (!$request->getRouteName()) {
            $request->setRouteName(RouteCollectionBuilder::getRouteByFrontName($moduleName) ?? $moduleName);
        }
        $request->setDispatched(true);
        $controllerInstance->dispatch($actionName);

        return true;
    }

    /**
     * Parse and dispatch a legacy internal path (frontName/controller/action/key/value).
     *
     * Used as a fallback when the Symfony matcher misses — catches URL rewrites
     * whose targets are stored in legacy format (e.g. "catalog/category/view/id/14")
     * and third-party modules without `#[Route]` attributes.
     */
    public function dispatchLegacyPath(
        Mage_Core_Controller_Request_Http $request,
        Mage_Core_Controller_Response_Http $response,
    ): bool {
        $path = trim($request->getPathInfo(), '/');
        if (!$path) {
            return false;
        }

        $parts = explode('/', $path);
        $frontName = $parts[0];
        $controllerName = $parts[1] ?? 'index';
        $actionName = $parts[2] ?? 'index';

        $controllerClass = $this->resolveControllerClass($frontName, $controllerName);
        if (!$controllerClass || !class_exists($controllerClass)) {
            return false;
        }

        for ($i = 3, $l = count($parts); $i < $l; $i += 2) {
            $key = urldecode($parts[$i]);
            $request->setParam($key, isset($parts[$i + 1]) ? urldecode($parts[$i + 1]) : '');
        }

        $request->setModuleName($frontName);
        $request->setControllerName($controllerName);
        $request->setActionName($actionName);

        return $this->dispatchForward($request, $response);
    }

    /**
     * Resolve a controller class from frontName + controllerName.
     *
     * Lookup order:
     *  1. Frontend `<modules>` chain — third-party overrides on a core frontName.
     *  2. Legacy XML base module — `<frontend><routers><X><args><module>` declarations
     *     (M1 BC). Takes precedence over compiled attribute routes so a legacy frontName
     *     shadowing a core route still wins ("first declared wins"). If the declared
     *     module's class doesn't exist (misconfigured XML), this step falls through to
     *     the compiled lookup rather than hard-failing — matches M1's chain semantics
     *     where broken declarations are skipped.
     *  3. Compiled attribute routes — `controllerLookup` stores the full class FQCN
     *     (no reconstruction; the compiler captured the actual class at compile time).
     *  4. Admin `<modules>` chain — third-party admin extensions without `#[Route]`.
     */
    protected function resolveControllerClass(string $frontName, string $controllerName): ?string
    {
        // 1. Frontend module chain — third-party overrides win over the compiled base.
        foreach ($this->buildFrontendModuleChain($frontName) as $chainModule) {
            $className = $chainModule . '_' . uc_words($controllerName) . 'Controller';
            if (class_exists($className)) {
                return $className;
            }
        }

        // 2. Legacy XML base module — wins over compiled to preserve M1 "first declared wins".
        $legacyModule = RouteCollectionBuilder::getLegacyFrontNames()[strtolower($frontName)] ?? null;
        if ($legacyModule !== null) {
            $className = $legacyModule . '_' . uc_words($controllerName) . 'Controller';
            if (class_exists($className)) {
                return $className;
            }
        }

        // 3. Compiled attribute routes — full class is in the lookup, no reconstruction needed.
        //    The map can name a controller of a module that is disabled in app/etc/modules/*.xml
        //    (a stale map, or a module scanned as an installed package). An override shipped by a
        //    disabled module gives way to the controller it overrides.
        $className = RouteCollectionBuilder::lookupCompiledControllerClass($frontName, $controllerName);
        if ($className !== null && class_exists($className)) {
            $className = $this->enabledControllerClass($className);
            if ($className !== null) {
                return $className;
            }
        }

        // 4. Admin module chain — third-party admin extensions without `#[Route]`.
        //    Exact-case comparison (M1 semantics), matching normalizeFrontName() in the
        //    compiled lookup above: a mis-cased admin frontName resolves nothing on any
        //    dispatch path and falls through to the noroute handler.
        if ($frontName === RouteCollectionBuilder::getAdminFrontName()) {
            foreach ($this->buildAdminModuleChain() as $chainModule) {
                $className = $chainModule . '_' . uc_words($controllerName) . 'Controller';
                if (class_exists($className)) {
                    return $className;
                }
            }
        }

        return null;
    }

    /**
     * Return the controller class when its module is not disabled.
     *
     * A controller of a disabled module that owns no compiled route is an inheritance
     * override: it gives way to the route-owning controller it extends, when that one is
     * enabled and instantiable. A route owner of a disabled module resolves to null.
     */
    private function enabledControllerClass(string $className): ?string
    {
        if (!$this->isDisabledModuleController($className)) {
            return $className;
        }

        $parent = get_parent_class($className);
        if ($this->ownsCompiledRoute($className) || $parent === false || !new \ReflectionClass($parent)->isInstantiable()) {
            return null;
        }
        if ($this->isDisabledModuleController($parent)) {
            return $this->enabledControllerClass($parent);
        }

        return $this->ownsCompiledRoute($parent) ? $parent : null;
    }

    private function ownsCompiledRoute(string $className): bool
    {
        return array_any(
            \Maho::getCompiledAttributes()['routes'] ?? [],
            static fn(array $route): bool => ($route['class'] ?? null) === $className,
        );
    }

    /**
     * True when the controller class belongs to a module that is declared but not enabled.
     *
     * The module is the first two segments of the class name (Vendor_Module). A module
     * that is not declared at all is not treated as disabled.
     */
    private function isDisabledModuleController(string $className): bool
    {
        $parts = explode('_', $className, 3);
        if (count($parts) < 3) {
            return false;
        }

        $module = $parts[0] . '_' . $parts[1];

        return Mage::getConfig()->getNode('modules/' . $module) !== false
            && !Mage::helper('core')->isModuleEnabled($module);
    }

    /**
     * Dispatch a matched Symfony route.
     *
     * @param array<string, mixed> $params Route parameters from UrlMatcher::match()
     */
    public function dispatch(
        array $params,
        Mage_Core_Controller_Request_Http $request,
        Mage_Core_Controller_Response_Http $response,
    ): bool {
        $defaultClass = $params['_maho_controller'] ?? '';
        $action = $params['_maho_action'] ?? '';
        $module = $params['_maho_module'] ?? '';
        $controllerName = $params['_maho_controller_name'] ?? '';
        $area = $params['_maho_area'] ?? 'frontend';

        if (!$defaultClass || !$action) {
            return false;
        }

        // Honor the runtime module-enabled state. The compiled matcher only refreshes
        // on `composer dump-autoload`, so a route can survive in the table after its
        // module was disabled in app/etc/modules/*.xml. Without this guard the request
        // would dispatch a controller whose module config never loaded (fatal error);
        // returning false here lets the router fall through to the no-route handler.
        // $module is the canonical declaration name (e.g. Maho_Blog), stored verbatim
        // in maho_attributes.php as `module` and exposed here as `_maho_module`.
        if ($module !== '' && !Mage::helper('core')->isModuleEnabled($module)) {
            return false;
        }

        // Admin area: verify the matched frontName matches the runtime admin frontName
        // exactly, including case (M1 semantics — /Admin/... 404s rather than dispatching
        // with a mis-cased route name). Without this, a request like /notadmin/... would
        // match admin routes with any segment for `{_adminFrontName}` and dispatch as
        // admin — rejecting at this point simply falls through to the noroute handler.
        if ($area === 'adminhtml') {
            $matchedAdminFrontName = $params['_adminFrontName'] ?? '';
            if ($matchedAdminFrontName !== RouteCollectionBuilder::getAdminFrontName()) {
                return false;
            }
        }

        $frontName = $params['_maho_front_name'] ?? '';
        $controllerClass = $this->resolveAttributeControllerClass($controllerName, $area, $frontName) ?? $defaultClass;

        $actionName = preg_replace('/Action$/', '', $action);

        if (!class_exists($controllerClass)) {
            return false;
        }

        $controllerInstance = Mage::getControllerInstance($controllerClass, $request, $response);
        if (!$controllerInstance->hasAction($actionName)) {
            return false;
        }

        $this->setRequestParams($params, $request);

        if ($area === 'adminhtml' && !empty($params['_catchall'])) {
            $this->parseUrlParams($params['_catchall'], $request);
        }

        match ($area) {
            'adminhtml' => $this->setAdminRequestNames($controllerName, $actionName, $module, $request),
            'install' => $this->setInstallRequestNames($controllerName, $actionName, $module, $request),
            default => $this->setFrontendRequestNames(
                $params['_maho_front_name'] ?? '',
                $controllerName,
                $actionName,
                $module,
                $request,
            ),
        };

        $request->setDispatched(true);
        $controllerInstance->dispatch($actionName);

        return true;
    }

    /**
     * Resolve the controller class for a Symfony-matched route, honoring overrides.
     *
     * Precedence:
     *  1. XML `<args><modules>` chain (M1 BC) — admin via `admin/routers/adminhtml`,
     *     frontend via `frontend/routers/<frontName>`. A config.xml override wins.
     *  2. Compiled `controllerLookup` — resolves attribute/inheritance-based overrides
     *     (a subclass of a route-owning controller automatically supersedes it) and, when
     *     no override exists, the route-owning base controller itself.
     *
     * Returning null lets the caller fall back to the route's `_maho_controller` default.
     * For admin/install the incoming frontName is already the sentinel; normalizeFrontName()
     * inside the lookup is idempotent on sentinels, so it keys correctly either way.
     */
    protected function resolveAttributeControllerClass(
        string $controllerName,
        string $area,
        string $frontName,
    ): ?string {
        if (!$controllerName) {
            return null;
        }

        if ($area === 'adminhtml') {
            foreach ($this->buildAdminModuleChain() as $realModule) {
                // The chain is seeded with the Mage_Adminhtml base; skip it so the base
                // (and any inheritance-based override of it) is resolved via the compiled
                // lookup below, mirroring the override-only frontend chain. Only XML
                // `<args><modules>` overrides win here.
                if ($realModule === 'Mage_Adminhtml') {
                    continue;
                }
                $className = $realModule . '_' . uc_words($controllerName) . 'Controller';
                if (class_exists($className)) {
                    return $className;
                }
            }
        } elseif ($area === 'frontend') {
            foreach ($this->buildFrontendModuleChain($frontName) as $chainModule) {
                $className = $chainModule . '_' . uc_words($controllerName) . 'Controller';
                if (class_exists($className)) {
                    return $className;
                }
            }
        }

        $className = RouteCollectionBuilder::lookupCompiledControllerClass($frontName, $controllerName);
        if ($className !== null && class_exists($className)) {
            return $className;
        }

        return null;
    }

    /**
     * Build the admin module chain from config.xml, respecting before/after ordering.
     *
     * @return string[]
     */
    private function buildAdminModuleChain(): array
    {
        if ($this->adminModuleChain !== null) {
            return $this->adminModuleChain;
        }

        $modules = ['Mage_Adminhtml'];
        $modulesNode = Mage::getConfig()->getNode('admin/routers/adminhtml/args/modules');
        if (!$modulesNode) {
            return $this->adminModuleChain = $modules;
        }

        foreach ($modulesNode->children() as $customModule) {
            $moduleName = (string) $customModule;
            if (!$moduleName) {
                continue;
            }

            if ($before = $customModule->getAttribute('before')) {
                $position = array_search($before, $modules, true);
                $position = ($position === false) ? 0 : $position;
                array_splice($modules, $position, 0, $moduleName);
            } elseif ($after = $customModule->getAttribute('after')) {
                $position = array_search($after, $modules, true);
                $position = ($position === false) ? count($modules) : $position + 1;
                array_splice($modules, $position, 0, $moduleName);
            } else {
                $modules[] = $moduleName;
            }
        }

        return $this->adminModuleChain = $modules;
    }

    /**
     * Build the frontend module override chain for a given frontName.
     *
     * Mirrors the admin chain logic for M1 BC: third-party modules can register a
     * controller override on a core route by declaring `<frontend><routers><X><args><modules>`
     * in their config.xml. Without this, a third-party `extends Mage_Customer_AccountController`
     * subclass piggybacking on the `customer` frontName via `<modules>` would silently
     * never dispatch (the compiled controllerLookup always points at the core module).
     *
     * Routers are matched by `<args><frontName>` if present, falling back to the router
     * code element name (M1 convention is for them to be equal). Returns only the
     * override modules — the base module from the compiled lookup is the caller's job.
     *
     * @return string[]
     */
    private function buildFrontendModuleChain(string $frontName): array
    {
        if ($frontName === '') {
            return [];
        }

        $cacheKey = strtolower($frontName);
        if (isset($this->frontendModuleChains[$cacheKey])) {
            return $this->frontendModuleChains[$cacheKey];
        }

        $routersNode = Mage::getConfig()->getNode('frontend/routers');
        if (!$routersNode) {
            return $this->frontendModuleChains[$cacheKey] = [];
        }

        $modules = [];
        foreach ($routersNode->children() as $routerCode => $router) {
            $declaredFrontName = trim((string) ($router->args->frontName ?? ''));
            $effectiveFrontName = $declaredFrontName !== '' ? $declaredFrontName : (string) $routerCode;
            if (strtolower($effectiveFrontName) !== $cacheKey) {
                continue;
            }

            $modulesNode = $router->args->modules ?? null;
            if (!$modulesNode) {
                continue;
            }

            foreach ($modulesNode->children() as $customModule) {
                $moduleName = (string) $customModule;
                if (!$moduleName) {
                    continue;
                }

                if ($before = $customModule->getAttribute('before')) {
                    $position = array_search($before, $modules, true);
                    $position = ($position === false) ? 0 : $position;
                    array_splice($modules, $position, 0, $moduleName);
                } elseif ($after = $customModule->getAttribute('after')) {
                    $position = array_search($after, $modules, true);
                    $position = ($position === false) ? count($modules) : $position + 1;
                    array_splice($modules, $position, 0, $moduleName);
                } else {
                    $modules[] = $moduleName;
                }
            }
        }

        return $this->frontendModuleChains[$cacheKey] = $modules;
    }

    protected function parseUrlParams(string $paramsString, Mage_Core_Controller_Request_Http $request): void
    {
        if ($paramsString === '') {
            return;
        }

        $parts = explode('/', $paramsString);
        for ($i = 0, $l = count($parts); $i < $l; $i += 2) {
            $key = urldecode($parts[$i]);
            $request->setParam($key, isset($parts[$i + 1]) ? urldecode($parts[$i + 1]) : '');
        }
    }

    /**
     * @param array<string, mixed> $params Route parameters from UrlMatcher::match()
     */
    protected function setRequestParams(array $params, Mage_Core_Controller_Request_Http $request): void
    {
        foreach ($params as $key => $value) {
            if (!str_starts_with($key, '_')) {
                $request->setParam($key, $value);
            }
        }
    }

    protected function setAdminRequestNames(
        string $controllerName,
        string $actionName,
        string $controllerModule,
        Mage_Core_Controller_Request_Http $request,
    ): void {
        $request->setModuleName(RouteCollectionBuilder::getAdminFrontName() ?: 'admin');
        $request->setControllerName($controllerName);
        $request->setActionName($actionName);
        $request->setRouteName('adminhtml');
        $request->setControllerModule($controllerModule);
    }

    protected function setInstallRequestNames(
        string $controllerName,
        string $actionName,
        string $controllerModule,
        Mage_Core_Controller_Request_Http $request,
    ): void {
        $request->setModuleName('install');
        $request->setControllerName($controllerName);
        $request->setActionName($actionName);
        $request->setRouteName('install');
        $request->setControllerModule($controllerModule);
    }

    /**
     * Frontend routes set module/route name from the #[Route] path's first segment
     * rather than the class name, because modules like PaypalUk have a frontName
     * ('payflow') distinct from their module key ('paypaluk').
     */
    protected function setFrontendRequestNames(
        string $frontName,
        string $controllerName,
        string $actionName,
        string $controllerModule,
        Mage_Core_Controller_Request_Http $request,
    ): void {
        $request->setModuleName($frontName);
        $request->setControllerName($controllerName);
        $request->setActionName($actionName);
        $request->setRouteName($frontName);
        $request->setControllerModule($controllerModule);
    }
}
