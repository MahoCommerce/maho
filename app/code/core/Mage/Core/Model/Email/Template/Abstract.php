<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

abstract class Mage_Core_Model_Email_Template_Abstract extends Mage_Core_Model_Template
{
    public const string XML_PATH_DESIGN_EMAIL_LOGO            = 'design/email/logo';
    public const string XML_PATH_DESIGN_EMAIL_LOGO_ALT        = 'design/email/logo_alt';
    public const string XML_PATH_DESIGN_EMAIL_LOGO_WIDTH      = 'design/email/logo_width';
    public const string XML_PATH_DESIGN_EMAIL_LOGO_HEIGHT     = 'design/email/logo_height';
    public const string XML_PATH_CSS_NON_INLINE_FILES         = 'design/email/css_non_inline';

    /** The config path of the email template of a part of the builder frame. %s is the part. */
    public const string XML_PATH_DESIGN_EMAIL_BUILDER_PART = 'design/email/builder_%s';

    /** The code of the default template of a part of the builder frame. %s is the part. */
    public const string BUILDER_PART_TEMPLATE_CODE = 'design_email_builder_%s';

    /** The parts of the frame of a builder email. The default content of part X is the file template/email/builder/X.html of the locale. */
    public const string BUILDER_HEADER = 'header';
    public const string BUILDER_FOOTER = 'footer';
    public const string BUILDER_NEWSLETTER_FOOTER = 'newsletter_footer';

    public const array BUILDER_PARTS = [self::BUILDER_HEADER, self::BUILDER_FOOTER, self::BUILDER_NEWSLETTER_FOOTER];

    /** @var array<string, string> the CSS of the files that each config path lists, by config path */
    protected array $_cssFileCache = [];

    /** @var array<int, \Maho\Email\Renderer> the email renderer of each store, by store id */
    private array $emailRenderers = [];

    /**
     * Get template code for template directive
     *
     * @param   array<string, mixed> $variables
     */
    public function getTemplateByConfigPath(string $configPath, array $variables): string
    {
        $template = Mage::getModel('core/email_template');
        $template->loadByConfigPath($configPath);

        return $template->getProcessedInclude($variables);
    }

    /**
     * Load template by configuration path. This enables html templates to include other html templates by their
     * system configuration XPATH value
     *
     * @param   string $configPath The path to the config setting that defines which global/template/email/* node
     * should be used to load the email template
     */
    public function loadByConfigPath(string $configPath): ?static
    {
        $templateId = Mage::getStoreConfig($configPath);

        if (is_numeric($templateId)) {
            // Template was overridden in admin, so load template from database
            $this->load($templateId);
        } else {
            $defaultTemplates = Mage_Core_Model_Email_Template::getDefaultTemplates();
            if (!isset($defaultTemplates[$templateId])) {
                return null;
            }

            $storeId = $this->getDesignConfig()->getStore();

            $data = &$defaultTemplates[$templateId];
            $this->setTemplateType(self::typeFromConfig((string) $data['type']));

            $localeCode = Mage::getStoreConfig('general/locale/code', $storeId);
            $templateText = Mage::app()->getTranslator()->getTemplateFile(
                $data['file'],
                'email',
                $localeCode,
            );

            $this->setTemplateText($templateText);
            $this->applyTypeHeader($templateText);
            $this->setId($templateId);
        }

        // Templates loaded via the {{template config_path=""}} syntax don't support the subject/vars/styles
        // comment blocks, so strip them out
        $templateText = preg_replace('/<!--@(\w+)\s*(.*?)\s*@-->/us', '', $this->getTemplateText());
        // Remove comment lines
        $templateText = preg_replace('#\{\*.*\*\}#suU', '', $templateText);

        $this->setTemplateText($templateText);

        return $this;
    }

