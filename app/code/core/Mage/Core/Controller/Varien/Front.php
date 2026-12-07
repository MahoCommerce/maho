<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Controller_Varien_Front extends \Maho\DataObject
{
    /** @var array<string, string|null> */
    protected array $_defaults = [];

    /**
     * Available routers array
     *
     * @var array<string, Mage_Core_Controller_Varien_Router_Abstract>
     */
    protected array $_routers = [];

    public const string XML_STORE_ROUTERS_PATH = 'web/routers';

    /**
     * Maximum number of forward iterations before bailing out.
     * Guards against infinite _forward() loops between controllers.
     */
    public const int MAX_FORWARD_ITERATIONS = 100;

    /**
     * @param array<string, string|null>|string $key
     */
    public function setDefault(array|string $key, ?string $value = null): static
    {
        if (is_array($key)) {
            $this->_defaults = $key;
        } else {
            $this->_defaults[$key] = $value;
        }
        return $this;
    }

    /**
     * @return ($key is null ? array<string, string|null> : string|false)
     */
    public function getDefault(?string $key = null): array|string|false
    {
        if ($key === null) {
            return $this->_defaults;
        }
        return $this->_defaults[$key] ?? false;
    }

    /**
     * Retrieve request object
     *
     * @return Mage_Core_Controller_Request_Http
     */
    public function getRequest(): ?Mage_Core_Controller_Request_Http
    {
        return Mage::app()->getRequest();
    }

    /**
     * Retrieve response object
     */
    public function getResponse(): Mage_Core_Controller_Response_Http
    {
        return Mage::app()->getResponse();
    }

    /**
     * Adding new router
     */
    public function addRouter(string $name, Mage_Core_Controller_Varien_Router_Abstract $router): static
    {
        $router->setFront($this);
        $this->_routers[$name] = $router;
        return $this;
    }

    /**
     * Retrieve router by name
     *
     * @return  Mage_Core_Controller_Varien_Router_Abstract|false
     */
    public function getRouter(string $name): Mage_Core_Controller_Varien_Router_Abstract|false
    {
        return $this->_routers[$name] ?? false;
    }

    /**
     * Retrieve routers collection
     *
     * @return array<string, Mage_Core_Controller_Varien_Router_Abstract>
     */
    public function getRouters(): array
    {
        return $this->_routers;
    }

    /**
     * Init Front Controller
     *
     * @return $this
     */
    public function init(): static
    {
        Mage::dispatchEvent('controller_front_init_before', ['front' => $this]);

        $routersInfo = (array) Mage::app()->getStore()->getConfig(self::XML_STORE_ROUTERS_PATH);

        if ($routersInfo) {
            foreach ($routersInfo as $routerCode => $routerInfo) {
                if (isset($routerInfo['disabled']) && $routerInfo['disabled']) {
                    continue;
                }
                if (isset($routerInfo['class'])) {
                    $router = new $routerInfo['class']();
                    if ($router instanceof Mage_Core_Controller_Varien_Router_Abstract) {
                        $this->addRouter((string) $routerCode, $router);
                    }
                }
            }
        }

        Mage::dispatchEvent('controller_front_init_routers', ['front' => $this]);

        // Add default router at the last
        $default = new Mage_Core_Controller_Varien_Router_Default();
        $this->addRouter('default', $default);

        return $this;
    }

    /**
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function dispatch(): static
    {
        $request = $this->getRequest();
        $response = $this->getResponse();

        $request->setPathInfo()->setDispatched(false);

        Mage::dispatchEvent('controller_front_dispatch_before', ['front' => $this]);

        if (!$response->isRedirect()) {
            $this->_runDispatchLoop($request);
        }

        // This event gives possibility to launch something before sending output (allow cookie setting)
        Mage::dispatchEvent('controller_front_send_response_before', ['front' => $this]);
        \Maho\Profiler::start('mage::app::dispatch::send_response');
        $response->sendResponse();
        \Maho\Profiler::stop('mage::app::dispatch::send_response');
        Mage::dispatchEvent('controller_front_send_response_after', ['front' => $this]);
        return $this;
    }

    /**
     * Execute the dispatch loop, re-dispatching after each _forward() call
     * until the request is marked dispatched (or the iteration cap is hit).
     */
    protected function _runDispatchLoop(Mage_Core_Controller_Request_Http $request): void
    {
        \Maho\Profiler::start('mage::dispatch::routers_match');
        try {
            $iterations = 0;
            while (!$request->isDispatched()) {
                if ($iterations++ >= self::MAX_FORWARD_ITERATIONS) {
                    Mage::throwException(sprintf(
                        'Front controller reached %d forward iterations - possible infinite _forward() loop',
                        self::MAX_FORWARD_ITERATIONS,
                    ));
                }
                // A forwarded request keeps its path, and a router that matches the path again undoes the forward
                if ($request->getBeforeForwardInfo()) {
                    $this->_routers['default']->match($request);
                    continue;
                }
                foreach ($this->_routers as $router) {
                    /** @var Mage_Core_Controller_Varien_Router_Abstract $router */
                    if ($router->match($request)) {
                        break;
                    }
                }
            }
        } finally {
            \Maho\Profiler::stop('mage::dispatch::routers_match');
        }
    }

    public function getAction(): ?Mage_Core_Controller_Varien_Action
    {
        return $this->getData('action');
    }

    public function setAction(?Mage_Core_Controller_Varien_Action $value): static
    {
        return $this->setData('action', $value);
    }

    public function getNoRender(): ?bool
    {
        $value = $this->getData('no_render');
        return $value === null ? null : (bool) $value;
    }

}
