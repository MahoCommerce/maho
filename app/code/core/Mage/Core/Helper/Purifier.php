<?php

/**
 * HTML sanitization for admin-authored and AI-generated rich content.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

use Maho\Security\SvgAllowlist;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

class Mage_Core_Helper_Purifier extends Mage_Core_Helper_Abstract
{
    /**
     * Attributes allowed on every element, on top of the W3C baseline.
     *
     * SvgAllowlist holds the list, so every path reads the same one. `class` and `style` sit
     * outside allowSafeElements(), because they enable CSS injection. The WYSIWYG emits both: it
     * preserves them on every node and stores alignment as inline style. Dropping them would
     * restyle every existing page. The CSS-level vectors
     * (`expression()`, `behavior:`, `javascript:`) are left to the regex pass in
     * Mage_Core_Model_Input_Filter_MaliciousCode, which runs before this.
     *
     * The baseline has no `aria-*` attribute at all, and the theme's own components read them:
     * DaisyUI's rating fills its stars up to the one marked `aria-current`, so authored star
     * markup lost its fill on save without it.
     */
    public const array EXTRA_ATTRIBUTES = SvgAllowlist::GLOBAL_ATTRIBUTES;

    /**
     * Input length ceiling, matching the storage the sanitized value is headed for.
     *
     * The sanitizer defaults to 20000 characters and silently truncates past it, which would cut
     * the tail off an ordinary CMS page on save. Symfony warns that disabling the cap entirely
     * invites a DoS, so rather than -1 this matches the declared length of the `content` column in
     * Mage/Cms/sql/schema.php: 2 MiB, which the DBAL maps to MEDIUMTEXT. Input past the cap is
     * still truncated silently, but nothing within the column's declared size can be.
     */
    public const int MAX_INPUT_LENGTH = 2_097_152;

    /**
     * Matches a data-* attribute name in the raw input.
     *
     * The sanitizer matches allowed attributes by exact name and has no wildcard, so a `data-*`
     * allowance cannot be expressed in config. The names are read off the content instead: they are
     * inert by definition, carry no browser behaviour, and merchants put arbitrary ones on CMS
     * markup for sliders and other JS, so an enumerated list would always be incomplete.
     */
    public const string DATA_ATTRIBUTE_PREFIX = 'data-';

    public const string DATA_ATTRIBUTE_PATTERN = '/\b' . self::DATA_ATTRIBUTE_PREFIX . '[a-z][a-z0-9_-]*/i';

    /**
     * How many per-data-attribute-set sanitizers to keep.
     *
     * The cache key comes from the content being sanitized, so a loop over entities with varied
     * markup would otherwise add an entry per distinct set and hold every one for the rest of the
     * request. The cap keeps the common case (one shape of content, reused) free while bounding
     * a mass save; building a sanitizer is cheap enough that a miss only costs the config.
     */
    public const int SANITIZER_CACHE_SIZE = 32;

    /**
     * HTML names that the W3C baseline allows and that SVG uses for a different purpose.
     *
     * The sanitizer compares element names and ignores the namespace. The baseline therefore
     * allows these names inside `<svg>` as well. A browser changes a plain `<image>` into `<img>`,
     * but inside `<svg>` the element stays an SVG `<image>` and reads a document from a URL.
     *
     * `font` is a second such name, and this list leaves it out. The baseline holds no child of
     * an SVG `<font>`, so the element draws nothing and fetches nothing. A rule would only damage
     * a legacy HTML `<font>`. `a` is a third, and an author needs a link.
     */
    public const array SVG_ELEMENT_NAME_COLLISIONS = ['image'];

    /**
     * Elements of the document around the content. allowSafeElements() allows them, but a content
     * field never holds them, so forEditor() leaves them out.
     */
    public const array DOCUMENT_ELEMENTS = ['html', 'head', 'body', 'title', 'meta', 'link'];

    public const array ATTRIBUTE_SANITIZER_MODELS = [
        'core/input_filter_svgPaint',
        'core/input_filter_svgAnimation',
        'core/input_filter_svgLink',
    ];

    /** @var array<string, HtmlSanitizerInterface> */
    protected array $sanitizerCache = [];

    public function __construct(protected ?HtmlSanitizerInterface $sanitizer = null) {}

    /**
     * The sanitization policy.
     *
     * Built on the W3C Sanitizer API baseline, which is HTML5-native, so `video`, `figure`,
     * `details` and `section` survive a save. Anything absent from that baseline falls to the
     * default Drop action, which covers `script`, `iframe`, `object` and `embed`, and form controls
     * along with them, except `button`. Forms are left dropped as the W3C baseline has them: the supported way to
     * put one on a page is a block or widget, not markup pasted into a content field.
     *
     * The baseline contains no SVG element. \Maho\Security\SvgAllowlist adds them, in lower case,
     * because Symfony compares and writes lower case names. The stored markup then holds `viewbox`
     * and `lineargradient`. The HTML5 rules for SVG give the browser the standard spelling again
     * when it reads the page, and a mixed-case name here would match nothing.
     */
    public static function buildConfig(): HtmlSanitizerConfig
    {
        $config = new HtmlSanitizerConfig()
            ->allowSafeElements()
            // The W3C baseline has no fetchpriority, and the slideshow puts it on its first image
            ->allowAttribute('fetchpriority', 'img')
            // The W3C baseline drops name because it clobbers document properties on img, form and
            // embed. On these two it does not: an anchor target, and the group of an accordion.
            ->allowAttribute('name', ['a', 'details'])
            // The W3C baseline drops this presentational attribute. Email and newsletter tables use it.
            ->allowAttribute('border', 'table')
            // Relative URLs default to being dropped, which would strip the href from every
            // internal link and the src from every locally hosted image.
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            // Media defaults to allowing data: URIs; keep to real transports so a base64 payload
            // cannot ride in on an img src.
            ->allowMediaSchemes(['http', 'https'])
            // Symfony allows these by default. Naming them keeps the rule in one place.
            ->allowLinkSchemes(Mage_Core_Model_Input_Filter_SvgLink::SCHEMES)
            ->withMaxInputLength(self::MAX_INPUT_LENGTH);

        // The W3C baseline drops these because they can act on a form of the page. Only an admin
        // writes this content, and the editor keeps them inert in the admin, so a save keeps them.
        // A button gets the safe attributes of the baseline, which leave out form and formaction.
        // `for` goes on every element, because forEditor() gives the editor one list for all of them.
        $config = $config
            ->allowElement('button', array_keys($config->getAllowedElements()['p']))
            ->allowAttribute('for', '*');

        // Not elementNames(). allowElement() replaces the attributes that the baseline gives a
        // name, and elementNames() also holds the names that only a file may use.
        // SvgAllowlist::BASELINE_ELEMENTS and FILE_ONLY_ELEMENTS say why.
        foreach (array_keys(SvgAllowlist::ELEMENTS) as $element) {
            $config = $config->allowElement(
                strtolower($element),
                array_map(strtolower(...), SvgAllowlist::attributesFor($element) ?? []),
            );
        }

        foreach (self::SVG_ELEMENT_NAME_COLLISIONS as $element) {
            $config = $config->dropElement($element);
        }

        // Keep this loop after every allowElement() call above. The '*' applies only to the
        // elements that are allowed at this moment. In the other order, an SVG loses its class
        // and its aria-label.
        foreach (self::EXTRA_ATTRIBUTES as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }

        foreach (self::attributeSanitizers() as $sanitizer) {
            $config = $config->withAttributeSanitizer($sanitizer);
        }

        return $config;
    }

    /**
     * The value filters. The allowlist cannot express them, because it checks names only.
     *
     * buildConfig() registers them, and Maho\Security\SvgDocumentSanitizer reads them back off
     * the config, so a new filter reaches both paths at once.
     *
     * The factory builds each one, so a store can rewrite a value rule.
     *
     * @return list<AttributeSanitizerInterface>
     * @throws Mage_Core_Exception when a rewrite replaces a filter with a class that is not one
     */
    public static function attributeSanitizers(): array
    {
        $sanitizers = [];
        foreach (self::ATTRIBUTE_SANITIZER_MODELS as $alias) {
            $sanitizer = Mage::getModel($alias);
            // A broken rewrite must stop the save. Skipping it leaves attribute values unchecked.
            if (!$sanitizer instanceof AttributeSanitizerInterface) {
                throw new Mage_Core_Exception($alias . ' must implement ' . AttributeSanitizerInterface::class);
            }
            $sanitizers[] = $sanitizer;
        }

        return $sanitizers;
    }

    /**
     * The HTML allowlist for the content editor: each element that a save keeps, the attributes
     * that a save keeps on all of them, and the attributes that a save keeps on one element only.
     *
     * TipTap then keeps the same markup that a save keeps. If the editor removed more, the check in
     * setup.js would warn about a loss that the save does not cause. If it kept more, a save would
     * remove what the author saw.
     *
     * The list leaves out DOCUMENT_ELEMENTS and the SVG elements. SvgAllowlist::forEditor() gives
     * the SVG elements with their own attributes. A `data-*` name cannot be listed, so the editor
     * tests that prefix, as getSanitizer() does.
     *
     * @return array{elements: list<string>, attributes: list<string>, elementAttributes: array<string, list<string>>}
     */
    public static function forEditor(): array
    {
        $allowed = self::buildConfig()->getAllowedElements();
        $excluded = [...array_keys(array_change_key_case(SvgAllowlist::ELEMENTS)), ...self::DOCUMENT_ELEMENTS];
        $elements = array_diff_key($allowed, array_flip($excluded));

        $attributes = array_keys(array_intersect_key(...array_values($elements)));
        sort($attributes);
        $names = array_keys($elements);
        sort($names);

        // An attribute that only some elements allow, such as the name of an anchor, goes in the
        // list of each of those elements. The editor must not keep it on the others.
        $elementAttributes = [];
        foreach ($elements as $element => $allowedAttributes) {
            $own = array_values(array_diff(array_keys($allowedAttributes), $attributes));
            if ($own !== []) {
                sort($own);
                $elementAttributes[$element] = $own;
            }
        }
        ksort($elementAttributes);

        return ['elements' => $names, 'attributes' => $attributes, 'elementAttributes' => $elementAttributes];
    }

    /**
     * Purify HTML content.
     *
     * @param string|array<string> $content
     * @return ($content is array ? array<string> : string)
     */
    public function purify(string|array $content): string|array
    {
        if (is_array($content)) {
            return array_map($this->purify(...), $content);
        }

        return $this->getSanitizer($content)->sanitize($content);
    }

    /**
     * The sanitizer to use for this content, allowing the data-* attributes it happens to carry.
     *
     * An injected sanitizer is always used as-is, so a test or a module can substitute its own.
     */
    protected function getSanitizer(string $content): HtmlSanitizerInterface
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }

        preg_match_all(self::DATA_ATTRIBUTE_PATTERN, $content, $matches);
        $dataAttributes = array_unique(array_map(strtolower(...), $matches[0]));
        sort($dataAttributes);

        $key = implode(',', $dataAttributes);
        if (!isset($this->sanitizerCache[$key])) {
            $config = self::buildConfig();
            foreach ($dataAttributes as $attribute) {
                $config = $config->allowAttribute($attribute, '*');
            }
            if (count($this->sanitizerCache) >= self::SANITIZER_CACHE_SIZE) {
                array_shift($this->sanitizerCache);
            }
            $this->sanitizerCache[$key] = new HtmlSanitizer($config);
        }

        return $this->sanitizerCache[$key];
    }
}