    /**
     * Take the type of a default template from the <!--@type builder @--> header of its file, when it has one. The
     * file decides, because a language pack can ship an HTML file for a template that the core ships for the builder.
     */
    protected function applyTypeHeader(string $templateText): void
    {
        if (preg_match('/<!--@type\s+(html|builder)\s*@-->/u', $templateText, $matches)) {
            $this->setTemplateType(self::typeFromConfig($matches[1]));
        }
    }

    /**
     * Return logo URL for emails
     * Take logo from skin if custom logo is undefined
     */
    protected function _getLogoUrl(\Mage_Core_Model_Store|int|string|null $store): string
    {
        $store = Mage::app()->getStore($store);
        $fileName = $store->getConfig(self::XML_PATH_DESIGN_EMAIL_LOGO);
        if ($fileName) {
            $mount = Mage::getStorage('media');
            $path = \Maho\Io::getPathWithinMount($mount, Mage_Adminhtml_Model_System_Config_Backend_Email_Logo::UPLOAD_DIR, (string) $fileName);
            if ($path !== null && $mount->fileExists($path)) {
                return $mount->publicUrl($path);
            }
        }
        return Mage::getDesign()->getSkinUrl('images/logo_email.gif');
    }

    /**
     * The email logo as a link to the store, with the size from the config. The default header of the email builder
     * prints it with {{var logo_html}}.
     */
    protected function getLogoHtml(Mage_Core_Model_Store $store, string $url, string $alt, int $width, int $height): string
    {
        $helper = Mage::helper('core');
        $width = $width > 0 ? $width : 165;
        $size = 'width="' . $width . '"' . ($height > 0 ? ' height="' . $height . '"' : '');
        $style = 'display:inline-block;border:0;max-width:100%;height:' . ($height > 0 ? $height . 'px' : 'auto');

        return '<a href="' . $helper->escapeUrl($store->getUrl('')) . '" style="text-decoration:none"><img src="'
            . $helper->escapeUrl($url) . '" alt="' . $helper->escapeHtml($alt) . '" ' . $size . ' style="' . $style . '"></a>';
    }

    /**
     * Return logo alt for emails
     */
    protected function _getLogoAlt(Mage_Core_Model_Store|int|string $store): string
    {
        $store = Mage::app()->getStore($store);
        $alt = $store->getConfig(self::XML_PATH_DESIGN_EMAIL_LOGO_ALT);
        if ($alt) {
            return $alt;
        }
        return $store->getFrontendName();
    }

    /**
     * Add variables that are used by transactional emails and newsletter emails
     *
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     */
    protected function _addEmailVariables(array $variables, int $storeId): array
    {
        $variables['store'] ??= Mage::app()->getStore($storeId);
        $variables['logo_url'] ??= $this->_getLogoUrl($storeId);
        $variables['logo_alt'] ??= $this->_getLogoAlt($storeId);

        $defaultValuesMap = [
            'logo_width' => self::XML_PATH_DESIGN_EMAIL_LOGO_WIDTH,
            'logo_height' => self::XML_PATH_DESIGN_EMAIL_LOGO_HEIGHT,
            'phone' => Mage_Core_Model_Store::XML_PATH_STORE_STORE_PHONE,
            'store_phone' => Mage_Core_Model_Store::XML_PATH_STORE_STORE_PHONE,
            'store_hours' => Mage_Core_Model_Store::XML_PATH_STORE_STORE_HOURS,
            'store_email' => Mage_Customer_Helper_Data::XML_PATH_SUPPORT_EMAIL,
        ];

        foreach ($defaultValuesMap as $variableName => $configValue) {
            $variables[$variableName] ??= Mage::getStoreConfig($configValue, $storeId);
        }
        $variables['logo_html'] ??= $this->getLogoHtml(
            Mage::app()->getStore($storeId),
            (string) $variables['logo_url'],
            (string) $variables['logo_alt'],
            (int) $variables['logo_width'],
            (int) $variables['logo_height'],
        );
        // If template is text mode, don't include styles
        if (!$this->isPlain()) {
            $variables['non_inline_styles'] = $this->_getNonInlineCssTag();
        }
        return $variables;
    }

