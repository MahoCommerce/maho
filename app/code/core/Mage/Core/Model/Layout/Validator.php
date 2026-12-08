<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * Validator for custom layout update
 * Validator checked XML validation and protected expressions
 */
class Mage_Core_Model_Layout_Validator
{
    public const string XML_INVALID                             = 'invalidXml';
    public const string INVALID_TEMPLATE_PATH                   = 'invalidTemplatePath';
    public const string INVALID_BLOCK_NAME                      = 'invalidBlockName';
    public const string PROTECTED_ATTR_HELPER_IN_TAG_ACTION_VAR = 'protectedAttrHelperInActionVar';
    public const string PROTECTED_ATTR_JSON_IN_TAG_ACTION       = 'protectedAttrJsonInTagAction';
    public const string INVALID_XML_OBJECT_EXCEPTION            = 'invalidXmlObject';

    /**
     * XPath expression for checking layout update
     *
     * @var array<string>
     */
    protected array $_disallowedXPathExpressions = [
        '*//template',
        '*//@template',
    ];

    /**
     * Protected expressions
     *
     * @var array<string, string>
     */
    protected array $_protectedExpressions = [
        self::PROTECTED_ATTR_HELPER_IN_TAG_ACTION_VAR => '//action/*[@helper]',
        // The layout decodes a json argument after this validator reads it
        self::PROTECTED_ATTR_JSON_IN_TAG_ACTION => '//action[@json]',
    ];

    /**
     * Disallowed block names
     *
     * @var array<string>
     */
    protected array $_disallowedBlocks = [];

    /**
     * Admin blocks expect a signed-in admin user. On the storefront, a grid shows a full collection
     * and a grid column calls the callbacks that its options give.
     *
     * @var list<class-string>
     */
    protected array $adminhtmlBlockClasses = [
        Mage_Adminhtml_Block_Abstract::class,
        Mage_Adminhtml_Block_Template::class,
    ];

    /**
     * @var array<string, string>
     */
    protected array $_messageTemplates = [];

    /**
     * @var array<string>
     */
    protected array $messages = [];

    public function __construct()
    {
        $this->_initMessageTemplates();
        $this->getDisallowedBlocks();
    }

    /**
     * Initialize messages templates with translating
     *
     * @return $this
     */
    protected function _initMessageTemplates(): self
    {
        if (!$this->_messageTemplates) {
            $this->_messageTemplates = [
                self::PROTECTED_ATTR_HELPER_IN_TAG_ACTION_VAR
                    => Mage::helper('core')->__('Helper attributes should not be used in custom layout updates.'),
                self::PROTECTED_ATTR_JSON_IN_TAG_ACTION
                    => Mage::helper('core')->__('Custom layout updates cannot use the json attribute.'),
                self::XML_INVALID => Mage::helper('core')->__('XML data is invalid.'),
                self::INVALID_TEMPLATE_PATH => Mage::helper('core')->__(
                    'Invalid template path used in layout update.',
                ),
                self::INVALID_BLOCK_NAME => Mage::helper('core')->__('Disallowed block name for frontend.'),
                self::INVALID_XML_OBJECT_EXCEPTION
                    => Mage::helper('core')->__('XML object is not instance of "\Maho\Simplexml\Element".'),
            ];
        }
        return $this;
    }

    /**
     * Returns array of errors
     *
     * @return array<string>
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * Return $layoutUpdate when the validator accepts it, and an empty string when it does not.
     * The save validates the update, but an update saved before a rule existed must not run.
     */
    public function getValidLayoutUpdate(string $layoutUpdate): string
    {
        if (trim($layoutUpdate) === '') {
            return $layoutUpdate;
        }
        try {
            if ($this->isValid($layoutUpdate)) {
                return $layoutUpdate;
            }
        } catch (Exception) {
        }
        return '';
    }

    /**
     * Returns true if and only if $value meets the validation requirements
     */
    public function isValid(\Maho\Simplexml\Element|string $value): bool
    {
        $this->messages = [];

        if (is_string($value)) {
            $value = trim($value);
            try {
                $value = simplexml_load_string('<config>' . $value . '</config>', \Maho\Simplexml\Element::class);
            } catch (Exception) {
                $value = false;
            }
            if (!$value instanceof \Maho\Simplexml\Element) {
                $this->_error(self::XML_INVALID);
                return false;
            }
        }

        // The layout ignores namespaces, but XPath name tests do not match a namespaced node
        if ($value->xpath("//*[namespace-uri() != ''] | //@*[namespace-uri() != '']")) {
            $this->_error(self::XML_INVALID);
            return false;
        }

        // if layout update declare custom templates then validate their paths
        if ($templatePaths = $value->xpath('//*[@template]')) {
            try {
                $this->_validateTemplatePath($templatePaths);
            } catch (Exception) {
                $this->_error(self::INVALID_TEMPLATE_PATH);
                return false;
            }
        }

        // XPath expressions
        $xpathValidationExpression = $this->_getXpathValidationExpression();
        if (($xpathValidationExpression && $value->xpath($xpathValidationExpression))
            || $this->_hasTemplateMethod($value)
        ) {
            $this->_error(self::INVALID_TEMPLATE_PATH);
            return false;
        }

        // Protected expressions
        foreach ($this->_protectedExpressions as $key => $xpr) {
            if ($value->xpath($xpr)) {
                $this->_error($key);
                return false;
            }
        }

        // Disallowed blocks
        if ($this->_hasDisallowedBlock($value) || $this->hasSetAreaAction($value)) {
            $this->_error(self::INVALID_BLOCK_NAME);
            return false;
        }

        return true;
    }

