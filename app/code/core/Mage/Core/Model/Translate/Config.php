<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Translate_Config extends \Maho\Simplexml\Config
{
    /**
     * Extends current node with xml from $source, appending nodes without merging
     *
     * @param boolean $overwrite Argument has no effect, included for PHP 7.2 method signature compatibility
     */
    #[\Override]
    public function extend(\Maho\Simplexml\Config $config, bool $overwrite = true): static
    {
        foreach ($config->getNode()->children() as $child) {
            $this->getNode()->appendChild($child);
        }
        return $this;
    }
}
