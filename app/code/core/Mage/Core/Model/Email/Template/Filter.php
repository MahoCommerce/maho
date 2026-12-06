<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Model_Email_Template_Filter extends \Maho\Filter\Template
{
    /** Config node that lists the layout handles that the {{layout}} directive can render. */
    public const string XML_PATH_EMAIL_LAYOUT_HANDLES = 'global/template/email_layout_handles';

    /**
     * Use absolute links flag
     *
     * @var bool
     */
    protected $_useAbsoluteLinks = false;

    /**
     * Modifier Callbacks
     *
     * @var array<string, string|Closure> the callback of each modifier, by modifier name. An empty text calls the PHP
     *     function with the name of the modifier.
     */
    protected array $_modifiers = ['nl2br'  => ''];

    protected ?int $_storeId = null;

    protected bool $_plainTemplateMode = false;

    /**
     * @var bool|string
     */
    protected $_inlineCssFile = false;

    /** @var Mage_Admin_Model_Variable */
    protected $_permissionVariable;

    /** @var Mage_Admin_Model_Block */
    protected $_permissionBlock;

    /**
     * Setup callbacks for filters
     */
    public function __construct()
    {
        $this->_modifiers['escape'] = $this->modifierEscape(...);
        $this->_permissionVariable = Mage::getModel('admin/variable');
        $this->_permissionBlock = Mage::getModel('admin/block');
    }

    /**
     * Set use absolute links flag
     *
     * @param bool $flag
     * @return $this
     */
    public function setUseAbsoluteLinks($flag): static
    {
        $this->_useAbsoluteLinks = $flag;
        return $this;
    }

    /**
     * Setter
     *
     * @param bool $plainTemplateMode
     * @return $this
     */
    public function setPlainTemplateMode($plainTemplateMode): static
    {
        $this->_plainTemplateMode = (bool) $plainTemplateMode;
        return $this;
    }

    /**
     * Getter
     */
    public function getPlainTemplateMode(): bool
    {
        return $this->_plainTemplateMode;
    }

    public function setStoreId(?int $storeId): static
    {
        $this->_storeId = $storeId;
        return $this;
    }

    /**
     * The store set with setStoreId(), or the current store
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getStoreId(): int
    {
        return $this->_storeId ??= (int) Mage::app()->getStore()->getId();
    }

    /**
     * Retrieve Block html directive
     *
     * @param array<int, string> $construction the regex match of the directive
     */
    public function blockDirective(array $construction): string
    {
        $skipParams = ['type', 'id', 'output'];
        $blockParameters = $this->_getIncludeParameters($construction[2]);
        $layout = Mage::app()->getLayout();
        $block = null;

        if (isset($blockParameters['type'])) {
            if ($this->_permissionBlock->isTypeAllowed($blockParameters['type'])) {
                $type = $blockParameters['type'];
                $block = $layout->createBlock($type, '', $blockParameters);
            } else {
                Mage::log('Security problem: ' . $blockParameters['type'] . ' is not on the allowlist.');
            }
        } elseif (isset($blockParameters['id'])) {
            $block = $layout->createBlock('cms/block');
            if ($block) {
                $block->setBlockId($blockParameters['id']);
            }
        }

        if ($block) {
            $block->setBlockParams($blockParameters);
            foreach ($blockParameters as $k => $v) {
                if (in_array($k, $skipParams)) {
                    continue;
                }
                $block->setDataUsingMethod($k, $v);
            }
        } else {
            return '';
        }

        if (isset($blockParameters['output'])) {
            $method = $blockParameters['output'];
        }
        if (!isset($method) || !is_string($method) || !method_exists($block, $method)) {
            $method = 'toHtml';
        } elseif (strcasecmp($method, 'toHtml') !== 0 && !$this->isMethodCallAllowed($block, $method, [])) {
            $this->logDisallowedMethodCall($block, $method);
            $method = 'toHtml';
        }
        return (string) $block->$method();
    }

    /**
     * Retrieve layout html directive
     *
     * @param array<int, string> $construction the regex match of the directive
     * @throws Mage_Core_Exception
     */
    public function layoutDirective(array $construction): string
    {
        $skipParams = ['handle', 'area'];

        $params = $this->_getIncludeParameters($construction[2]);
        $handle = isset($params['handle']) && is_string($params['handle']) ? $params['handle'] : '';
        if (!$this->isLayoutHandleAllowed($handle)) {
            Mage::log('Security problem: layout handle ' . $handle . ' is not on the allowlist.');
            return '';
        }

        $layout = Mage::getModel('core/layout');
        /** @var Mage_Core_Model_Layout $layout */
        if (isset($params['area'])) {
            $layout->setArea($params['area']);
        } else {
            $layout->setArea(Mage::app()->getLayout()->getArea());
        }

        $layout->getUpdate()->addHandle($handle);
        $layout->getUpdate()->load();

        $layout->generateXml();
        $layout->generateBlocks();

        /** @var Mage_Core_Block_Abstract $block */
        foreach ($layout->getAllBlocks() as $block) {
            foreach ($params as $k => $v) {
                // setDataUsingMethod() ignores case and underscores, so tem_plate also calls setTemplate()
                if (in_array($k, $skipParams) || strtolower((string) preg_replace('/[^a-z]/i', '', (string) $k)) === 'template') {
                    continue;
                }

                $block->setDataUsingMethod($k, $v);
            }
        }

        /**
         * Add output method for first block
         */
        $allBlocks = $layout->getAllBlocks();
        $firstBlock = reset($allBlocks);
        if ($firstBlock) {
            $layout->addOutputBlock($firstBlock->getNameInLayout());
        }

        $layout->setDirectOutput(false);
        return $layout->getOutput();
    }

    /**
     * Return true when a module declares $handle under global/template/email_layout_handles.
     * A template editor can lack the rights for any block, so {{layout}} renders only these handles.
     */
    public function isLayoutHandleAllowed(string $handle): bool
    {
        if ($handle === '') {
            return false;
        }

        $handles = Mage::getConfig()->getNode(self::XML_PATH_EMAIL_LAYOUT_HANDLES);
        if (!$handles) {
            return false;
        }

        foreach ($handles->children() as $node) {
            if ($node->getName() === $handle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retrieve block parameters
     *
     * @return array<string, string> the parameter values, by parameter name
     */
    protected function _getBlockParameters(string $value): array
    {
        $tokenizer = new \Maho\Filter\Template\Tokenizer\Parameter();
        $tokenizer->setString($value);

        return $tokenizer->tokenize();
    }

    /**
     * Retrieve Skin URL directive
     *
     * @param array<int, string> $construction the regex match of the directive
     * @throws Exception
     */
    public function skinDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        $params['_absolute'] = $this->_useAbsoluteLinks;

        return Mage::getDesign()->getSkinUrl($params['url'], $params);
    }

    /**
     * Inline SVG icon directive: {{icon name="truck" variant="outline" size="32" class="text-primary"}}
     *
     * The icon comes from the Tabler set that ships with Maho, so content can carry an icon
     * the sanitizer would otherwise strip as inline SVG. Decorative by default (aria-hidden);
     * pass a label to expose it as an image.
     *
     * @param array<int, string> $construction the regex match of the directive
     */
    public function iconDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        $name = (string) ($params['name'] ?? '');
        if ($name === '') {
            return '';
        }

        $label = trim((string) ($params['label'] ?? ''));
        $svg = Mage::helper('core')->getIconSvg($name, (string) ($params['variant'] ?? 'outline'), $label === '' ? 'none' : 'img');
        if ($svg === '') {
            return '';
        }

        $attributes = $label === ''
            ? ' aria-hidden="true"'
            : ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        $class = trim((string) ($params['class'] ?? ''));
        $attributes .= ' class="icon' . ($class === '' ? '' : ' ' . htmlspecialchars($class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '"';
        $size = (int) ($params['size'] ?? 0);
        if ($size > 0) {
            $svg = (string) preg_replace('/\swidth="\d+"\sheight="\d+"/', " width=\"$size\" height=\"$size\"", $svg, 1);
        }

        return (string) preg_replace('/^<svg\s/', '<svg' . $attributes . ' ', $svg, 1);
    }

    /**
     * Breakpoint directive: {{breakpoint code=mobile}}
     *
     * Write the media query of a breakpoint preset, for the media attribute of a <source>. An
     * unknown preset gets a query that matches no device.
     *
     * @param array<int, string> $construction the regex match of the directive
     */
    public function breakpointDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        return Mage::getSingleton('core/design_breakpoints')
            ->getMediaQuery((string) ($params['code'] ?? ''), $this->getStoreId());
    }

    /**
     * Retrieve media file URL directive
     *
     * @param array<int, string> $construction the regex match of the directive
     */
    public function mediaDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        return Mage::getBaseUrl('media') . $params['url'];
    }

    /**
     * Retrieve store URL directive
     * Support url and direct_url properties
     *
     * @param array<int, string> $construction the regex match of the directive
     * @throws Mage_Core_Model_Store_Exception
     */
    public function storeDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        $params['_query'] ??= [];
        foreach ($params as $k => $v) {
            if (str_starts_with($k, '_query_')) {
                $params['_query'][substr($k, 7)] = $v;
                unset($params[$k]);
            }
        }
        $params['_absolute'] = $this->_useAbsoluteLinks;

        if (isset($params['direct_url'])) {
            $path = '';
            $params['_direct'] = $params['direct_url'];
            unset($params['direct_url']);
        } else {
            $path = $params['url'] ?? '';
            unset($params['url']);
        }

        return Mage::app()->getStore(Mage::getDesign()->getStore())->getUrl($path, $params);
    }

    /**
     * Directive for converting special characters to HTML entities
     * Supported options:
     *     allowed_tags - Comma separated html tags that have not to be converted
     *
     * @param array<int, string> $construction the regex match of the directive
     */
    public function htmlescapeDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        if (!isset($params['var'])) {
            return '';
        }

        $allowedTags = null;
        if (isset($params['allowed_tags'])) {
            $allowedTags = preg_split('/\s*\,\s*/', $params['allowed_tags'], 0, PREG_SPLIT_NO_EMPTY);
        }

        return (string) Mage::helper('core')->escapeHtml($params['var'], $allowedTags);
    }

    /**
     * Var directive with modifiers support
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function varDirective(array $construction): string
    {
        if (count($this->_templateVars) == 0) {
            // If template preprocessing
            return $construction[0];
        }

        $parts = explode('|', $construction[2], 2);
        if (count($parts) === 2) {
            [$variableName, $modifiersString] = $parts;
            return (string) $this->_amplifyModifiers($this->_getVariable($variableName, ''), $modifiersString);
        }
        return (string) $this->_getVariable($construction[2], '');
    }

    /**
     * Apply modifiers one by one, with specified params
     *
     * Modifier syntax: modifier1[:param1:param2:...][|modifier2:...]
     *
     * @param string $value
     * @param string $modifiers
     * @return string
     */
    protected function _amplifyModifiers($value, $modifiers)
    {
        foreach (explode('|', $modifiers) as $part) {
            if (empty($part)) {
                continue;
            }
            $params   = explode(':', $part);
            $modifier = array_shift($params);
            if (isset($this->_modifiers[$modifier])) {
                $callback = $this->_modifiers[$modifier];
                if (!$callback) {
                    $callback = $modifier;
                }
                array_unshift($params, $value);
                $value = call_user_func_array($callback, $params);
            }
        }
        return $value;
    }

    /**
     * Escape specified string
     *
     * @param string $value
     * @param string $type
     * @return string
     */
    public function modifierEscape($value, $type = 'html')
    {
        return match ($type) {
            'html' => htmlspecialchars($value, ENT_QUOTES),
            'htmlentities' => htmlentities($value, ENT_QUOTES),
            'url' => rawurlencode($value),
            default => $value,
        };
    }

    /**
     * HTTP Protocol directive
     *
     * Using:
     * {{protocol}} - current protocol http or https
     * {{protocol url="www.domain.com/"}} domain URL with current protocol
     * {{protocol http="http://url" https="https://url"}
     * also allow additional parameter "store"
     *
     * @param array<int, string> $construction the regex match of the directive
     * @throws Mage_Core_Model_Store_Exception
     */
    public function protocolDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        $isSecure = Mage::app()->isCurrentlySecure();
        $protocol = $isSecure ? 'https' : 'http';
        if (isset($params['url'])) {
            return $protocol . '://' . $params['url'];
        }
        if (isset($params['http']) && isset($params['https'])) {
            if ($isSecure) {
                return (string) $params['https'];
            }
            return (string) $params['http'];
        }

        return $protocol;
    }

    /**
     * Store config directive
     *
     * @param array<int, string> $construction the regex match of the directive
     * @throws Mage_Core_Model_Store_Exception
     */
    public function configDirective(array $construction): string
    {
        $configValue = '';
        $params = $this->_getIncludeParameters($construction[2]);
        $storeId = $this->getStoreId();
        if (isset($params['path']) && $this->_permissionVariable->isPathAllowed($params['path'])) {
            $configValue = (string) Mage::getStoreConfig($params['path'], $storeId);
        }
        return $configValue;
    }

    /**
     * Custom Variable directive
     *
     * @param array<int, string> $construction the regex match of the directive
     * @throws Mage_Core_Model_Store_Exception
     */
    public function customvarDirective(array $construction): string
    {
        $customVarValue = '';
        $params = $this->_getIncludeParameters($construction[2]);
        if (isset($params['code'])) {
            $variable = Mage::getModel('core/variable')
                ->setStoreId($this->getStoreId())
                ->loadByCode($params['code']);
            $mode = $this->getPlainTemplateMode()
                ? Mage_Core_Model_Variable::TYPE_TEXT
                : Mage_Core_Model_Variable::TYPE_HTML;
            if ($value = $variable->getValue($mode)) {
                $customVarValue = $value;
            }
        }
        return $customVarValue;
    }

    /**
     * This directive will allow CSS files to be applied inline to the HTML in the email template.
     * Syntax: {{inlinecss file=""}}  If this directive is used, the file will be stored on this object so that
     * it can be retrieved later
     *
     * @param array<int, string> $construction the regex match of the directive
     */
    public function inlinecssDirective(array $construction): string
    {
        $params = $this->_getIncludeParameters($construction[2]);
        if (isset($params['file'])) {
            $this->_setInlineCssFile($params['file']);
        }
        return '';
    }

    /**
     * Set filename of CSS file to inline
     *
     * @param string $filename
     * @return $this
     */
    protected function _setInlineCssFile($filename): static
    {
        $this->_inlineCssFile = $filename;
        return $this;
    }

    /**
     * Get filename of CSS file to inline
     *
     * @return bool|string
     */
    public function getInlineCssFile()
    {
        return $this->_inlineCssFile;
    }

    /**
     * Filter the string as template.
     * Rewritten for logging exceptions
     *
     * @param string $value
     * @return string
     */
    #[\Override]
    public function filter($value)
    {
        try {
            $value = parent::filter($value);
        } catch (Exception $e) {
            $value = '';
            Mage::logException($e);
        }
        return $value;
    }

    /**
     * Return variable value for var construction
     *
     * @param string $value raw parameters
     * @param string|null $default default value
     * @return string
     */
    #[\Override]
    protected function _getVariable($value, $default = '{no_value_defined}')
    {
        try {
            return parent::_getVariable($value, $default);
        } catch (Exception $e) {
            Mage::logException($e);
            return '';
        }
    }
}
