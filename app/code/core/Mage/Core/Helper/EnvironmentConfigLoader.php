<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Helper_EnvironmentConfigLoader extends Mage_Core_Helper_Abstract
{
    protected const string ENV_STARTS_WITH = 'MAHO_CONFIG';
    protected const string ENV_KEY_SEPARATOR = '__';
    protected const string CONFIG_KEY_DEFAULT = 'DEFAULT';
    protected const string CONFIG_KEY_WEBSITES = 'WEBSITES';
    protected const string CONFIG_KEY_STORES = 'STORES';
    /**
     * To be used as regex condition
     */
    protected const array ALLOWED_CHARS = ['A-Z', '-', '_'];
    #[\Override]
    protected ?string $_moduleName = 'Mage_Core';
    /** @var array<string, string> */
    protected array $envStore = [];
    /** @var list<array{variable: string, scope: string, code: string, path: string, value: string}>|null */
    protected ?array $overrides = null;

    /**
     * Load configuration values from ENV variables into xml config object
     *
     * Environment variables work on this schema:
     *
     * self::ENV_STARTS_WITH . self::ENV_KEY_SEPARATOR (MAHO_CONFIG__)
     *        ^ Prefix (required)
     *                  <SCOPE>__
     *                     ^ Where scope is DEFAULT, WEBSITES__<WEBSITE_CODE> or STORES__<STORE_CODE>
     *                           <SYSTEM_VARIABLE_NAME>
     *                                   ^ Where GROUP, SECTION and FIELD are separated by self::ENV_KEY_SEPARATOR
     *
     * A DEFAULT value also goes to every website and store view, and a WEBSITES value to every store view of
     * the website. The database copied its values into those scopes already, so the variable must replace them
     * there. A STORES value wins over a WEBSITES value, which wins over a DEFAULT value.
     *
     * Each example will override the 'general/store_information/name' value.
     * Override from the default configuration:
     * @example MAHO_CONFIG__DEFAULT__GENERAL__STORE_INFORMATION__NAME=default
     * Override the website 'base' configuration:
     * @example MAHO_CONFIG__WEBSITES__BASE__GENERAL__STORE_INFORMATION__NAME=website
     * Override the store 'german' configuration:
     * @example MAHO_CONFIG__STORES__GERMAN__GENERAL__STORE_INFORMATION__NAME=store_german
     */
    public function overrideEnvironment(\Maho\Simplexml\Config $xmlConfig): void
    {
        foreach ($this->getOverrides() as $override) {
            $path = $override['path'];
            $value = $override['value'];

            switch ($override['scope']) {
                case static::CONFIG_KEY_DEFAULT:
                    $xmlConfig->setNode('default/' . $path, $value);
                    foreach ($this->getChildNames($xmlConfig, 'websites') as $website) {
                        $xmlConfig->setNode("websites/{$website}/{$path}", $value);
                    }
                    foreach ($this->getChildNames($xmlConfig, 'stores') as $store) {
                        $xmlConfig->setNode("stores/{$store}/{$path}", $value);
                    }
                    break;

                case static::CONFIG_KEY_WEBSITES:
                    $website = $this->findChildName($xmlConfig, 'websites', $override['code']);
                    if ($website === null) {
                        break;
                    }
                    $xmlConfig->setNode("websites/{$website}/{$path}", $value);
                    foreach ($this->getChildNames($xmlConfig, "websites/{$website}/system/stores") as $store) {
                        $xmlConfig->setNode("stores/{$store}/{$path}", $value);
                    }
                    break;

                case static::CONFIG_KEY_STORES:
                    $store = $this->findChildName($xmlConfig, 'stores', $override['code']);
                    if ($store !== null) {
                        $xmlConfig->setNode("stores/{$store}/{$path}", $value);
                    }
                    break;
            }
        }
    }

    /**
     * Find the variable that sets $path in a scope, as the storefront reads it. Pass no code for the default
     * scope, the website code for a website, and both codes for a store view.
     *
     * @return array{variable: string, value: string}|null
     */
    public function findOverride(string $path, string $websiteCode = '', string $storeCode = ''): ?array
    {
        $found = null;
        foreach ($this->getOverrides() as $override) {
            if ($override['path'] !== $path) {
                continue;
            }
            $applies = match ($override['scope']) {
                static::CONFIG_KEY_DEFAULT => true,
                static::CONFIG_KEY_WEBSITES => $websiteCode !== '' && $override['code'] === strtolower($websiteCode),
                static::CONFIG_KEY_STORES => $storeCode !== '' && $override['code'] === strtolower($storeCode),
                default => false,
            };
            if ($applies) {
                $found = ['variable' => $override['variable'], 'value' => $override['value']];
            }
        }

        return $found;
    }

    /**
     * The valid variables, the DEFAULT ones first and the STORES ones last, so that a narrower scope wins.
     *
     * @return list<array{variable: string, scope: string, code: string, path: string, value: string}>
     */
    public function getOverrides(): array
    {
        if ($this->overrides !== null) {
            return $this->overrides;
        }

        $overrides = [];
        foreach ($this->getEnv() as $configKey => $value) {
            if (!$this->isConfigKeyValid((string) $configKey)) {
                continue;
            }

            [$configKeyParts, $scope] = $this->getConfigKey((string) $configKey);
            if ($scope === static::CONFIG_KEY_DEFAULT) {
                [, , $section, $group, $field] = $configKeyParts;
                $code = '';
            } else {
                [, , $code, $section, $group, $field] = $configKeyParts;
            }

            $overrides[] = [
                'variable' => (string) $configKey,
                'scope' => $scope,
                'code' => strtolower($code),
                'path' => $this->buildPath($section, $group, $field),
                'value' => (string) $value,
            ];
        }

        $order = [static::CONFIG_KEY_DEFAULT => 0, static::CONFIG_KEY_WEBSITES => 1, static::CONFIG_KEY_STORES => 2];
        usort($overrides, fn(array $a, array $b): int => $order[$a['scope']] <=> $order[$b['scope']]);

        return $this->overrides = $overrides;
    }

    /**
     * @return list<string>
     */
    protected function getChildNames(\Maho\Simplexml\Config $xmlConfig, string $path): array
    {
        $names = [];
        $node = $xmlConfig->getNode($path);
        if ($node !== false) {
            foreach ($node->children() as $child) {
                $names[] = $child->getName();
            }
        }
        return $names;
    }

    /**
     * The name of the child of $path whose code is $code. The variable holds the code in upper case.
     */
    protected function findChildName(\Maho\Simplexml\Config $xmlConfig, string $path, string $code): ?string
    {
        foreach ($this->getChildNames($xmlConfig, $path) as $name) {
            if (strtolower($name) === $code) {
                return $name;
            }
        }
        return null;
    }

    /**
     * @internal method mostly for mocking
     * @param array<string, string> $envStorage
     */
    public function setEnvStore(array $envStorage): void
    {
        $this->envStore = $envStorage;
        $this->overrides = null;
    }

    /**
     * @return array<string, string>
     */
    public function getEnv(): array
    {
        if (empty($this->envStore)) {
            $this->envStore = getenv();
        }
        return $this->envStore;
    }

    /**
     * @return array{array<int, string>, string}
     */
    protected function getConfigKey(string $configKey): array
    {
        $configKeyParts = array_filter(explode(static::ENV_KEY_SEPARATOR, $configKey), boolval(...));
        [, $scope] = $configKeyParts;
        return [$configKeyParts, $scope];
    }

    protected function isConfigKeyValid(string $configKey): bool
    {
        if (!str_starts_with($configKey, static::ENV_STARTS_WITH)) {
            return false;
        }

        $sectionGroupFieldRegexp = sprintf('([%s]*)', implode('', static::ALLOWED_CHARS));
        $allowedChars = sprintf('[%s]', implode('', static::ALLOWED_CHARS));
        $regexp = '/' . static::ENV_STARTS_WITH . static::ENV_KEY_SEPARATOR . '(WEBSITES' . static::ENV_KEY_SEPARATOR
            . $allowedChars . '+|DEFAULT|STORES' . static::ENV_KEY_SEPARATOR . $allowedChars . '+)'
            . static::ENV_KEY_SEPARATOR . $sectionGroupFieldRegexp
            . static::ENV_KEY_SEPARATOR . $sectionGroupFieldRegexp
            . static::ENV_KEY_SEPARATOR . $sectionGroupFieldRegexp . '/';
        // /MAHO_CONFIG__(WEBSITES__[A-Z-_]+|DEFAULT|STORES__[A-Z-_]+)__([A-Z-_]*)__([A-Z-_]*)__([A-Z-_]*)/

        return (bool) preg_match($regexp, $configKey);
    }

    /**
     * Build configuration path.
     */
    protected function buildPath(string $section, string $group, string $field): string
    {
        return strtolower(implode('/', [$section, $group, $field]));
    }
}
