<?php

/**
 * Renders the design tokens a store configures in the admin as CSS custom properties.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Design_Tokens
{
    public const string CONFIG_NODE = 'global/design/tokens';
    public const string DARK_MODE_PATH = 'design/tokens/dark_mode';
    /** The dark blocks of the compiled default and of every theme.css hang on the same selector. */
    public const string DARK_ROOT_SELECTOR = ':root:where(:not([data-color-scheme="light"]))';
    public const string CUSTOM_CSS_PATH = 'design/tokens/custom_css';
    public const string FONT_STYLESHEET_PATH = 'design/tokens/font_stylesheet';

    private const string VAR_PATTERN = '/^--[a-z0-9-]+$/';
    private const string FONT_STACK_PATTERN = '/^\s*("[^"]+"|\'[^\']+\'|[\w\- ]+)(\s*,\s*("[^"]+"|\'[^\']+\'|[\w\- ]+))*\s*$/u';
    private const string LENGTH_PATTERN = '/^-?(0|(\d+|\d*\.\d+)(px|rem|em|%|vw|vh|vmin|vmax|ch|ex|pt|pc|cm|mm|in|q))$/i';
    private const string VALUE_FORBIDDEN = '/[;{}<>\\\\]|\/\*|\*\//';
    public const int VALUE_MAX_LENGTH = 512;

    private const string INK_DARK = '#101418';
    private const string INK_LIGHT = '#ffffff';

    /**
     * An empty field contributes nothing, so the theme's own value stands.
     *
     * @return array<string, string>
     */
    public function resolve(?int $storeId = null): array
    {
        $node = Mage::getConfig()->getNode(self::CONFIG_NODE);
        if (!$node) {
            return [];
        }

        $vars = [];
        foreach ($node->children() as $entry) {
            $path = trim((string) $entry->path);
            if ($path === '') {
                continue;
            }
            $value = trim((string) Mage::getStoreConfig($path, $storeId));
            if ($value === '') {
                continue;
            }
            $vars += $this->expand($entry, $value);
        }

        return $vars + $this->deriveSurfaceSteps($vars);
    }

    /** Whether the storefront follows a dark device setting, or stays light. */
    public function isDarkModeEnabled(?int $storeId = null): bool
    {
        return Mage::getStoreConfigFlag(self::DARK_MODE_PATH, $storeId);
    }

    /** Not cached: the pass costs tens of microseconds, and a cache would go stale. */
    public function toCss(?int $storeId = null): string
    {
        $declarations = '';
        foreach ($this->resolve($storeId) as $name => $value) {
            $declarations .= $name . ':' . $value . ';';
        }

        $css = '';
        if ($declarations !== '') {
            // A media query adds no specificity, so a bare :root after theme.css would
            // beat the theme's own dark block
            $css = ':root{' . $declarations . '}'
                . '@media (prefers-color-scheme:dark){' . self::DARK_ROOT_SELECTOR . '{' . $declarations . '}}';
        }

        return $css . $this->customCss($storeId);
    }

    /** The variables the editor previews: the backgrounds, the button colors and their inks. */
    public const array PALETTE_VARS = [
        '--color-base-200', '--color-base-content',
        '--color-primary', '--color-primary-content',
        '--color-secondary', '--color-secondary-content',
        '--color-neutral', '--color-neutral-content',
        '--color-accent', '--color-accent-content',
    ];

    /**
     * The light palette of a store: the values its skin theme paints with, overlaid with
     * the tokens the store configures. Empty for a theme without one (base/default).
     *
     * @return array<string, string>
     */
    public function palette(?int $storeId = null): array
    {
        [$package, $theme] = $this->skinOf($storeId);
        $vars = self::paletteOf($package, $theme, self::PALETTE_VARS);

        $vars = array_replace($vars, $this->resolve($storeId));
        return array_intersect_key($vars, array_flip(self::PALETTE_VARS));
    }

    /**
     * The colors, fonts and sizes of the emails of a store: the light values of its skin theme, overlaid with the
     * tokens the store configures.
     */
    public function emailTheme(?int $storeId = null): \Maho\Email\Theme
    {
        [$package, $theme] = $this->skinOf($storeId);
        $vars = self::variablesOf($package, $theme, \Maho\Email\Theme::VARIABLES);
        return \Maho\Email\Theme::fromVariables(array_replace($vars, $this->resolve($storeId)));
    }

    /**
     * The URLs of the font stylesheets of the emails of a store: the one that its skin theme declares in theme.xml,
     * and the one that the store configures.
     *
     * @return list<string>
     */
    public function emailFontStylesheets(?int $storeId = null): array
    {
        [$package, $theme] = $this->skinOf($storeId);
        $node = Mage::getSingleton('core/design_config')->getNode(implode('/', [
            Mage_Core_Model_App_Area::AREA_FRONTEND, $package, $theme, 'fonts', 'stylesheet',
        ]));
        $urls = [trim((string) $node), trim((string) Mage::getStoreConfig(self::FONT_STYLESHEET_PATH, $storeId))];
        return array_values(array_unique(array_filter($urls, self::isHttpUrl(...))));
    }

    /**
     * The package and the skin theme that a store configures. Read the config directly: the design package model
     * would apply the User-Agent exceptions of the current request, which is the admin browser here.
     *
     * @return array{0: string, 1: string}
     */
    private function skinOf(?int $storeId): array
    {
        $store = $storeId ?? Mage::app()->getStore()->getId();
        $package = Mage::getStoreConfig('design/package/name', $store) ?: Mage_Core_Model_Design_Package::DEFAULT_PACKAGE;
        $theme = Mage::getStoreConfig('design/theme/skin', $store)
            ?: Mage::getStoreConfig('design/theme/default', $store)
            ?: Mage_Core_Model_Design_Package::DEFAULT_THEME;
        return [(string) $package, (string) $theme];
    }

    /**
     * The palette as one rule scoped to the WYSIWYG editor, so the admin previews a
     * background with the colors the storefront will use.
     */
    public function editorCss(?int $storeId = null): string
    {
        $declarations = '';
        foreach ($this->palette($storeId) as $name => $value) {
            if (self::isValidValue($value)) {
                $declarations .= $name . ':' . $value . ';';
            }
        }
        return $declarations === '' ? '' : '.ProseMirror{' . $declarations . '}';
    }

    /**
     * @return array<string, string>
     */
    private function expand(Maho\Simplexml\Element $entry, string $value): array
    {
        $derive = trim((string) $entry->derive);
        if (!self::isValidValue($value) || !self::matchesRule($value, self::ruleOf($entry))) {
            return [];
        }

        $vars = [];
        foreach (array_map(trim(...), explode(',', (string) $entry->var)) as $name) {
            if ($this->isValidName($name)) {
                $vars[$name] = $value;
            }
        }
        if ($vars && $derive === 'content') {
            $ink = $this->contentInk($value);
            if ($ink !== null) {
                $vars[array_key_first($vars) . '-content'] = $ink;
            }
        }
        return $vars;
    }

    /**
     * Only the ink choice needs PHP. CSS cannot pick a color by contrast.
     *
     * A surface set without its ink also emits a derived ink: the declarations repeat in
     * the dark block, where the theme's own ink is the opposite of the light one, so a
     * light page background would otherwise keep the theme's near-white dark-mode text.
     *
     * @param array<string, string> $vars
     * @return array<string, string>
     */
    private function deriveSurfaceSteps(array $vars): array
    {
        $derived = [];
        if (isset($vars['--footer-bg']) && !isset($vars['--footer-ink'])) {
            $footerInk = $this->contentInk($vars['--footer-bg']);
            if ($footerInk !== null) {
                $derived['--footer-ink'] = $footerInk;
            }
        }

        $surface = $vars['--color-base-100'] ?? null;
        if ($surface === null) {
            return $derived;
        }
        $ink = $vars['--color-base-content'] ?? $this->contentInk($surface);
        if ($ink === null) {
            return $derived;
        }
        if (!isset($vars['--color-base-content'])) {
            $derived['--color-base-content'] = $ink;
        }

        return $derived + [
            '--color-base-200' => "color-mix(in oklab, {$surface}, {$ink} 4%)",
            '--color-base-300' => "color-mix(in oklab, {$surface}, {$ink} 12%)",
        ];
    }

    private function contentInk(string $color): ?string
    {
        $luminance = $this->relativeLuminance($color);
        if ($luminance === null) {
            return null;
        }

        $dark = $this->contrast($luminance, (float) $this->relativeLuminance(self::INK_DARK));
        $light = $this->contrast($luminance, (float) $this->relativeLuminance(self::INK_LIGHT));
        return $dark >= $light ? self::INK_DARK : self::INK_LIGHT;
    }

    private function relativeLuminance(string $color): ?float
    {
        if (!preg_match('/^#([0-9a-f]{6})$/i', trim($color), $match)) {
            return null;
        }

        $channel = static function (int $value): float {
            $c = $value / 255;
            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = str_split($match[1], 2);

        return 0.2126 * $channel((int) hexdec($r))
            + 0.7152 * $channel((int) hexdec($g))
            + 0.0722 * $channel((int) hexdec($b));
    }

    private function contrast(float $a, float $b): float
    {
        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * Drop every "<". Nothing leaves a style element without one, and CSS does not
     * need it (">" is the child combinator and stays).
     */
    private function customCss(?int $storeId): string
    {
        $css = trim((string) Mage::getStoreConfig(self::CUSTOM_CSS_PATH, $storeId));
        return $css === '' ? '' : str_replace('<', '', $css);
    }

    /**
     * The declared shape of one setting. Null accepts any CSS value.
     *
     * @return array{type: string, range: string, options: list<string>}|null
     */
    public static function ruleFor(string $path): ?array
    {
        $node = Mage::getConfig()->getNode(self::CONFIG_NODE);
        foreach ($node ? $node->children() : [] as $entry) {
            if (trim((string) $entry->path) === $path) {
                return self::ruleOf($entry);
            }
        }
        return null;
    }

    /**
     * @return array{type: string, range: string, options: list<string>}|null
     */
    private static function ruleOf(Maho\Simplexml\Element $entry): ?array
    {
        $type = trim((string) $entry->type);
        if ($type === '') {
            return null;
        }
        $options = array_filter(array_map(trim(...), explode(',', (string) $entry->options)), boolval(...));
        return ['type' => $type, 'range' => trim((string) $entry->range), 'options' => array_values($options)];
    }

    /**
     * @param array{type: string, range: string, options: list<string>}|null $rule
     */
    public static function matchesRule(string $value, ?array $rule): bool
    {
        if ($rule === null) {
            return true;
        }
        if (in_array(strtolower($value), array_map(strtolower(...), $rule['options']), true)) {
            return true;
        }

        return match ($rule['type']) {
            'length' => preg_match(self::LENGTH_PATTERN, $value) === 1,
            'integer' => self::inRange($value, $rule['range']),
            'keyword' => false,
            'url' => self::isHttpUrl($value),
            'fontstack' => preg_match(self::FONT_STACK_PATTERN, $value) === 1,
            default => true,
        };
    }

    private static function inRange(string $value, string $range): bool
    {
        if (!preg_match('/^\d+$/', $value)) {
            return false;
        }
        if ($range === '') {
            return true;
        }
        [$min, $max] = array_pad(explode('-', $range, 2), 2, null);
        return (int) $value >= (int) $min && (int) $value <= (int) $max;
    }

    /**
     * The palette a skin theme paints with. Read from its theme.css, then from the
     * compiled bundle the default theme ships.
     *
     * @param list<string> $wanted the variables to read
     * @return array<string, string>
     */
    public static function paletteOf(
        string $package,
        string $theme,
        array $wanted = ['--color-base-100', '--color-base-200', '--color-primary', '--color-base-content'],
    ): array {
        $dir = Mage::getBaseDir('skin') . DS . 'frontend' . DS . $package . DS . $theme . DS . 'css' . DS;
        $palette = [];

        foreach (['theme.css', 'styles.css'] as $file) {
            if (count($palette) === count($wanted) || !is_file($dir . $file)) {
                continue;
            }
            $css = self::withoutComments((string) file_get_contents($dir . $file));
            foreach ($wanted as $name) {
                if (!isset($palette[$name]) && preg_match('/' . $name . '\s*:\s*(#[0-9a-f]{3,8})/i', $css, $match)) {
                    $palette[$name] = $match[1];
                }
            }
        }

        return $palette;
    }

    /**
     * The value of each variable of $wanted that a skin theme sets on the root element, which is its light value.
     * The theme.css of the theme wins over the variables file of its compiled styles.css, which wins over the
     * variables file of the default theme. The theme build writes a variables file, so no code searches a compiled
     * bundle here. A variable that a value refers to with var() is read too, so that the reference resolves.
     *
     * @param list<string> $wanted the variables to read
     * @return array<string, string>
     */
    public static function variablesOf(string $package, string $theme, array $wanted): array
    {
        $skin = Mage::getBaseDir('skin') . DS . 'frontend' . DS;
        $themeDir = $skin . $package . DS . $theme . DS . 'css' . DS;
        $defaultDir = $skin . Mage_Core_Model_Design_Package::BASE_PACKAGE . DS . Mage_Core_Model_Design_Package::DEFAULT_THEME . DS . 'css' . DS;

        $variables = self::variablesFile($defaultDir . \Maho\Email\Theme::VARIABLES_FILE);
        if ($themeDir !== $defaultDir) {
            $variables = array_replace($variables, self::variablesFile($themeDir . \Maho\Email\Theme::VARIABLES_FILE));
        }
        if (is_file($themeDir . 'theme.css')) {
            $variables = array_replace($variables, \Maho\Email\CssVariables::ofRoot((string) file_get_contents($themeDir . 'theme.css')));
        }
        return \Maho\Email\CssVariables::withReferences($variables, $wanted);
    }

    /**
     * @return array<string, string> the variables of a variables file, or none when the theme has no such file
     */
    private static function variablesFile(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        try {
            $variables = Mage::helper('core')->jsonDecode((string) file_get_contents($file));
        } catch (\JsonException $e) {
            Mage::logException($e);
            return [];
        }
        return is_array($variables) ? array_filter($variables, is_string(...)) : [];
    }

    /**
     * $css without its comments, so that an example in a comment never counts as a declaration.
     */
    private static function withoutComments(string $css): string
    {
        return (string) preg_replace('#/\*.*?\*/#s', '', $css);
    }

    public static function isHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        return $parts !== false
            && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && !empty($parts['host']);
    }

    private function isValidName(string $name): bool
    {
        return preg_match(self::VAR_PATTERN, $name) === 1;
    }

    /**
     * A value the emitter will accept verbatim inside a CSS declaration. A url token is
     * never emitted as CSS, so its query string may carry the ';' a font host uses.
     *
     * @param array{type: string, range: string, options: list<string>}|null $rule
     */
    public static function isValidValue(string $value, ?array $rule = null): bool
    {
        if (($rule['type'] ?? null) === 'url') {
            return $value !== '' && strlen($value) <= self::VALUE_MAX_LENGTH;
        }
        return $value !== ''
            && strlen($value) <= self::VALUE_MAX_LENGTH
            && preg_match(self::VALUE_FORBIDDEN, $value) === 0;
    }
}