    /**
     * Return true when an action calls setTemplate(), or calls setDataUsingMethod() with an argument
     * that contains "template".
     */
    protected function _hasTemplateMethod(\Maho\Simplexml\Element $xml): bool
    {
        foreach ($xml->xpath('//*[@method]') ?: [] as $node) {
            $method = $this->getMethodName((string) $node['method']);
            if ($method === 'settemplate') {
                return true;
            }
            if ($method !== 'setdatausingmethod') {
                continue;
            }
            foreach ($node->xpath('.//*') ?: [] as $argument) {
                if (str_contains(preg_replace('/[^a-z]/', '', strtolower((string) $argument)), 'template')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Return the method that an action calls, in lower case. PHP finds a method in any case and
     * accepts "Class::method".
     */
    protected function getMethodName(string $method): string
    {
        $method = strtolower(trim($method));
        if (str_contains($method, '::')) {
            $method = substr($method, strrpos($method, '::') + 2);
        }
        return $method;
    }

    /**
     * Return true when an action calls setArea(). Mage_Core_Block_Template::getTemplateArea() ignores the admin
     * area outside the admin, also when setData() or addData() writes the "area" key.
     */
    protected function hasSetAreaAction(\Maho\Simplexml\Element $xml): bool
    {
        return array_any(
            $xml->xpath('//@method') ?: [],
            fn(\Maho\Simplexml\Element $method): bool => $this->getMethodName((string) $method) === 'setarea',
        );
    }

    /**
     * Return each text and each attribute value of the update. For each argument that the "translate"
     * attribute of a node names, also return its translation: Mage_Core_Model_Layout::_translateLayoutNode()
     * translates the argument after this check.
     *
     * @return list<string>
     */
    protected function getValueCandidates(\Maho\Simplexml\Element $xml): array
    {
        $values = [];
        foreach ($xml->xpath('//* | //@*') ?: [] as $node) {
            $values[(string) $node] = true;
        }

        foreach ($xml->xpath('//*[@translate]') ?: [] as $node) {
            foreach ($this->getTranslatedValues($node) as $value) {
                $values[$value] = true;
            }
        }

        return array_map(strval(...), array_keys($values));
    }

    /**
     * Return each value that Mage_Core_Model_Layout::_translateLayoutNode() writes into the arguments
     * of $node, in the same order. The arguments are built as Mage_Core_Model_Layout::_generateAction()
     * builds them, so a path with an unused suffix and a path that the attribute repeats give the same
     * values as in the layout.
     *
     * @return list<string>
     */
    protected function getTranslatedValues(\Maho\Simplexml\Element $node): array
    {
        $moduleName = isset($node['module']) ? (string) $node['module'] : 'core';
        $args = (array) $node->children();
        unset($args['@attributes']);
        foreach ($args as $key => $arg) {
            if ($arg instanceof \Maho\Simplexml\Element) {
                $arr = [];
                foreach ($arg as $subkey => $value) {
                    $arr[(string) $subkey] = $value->asArray();
                }
                if ($arr !== []) {
                    $args[$key] = $arr;
                }
            }
        }

        $values = [];
        foreach (explode(' ', (string) $node['translate']) as $argumentPath) {
            $argumentHierarchy = explode('.', $argumentPath);
            $argumentStack = &$args;
            $canTranslate = true;
            while (is_array($argumentStack) && count($argumentStack) > 0) {
                $argumentName = array_shift($argumentHierarchy) ?? '';
                if (!isset($argumentStack[$argumentName])) {
                    $canTranslate = false;
                    break;
                }
                $argumentStack = &$argumentStack[$argumentName];
            }
            if ($canTranslate && is_string($argumentStack)) {
                try {
                    $argumentStack = Mage::helper($moduleName)->__($argumentStack);
                    $values[] = $argumentStack;
                } catch (Throwable) {
                    // The layout fails on the same helper before it calls the action
                }
            }
            unset($argumentStack);
        }

        return $values;
    }

    /**
     * Return true when a value of the update names an admin block (see isAdminhtmlBlock()), a disallowed
     * class or a subclass of one. Mage_Core_Model_Layout::_generateBlock() creates a block from the
     * "class" or the "type" attribute, and an action can create a block from an argument, as
     * addOptionRenderer() and addItemRender() do. So each value is checked as a block type.
     */
    protected function _hasDisallowedBlock(\Maho\Simplexml\Element $xml): bool
    {
        return array_any($this->getValueCandidates($xml), $this->isBlockTypeDisallowed(...));
    }

    /**
     * Return true when the block type or class name $blockType gives an admin block (see isAdminhtmlBlock()),
     * a disallowed class or a subclass of one.
     */
    public function isBlockTypeDisallowed(string $blockType): bool
    {
        $className = $this->_getBlockClassName($blockType);
        if ($className === '') {
            return false;
        }
        if ($this->isAdminhtmlBlock($className)) {
            return true;
        }
        $isClassName = $this->isClassName($className);
        foreach ($this->getDisallowedBlocks() as $blockName) {
            $disallowedClass = $this->_getBlockClassName((string) $blockName);
            if ($disallowedClass === '') {
                continue;
            }
            if (strcasecmp($className, $disallowedClass) === 0) {
                return true;
            }
            if ($isClassName && is_a($className, $disallowedClass, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return true when $className is an admin block: a core admin block ("adminhtml/..." gives
     * Mage_Adminhtml_Block_...), a class with "Block_Adminhtml" in its name, as the admin blocks of
     * other modules have, or a subclass of a class in $adminhtmlBlockClasses.
     */
    protected function isAdminhtmlBlock(string $className): bool
    {
        if (preg_match('/^Mage_Adminhtml_|[_\\\\]Block[_\\\\]Adminhtml(?:[_\\\\]|$)/i', $className) === 1) {
            return true;
        }
        if (!$this->isClassName($className)) {
            return false;
        }
        return array_any($this->adminhtmlBlockClasses, fn(string $adminhtmlBlockClass): bool => is_a($className, $adminhtmlBlockClass, true));
    }

    /**
     * Return true when $className is a valid PHP class name, so that is_a() can autoload it.
     */
    private function isClassName(string $className): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $className) === 1;
    }

    /**
     * Return the class name that the layout creates for a block type or a block class name.
     */
    protected function _getBlockClassName(string $blockType): string
    {
        $blockType = trim($blockType);
        if ($blockType === '') {
            return '';
        }

        return ltrim((string) Mage::getConfig()->getBlockClassName($blockType), '\\');
    }

    /**
     * @return array<string>
     */
    public function getDisallowedBlocks(): array
    {
        if (!count($this->_disallowedBlocks)) {
            $disallowedBlockConfig = Mage::getStoreConfig('validators/custom_layout/disallowed_block');
            if (is_array($disallowedBlockConfig)) {
                foreach (array_keys($disallowedBlockConfig) as $blockName) {
                    $this->_disallowedBlocks[] = $blockName;
                }
            }
        }
        return $this->_disallowedBlocks;
    }

    /**
     * @return array<string, string>
     */
    public function getProtectedExpressions(): array
    {
        return $this->_protectedExpressions;
    }

    /**
     * @param array<\Maho\Simplexml\Element> $templatePaths
     */
    public function validateTemplatePath(array $templatePaths): void
    {
        $this->_validateTemplatePath($templatePaths);
    }

    /**
     * @param array<\Maho\Simplexml\Element> $templatePaths
     * @throws Mage_Core_Exception
     */
    protected function _validateTemplatePath(array $templatePaths): void
    {
        foreach ($templatePaths as $path) {
            $path = $path->hasChildren()
                ? stripcslashes(trim((string) $path->children(), '"'))
                : (string) $path;
            if (str_contains($path, '..' . DS)) {
                throw new Mage_Core_Exception('Invalid template path: contains parent directory traversal');
            }
        }
    }

    /**
     * @return array<string>
     */
    public function getDisallowedXpathValidationExpression(): array
    {
        return $this->_disallowedXPathExpressions;
    }

    protected function _getXpathValidationExpression(): string
    {
        return implode(' | ', $this->_disallowedXPathExpressions);
    }

    /**
     * Set messages for validator
     *
     * @param array<string, string> $messages
     */
    public function setMessages(array $messages): static
    {
        // Merge any custom messages with existing templates
        $this->_messageTemplates = array_merge($this->_messageTemplates, $messages);
        return $this;
    }

    /**
     * Get XPath validation expression
     */
    public function getXpathValidationExpression(): string
    {
        return $this->_getXpathValidationExpression();
    }

    /**
     * Get XPath block validation expression
     */
    #[\Deprecated(message: 'isValid() checks the blocks with _hasDisallowedBlock()', since: '26.11')]
    public function getXpathBlockValidationExpression(): string
    {
        return $this->_getXpathBlockValidationExpression();
    }

    #[\Deprecated(message: 'isValid() checks the blocks with _hasDisallowedBlock()', since: '26.11')]
    protected function _getXpathBlockValidationExpression(): string
    {
        $disallowedBlocks = $this->getDisallowedBlocks();
        if (!count($disallowedBlocks)) {
            return '';
        }

        $expression = '';
        foreach ($disallowedBlocks as $key => $value) {
            if ($key > 0) {
                $expression .= ' | ';
            }
            $expression .= "//block[translate(@type, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz') = ";
            $expression .= "translate('$value', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')]";
        }
        return $expression;
    }

    /**
     * Add error message
     */
    protected function _error(string $messageKey): void
    {
        if (isset($this->_messageTemplates[$messageKey])) {
            $this->messages[] = $this->_messageTemplates[$messageKey];
        }
    }
}
