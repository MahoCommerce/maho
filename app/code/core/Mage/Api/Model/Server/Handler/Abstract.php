<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Api
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
abstract class Mage_Api_Model_Server_Handler_Abstract
{
    protected ?string $_resourceSuffix = null;

    public function __construct()
    {
        set_error_handler($this->handlePhpError(...), E_ALL);
        Mage::app()->loadAreaPart(Mage_Core_Model_App_Area::AREA_ADMINHTML, Mage_Core_Model_App_Area::PART_EVENTS);
    }

    protected function handlePhpError(int $errorCode, string $errorMessage, string $errorFile, mixed $errLine): bool
    {
        Mage::log($errorMessage . ' in ' . $errorFile . ' on line ' . $errLine, Mage::LOG_ERROR);
        if (in_array($errorCode, [E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR])) {
            $this->_fault('internal');
        }
        return true;
    }

    /**
     * Retrieve webservice session
     */
    protected function _getSession(): Mage_Api_Model_Session
    {
        return Mage::getSingleton('api/session');
    }

    /**
     * Retrieve webservice configuration
     */
    protected function _getConfig(): Mage_Api_Model_Config
    {
        return Mage::getSingleton('api/config');
    }

    /**
     * Retrieve webservice server
     */
    protected function _getServer(): Mage_Api_Model_Server
    {
        return Mage::getSingleton('api/server');
    }

    /**
     * Start webservice session
     */
    protected function _startSession(?string $sessionId = null): Mage_Api_Model_Server_Handler_Abstract
    {
        $this->_getSession()->setSessionId($sessionId);
        $this->_getSession()->init('api', 'api');
        return $this;
    }

