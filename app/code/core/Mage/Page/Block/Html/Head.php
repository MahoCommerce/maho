<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Page
 */

declare(strict_types=1);

/**
 * An item of the HTML head, as addItem() stores it, with these keys.
 * - type: js, skin_js, js_css, skin_css, rss or link_rel
 * - name: the path of the file, or the URL
 * - params: the extra attributes of the HTML element
 * - cond: the name of a data key of the block. The item shows only when that data is true.
 * - should_minify: true for a CSS or JS file of the storefront, which the head minifies
 * @phpstan-type HeadItem array{type: string, name: string, params: ?string, cond: ?string, should_minify: bool}
 * The items of the head that show, by type and by name. other holds the HTML of the items of the other types.
 * @phpstan-type GroupedItems array{js?: array<string, HeadItem>, skin_js?: array<string, HeadItem>, js_css?: array<string, HeadItem>, skin_css?: array<string, HeadItem>, other?: list<string>}
 */
class Mage_Page_Block_Html_Head extends Mage_Core_Block_Template
{
    /**
     * Initialize template
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('page/html/head.phtml');
        $this->_addThemeFonts();
        $this->_addConfiguredFonts();
    }

    /**
     * Additive to the skin's own fonts: a store that overrides only the body font still
     * renders headings in the face the theme's stylesheet names.
     */
    protected function _addConfiguredFonts(): void
    {
        $url = trim((string) Mage::getStoreConfig(Mage_Core_Model_Design_Tokens::FONT_STYLESHEET_PATH));
        $parts = $url === '' ? false : parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $this->addItem('link_rel', $this->escapeHtml($origin), 'rel="preconnect" crossorigin');
        $this->addItem('link_rel', $this->escapeHtml($url), 'rel="stylesheet"');
    }

    /**
     * The template renders this right after getCssJsHtml(), the only position that beats
     * the skin's theme.css. addItem() cannot carry it: an inline style has no item type.
     */
    public function getThemeTokensCss(): string
    {
        $css = Mage::getSingleton('core/design_tokens')->toCss();
        return $css === '' ? '' : '<style id="design-tokens">' . $css . '</style>' . PHP_EOL;
    }

    /**
     * A script that sets BREAKPOINTS to the breakpoint presets of the skin theme, such as
     * `{"mobile":770,"tablet":1023}`. app.js reads them, so its layout changes at the same widths as
     * the CSS and the content images. The admin gets no script.
     */
    public function getBreakpointsScript(): string
    {
        if (Mage::getDesign()->getArea() !== Mage_Core_Model_Design_Package::DEFAULT_AREA) {
            return '';
        }
        $json = Mage::helper('core')->jsonEncode(Mage::getSingleton('core/design_breakpoints')->getWidths());
        return '<script>var BREAKPOINTS = ' . $json . ';</script>' . PHP_EOL;
    }

    /**
     * Add the web fonts the active skin identity declares in its etc/theme.xml.
     *
     * Keyed on the skin theme: an identity is skin-only, so a layout file inside
     * it would never load, because layout resolution reads getTheme('layout')
     * instead.
     *
     * A link element, not an @import inside theme.css: the preload scanner cannot
     * see a URL inside a stylesheet, so an @import waits for theme.css to download
     * and parse before the font request even starts.
     */
    protected function _addThemeFonts(): void
    {
        $design = Mage::getDesign();
        $node = Mage::getSingleton('core/design_config')->getNode(implode('/', [
            $design->getArea(),
            $design->getPackageName(),
            $design->getTheme('skin'),
            'fonts',
        ]));
        if (!$node) {
            return;
        }

        $preconnect = trim((string) $node->preconnect);
        if ($preconnect !== '') {
            $this->addItem('link_rel', $this->escapeHtml($preconnect), 'rel="preconnect" crossorigin');
        }

        $stylesheet = trim((string) $node->stylesheet);
        if ($stylesheet !== '') {
            $this->addItem('link_rel', $this->escapeHtml($stylesheet), 'rel="stylesheet"');
        }
    }

