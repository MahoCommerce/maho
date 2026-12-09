<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2016-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Layout extends Maho\Simplexml\Config
{
    /**
     * Layout Update module
     */
    protected ?Mage_Core_Model_Layout_Update $_update = null;

    /**
     * Blocks registry
     *
     * @var array<string, Mage_Core_Block_Abstract>
     */
    protected array $_blocks = [];

    /**
     * Cache of block callbacks to output during rendering
     *
     * @var array<string, array{string, string}>
     */
    protected array $_output = [];

    /**
     * Layout area (f.e. admin, frontend)
     */
    protected ?string $_area = null;

    /**
     * Helper blocks cache for this layout
     *
     * @var array<string, object>
     */
    protected array $_helpers = [];

    /**
     * Flag to have blocks' output go directly to browser as oppose to return result
     */
    protected bool $_directOutput = false;

    /** @var list<array{block: string, method: string}> */
    protected array $invalidActions
        = [
            // explicitly not using class constant here Mage_Page_Block_Html_Topmenu_Renderer::class
            // if the class does not exists it breaks.
            ['block' => 'Mage_Page_Block_Html_Topmenu_Renderer', 'method' => 'render'],
            ['block' => 'Mage_Core_Block_Template', 'method' => 'fetchview'],
        ];

    /**
     * Class constructor
     */
    public function __construct()
    {
        $this->_elementClass = Mage::getConfig()->getModelClassName('core/layout_element');
        $this->loadString('<layout/>');
        $this->_update = Mage::getModel('core/layout_update');
        parent::__construct();
    }

    /**
     * Layout update instance
     */
    public function getUpdate(): ?Mage_Core_Model_Layout_Update
    {
        return $this->_update;
    }

    /**
     * Set layout area
     */
    public function setArea(?string $area): static
    {
        $this->_area = $area;
        return $this;
    }

    /**
     * Retrieve layout area
     */
    public function getArea(): ?string
    {
        return $this->_area;
    }

    /**
     * Declaring layout direct output flag
     */
    public function setDirectOutput(bool $flag): static
    {
        $this->_directOutput = $flag;
        return $this;
    }

    /**
     * Retrieve derect output flag
     */
    public function getDirectOutput(): bool
    {
        return $this->_directOutput;
    }

    /**
     * Generate the layout XML
     */
    public function generateXml(): static
    {
        if (!$this->loadString('<layout>' . trim($this->getUpdate()->asString()) . '</layout>')) {
            throw new \RuntimeException('The layout updates are not valid XML.');
        }
        $xml = $this->getNode();
        $removeInstructions = $xml->xpath('//remove');
        if (is_array($removeInstructions)) {
            foreach ($removeInstructions as $infoNode) {
                $attributes = $infoNode->attributes();
                $blockName = (string) $attributes->name;
                if ($blockName) {
                    $ignoreNodes = $xml->xpath("//block[@name='" . $blockName . "']");
                    if (!is_array($ignoreNodes)) {
                        continue;
                    }
                    $ignoreReferences = $xml->xpath("//reference[@name='" . $blockName . "']");
                    if (is_array($ignoreReferences)) {
                        $ignoreNodes = array_merge($ignoreNodes, $ignoreReferences);
                    }

                    foreach ($ignoreNodes as $block) {
                        if (isset($block->attributes()->ignore)) {
                            continue;
                        }
                        $acl = (string) $attributes->acl;
                        if ($acl && Mage::getSingleton('admin/session')->isAllowed($acl)) {
                            continue;
                        }
                        if (!isset($block->attributes()->ignore)) {
                            $block->addAttribute('ignore', '1');
                        }
                    }
                }
            }
        }
        return $this;
    }

    /**
     * Create layout blocks hierarchy from layout xml configuration
     */
    public function generateBlocks(?Maho\Simplexml\Element $parent = null): void
    {
        if (empty($parent)) {
            $parent = $this->getNode();
        }
        if (!$parent instanceof Mage_Core_Model_Layout_Element) {
            return;
        }
        foreach ($parent as $node) {
            $attributes = $node->attributes();
            if ((bool) $attributes->ignore) {
                continue;
            }
            switch ($node->getName()) {
                case 'block':
                    $this->_generateBlock($node, $parent);
                    $this->generateBlocks($node);
                    break;

                case 'reference':
                    $this->generateBlocks($node);
                    break;

                case 'action':
                    $this->_generateAction($node, $parent);
                    break;
            }
        }
    }

    /**
     * Add block object to layout based on xml node data
     */
    protected function _generateBlock(Maho\Simplexml\Element $node, Mage_Core_Model_Layout_Element $parent): static
    {
        if (!empty($node['class'])) {
            $className = (string) $node['class'];
        } else {
            $className = (string) $node['type'];
        }

        $blockName = (string) $node['name'];
        $profilerKey = 'BLOCK:create:' . $blockName;
        \Maho\Profiler::start($profilerKey);

        try {
            $block = $this->addBlock($className, $blockName);
            if (!$block) {
                return $this;
            }

            if (!empty($node['parent'])) {
                $parentBlock = $this->getBlock((string) $node['parent']);
            } else {
                $parentName = $parent->getBlockName();
                if (!empty($parentName)) {
                    $parentBlock = $this->getBlock($parentName);
                }
            }
            if (!empty($parentBlock)) {
                $alias = isset($node['as']) ? (string) $node['as'] : '';
                if (isset($node['before'])) {
                    $sibling = (string) $node['before'];
                    if ($sibling === '-') {
                        $sibling = '';
                    }
                    $parentBlock->insert($block, $sibling, false, $alias);
                } elseif (isset($node['after'])) {
                    $sibling = (string) $node['after'];
                    if ($sibling === '-') {
                        $sibling = '';
                    }
                    $parentBlock->insert($block, $sibling, true, $alias);
                } else {
                    $parentBlock->append($block, $alias);
                }
            }
            if (!empty($node['template'])) {
                $block->setTemplate((string) $node['template']);
            }

            if (!empty($node['output'])) {
                $method = (string) $node['output'];
                $this->addOutputBlock($blockName, $method);
            }
        } finally {
            \Maho\Profiler::stop($profilerKey);
        }

        return $this;
    }

    protected function _generateAction(Maho\Simplexml\Element $node, Mage_Core_Model_Layout_Element $parent): static
    {
        if (isset($node['ifconfig']) && ($configPath = (string) $node['ifconfig'])) {
            if (!Mage::getStoreConfigFlag($configPath)) {
                return $this;
            }
        }

        $method = (string) $node['method'];
        if (!empty($node['block'])) {
            $parentName = (string) $node['block'];
        } else {
            $parentName = $parent->getBlockName();
        }

        $profilerKey = 'BLOCK ACTION: ' . $parentName . ' -> ' . $method;
        \Maho\Profiler::start($profilerKey);

        if (!empty($parentName)) {
            $block = $this->getBlock($parentName);
        }
        if (!empty($block)) {
            $args = [];
            $repeated = [];
            foreach ($node->children() as $key => $arg) {
                if (isset($arg['helper'])) {
                    $helperName = explode('/', (string) $arg['helper']);
                    $helperMethod = array_pop($helperName);
                    $helperName = implode('/', $helperName);
                    $helperArgs = [];
                    foreach ($arg->children() as $helperArgName => $helperArg) {
                        $helperArgs[$helperArgName] = $this->_getActionArgumentValue($helperArg);
                    }
                    $value = call_user_func_array([Mage::helper($helperName), $helperMethod], $helperArgs);
                } else {
                    $value = $this->_getActionArgumentValue($arg);
                }
                if (!array_key_exists($key, $args)) {
                    $args[$key] = $value;
                } elseif (is_array($args[$key]) && array_is_list($args[$key]) && isset($repeated[$key])) {
                    $args[$key][] = $value;
                } else {
                    $args[$key] = [$args[$key], $value];
                    $repeated[$key] = true;
                }
            }

            if (isset($node['json'])) {
                $json = explode(' ', (string) $node['json']);
                foreach ($json as $arg) {
                    $args[$arg] = Mage::helper('core')->jsonDecode($args[$arg]);
                }
            }

            Mage::helper('core/security')->ensureBlockMethodAllowed($block, $method, $args);

            $this->_translateLayoutNode($node, $args);
            call_user_func_array([$block, $method], array_values($args));
        }

        \Maho\Profiler::stop($profilerKey);

        return $this;
    }

    /**
     * Read the value of one argument node of an <action>. A node with children gives an array, other nodes give
     * their text. The type attribute converts the text: int, float, bool or null.
     *
     * @return array<string, mixed>|bool|float|int|string|null
     * @throws Mage_Core_Exception when the text does not match the type
     */
    protected function _getActionArgumentValue(Maho\Simplexml\Element $arg): array|bool|float|int|string|null
    {
        if ($arg->hasChildren()) {
            $value = [];
            foreach ($arg->children() as $name => $child) {
                $value[(string) $name] = $child->asArray();
            }
            return $value;
        }
        $text = (string) $arg;
        $type = isset($arg['type']) ? (string) $arg['type'] : 'string';
        $value = match ($type) {
            'string' => $text,
            'int' => filter_var(trim($text), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            'float' => filter_var(trim($text), FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
            'bool' => trim($text) === '' ? false : filter_var(trim($text), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            'null' => null,
            default => throw new Mage_Core_Exception(sprintf('The layout argument "%s" has the unknown type "%s".', $arg->getName(), $type)),
        };
        if ($value === null && $type !== 'null') {
            throw new Mage_Core_Exception(sprintf('The layout argument "%s" is not a valid %s: "%s".', $arg->getName(), $type, $text));
        }
        return $value;
    }

    /**
     * Translate layout node
     *
     * @param array<string, mixed> $args
     **/
    protected function _translateLayoutNode(\Maho\Simplexml\Element $node, array &$args): void
    {
        if (isset($node['translate'])) {
            // Translate value by core module if module attribute was not set
            $moduleName = (isset($node['module'])) ? (string) $node['module'] : 'core';

            // Handle translations in arrays if needed
            $translatableArguments = explode(' ', (string) $node['translate']);
            foreach ($translatableArguments as $translatableArgumentName) {
                /*
                 * .(dot) character is used as a path separator in nodes hierarchy
                 * e.g. info.title means that Maho needs to translate value of <title> node
                 * that is a child of <info> node
                 */
                // @var $argumentHierarchy array - path to translatable item in $args array
                $argumentHierarchy = explode('.', $translatableArgumentName);
                $argumentStack = &$args;
                $canTranslate = true;
                while (is_array($argumentStack) && count($argumentStack) > 0) {
                    $argumentName = array_shift($argumentHierarchy);
                    if (isset($argumentStack[$argumentName])) {
                        /*
                         * Move to the next element in arguments hieracrhy
                         * in order to find target translatable argument
                         */
                        $argumentStack = &$argumentStack[$argumentName];
                    } else {
                        // Target argument cannot be found
                        $canTranslate = false;
                        break;
                    }
                }
                if ($canTranslate && is_string($argumentStack)) {
                    // $argumentStack is now a reference to target translatable argument so it can be translated
                    $argumentStack = Mage::helper($moduleName)->__($argumentStack);
                }
            }
        }
    }

    /**
     * Save block in blocks registry
     */
    public function setBlock(string $name, Mage_Core_Block_Abstract $block): static
    {
        $this->_blocks[$name] = $block;
        return $this;
    }

    /**
     * Remove block from registry
     */
    public function unsetBlock(string $name): static
    {
        unset($this->_blocks[$name]);
        return $this;
    }

    /**
     * Block Factory
     *
     * @param array<string, mixed> $attributes
     */
    public function createBlock(string|Mage_Core_Block_Abstract $type, ?string $name = '', array $attributes = []): Mage_Core_Block_Abstract|false
    {
        if ($type instanceof Mage_Core_Block_Abstract) {
            $block = $type;
        } else {
            try {
                $block = $this->_getBlockInstance($type, $attributes);
            } catch (Exception $e) {
                Mage::logException($e);
                return false;
            }
        }

        if (empty($name) || $name[0] === '.') {
            $block->setIsAnonymous(true);
            if (!empty($name)) {
                $block->setAnonSuffix(substr($name, 1));
            }
            $name = 'ANONYMOUS_' . count($this->_blocks);
        }

        $block->setType($type);
        $block->setNameInLayout($name);
        $block->addData($attributes);
        $block->setLayout($this);

        $this->_blocks[$name] = $block;
        Mage::dispatchEvent('core_layout_block_create_after', ['block' => $block]);
        return $this->_blocks[$name];
    }

    /**
     * Add a block to registry, create new object if needed
     */
    public function addBlock(Mage_Core_Block_Abstract|string $block, string $blockName): \Mage_Core_Block_Abstract|false
    {
        return $this->createBlock($block, $blockName);
    }

    /**
     * Create block object instance based on block type
     *
     * @param array<string, mixed> $attributes
     * @throws Mage_Core_Exception
     */
    protected function _getBlockInstance(string $type, array $attributes = []): Mage_Core_Block_Abstract
    {
        $className = Mage::getConfig()->getBlockClassName($type);
        if (!class_exists($className)) {
            Mage::throwException(Mage::helper('core')->__('Invalid block type: %s', $type));
        }
        $block = new $className($attributes);
        if (!$block instanceof Mage_Core_Block_Abstract) {
            Mage::throwException(Mage::helper('core')->__('Invalid block type: %s', $block::class));
        }
        return $block;
    }

    /**
     * Retrieve all blocks from registry as array
     *
     * @return Mage_Core_Block_Abstract[]
     */
    public function getAllBlocks(): array
    {
        return $this->_blocks;
    }

    /**
     * Get block object by name
     */
    public function getBlock(string $name): Mage_Core_Block_Abstract|false
    {
        return $this->_blocks[$name] ?? false;
    }

    public function addOutputBlock(string $blockName, string $method = 'toHtml'): static
    {
        //$this->_output[] = array($blockName, $method);
        $this->_output[$blockName] = [$blockName, $method];
        return $this;
    }

    public function removeOutputBlock(string $blockName): static
    {
        unset($this->_output[$blockName]);
        return $this;
    }

    /**
     * Get all blocks marked for output
     */
    public function getOutput(): string
    {
        $out = '';
        if (!empty($this->_output)) {
            foreach ($this->_output as $callback) {
                $out .= $this->getBlock($callback[0])->{$callback[1]}();
            }
        }

        return $out;
    }

    public function getMessagesBlock(): \Mage_Core_Block_Messages
    {
        $block = $this->getBlock('messages');
        if (!$block instanceof Mage_Core_Block_Messages) {
            $block = $this->createBlock('core/messages', 'messages');
        }
        if (!$block instanceof Mage_Core_Block_Messages) {
            throw new \RuntimeException('The core/messages block is not a messages block.');
        }
        return $block;
    }

    /**
     * @return Mage_Core_Block_Abstract|stdClass
     * @throws Mage_Core_Exception
     */
    public function getBlockSingleton(string $type): object
    {
        if (!isset($this->_helpers[$type])) {
            $className = Mage::getConfig()->getBlockClassName($type);
            if (!class_exists($className)) {
                Mage::throwException(Mage::helper('core')->__('Invalid block type: %s', $type));
            }
            $helper = new $className();
            if ($helper instanceof Mage_Core_Block_Abstract) {
                $helper->setLayout($this);
            }
            $this->_helpers[$type] = $helper;
        }
        return $this->_helpers[$type];
    }

    /**
     * Retrieve helper object
     */
    public function helper(string $name): Mage_Core_Helper_Abstract|false
    {
        $helper = Mage::helper($name);
        if ($helper === false) {
            return false;
        }
        return $helper->setLayout($this);
    }

    /**
     * Lookup module name for translation from current specified layout node
     *
     * Priorities:
     * 1) "module" attribute in the element
     * 2) "module" attribute in any ancestor element
     * 3) layout handle name - first 1 or 2 parts (namespace is determined automatically)
     */
    public static function findTranslationModuleName(\Maho\Simplexml\Element $node): string
    {
        $result = $node->getAttribute('module');
        if ($result) {
            return (string) $result;
        }
        /** @var \Maho\Simplexml\Element $element */
        foreach (array_reverse($node->xpath('ancestor::*[@module]')) as $element) {
            $result = $element->getAttribute('module');
            if ($result) {
                return (string) $result;
            }
        }
        foreach ($node->xpath('ancestor-or-self::*[last()-1]') as $handle) {
            $name = Mage::getConfig()->determineOmittedNamespace($handle->getName());
            if ($name) {
                return $name;
            }
        }
        return 'core';
    }
}