    /**
     * Merge HTML and CSS and returns HTML that has CSS styles applied "inline" to the HTML tags. This is necessary
     * in order to support all email clients.
     */
    protected function _applyInlineCss(?string $html): string
    {
        if ($this->isBuilder()) {
            return $this->applyBuilderCss((string) $html);
        }
        try {
            // Check to see if the {{inlinecss file=""}} directive set a CSS file to inline
            $inlineCssFile = $this->getInlineCssFile();
            // Only run Emogrify if HTML exists
            if (strlen($html) && $inlineCssFile) {
                $cssToInline = $this->_getCssFileContent($inlineCssFile);
                $emogrifier = \Pelago\Emogrifier\CssInliner::fromHtml($html)
                    ->inlineCss($cssToInline)
                    ->disableInlineStyleAttributesParsing();
                $processedHtml = $emogrifier->render();
            } else {
                $processedHtml = $html;
            }
        } catch (Exception $e) {
            $processedHtml = '{CSS inlining error: ' . $e->getMessage() . '}' . PHP_EOL . $html;
        }
        return $processedHtml;
    }

    /**
     * Load CSS content from filesystem
     */
    protected function _getCssFileContent(string|true $filename): string
    {
        $storeId = $this->getDesignConfig()->getStore();
        $area = $this->getDesignConfig()->getArea();
        // This method should always be called within the context of the email's store, so these values will be correct
        $package = Mage::getDesign()->getPackageName();
        $theme = Mage::getDesign()->getTheme('skin');

        $filePath = Mage::getDesign()->getFilename(
            'css' . DS . $filename,
            [
                '_type' => 'skin',
                '_default' => false,
                '_store' => $storeId,
                '_area' => $area,
                '_package' => $package,
                '_theme' => $theme,
            ],
        );
        if (!$filePath) {
            return '';
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($extension === 'css' && is_readable($filePath)) {
            return (string) file_get_contents($filePath);
        }

        // If file can't be found, return empty string
        return '';
    }

    /**
     * The email renderer of the current store, with the colors and the fonts of its storefront theme.
     */
    public function getEmailRenderer(): \Maho\Email\Renderer
    {
        $storeId = (int) Mage::app()->getStore()->getId();
        $tokens = Mage::getModel('core/design_tokens');
        return $this->emailRenderers[$storeId] ??= new \Maho\Email\Renderer(
            $tokens->emailTheme($storeId),
            $tokens->emailFontStylesheets($storeId),
            Mage::getSingleton('core/email_builder')->getBlockRenderers(),
        );
    }

    /**
     * The part of the frame that a builder template shows below its content. A newsletter overrides it.
     */
    protected function getBuilderFooterPart(): string
    {
        return self::BUILDER_FOOTER;
    }

    /**
     * Build the email renderers again on their next use, so that a change to the theme settings shows in the next
     * email of this template.
     */
    protected function resetEmailRenderers(): void
    {
        $this->emailRenderers = [];
    }

    /**
     * Render the page builder content of this template as an email document of the current store. With $isInclude,
     * render its content only, for the template that includes it. The directives stay in it for the template filter.
     */
    protected function renderBuilderText(bool $isInclude = false): string
    {
        if ($isInclude) {
            return $this->getEmailRenderer()->renderContent((string) $this->getTemplateText());
        }
        $text = (string) $this->getTemplateText();
        $ownPart = $this->getOwnBuilderPart();
        if ($ownPart === null) {
            $header = $this->getBuilderFrameText(self::BUILDER_HEADER);
            $footer = $this->getBuilderFrameText($this->getBuilderFooterPart());
        } else {
            // The preview of a part shows the part in its place, around a sample content
            $header = $ownPart === self::BUILDER_HEADER ? $text : $this->getBuilderFrameText(self::BUILDER_HEADER);
            $footer = $ownPart === self::BUILDER_HEADER ? $this->getBuilderFrameText($this->getBuilderFooterPart()) : $text;
            $helper = Mage::helper('core');
            $text = '<p>' . $helper->escapeHtml($helper->__('The content of the email shows here.')) . '</p>';
        }
        $locale = (string) Mage::getStoreConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_LOCALE);
        return $this->getEmailRenderer()->render($text, str_replace('_', '-', $locale), $header, $footer);
    }