    /**
     * Add CSS file to HEAD entity
     */
    public function addCss(string $name, string $params = '', string $referenceName = '*', ?bool $before = null): static
    {
        $this->addItem('skin_css', $name, $params, null, $referenceName, $before);
        return $this;
    }

    /**
     * Add JavaScript file to HEAD entity
     */
    public function addJs(string $name, string $params = '', string $referenceName = '*', ?bool $before = null): static
    {
        $this->addItem('js', $name, $params, null, $referenceName, $before);
        return $this;
    }

    /**
     * Add Link element to HEAD entity
     *
     * @param string $rel forward link types
     * @param string $href URI for linked resource
     */
    public function addLinkRel(string $rel, string $href): static
    {
        $this->addItem('link_rel', $href, 'rel="' . $rel . '"');
        return $this;
    }

    /**
     * Add HEAD Item
     *
     * Allowed types:
     *  - js
     *  - js_css
     *  - skin_js
     *  - skin_css
     *  - rss
     *
     * @param string $referenceName name of the item to insert the element before. If name is not found, insert at the end, * has special meaning (before all / before all)
     * @param string|bool|null $before If true insert before the $referenceName instead of after. Layout XML passes the string "true" or "false"
     */
    public function addItem(string $type, ?string $name, ?string $params = null, ?string $cond = null, string $referenceName = '*', bool|string|null $before = false): static
    {
        // An empty element in layout XML skips a parameter. It arrives as an object, not as ''
        $params = (string) $params ?: null;
        $cond = (string) $cond ?: null;
        $before = filter_var($before, FILTER_VALIDATE_BOOLEAN);

        if ($type === 'skin_css' && empty($params)) {
            $params = 'media="all"';
        }

        // Store flag to indicate minification should be applied later
        $shouldMinify = !Mage::app()->getStore()->isAdmin()
                       && in_array($type, ['skin_css', 'js', 'skin_js', 'js_css'], true);

        $this->_data['items'][$type . '/' . $name] = [
            'type' => $type,
            'name' => $name,
            'params' => $params,
            'cond' => $cond,
            'should_minify' => $shouldMinify, // Flag for deferred minification
        ];

        // that is the standard behaviour
        if ($referenceName === '*' && $before === false) {
            return $this;
        }

        $this->_sortItems($referenceName, $before, $type);

        return $this;
    }

    /**
     * Remove Item from HEAD entity
     */
    public function removeItem(?string $type, ?string $name): static
    {
        unset($this->_data['items'][$type . '/' . $name]);
        return $this;
    }

    /**
     * Get the HTML of the head items: CSS, JS, RSS links and the other elements
     */
    public function getCssJsHtml(): string
    {
        $items = $this->_groupItems();

        // prepare HTML
        // static and skin css
        $html = $this->_prepareStaticAndSkinElements(
            '<link rel="stylesheet" href="%s"%s >' . PHP_EOL,
            empty($items['js_css']) ? [] : $items['js_css'],
            empty($items['skin_css']) ? [] : $items['skin_css'],
        );

        // Before the scripts, also when a theme has its own head template
        $html .= $this->getBreakpointsScript();

        // static and skin javascripts
        $html .= $this->_prepareStaticAndSkinElements(
            '<script src="%s"%s></script>' . PHP_EOL,
            empty($items['js']) ? [] : $items['js'],
            empty($items['skin_js']) ? [] : $items['skin_js'],
        );
        Mage::helper('core/minify')->sendEarlyHints();

        // other stuff
        if (!empty($items['other'])) {
            $html .= $this->_prepareOtherHtmlHeadElements($items['other']) . PHP_EOL;
        }
        return $html;
    }

