<?php

/**
 * The loaded translations of the translator and their configuration at one moment.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @phpstan-import-type TranslateConfig from Mage_Core_Model_Translate
 */
final readonly class Mage_Core_Model_Translate_State
{
    /**
     * @param TranslateConfig $config the area, the locale, the store, the package and the theme
     * @param array<string, string> $data the translations, by source text
     * @param array<string, string> $dataScope the scope of each source text: the module, the store ID, or an empty string for the theme
     * @param array<string, string> $fallbackData the translations of the fallback locale, by source text
     */
    public function __construct(
        public ?string $locale,
        public array $config,
        public ?string $cacheId,
        public array $data,
        public array $dataScope,
        public array $fallbackData = [],
    ) {}
}
