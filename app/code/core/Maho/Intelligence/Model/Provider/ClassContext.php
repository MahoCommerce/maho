<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Intelligence
 */

declare(strict_types=1);

/**
 * @phpstan-type ObservedEvent array{event: string, area: string, method: string, observer_name: string}
 */
class Maho_Intelligence_Model_Provider_ClassContext
{
    /**
     * Get full context for a class alias: resolution, rewrites, events,
     * class hierarchy, and module info.
     *
     * @return array{alias: string, type: string, class: string|null, file: string|null, rewritten_by: string|null, error?: string, hierarchy?: array{parents: list<class-string>, interfaces: list<string>}, module?: string|null, events_observed?: list<ObservedEvent>, all_rewrites_for_group?: array<string, string>}
     */
    public function getContext(string $type, string $alias): array
    {
        $classAliasProvider = Mage::getModel('intelligence/provider_classAlias');
        $resolved = $classAliasProvider->resolveAlias($type, $alias);

        $result = [
            'alias' => $alias,
            'type' => $type,
            'class' => $resolved['class'],
            'file' => $resolved['file'],
            'rewritten_by' => $resolved['rewritten_by'],
        ];

        if (isset($resolved['error'])) {
            $result['error'] = $resolved['error'];
        }

        $className = $resolved['class'];
        if ($className === null) {
            return $result;
        }

        if (class_exists($className)) {
            $result['hierarchy'] = $this->getClassHierarchy($className);
            $result['module'] = $this->detectModule($className);
        }

        $result['events_observed'] = $this->findObservedEvents($alias, $className);
        $result['all_rewrites_for_group'] = $this->findGroupRewrites($type, $alias);

        return $result;
    }

    /**
     * @return array{parents: list<class-string>, interfaces: list<string>}
     */
    private function getClassHierarchy(string $className): array
    {
        $parents = [];
        $current = $className;
        while ($parent = get_parent_class($current)) {
            $parents[] = $parent;
            $current = $parent;
        }

        $allInterfaces = class_implements($className) ?: [];

        return [
            'parents' => $parents,
            'interfaces' => array_values($allInterfaces),
        ];
    }

    private function detectModule(string $className): ?string
    {
        if (preg_match('/^(Mage_[A-Za-z]+|Maho_[A-Za-z]+)_/', $className, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * @return list<ObservedEvent>
     */
    private function findObservedEvents(string $alias, ?string $className): array
    {
        if ($className === null) {
            return [];
        }

        $eventProvider = Mage::getModel('intelligence/provider_event');
        $allEvents = $eventProvider->getAllEvents();
        $observed = [];

        foreach ($allEvents as $area => $events) {
            foreach ($events as $eventName => $event) {
                foreach ($event['observers'] as $observer) {
                    $observerClass = $observer['class'];
                    if ($observerClass === $alias || $observerClass === $className) {
                        $observed[] = [
                            'event' => $eventName,
                            'area' => $area,
                            'method' => $observer['method'],
                            'observer_name' => $observer['name'],
                        ];
                    }
                }
            }
        }

        return $observed;
    }

    /**
     * @return array<string, string>
     */
    private function findGroupRewrites(string $type, string $alias): array
    {
        $group = explode('/', $alias)[0];
        $config = Mage::getConfig();
        $typePlural = $type === 'resource_model' ? 'models' : "{$type}s";

        $groupNode = $config->getNode("global/{$typePlural}/{$group}");
        if (!$groupNode || !isset($groupNode->rewrite)) {
            return [];
        }

        $rewrites = [];
        foreach ($groupNode->rewrite->children() as $class => $rewriteClass) {
            $rewrites["{$group}/{$class}"] = (string) $rewriteClass;
        }

        return $rewrites;
    }
}