    /**
     * The stylesheets, the link elements (such as the web fonts) and the theme tokens of
     * this head, without the scripts. The content editor of the admin shows storefront
     * HTML with them.
     */
    public function getStylesheetHtml(): string
    {
        $items = $this->_groupItems();
        $html = $this->_prepareStaticAndSkinElements(
            '<link rel="stylesheet" href="%s"%s >' . PHP_EOL,
            $items['js_css'] ?? [],
            $items['skin_css'] ?? [],
        );
        if (!empty($items['other'])) {
            $html .= $this->_prepareOtherHtmlHeadElements($items['other']) . PHP_EOL;
        }
        return $html . $this->getThemeTokensCss();
    }

    /**
     * The items of this head whose condition is true, grouped by type, in the order of the items.
     * Types other than the CSS and JS files go to the 'other' group as HTML.
     *
     * @return GroupedItems
     */
    protected function _groupItems(): array
    {
        $items = [];
        foreach ($this->_getItems() as $item) {
            if (!is_null($item['cond']) && !$this->getData($item['cond']) || !isset($item['name'])) {
                continue;
            }
            $params = empty($item['params']) ? '' : $item['params'];
            switch ($item['type']) {
                case 'js':        // js/*.js
                case 'skin_js':   // skin/*/*.js
                case 'js_css':    // js/*.css
                case 'skin_css':  // skin/*/*.css
                    $items[$item['type']][$item['name']] = $item;
                    break;
                default:
                    $this->_separateOtherHtmlHeadElements($items, $item['type'], $params, $item['name'], $item);
                    break;
            }
        }
        return $items;
    }

    /**
     * Get the items that addItem() added, by type and name.
     *
     * @return array<string, HeadItem>
     */
    protected function _getItems(): array
    {
        return $this->_data['items'] ?? [];
    }

    /**
     * Render one HTML element for each static item, then one for each skin item, in the order of the items.
     *
     * @param string $format - HTML element format for sprintf('<element src="%s"%s>', $src, $params)
     * @param array<string, HeadItem> $staticItems - items of files in the js/ folder, keyed by name
     * @param array<string, HeadItem> $skinItems - items of files in the skin of the design, keyed by name
     */
    protected function &_prepareStaticAndSkinElements(
        string $format,
        array $staticItems,
        array $skinItems,
    ): string {
        $designPackage = Mage::getDesign();
        $baseJsUrl = Mage::getBaseUrl('js');
        $items = [];

        $minifyHelper = Mage::helper('core/minify');

        // get static files from the js folder, no need in lookups
        foreach ($staticItems as $name => $itemData) {
            $url = $baseJsUrl . $name;

            // Apply minification if needed
            if (!empty($itemData['should_minify'])) {
                $type = $itemData['type'];
                if ($type === 'js' && $minifyHelper->isJsMinificationEnabled()) {
                    $url = $minifyHelper->minifyJs($url);
                } elseif ($type === 'js_css' && $minifyHelper->isCssMinificationEnabled()) {
                    $url = $minifyHelper->minifyCss($url);
                }
            }
            if ($url === $baseJsUrl . $name) {
                $url = $this->_versionedUrl($url, Mage::getBaseDir('public') . DS . 'js' . DS . $name);
            }

            $items[] = [$url, $itemData['params'] ?? ''];
        }

        // lookup each file basing on current theme configuration
        foreach ($skinItems as $name => $itemData) {
            $contentUrl = $name === Mage_Core_Model_Design_Content_Bundle::STYLES_FILE
                ? Mage::getSingleton('core/design_content_bundle')->getUrl((string) $designPackage->getFilename($name, ['_type' => 'skin']))
                : null;
            $url = $skinUrl = $contentUrl ?? $designPackage->getSkinUrl($name, []);

            // Apply minification if needed
            if (!empty($itemData['should_minify'])) {
                $type = $itemData['type'];
                if ($type === 'skin_css' && $minifyHelper->isCssMinificationEnabled()) {
                    $url = $minifyHelper->minifyCss($url);
                } elseif ($type === 'skin_js' && $minifyHelper->isJsMinificationEnabled()) {
                    $url = $minifyHelper->minifyJs($url);
                }
            }
            if ($url === $skinUrl && $contentUrl === null) {
                $url = $this->_versionedUrl($url, (string) $designPackage->getFilename($name, ['_type' => 'skin']));
            }

            $items[] = [$url, $itemData['params'] ?? ''];
        }

        $html = '';
        foreach ($items as [$src, $params]) {
            $params = trim((string) $params);
            $html .= sprintf($format, $src, $params === '' ? '' : ' ' . $params);
        }
        return $html;
    }

