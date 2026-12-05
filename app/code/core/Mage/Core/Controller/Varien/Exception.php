<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @phpstan-type ResultFlag array{string, string, string|int|bool}
 * @phpstan-type ForwardParams array{string, ?string, ?string, array<string, mixed>}
 * @phpstan-type RedirectParams array{string, array<string, mixed>}
 */
class Mage_Core_Controller_Varien_Exception extends Exception
{
    public const string RESULT_FORWARD  = '_forward';
    public const string RESULT_REDIRECT = '_redirect';

    protected ?string $_resultCallback = null;
    /** @var ForwardParams|RedirectParams|array{} */
    protected array $_resultCallbackParams = [];
    protected string $_defaultActionName    = 'noroute';
    /** @var list<ResultFlag> */
    protected array $_flags                = [];

    /**
     * Prepare data for forwarding action
     *
     * @param array<string, mixed> $params
     */
    public function prepareForward(?string $actionName = null, ?string $controllerName = null, ?string $moduleName = null, array $params = []): static
    {
        $this->_resultCallback = self::RESULT_FORWARD;
        $actionName ??= $this->_defaultActionName;
        $this->_resultCallbackParams = [$actionName, $controllerName, $moduleName, $params];
        return $this;
    }

    /**
     * Prepare data for redirecting
     *
     * @param array<string, mixed> $arguments
     */
    public function prepareRedirect(string $path, array $arguments = []): static
    {
        $this->_resultCallback = self::RESULT_REDIRECT;
        $this->_resultCallbackParams = [$path, $arguments];
        return $this;
    }

    /**
     * Prepare data for running a custom action
     *
     * @param string $actionName
     * @return $this
     */
    public function prepareFork($actionName = null)
    {
        $actionName ??= $this->_defaultActionName;
        $this->_resultCallback = $actionName;
        return $this;
    }

    /**
     * Prepare a flag data
     */
    public function prepareFlag(string $action, string $flag, string|int|bool $value): static
    {
        $this->_flags[] = [$action, $flag, $value];
        return $this;
    }

    /**
     * Return all set flags
     *
     * @return list<ResultFlag>
     */
    public function getResultFlags(): array
    {
        return $this->_flags;
    }

    /**
     * Return results as callback for a controller
     *
     * @return array{string, ForwardParams|RedirectParams|array{}}
     */
    public function getResultCallback(): array
    {
        $this->_resultCallback ??= $this->_defaultActionName;
        return [$this->_resultCallback, $this->_resultCallbackParams];
    }
}
