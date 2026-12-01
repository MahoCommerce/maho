<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Intelligence
 */

declare(strict_types=1);

/**
 * @phpstan-type ResolvedAlias array{alias: string, class: string|null, file: string|null, rewritten_by: string|null, error?: string}
 * @phpstan-type AliasInfo array{alias: string, class: string, group: string}
 * @phpstan-type RewriteInfo array{alias: string, type: string, original_class: string, rewrites: list<string>, conflict: bool}
 */
class Maho_Intelligence_Model_Provider_ClassAlias
{
    private const array TYPES = ['model', 'block', 'helper'];

    /** @var array<string, array<string, AliasInfo>> */
    private array $cachedAliases = [];

    /** @var array<string, RewriteInfo>|null */
    private ?array $cachedRewrites = null;

    /** @var array<string, AliasInfo>|null */
    private ?array $cachedResourceModelAliases = null;

    /**
     * Resolve a single alias to its class name, file path, and rewrite info
     *
     * @return ResolvedAlias
     */
    public function resolveAlias(string $type, string $alias): array
    {
        $config = Mage::getConfig();
        $classArr = explode('/', trim($alias));
        $group = $classArr[0];
        $class = $classArr[1] ?? ($type === 'helper' ? 'data' : null);

        if ($type === 'resource_model') {
            return $this->resolveResourceModelAlias($config, $alias, $group, $class);
        }

        $className = $config->getGroupedClassName($type, "{$group}/{$class}");
        $groupNode = $config->getNode("global/{$type}s/{$group}");
        $isRewritten = $class && $groupNode && trim((string) $groupNode->rewrite->$class) !== '';

        return $this->buildResolvedAlias($alias, $className, $isRewritten ? $className : null);
    }

    /**
     * @return ResolvedAlias
     */
    private function buildResolvedAlias(string $alias, string $className, ?string $rewrittenBy): array
    {
        $file = $this->findClassFile($className);
        $result = [
            'alias' => $alias,
            'class' => $className,
            'file' => $file,
            'rewritten_by' => $rewrittenBy,
        ];
        if ($file === null) {
            $result['error'] = "Class not found: {$className}";
        }

        return $result;
    }

    /**
     * @return ResolvedAlias
     */
    private function resolveResourceModelAlias(
        Mage_Core_Model_Config $config,
        string $alias,
        string $group,
        ?string $class,
    ): array {
        $groupNode = $config->getNode("global/models/{$group}");

        // Follow the resourceModel indirection: catalog → catalog_resource
        if ($groupNode && !empty($groupNode->resourceModel)) {
            $resourceGroup = (string) $groupNode->resourceModel;
            $resourceNode = $config->getNode("global/models/{$resourceGroup}");
        } else {
            // The group itself may already be a resource model group
            $resourceGroup = $group;
            $resourceNode = $groupNode;
        }

        if (!$resourceNode) {
            return [
                'alias' => $alias,
                'class' => null,
                'file' => null,
                'rewritten_by' => null,
                'error' => "Unknown resource model group: {$group}",
            ];
        }

        $rewrittenBy = null;
        $className = '';

        if ($class && isset($resourceNode->rewrite->$class)) {
            $className = (string) $resourceNode->rewrite->$class;
            $rewrittenBy = $className;
        }

        if (empty($className)) {
            $classPrefix = $resourceNode->getClassName();
            if (empty($classPrefix)) {
                $classPrefix = 'mage_' . $resourceGroup . '_model';
            }
            if (!empty($class)) {
                $classPrefix .= '_' . $class;
            }
            $className = uc_words($classPrefix);
        }

        return $this->buildResolvedAlias($alias, $className, $rewrittenBy);
    }

    /**
     * Get all aliases for a given type (model, block, helper, resource_model)
     *
     * @return array<string, AliasInfo>
     */
    public function getAllAliases(string $type): array
    {
        if (isset($this->cachedAliases[$type])) {
            return $this->cachedAliases[$type];
        }

        if ($type === 'resource_model') {
            return $this->cachedAliases[$type] = $this->getAllResourceModelAliases();
        }
        if (!in_array($type, self::TYPES, true)) {
            return [];
        }

        $config = Mage::getConfig();
        $result = [];

        $classPrefixes = $this->getFallbackClassPrefixes($type);
        $groupsNode = $config->getNode("global/{$type}s");
        foreach ($groupsNode ? $groupsNode->children() : [] as $group => $groupConfig) {
            $classPrefix = $groupConfig->getClassName();
            if (!empty($classPrefix)) {
                $classPrefixes[$group] = $classPrefix;
            }
        }

        foreach ($classPrefixes as $group => $classPrefix) {
            $classes = $this->findClassesWithPrefix($classPrefix);
            foreach ($classes as $className) {
                $suffix = substr($className, strlen($classPrefix) + 1);
                if ($suffix === '') {
                    continue;
                }
                $alias = $group . '/' . strtolower($suffix);
                $result[$alias] = [
                    'alias' => $alias,
                    'class' => $className,
                    'group' => $group,
                ];
            }
        }

        ksort($result);
        $this->cachedAliases[$type] = $result;
        return $result;
    }