    /**
     * Add the file modification time to the URL of a file served as it is, so a browser
     * loads a changed file instead of a cached copy. A minified file carries its time in its name.
     */
    protected function _versionedUrl(string $url, string $path): string
    {
        if (str_contains($url, '?') || !is_file($path)) {
            return $url;
        }

        return $url . '?v=' . filemtime($path);
    }

    /**
     * Classify HTML head item and queue it into "lines" array
     *
     * @see self::getCssJsHtml()
     * @param GroupedItems $lines
     * @param HeadItem $itemThe
     */
    protected function _separateOtherHtmlHeadElements(array &$lines, string $itemType, string $itemParams, string $itemName, array $itemThe): void
    {
        $params = $itemParams ? ' ' . $itemParams : '';
        $href   = $itemName;
        switch ($itemType) {
            case 'rss':
                $lines['other'][] = sprintf(
                    '<link href="%s"%s rel="alternate" type="application/rss+xml">',
                    $href,
                    $params,
                );
                break;
            case 'link_rel':
                $lines['other'][] = sprintf('<link%s href="%s">', $params, $href);
                break;
        }
    }

    /**
     * Render arbitrary HTML head items
     *
     * @see self::getCssJsHtml()
     * @param list<string> $items
     */
    protected function _prepareOtherHtmlHeadElements(array $items): string
    {
        return implode(PHP_EOL, $items);
    }

    /**
     * @param list<string> $items
     * @return list<string>
     */
    public function getChunkedItems(array $items, string $prefix = '', int $maxLen = 450): array
    {
        $chunks = [];
        $chunk  = $prefix;
        foreach ($items as $item) {
            if (strlen($chunk . ',' . $item) > $maxLen) {
                $chunks[] = $chunk;
                $chunk = $prefix;
            }
            $chunk .= ',' . $item;
        }
        $chunks[] = $chunk;
        return $chunks;
    }

    public function getContentType(): ?string
    {
        if (empty($this->_data['content_type'])) {
            $this->_data['content_type'] = $this->getMediaType() . '; charset=' . $this->getCharset();
        }
        return $this->_data['content_type'];
    }

    public function getMediaType(): ?string
    {
        if (empty($this->_data['media_type'])) {
            $this->_data['media_type'] = Mage::getStoreConfig('design/head/default_media_type');
        }
        return $this->_data['media_type'];
    }

    public function getCharset(): ?string
    {
        if (empty($this->_data['charset'])) {
            $this->_data['charset'] = Mage::getStoreConfig('design/head/default_charset');
        }
        return $this->_data['charset'];
    }

    /**
     * Set title element text
     */
    public function setTitle(?string $title): static
    {
        $this->_data['title'] = Mage::getStoreConfig('design/head/title_prefix') . ' ' . $title
            . ' ' . Mage::getStoreConfig('design/head/title_suffix');
        return $this;
    }

    /**
     * Retrieve title element text (encoded)
     */
    public function getTitle(): string
    {
        if (empty($this->_data['title'])) {
            $this->_data['title'] = $this->getDefaultTitle();
        }
        return htmlspecialchars(html_entity_decode(trim($this->_data['title']), ENT_QUOTES, 'UTF-8'));
    }