    /**
     * The part of the frame that this template holds, when it is the default template of a part or starts from it.
     */
    protected function getOwnBuilderPart(): ?string
    {
        $codes = [(string) $this->getData('orig_template_code'), (string) $this->getId()];
        foreach (self::BUILDER_PARTS as $part) {
            if (in_array(sprintf(self::BUILDER_PART_TEMPLATE_CODE, $part), $codes, true)) {
                return $part;
            }
        }
        return null;
    }

    /**
     * The content of the part $part of the frame for the current store: the email template that the config selects,
     * else the default template of the part.
     */
    protected function getBuilderFrameText(string $part): string
    {
        $template = Mage::getModel('core/email_template');
        $templateId = Mage::getStoreConfig(sprintf(self::XML_PATH_DESIGN_EMAIL_BUILDER_PART, $part));
        if (is_numeric($templateId)) {
            $template->load((int) $templateId);
        }
        if (!$template->getId()) {
            $template->loadDefault(sprintf(self::BUILDER_PART_TEMPLATE_CODE, $part));
        }
        return (string) $template->getTemplateText();
    }

    /**
     * Inline the CSS of the email renderer into the HTML that the directives printed, such as the items of an order.
     * The inline styles that the renderer wrote win over this CSS.
     */
    protected function applyBuilderCss(string $html): string
    {
        if ($html === '') {
            return $html;
        }
        try {
            return \Pelago\Emogrifier\CssInliner::fromHtml($html)
                ->inlineCss($this->getEmailRenderer()->getInlineCss())
                ->render();
        } catch (Exception $e) {
            Mage::logException($e);
            return $html;
        }
    }

    /**
     * Accepts a path to a System Config setting that contains a comma-delimited list of files to load. Loads those
     * files and then returns the concatenated content.
     */
    protected function _getCssByConfig(string $configPath): string
    {
        if (!isset($this->_cssFileCache[$configPath])) {
            $filesToLoad = Mage::getStoreConfig($configPath);
            if (!$filesToLoad) {
                return '';
            }
            $files = array_map(trim(...), explode(',', $filesToLoad));

            $css = '';
            foreach ($files as $fileName) {
                $css .= $this->_getCssFileContent($fileName) . "\n";
            }
            $this->_cssFileCache[$configPath] = $css;
        }

        return $this->_cssFileCache[$configPath];
    }

    /**
     * Loads content of files with non-inline CSS styles and merges them with any CSS styles that are specified
     * within the <!--@styles @--> comments or in the Transactional Emails
     */
    protected function _getNonInlineCssTag(): string
    {
        $styleTagWrapper = "<style type=\"text/css\">\n%s\n</style>\n";
        // Load the no-inline CSS styles from theme so they can be included in the style tag
        $styleTagContent = $this->_getCssByConfig(self::XML_PATH_CSS_NON_INLINE_FILES);
        // Load the CSS that is included in the <!--@styles @--> comment or is added via Transactional Emails in admin
        $styleTagContent .= $this->getTemplateStyles();
        return sprintf($styleTagWrapper, $styleTagContent);
    }

    public function getInlineCssFile(): bool|string|null
    {
        return $this->getData('inline_css_file');
    }

    public function getTemplateStyles(): ?string
    {
        $value = $this->getData('template_styles');
        return $value === null ? null : (string) $value;
    }

    public function getTemplateText(): ?string
    {
        $value = $this->getData('template_text');
        return $value === null ? null : (string) $value;
    }

    public function setTemplateText(?string $value): static
    {
        return $this->setData('template_text', $value);
    }

    public function setTemplateType(?int $value): static
    {
        return $this->setData('template_type', $value);
    }

}