    /**
     * Return the class prefixes that the core fallback mage_{group}_{type} gives, keyed by group.
     * Skip a Mage folder with a capital letter after the first letter, such as CatalogInventory.
     * The fallback gives its group the prefix Mage_Cataloginventory_*, which matches no folder.
     *
     * @return array<string, string>
     */
    private function getFallbackClassPrefixes(string $type): array
    {
        $typeFolder = ucfirst($type);
        $prefixes = [];

        foreach (Maho::globPackages("app/code/*/Mage/*/{$typeFolder}", GLOB_ONLYDIR) as $typeDir) {
            $module = basename(dirname($typeDir));
            if (ucfirst(strtolower($module)) === $module) {
                $prefixes[strtolower($module)] = "Mage_{$module}_{$typeFolder}";
            }
        }

        return $prefixes;
    }

    /**
     * Get all class rewrites with conflict detection
     *
     * @return array<string, RewriteInfo>
     */
    public function getAllRewrites(): array
    {
        if ($this->cachedRewrites !== null) {
            return $this->cachedRewrites;
        }

        $config = Mage::getConfig();
        $rewrites = [];

        foreach (self::TYPES as $type) {
            $groupsNode = $config->getNode("global/{$type}s");
            if (!$groupsNode) {
                continue;
            }

            foreach ($groupsNode->children() as $group => $groupConfig) {
                if (!isset($groupConfig->rewrite)) {
                    continue;
                }

                foreach ($groupConfig->rewrite->children() as $class => $rewriteClass) {
                    $alias = "{$group}/{$class}";
                    $rewriteClassName = (string) $rewriteClass;

                    $rewrites[$alias] ??= [
                        'alias' => $alias,
                        'type' => $type,
                        'original_class' => $this->getOriginalClass($type, $group, (string) $class),
                        'rewrites' => [],
                    ];

                    $rewrites[$alias]['rewrites'][] = $rewriteClassName;
                    $rewrites[$alias]['conflict'] = count($rewrites[$alias]['rewrites']) > 1;
                }
            }
        }

        ksort($rewrites);
        $this->cachedRewrites = $rewrites;
        return $rewrites;
    }

    /**
     * @return array<string, AliasInfo>
     */
    private function getAllResourceModelAliases(): array
    {
        if ($this->cachedResourceModelAliases !== null) {
            return $this->cachedResourceModelAliases;
        }

        $config = Mage::getConfig();
        $result = [];

        $modelsNode = $config->getNode('global/models');
        if (!$modelsNode) {
            return [];
        }

        foreach ($modelsNode->children() as $groupConfig) {
            if (!isset($groupConfig->resourceModel)) {
                continue;
            }

            $resourceGroup = (string) $groupConfig->resourceModel;
            $resourceNode = $config->getNode("global/models/{$resourceGroup}");
            if (!$resourceNode || !isset($resourceNode->class)) {
                continue;
            }

            $classPrefix = (string) $resourceNode->class;
            $classes = $this->findClassesWithPrefix($classPrefix);
            foreach ($classes as $className) {
                $suffix = substr($className, strlen($classPrefix) + 1);
                if ($suffix === '') {
                    continue;
                }
                $alias = $resourceGroup . '/' . strtolower($suffix);
                $result[$alias] = [
                    'alias' => $alias,
                    'class' => $className,
                    'group' => $resourceGroup,
                ];
            }
        }

        ksort($result);
        $this->cachedResourceModelAliases = $result;
        return $result;
    }

    private function getOriginalClass(string $type, string $group, string $class): string
    {
        $config = Mage::getConfig();
        $groupNode = $config->getNode("global/{$type}s/{$group}");
        $classPrefix = $groupNode ? $groupNode->getClassName() : 'mage_' . $group . '_' . $type;
        return uc_words($classPrefix . '_' . $class);
    }

    private function findClassFile(string $className): ?string
    {
        $file = Maho::findClassFile($className);
        return $file !== false ? $file : null;
    }

    /**
     * @return list<string>
     */
    private function findClassesWithPrefix(string $prefix): array
    {
        $relativePart = str_replace('_', DIRECTORY_SEPARATOR, $prefix);
        $classes = [];

        foreach (['core', 'community', 'local'] as $pool) {
            $dir = BP . "/app/code/{$pool}/" . $relativePart;
            if (!is_dir($dir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relativePath = substr($file->getPathname(), strlen($dir) + 1, -4);
                $classSuffix = str_replace(DIRECTORY_SEPARATOR, '_', $relativePath);
                $className = $prefix . '_' . $classSuffix;
                $classes[$className] = true;
            }
        }

        return array_keys($classes);
    }
}