    /**
     * Retrieve default title text
     */
    public function getDefaultTitle(): ?string
    {
        return Mage::getStoreConfig('design/head/default_title');
    }

    /**
     * Retrieve content for description tag
     */
    public function getDescription(): ?string
    {
        if (empty($this->_data['description'])) {
            $this->_data['description'] = Mage::getStoreConfig('design/head/default_description');
        }
        return $this->_data['description'];
    }

    /**
     * Retrieve content for keyvords tag
     */
    public function getKeywords(): ?string
    {
        if (empty($this->_data['keywords'])) {
            $this->_data['keywords'] = Mage::getStoreConfig('design/head/default_keywords');
        }
        return $this->_data['keywords'];
    }

    /**
     * Retrieve URL to robots file
     */
    public function getRobots(): ?string
    {
        if (empty($this->_data['robots'])) {
            // Check for product page
            if ($product = Mage::registry('current_product')) {
                $robots = $product->getMetaRobots();
                if ($robots) {
                    $this->_data['robots'] = $robots;
                    return $this->_data['robots'];
                }
            }

            // Check for category page. The primary category of a product page does not set the robots.
            if (($category = Mage::registry('current_category')) && $product?->getUsesPrimaryCategory() !== true) {
                $robots = $category->getMetaRobots();
                if ($robots) {
                    $this->_data['robots'] = $robots;
                    return $this->_data['robots'];
                }
            }

            // Check for CMS page
            if ($page = Mage::getSingleton('cms/page')) {
                $robots = $page->getMetaRobots();
                if ($robots) {
                    $this->_data['robots'] = $robots;
                    return $this->_data['robots'];
                }
            }

            // Fall back to default
            $this->_data['robots'] = Mage::getStoreConfig('design/head/default_robots');
        }
        return $this->_data['robots'];
    }

    public function getHreflang(): string
    {
        if (empty($this->_data['hreflang'])) {
            $this->_data['hreflang'] = [];
            $currentStoreId = Mage::app()->getStore()->getId();
            $activeStores = array_filter(Mage::app()->getWebsite()->getStores(), fn(Mage_Core_Model_Store $store): bool => (bool) $store->getIsActive());
            $requestPath = $this->_getHreflangRequestPath();
            if ($requestPath !== null && count($activeStores) > 1 && Mage::app()->getResponse()->getHttpResponseCode() < 400) {
                $rewrite = Mage::getModel('core/url_rewrite')->setStoreId($currentStoreId);
                if ($requestPath) {
                    $rewrite->loadByRequestPath($requestPath);
                }
                $idPath = $rewrite->getId() ? $rewrite->getIdPathForOtherStores() : null;

                foreach ($activeStores as $store) {
                    if ($store->getId() === $currentStoreId) {
                        continue;
                    }

                    $targetPath = $requestPath === '' ? '' : $this->_getHreflangPathInStore($requestPath, $idPath, $store);
                    if ($targetPath === null) {
                        continue;
                    }

                    $language = explode('_', $store->getConfig('general/locale/code'))[0];
                    $targetUrl = $this->escapeHtml($store->getUrl('', [
                        '_direct' => $targetPath,
                        '_secure' => Mage::app()->getRequest()->isSecure(),
                    ]));
                    $this->_data['hreflang'][] = "<link rel=\"alternate\" hreflang=\"$language\" href=\"$targetUrl\">\n";
                }
            }
        }

        return implode('', $this->_data['hreflang']);
    }

    /**
     * Return the request path of the current page, an empty string for the home page, or null for a page without a
     * request path of its own, such as the cart.
     */
    protected function _getHreflangRequestPath(): ?string
    {
        $request = Mage::app()->getRequest();
        $alias = $request->getAlias(Mage_Core_Model_Url_Rewrite::REWRITE_REQUEST_PATH_ALIAS);
        if ($alias !== null) {
            return $alias;
        }
        return trim($request->getPathInfo(), '/') === '' ? '' : null;
    }