    /**
     * Allow insta-login via HTTP Basic Auth
     */
    protected function _instaLogin(stdClass|string|null &$sessionId): static
    {
        if ($sessionId === null && !empty($_SERVER['PHP_AUTH_USER']) && !empty($_SERVER['PHP_AUTH_PW'])) {
            $this->_getSession()->setIsInstaLogin();
            $sessionId = $this->login($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
        }
        return $this;
    }

    /**
     * Check current user permission on resource and privilege
     */
    protected function _isAllowed(string $resource, ?string $privilege = null): bool
    {
        return $this->_getSession()->isAllowed($resource, $privilege);
    }

    /**
     * Dispatch webservice fault
     */
    protected function _fault(string $faultName, ?string $resourceName = null, ?string $customMessage = null): void
    {
        $faults = $this->_getConfig()->getFaults($resourceName);
        if (!isset($faults[$faultName]) && !is_null($resourceName)) {
            $this->_fault($faultName);
            return;
        }
        if (!isset($faults[$faultName])) {
            $this->_fault('unknown');
            return;
        }
        $this->_getServer()->getAdapter()->fault(
            $faults[$faultName]['code'],
            ($customMessage ?? $faults[$faultName]['message']),
        );
    }

    /**
     * Retrieve webservice fault as array
     */
    protected function _faultAsArray(string $faultName, ?string $resourceName = null, ?string $customMessage = null): array
    {
        $faults = $this->_getConfig()->getFaults($resourceName);
        if (!isset($faults[$faultName]) && !is_null($resourceName)) {
            return $this->_faultAsArray($faultName);
        }
        if (!isset($faults[$faultName])) {
            return $this->_faultAsArray('unknown');
        }

        return [
            'isFault'      => true,
            'faultCode'    => $faults[$faultName]['code'],
            'faultMessage' => ($customMessage ?? $faults[$faultName]['message']),
        ];
    }

    /**
     * Start web service session
     */
    public function startSession(): string
    {
        $this->_startSession();
        return $this->_getSession()->getSessionId();
    }

    /**
     * End web service session
     *
     * @param string $sessionId
     */
    public function endSession(mixed $sessionId): stdClass|true
    {
        $this->_startSession($sessionId);
        $this->_getSession()->clear();
        return true;
    }

    protected function _prepareResourceModelName(string $resource): string
    {
        if ($this->_resourceSuffix !== null) {
            return $resource . $this->_resourceSuffix;
        }
        return $resource;
    }

    /**
     * Login user and Retrieve session id
     *
     * @param string $username
     * @param string $apiKey
     */
    public function login(#[\SensitiveParameter] mixed $username, #[\SensitiveParameter] mixed $apiKey = null): stdClass|string|null
    {
        if (!is_string($username) || $username === '' || !is_string($apiKey) || $apiKey === '') {
            $this->_fault('invalid_request_param');
            return null;
        }

        try {
            $this->_startSession();
            $this->_getSession()->login($username, $apiKey);
        } catch (Exception) {
            $this->_fault('access_denied');
            return null;
        }
        return $this->_getSession()->getSessionId();
    }

    /**
     * Call resource functionality
     *
     * @param string $sessionId
     * @param array  $args
     * @return mixed|void
     */
    public function call(mixed $sessionId, string $apiPath, mixed $args = []): mixed
    {
        $this->_instaLogin($sessionId)
            ->_startSession($sessionId);

        if (!$this->_getSession()->isLoggedIn($sessionId)) {
            $this->_fault('session_expired');
            return null;
        }

        [$resourceName, $methodName] = explode('.', $apiPath);

        if (empty($resourceName) || empty($methodName)) {
            $this->_fault('resource_path_invalid');
            return null;
        }

        $resourcesAlias = $this->_getConfig()->getResourcesAlias();
        $resources      = $this->_getConfig()->getResources();
        if (isset($resourcesAlias->$resourceName)) {
            $resourceName = (string) $resourcesAlias->$resourceName;
        }

        if (!isset($resources->$resourceName)
            || !isset($resources->$resourceName->methods->$methodName)
        ) {
            $this->_fault('resource_path_invalid');
            return null;
        }

        if (!isset($resources->$resourceName->public)
            && isset($resources->$resourceName->acl)
            && !$this->_isAllowed((string) $resources->$resourceName->acl)
        ) {
            $this->_fault('access_denied');
            return null;
        }

        if (!isset($resources->$resourceName->methods->$methodName->public)
            && isset($resources->$resourceName->methods->$methodName->acl)
            && !$this->_isAllowed((string) $resources->$resourceName->methods->$methodName->acl)
        ) {
            $this->_fault('access_denied');
            return null;
        }

        $methodInfo = $resources->$resourceName->methods->$methodName;
        $method = (isset($methodInfo->method) ? (string) $methodInfo->method : $methodName);

        if (!isset($resources->$resourceName->model)) {
            throw new Mage_Api_Exception('resource_path_not_callable');
        }

        try {
            $modelName = $this->_prepareResourceModelName((string) $resources->$resourceName->model);
            try {
                $model = Mage::getModel($modelName);
                if ($model instanceof Mage_Api_Model_Resource_Abstract) {
                    $model->setResourceConfig($resources->$resourceName);
                }
            } catch (Exception $e) {
                throw new Mage_Api_Exception('resource_path_not_callable');
            }

            if (method_exists($model, $method)) {
                if (isset($methodInfo->arguments) && ((string) $methodInfo->arguments) === 'array') {
                    $result = $model->$method((is_array($args) ? $args : [$args]));
                } elseif (!is_array($args)) {
                    $result = $model->$method(...$this->_prepareArguments($model, $method, [$args]));
                } else {
                    $result = $model->$method(...$this->_prepareArguments($model, $method, $args));
                }
                return $this->processingMethodResult($result);
            }
            throw new Mage_Api_Exception('resource_path_not_callable');
        } catch (Mage_Api_Exception $e) {
            $this->_fault($e->getMessage(), $resourceName, $e->getCustomMessage());
            return null;
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_fault('internal', null, $e->getMessage());
            return null;
        }
    }

    /**
     * Multiple calls of resource functionality
     *
     * @param array{break?: bool|int|string} $options
     */
    public function multiCall(string $sessionId, array $calls = [], array $options = []): ?array
    {
        $this->_instaLogin($sessionId)
            ->_startSession($sessionId);

        if (!$this->_getSession()->isLoggedIn($sessionId)) {
            $this->_fault('session_expired');
            return null;
        }

        $result = [];

        $resourcesAlias = $this->_getConfig()->getResourcesAlias();
        $resources      = $this->_getConfig()->getResources();

        foreach ($calls as $call) {
            if (!isset($call[0])) {
                $result[] = $this->_faultAsArray('resource_path_invalid');
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            }

            $apiPath = $call[0];
            $args    = $call[1] ?? [];

            [$resourceName, $methodName] = explode('.', $apiPath);

            if (empty($resourceName) || empty($methodName)) {
                $result[] = $this->_faultAsArray('resource_path_invalid');
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            }

            if (isset($resourcesAlias->$resourceName)) {
                $resourceName = (string) $resourcesAlias->$resourceName;
            }

            if (!isset($resources->$resourceName)
                || !isset($resources->$resourceName->methods->$methodName)
            ) {
                $result[] = $this->_faultAsArray('resource_path_invalid');
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            }

            if (!isset($resources->$resourceName->public)
                && isset($resources->$resourceName->acl)
                && !$this->_isAllowed((string) $resources->$resourceName->acl)
            ) {
                $result[] = $this->_faultAsArray('access_denied');
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            }

            if (!isset($resources->$resourceName->methods->$methodName->public)
                && isset($resources->$resourceName->methods->$methodName->acl)
                && !$this->_isAllowed((string) $resources->$resourceName->methods->$methodName->acl)
            ) {
                $result[] = $this->_faultAsArray('access_denied');
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            }

            $methodInfo = $resources->$resourceName->methods->$methodName;
            $method = (isset($methodInfo->method) ? (string) $methodInfo->method : $methodName);

            if (!isset($resources->$resourceName->model)) {
                throw new Mage_Api_Exception('resource_path_not_callable');
            }

            try {
                $modelName = $this->_prepareResourceModelName((string) $resources->$resourceName->model);

                try {
                    $model = Mage::getModel($modelName);
                } catch (Exception $e) {
                    throw new Mage_Api_Exception('resource_path_not_callable');
                }

                if (method_exists($model, $method)) {
                    if (isset($methodInfo->arguments) && ((string) $methodInfo->arguments) === 'array') {
                        $callResult = $model->$method((is_array($args) ? $args : [$args]));
                    } elseif (!is_array($args)) {
                        $callResult = $model->$method(...$this->_prepareArguments($model, $method, [$args]));
                    } else {
                        $callResult = $model->$method(...$this->_prepareArguments($model, $method, $args));
                    }
                    $result[] = $this->processingMethodResult($callResult);
                } else {
                    throw new Mage_Api_Exception('resource_path_not_callable');
                }
            } catch (Mage_Api_Exception $e) {
                $result[] = $this->_faultAsArray($e->getMessage(), $resourceName, $e->getCustomMessage());
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            } catch (Exception $e) {
                Mage::logException($e);
                $result[] = $this->_faultAsArray('internal');
                if (isset($options['break']) && $options['break'] == 1) {
                    break;
                } else {
                    continue;
                }
            }
        }

        return $result;
    }

    /**
     * List of available resources
     */
    public function resources(string $sessionId): ?array
    {
        $this->_instaLogin($sessionId)
            ->_startSession($sessionId);

        if (!$this->_getSession()->isLoggedIn($sessionId)) {
            $this->_fault('session_expired');
            return null;
        }

        $resources = [];

        $resourcesAlias = [];
        foreach ($this->_getConfig()->getResourcesAlias() as $alias => $resourceName) {
            $resourcesAlias[(string) $resourceName][] = $alias;
        }

        foreach ($this->_getConfig()->getResources() as $resourceName => $resource) {
            if (isset($resource->acl) && !$this->_isAllowed((string) $resource->acl)) {
                continue;
            }

            $methods = [];
            foreach ($resource->methods->children() as $methodName => $method) {
                if (isset($method->acl) && !$this->_isAllowed((string) $method->acl)) {
                    continue;
                }
                $methodAliases = [];
                if (isset($resourcesAlias[$resourceName])) {
                    foreach ($resourcesAlias[$resourceName] as $alias) {
                        $methodAliases[] =  $alias . '.' . $methodName;
                    }
                }

                $methods[] = [
                    'title'       => (string) $method->title,
                    'description' => (isset($method->description) ? (string) $method->description : null),
                    'path'        => $resourceName . '.' . $methodName,
                    'name'        => $methodName,
                    'aliases'     => $methodAliases,
                ];
            }

            if (count($methods) === 0) {
                continue;
            }

            $resources[] = [
                'title'       => (string) $resource->title,
                'description' => (isset($resource->description) ? (string) $resource->description : null),
                'name'        => $resourceName,
                'aliases'     => $resourcesAlias[$resourceName] ?? [],
                'methods'     => $methods,
            ];
        }

        return $resources;
    }

    /**
     * List of resource faults
     */
    public function resourceFaults(string $sessionId, string $resourceName): ?array
    {
        $this->_instaLogin($sessionId)
            ->_startSession($sessionId);

        if (!$this->_getSession()->isLoggedIn($sessionId)) {
            $this->_fault('session_expired');
            return null;
        }

        $resourcesAlias = $this->_getConfig()->getResourcesAlias();
        $resources      = $this->_getConfig()->getResources();

        if (isset($resourcesAlias->$resourceName)) {
            $resourceName = (string) $resourcesAlias->$resourceName;
        }

        if (empty($resourceName)
            || !isset($resources->$resourceName)
        ) {
            $this->_fault('resource_path_invalid');
            return null;
        }

        if (isset($resources->$resourceName->acl)
            && !$this->_isAllowed((string) $resources->$resourceName->acl)
        ) {
            $this->_fault('access_denied');
            return null;
        }

        return array_values($this->_getConfig()->getFaults($resourceName));
    }

    /**
     * List of global faults
     */
    public function globalFaults(string $sessionId): array
    {
        $this->_instaLogin($sessionId)
            ->_startSession($sessionId);
        return array_values($this->_getConfig()->getFaults());
    }

    /**
     * Convert the arguments of an API call to the scalar types of the parameters of $method.
     * SOAP v1, XML-RPC and JSON-RPC carry no types for the method, so a client sends an ID as "5" or 5.
     *
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    protected function _prepareArguments(object $model, string $method, array $args): array
    {
        $params = new ReflectionMethod($model, $method)->getParameters();
        $position = 0;
        foreach ($args as $key => $value) {
            $param = is_string($key)
                ? array_find($params, fn(ReflectionParameter $candidate): bool => $candidate->getName() === $key)
                : $params[$position++] ?? null;
            $type = $param?->getType();
            if ($type === null || !is_scalar($value)) {
                continue;
            }
            $names = array_map(
                fn(ReflectionType $named): string => $named instanceof ReflectionNamedType ? $named->getName() : 'mixed',
                $type instanceof ReflectionUnionType ? $type->getTypes() : [$type],
            );
            if (in_array('mixed', $names, true) || in_array(get_debug_type($value), $names, true)) {
                continue;
            }
            $args[$key] = match (true) {
                in_array('int', $names, true) && is_numeric($value) && (int) $value == $value => (int) $value,
                in_array('float', $names, true) && is_numeric($value) => (float) $value,
                in_array('string', $names, true) => (string) $value,
                in_array('bool', $names, true) => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $value,
                default => $value,
            };
        }
        return $args;
    }

    /**
     * Prepare Api data for XML exporting
     * See allowed characters in XML:
     * @link http://www.w3.org/TR/2000/REC-xml-20001006#NT-Char
     */
    public function processingMethodResult(mixed $result): mixed
    {
        if (is_null($result) || is_bool($result) || is_numeric($result) || is_object($result)) {
            return $result;
        }
        if (is_array($result)) {
            foreach ($result as $key => $value) {
                $result[$key] = $this->processingMethodResult($value);
            }
        } else {
            $result = $this->processingRow($result);
        }

        return $result;
    }

    /**
     * Prepare Api row data for XML exporting
     * Convert not allowed symbol to numeric character reference
     *
     * @return array<mixed>|string|null
     */
    public function processingRow(mixed $row): array|string|null
    {
        $row = preg_replace_callback(
            '/[^\x{0009}\x{000a}\x{000d}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            fn(array $matches): string => '&#' . Mage::helper('core/string')->uniOrd($matches[0]) . ';',
            $row,
        );
        return $row;
    }
}
