<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Model_Layout_Element extends \Maho\Simplexml\Element
{
    /**
     * @param array<string, mixed> $args
     */
    public function prepare(array $args): static
    {
        switch ($this->getName()) {
            case 'layoutUpdate':
                break;

            case 'layout':
                break;

            case 'update':
                break;

            case 'remove':
                break;

            case 'block':
                $this->prepareBlock($args);
                break;

            case 'reference':
                $this->prepareReference($args);
                break;

            case 'action':
                $this->prepareAction($args);
                break;

            default:
                $this->prepareActionArgument($args);
                break;
        }
        foreach ($this as $child) {
            $child->prepare($args);
        }
        return $this;
    }

    /**
     * @return false|string
     */
    public function getBlockName(): false|string
    {
        $tagName = (string) $this->getName();
        if ($tagName !== 'block' && $tagName !== 'reference' || empty($this['name'])) {
            return false;
        }
        return (string) $this['name'];
    }

    /**
     * @param array<string, mixed> $args
     */
    public function prepareBlock(array $args): static
    {
        $type = (string) $this['type'];

        $className = (string) $this['class'];
        if (!$className) {
            $className = Mage::getConfig()->getBlockClassName($type);
            $this->addAttribute('class', $className);
        }

        $parent = $this->getParent();
        if (isset($parent['name']) && !isset($this['parent'])) {
            $this->addAttribute('parent', (string) $parent['name']);
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $args
     */
    public function prepareReference(array $args): static
    {
        return $this;
    }

    /**
     * @param array<string, mixed> $args
     */
    public function prepareAction(array $args): static
    {
        $parent = $this->getParent();
        $this->addAttribute('block', (string) $parent['name']);

        return $this;
    }

    /**
     * @param array<string, mixed> $args
     */
    public function prepareActionArgument(array $args): static
    {
        return $this;
    }
}