    /**
     * Return the request path of the current page in the store view $store, or null when $store does not show the page.
     * $idPath is the ID path of the page in the other store views, or null when the page has no rewrite.
     */
    protected function _getHreflangPathInStore(string $requestPath, ?string $idPath, Mage_Core_Model_Store $store): ?string
    {
        $storeId = (int) $store->getId();
        if ($idPath !== null) {
            $target = Mage::getModel('core/url_rewrite')->setStoreId($storeId)->loadByIdPathWithFallback($idPath);
            return $target->getId() && $this->_isRewriteVisibleInStore($target, $storeId) ? $target->getRequestPath() : null;
        }

        if (Mage::app()->getRequest()->getModuleName() === 'cms') {
            return Mage::getModel('cms/page')->checkIdentifier($requestPath, $storeId) ? $requestPath : null;
        }

        $transport = new \Maho\DataObject();
        Mage::dispatchEvent('page_html_head_hreflang_path', ['store' => $store, 'transport' => $transport]);
        return $transport->getData('path');
    }

    /**
     * Read only the attributes that decide the visibility: each page calls this method for each other store view.
     */
    protected function _isRewriteVisibleInStore(Mage_Core_Model_Url_Rewrite $rewrite, int $storeId): bool
    {
        if ($productId = $rewrite->getProductId()) {
            $values = Mage::getResourceSingleton('catalog/product')->getAttributeRawValue($productId, ['status', 'visibility'], $storeId);
            $product = Mage::getModel('catalog/product')->addData($values ?: [])->setId($productId);
            return Mage::helper('catalog/product')->canShow($product);
        }
        if ($categoryId = $rewrite->getCategoryId()) {
            $values = Mage::getResourceSingleton('catalog/category')->getAttributeRawValue($categoryId, ['path', 'is_active'], $storeId);
            $category = Mage::getModel('catalog/category')->addData($values ?: [])->setId($categoryId);
            return Mage::getService('catalog/category')->isVisibleInStore($category, $storeId);
        }
        return true;
    }

    /**
     * Get miscellaneous scripts/styles to be included in head before head closing tag
     */
    public function getIncludes(): ?string
    {
        if (empty($this->_data['includes'])) {
            $this->_data['includes'] = Mage::getStoreConfig('design/head/includes');
        }
        return $this->_data['includes'];
    }

    /**
     * If DB file storage is on - find there, otherwise - just file_exists
     */
    protected function _isFile(string $filename): bool
    {
        return is_file($filename);
    }

    protected function _sortItems(string $referenceName, bool $before, string $type): void
    {
        $items = $this->_data['items'];
        $newKey = array_key_last($items);
        $newVal = array_pop($items);

        $newItems = [];

        if ($referenceName === '*' && $before === true) {
            $newItems[$newKey] = $newVal;
        }

        $referenceName = $type . '/' . $referenceName;
        foreach ($items as $key => $value) {
            if ($key === $referenceName && $before === true) {
                $newItems[$newKey] = $newVal;
            }

            $newItems[$key] = $value;

            if ($key === $referenceName && $before === false) {
                $newItems[$newKey] = $newVal;
            }
        }

        // replace items only if the reference was found (otherwise insert as last item)
        if (isset($newItems[$newKey])) {
            $this->_data['items'] = $newItems;
        }
    }

    public function setCanLoadCalendarJs(?bool $value = true): static
    {
        return $this->setData('can_load_calendar_js', $value);
    }

    public function setDescription(?string $value): static
    {
        return $this->setData('description', $value);
    }

    public function setKeywords(?string $value): static
    {
        return $this->setData('keywords', $value);
    }

    public function getCanLoadWysiwyg(): ?bool
    {
        $value = $this->getData('can_load_wysiwyg');
        return $value === null ? null : (bool) $value;
    }

    public function setCanLoadWysiwyg(?bool $value = true): static
    {
        return $this->setData('can_load_wysiwyg', $value);
    }
}
