<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * Base Content Block class
 *
 * For block generation you must define Data source class, data source class method,
 * parameters array and block template
 *
 * @method $this setType(string $value)
 * @method bool hasWrapperMustBeVisible()
 *
 * @phpstan-import-type RouteParams from Mage_Core_Model_Url
 */
abstract class Mage_Core_Block_Abstract extends \Maho\DataObject
{
    public const string CACHE_KEY_PREFIX = 'BLOCK_';
    /**
     * Cache group Tag
     */
    public const string CACHE_GROUP = 'block_html';

    public const string CACHE_TAGS_DATA_KEY = 'cache_tags';

    /**
     * Block name in layout
     *
     * @var string
     */
    protected $_nameInLayout;

    /**
     * Parent layout of the block
     *
     * @var Mage_Core_Model_Layout
     */
    protected $_layout;

    /**
     * Parent block
     *
     * @var Mage_Core_Block_Abstract
     */
    protected $_parent;

    /**
     * Short alias of this block that was referred from parent
     *
     * @var string
     */
    protected $_alias;

    /**
     * Suffix for name of anonymous block
     *
     * @var string
     */
    protected $_anonSuffix;

    /**
     * Contains references to child block objects
     *
     * @var Mage_Core_Block_Abstract[]
     */
    protected $_children = [];

    /**
     * The names in layout of the children, in their sort order
     *
     * @var list<string>
     */
    protected $_sortedChildren = [];

    /**
     * The HTML of each child block, by child alias
     *
     * @var array<string, string>
     */
    protected $_childrenHtmlCache = [];

    /**
     * The aliases of the child blocks in each group, by group name
     *
     * @var array<string, list<string>>
     */
    protected $_childGroups = [];

    /**
     * Request object
     *
     * @var Mage_Core_Controller_Request_Http
     */
    protected $_request;

    /**
     * Messages block instance
     *
     * @var Mage_Core_Block_Messages|null
     */
    protected $_messagesBlock = null;

    /**
     * Whether this block was not explicitly named
     *
     * @var bool
     */
    protected $_isAnonymous = false;

    /**
     * Parent block
     *
     * @var Mage_Core_Block_Abstract
     */
    protected $_parentBlock;

    /**
     * Block html frame open tag
     * @var string
     */
    protected $_frameOpenTag;

    /**
     * Block html frame close tag
     * @var string
     */
    protected $_frameCloseTag;

    /**
     * Url object
     *
     * @var Mage_Core_Model_Url
     */
    protected static $_urlModel;

    /**
     * @var \Maho\DataObject
     */
    private static $_transportObject;

    /**
     * The sort instructions that insert() writes for a child that it puts next to a sibling, by child name.
     * Each instruction holds the name of the sibling, true when the child goes after the sibling,
     * and true when the child already has its place next to the sibling.
     *
     * @var array<string, array{string, bool, bool}>
     */
    protected $_sortInstructions = [];

    /**
     * Factory instance
     *
     * @var Mage_Core_Model_Factory|null
     */
    protected $_factory;

    /**
     * Application instance
     *
     * @var Mage_Core_Model_App|null
     */
    protected $_app;

    /**
     * Translation helper instance
     *
     * @var Mage_Core_Helper_Abstract|null
     */
    protected $_translationHelper = null;

    /**
     * Initialize factory instance
     *
     * @param array<string, mixed> $args the initial data of the block, which can hold any value
     */
    public function __construct(array $args = [])
    {
        if (!empty($args['core_factory']) && ($args['core_factory'] instanceof Mage_Core_Model_Factory)) {
            $this->_factory = $args['core_factory'];
        }
        if (!empty($args['app']) && ($args['app'] instanceof Mage_Core_Model_App)) {
            $this->_app = $args['app'];
        }
        parent::__construct($args);
    }

    /**
     * Retrieve factory instance
     *
     * @return Mage_Core_Model_Factory
     */
    protected function _getFactory()
    {
        return $this->_factory ?? Mage::getSingleton('core/factory');
    }

    /**
     * Retrieve application instance
     *
     * @return Mage_Core_Model_App
     */
    protected function _getApp()
    {
        return $this->_app ?? Mage::app();
    }

    /**
     * Retrieve request object
     *
     * @return Mage_Core_Controller_Request_Http
     * @throws Exception
     */
    public function getRequest()
    {
        $controller = $this->_getApp()->getFrontController();
        if ($controller) {
            $this->_request = $controller->getRequest();
        } else {
            throw new Exception(Mage::helper('core')->__("Can't retrieve request object"));
        }
        return $this->_request;
    }

    /**
     * Retrieve parent block
     *
     * @return self|null
     */
    public function getParentBlock()
    {
        return $this->_parentBlock;
    }

    /**
     * Set parent block
     *
     * @return  $this
     */
    public function setParentBlock(Mage_Core_Block_Abstract $block)
    {
        $this->_parentBlock = $block;
        return $this;
    }

    /**
     * Retrieve current action object
     *
     * @return Mage_Core_Controller_Varien_Action
     */
    public function getAction()
    {
        return $this->_getApp()->getFrontController()->getAction();
    }

    /**
     * Set layout object
     *
     * @return  $this
     */
    public function setLayout(Mage_Core_Model_Layout $layout)
    {
        $this->_layout = $layout;
        Mage::dispatchEvent('core_block_abstract_prepare_layout_before', ['block' => $this]);
        $this->_prepareLayout();
        Mage::dispatchEvent('core_block_abstract_prepare_layout_after', ['block' => $this]);
        return $this;
    }

    /**
     * Preparing global layout
     *
     * You can redefine this method in child classes for changing layout
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        return $this;
    }

    /**
     * Retrieve layout object
     *
     * @return Mage_Core_Model_Layout
     */
    public function getLayout()
    {
        return $this->_layout;
    }

    /**
     * Check if block is using auto generated (Anonymous) name
     * @return bool
     */
    public function getIsAnonymous()
    {
        return $this->_isAnonymous;
    }

    /**
     * Set the anonymous flag
     *
     * @param  bool $flag
     * @return $this
     */
    public function setIsAnonymous($flag)
    {
        $this->_isAnonymous = (bool) $flag;
        return $this;
    }

    /**
     * Returns anonymous block suffix
     *
     * @return string
     */
    public function getAnonSuffix()
    {
        return $this->_anonSuffix;
    }

    /**
     * Set anonymous suffix for current block
     *
     * @param string $suffix
     * @return $this
     */
    public function setAnonSuffix($suffix)
    {
        $this->_anonSuffix = $suffix;
        return $this;
    }

    /**
     * Returns block alias
     *
     * @return string
     */
    public function getBlockAlias()
    {
        return $this->_alias;
    }

    /**
     * Set block alias
     *
     * @param string $alias
     * @return $this
     */
    public function setBlockAlias($alias)
    {
        $this->_alias = $alias;
        return $this;
    }

    /**
     * Set block's name in layout and unsets previous link if such exists.
     *
     * @param string $name
     * @return $this
     */
    public function setNameInLayout($name)
    {
        if (!empty($this->_nameInLayout) && $this->getLayout()) {
            $this->getLayout()->unsetBlock($this->_nameInLayout)
                ->setBlock($name, $this);
        }
        $this->_nameInLayout = $name;
        return $this;
    }

    /**
     * Retrieve the names in layout of the children, in their sort order.
     *
     * @return list<string>
     */
    public function getSortedChildren()
    {
        $this->sortChildren();
        return $this->_sortedChildren;
    }

    /**
     * Set block attribute value
     *
     * Wrapper for method "setData"
     *
     * @param   string|array<string, mixed> $name
     * @param   mixed $value
     * @return  $this
     */
    public function setAttribute($name, $value = null)
    {
        return $this->setData($name, $value);
    }

    /**
     * Set child block
     *
     * @param   string $alias
     * @param   Mage_Core_Block_Abstract $block
     * @return  $this
     */
    public function setChild($alias, $block)
    {
        if (is_string($block)) {
            $block = $this->getLayout()->getBlock($block);
        }
        if (!$block) {
            return $this;
        }

        if ($block->getIsAnonymous()) {
            $suffix = $block->getAnonSuffix();
            if (empty($suffix)) {
                $suffix = 'child' . count($this->_children);
            }
            $blockName = $this->getNameInLayout() . '.' . $suffix;

            if ($this->getLayout()) {
                $this->getLayout()->unsetBlock($block->getNameInLayout())
                    ->setBlock($blockName, $block);
            }

            $block->setNameInLayout($blockName);
            $block->setIsAnonymous(false);

            if (empty($alias)) {
                $alias = $blockName;
            }
        }

        $block->setParentBlock($this);
        $block->setBlockAlias($alias);
        $this->_children[$alias] = $block;
        return $this;
    }

    /**
     * Unset child block
     *
     * @param  string $alias
     * @return $this
     */
    public function unsetChild($alias)
    {
        if (isset($this->_children[$alias])) {
            $block = $this->_children[$alias];
            $name = $block->getNameInLayout();
            unset($this->_children[$alias]);
            $key = array_search($name, $this->_sortedChildren);
            if ($key !== false) {
                array_splice($this->_sortedChildren, $key, 1);
            }
        }

        return $this;
    }

    /**
     * Call a child and unset it, if callback matched result
     *
     * $params will pass to child callback
     * $params may be array, if called from layout with elements with same name, for example:
     * ...<foo>value_1</foo><foo>value_2</foo><foo>value_3</foo>
     *
     * Or, if called like this:
     * ...<foo>value_1</foo><bar>value_2</bar><baz>value_3</baz>
     * - then it will be $params1, $params2, $params3
     *
     * It is no difference anyway, because they will be transformed in appropriate way.
     *
     * @param string $alias
     * @param string $callback
     * @param mixed $result
     * @param list<string>|string $params the arguments for $callback, or only the first argument when the
     *                                    layout puts each argument in its own element
     * @return $this
     */
    public function unsetCallChild($alias, $callback, $result, $params)
    {
        $args = func_get_args();
        $child = $this->getChild($alias);
        if ($child) {
            $alias = array_shift($args);
            $callback = array_shift($args);
            $result = (string) array_shift($args);
            if (!is_array($params)) {
                $params = $args;
            }

            Mage::helper('core/security')->ensureBlockMethodAllowed($child, $callback, $params);
            if ($result == call_user_func_array([&$child, $callback], $params)) {
                $this->unsetChild($alias);
            }
        }
        return $this;
    }

    /**
     * Unset all children blocks
     *
     * @return $this
     */
    public function unsetChildren()
    {
        $this->_children = [];
        $this->_sortedChildren = [];
        return $this;
    }

    /**
     * Retrieve child block by name
     *
     * @param  string $name
     * @return mixed
     */
    public function getChild($name = '')
    {
        if ($name === '') {
            return $this->_children;
        }
        return $this->_children[$name] ?? false;
    }

    /**
     * Retrieve child block HTML
     *
     * @param   string $name
     * @param   bool $useCache
     * @param   bool $sorted
     * @return  string
     */
    public function getChildHtml($name = '', $useCache = true, $sorted = false)
    {
        if ($name === '') {
            if ($sorted) {
                $children = [];
                foreach ($this->getSortedChildren() as $childName) {
                    $children[$childName] = $this->getLayout()->getBlock($childName);
                }
            } else {
                $children = $this->getChild();
            }
            $out = '';
            foreach ($children as $child) {
                $out .= $this->_getChildHtml($child->getBlockAlias(), $useCache);
            }
            return $out;
        }
        return $this->_getChildHtml($name, $useCache);
    }

    /**
     * @param string $name          Parent block name
     * @param string $childName     OPTIONAL Child block name
     * @param bool $useCache        OPTIONAL Use cache flag
     * @param bool $sorted          OPTIONAL @see getChildHtml()
     * @return string
     */
    public function getChildChildHtml($name, $childName = '', $useCache = true, $sorted = false)
    {
        if (empty($name)) {
            return '';
        }
        $child = $this->getChild($name);
        if (!$child) {
            return '';
        }
        return $child->getChildHtml($childName, $useCache, $sorted);
    }

    /**
     * Obtain sorted child blocks
     *
     * @return Mage_Core_Block_Abstract[]
     */
    public function getSortedChildBlocks()
    {
        $children = [];
        foreach ($this->getSortedChildren() as $childName) {
            $children[$childName] = $this->getLayout()->getBlock($childName);
        }
        return $children;
    }

    /**
     * Retrieve child block HTML
     *
     * @param   string $name
     * @param   bool $useCache
     * @return  string
     */
    protected function _getChildHtml($name, $useCache = true)
    {
        if ($useCache && isset($this->_childrenHtmlCache[$name])) {
            return $this->_childrenHtmlCache[$name];
        }

        $child = $this->getChild($name);

        if (!$child) {
            $html = '';
        } else {
            $this->_beforeChildToHtml($name, $child);
            $html = $child->toHtml();
        }

        $this->_childrenHtmlCache[$name] = $html;
        return $html;
    }

    /**
     * Prepare child block before generate html
     *
     * @param   string $name
     * @param   Mage_Core_Block_Abstract $child
     */
    protected function _beforeChildToHtml($name, $child): void {}

    /**
     * Retrieve block html
     *
     * @param   string $name
     * @return  string
     */
    public function getBlockHtml($name)
    {
        if (!($layout = $this->getLayout()) && !($layout = $this->getAction()->getLayout())) {
            return '';
        }
        if (!($block = $layout->getBlock($name))) {
            return '';
        }
        return $block->toHtml();
    }

    /**
     * Insert child block
     *
     * @param   Mage_Core_Block_Abstract|string $block
     * @param   string $siblingName
     * @param   bool $after
     * @param   string $alias
     * @return  object $this
     */
    public function insert($block, $siblingName = '', $after = false, $alias = '')
    {
        if (is_string($block)) {
            $block = $this->getLayout()->getBlock($block);
        }
        if (!$block) {
            return $this;
        }
        if ($block->getIsAnonymous()) {
            $this->setChild('', $block);
            $name = $block->getNameInLayout();
        } elseif ($alias != '') {
            $this->setChild($alias, $block);
            $name = $block->getNameInLayout();
        } else {
            $name = $block->getNameInLayout();
            $this->setChild($name, $block);
        }

        $existingKey = array_search($name, $this->_sortedChildren);
        if ($existingKey !== false) {
            array_splice($this->_sortedChildren, $existingKey, 1);
        }

        if ($siblingName === '') {
            if ($after) {
                $this->_sortedChildren[] = $name;
            } else {
                array_unshift($this->_sortedChildren, $name);
            }
        } else {
            $key = array_search($siblingName, $this->_sortedChildren);
            if ($key !== false) {
                if ($after) {
                    $key++;
                }
                array_splice($this->_sortedChildren, $key, 0, $name);
            } else {
                if ($after) {
                    $this->_sortedChildren[] = $name;
                } else {
                    array_unshift($this->_sortedChildren, $name);
                }
            }

            $this->_sortInstructions[$name] = [$siblingName, (bool) $after, $key !== false];
        }

        return $this;
    }

    /**
     * Sort block's children
     *
     * @param bool $force force re-sort all children
     * @return $this
     */
    public function sortChildren($force = false)
    {
        foreach ($this->_sortInstructions as $name => $list) {
            [$siblingName, $after, $exists] = $list;
            if ($exists && !$force) {
                continue;
            }
            $this->_sortInstructions[$name][2] = true;

            $index = array_search($name, $this->_sortedChildren);
            $siblingKey = array_search($siblingName, $this->_sortedChildren);

            if ($index === false || $siblingKey === false) {
                continue;
            }

            if ($after) {
                // insert after block
                if ($index == $siblingKey + 1) {
                    continue;
                }
                // remove sibling from array
                array_splice($this->_sortedChildren, $index, 1, []);
                // insert sibling after
                array_splice($this->_sortedChildren, $siblingKey + 1, 0, [$name]);
            } else {
                // insert before block
                if ($index == $siblingKey - 1) {
                    continue;
                }
                // remove sibling from array
                array_splice($this->_sortedChildren, $index, 1, []);
                // insert sibling after
                array_splice($this->_sortedChildren, $siblingKey, 0, [$name]);
            }
        }

        return $this;
    }

    /**
     * Append child block
     *
     * @param   Mage_Core_Block_Abstract|string $block
     * @param   string $alias
     * @return  $this
     */
    public function append($block, $alias = '')
    {
        $this->insert($block, '', true, $alias);
        return $this;
    }

    /**
     * Make sure specified block will be registered in the specified child groups
     *
     * @param string $groupName
     */
    public function addToChildGroup($groupName, Mage_Core_Block_Abstract $child): void
    {
        $this->_childGroups[$groupName] ??= [];
        if (!in_array($child->getBlockAlias(), $this->_childGroups[$groupName])) {
            $this->_childGroups[$groupName][] = $child->getBlockAlias();
        }
    }

    /**
     * Add self to the specified group of parent block
     *
     * @param string $groupName
     * @return $this
     */
    public function addToParentGroup($groupName)
    {
        $this->getParentBlock()->addToChildGroup($groupName, $this);
        return $this;
    }

    /**
     * Get a group of child blocks
     *
     * Returns an array of <alias> => <block>
     * or an array of <alias> => <callback_result>
     * The callback currently supports only $this methods and passes the alias as parameter
     *
     * @param string $groupName
     * @param string|null $callback
     * @param bool $skipEmptyResults
     * @return ($callback is null ? array<string, Mage_Core_Block_Abstract> : array<string, mixed>)
     */
    public function getChildGroup($groupName, $callback = null, $skipEmptyResults = true)
    {
        $result = [];
        if (!isset($this->_childGroups[$groupName])) {
            return $result;
        }
        foreach ($this->getSortedChildBlocks() as $block) {
            $alias = $block->getBlockAlias();
            if (in_array($alias, $this->_childGroups[$groupName])) {
                if ($callback) {
                    Mage::helper('core/security')->ensureBlockMethodAllowed($this, $callback, [$alias]);
                    $row = $this->$callback($alias);
                    if (!$skipEmptyResults || $row) {
                        $result[$alias] = $row;
                    }
                } else {
                    $result[$alias] = $block;
                }
            }
        }
        return $result;
    }

    /**
     * Get a value from child block by specified key
     *
     * @param string $alias
     * @param string $key
     * @return mixed|void
     */
    public function getChildData($alias, $key = '')
    {
        $child = $this->getChild($alias);
        if ($child) {
            return $child->getData($key);
        }
        return null;
    }

    /**
     * Before rendering html, but after trying to load cache
     *
     * @return $this
     */
    protected function _beforeToHtml()
    {
        return $this;
    }

    /**
     * Specify block output frame tags
     *
     * @param string $openTag
     * @param string $closeTag
     * @return $this
     */
    public function setFrameTags($openTag, $closeTag = null)
    {
        $this->_frameOpenTag = $openTag;
        if ($closeTag) {
            $this->_frameCloseTag = $closeTag;
        } else {
            $this->_frameCloseTag = '/' . $openTag;
        }
        return $this;
    }

    /**
     * Produce and return block's html output
     *
     * It is a final method, but you can override _toHtml() method in descendants if needed.
     *
     * @return string
     */
    final public function toHtml()
    {
        $blockName = $this->getNameInLayout() ?: static::class;
        $timerName = 'BLOCK:render:' . $blockName;
        // Attributes are built lazily: this runs for every block on every page
        \Maho\Profiler::start($timerName, fn(): array => [
            'block.class' => static::class,
            'block.name' => $blockName,
            'block.template' => $this->getTemplate() ?: '',
        ]);

        try {
            Mage::dispatchEvent('core_block_abstract_to_html_before', ['block' => $this]);
            if (Mage::getStoreConfig('advanced/modules_disable_output/' . $this->getModuleName())) {
                return '';
            }
            $html = $this->_loadCache();
            if ($html === false) {
                $this->_beforeToHtml();
                $html = $this->_toHtml();
                $this->_saveCache($html);
            }
            $html = $this->_afterToHtml($html);

            /**
             * Check framing options
             */
            if ($this->_frameOpenTag) {
                $html = '<' . $this->_frameOpenTag . '>' . $html . '<' . $this->_frameCloseTag . '>';
            }

            /**
             * Use single transport object instance for all blocks
             */
            if (self::$_transportObject === null) {
                self::$_transportObject = new \Maho\DataObject();
            }
            self::$_transportObject->setHtml($html);
            Mage::dispatchEvent(
                'core_block_abstract_to_html_after',
                ['block' => $this, 'transport' => self::$_transportObject],
            );
            $html = self::$_transportObject->getHtml();

            return $html;
        } finally {
            \Maho\Profiler::stop($timerName);
        }
    }

    /**
     * Processing block html after rendering
     *
     * @param   string $html
     * @return  string
     */
    protected function _afterToHtml($html)
    {
        return $html;
    }

    /**
     * Override this method in descendants to produce html
     *
     * @return string
     */
    protected function _toHtml()
    {
        return '';
    }

    /**
     * Returns url model class name
     *
     * @return string
     */
    protected function _getUrlModelClass()
    {
        return 'core/url';
    }

    /**
     * Create and return url object
     *
     * @return Mage_Core_Model_Url
     */
    protected function _getUrlModel()
    {
        $model = Mage::getModel($this->_getUrlModelClass());
        assert($model instanceof \Mage_Core_Model_Url);
        return $model;
    }

    /**
     * Generate url by route and parameters
     *
     * @param   string $route
     * @param   RouteParams $params
     * @return  string
     */
    public function getUrl($route = '', $params = [])
    {
        return $this->_getUrlModel()->getUrl($route, $params);
    }

    /**
     * Generate base64-encoded url by route and parameters
     *
     * @param   string $route
     * @param   RouteParams $params
     * @return  string
     */
    public function getUrlBase64($route = '', $params = [])
    {
        return Mage::helper('core')->urlEncode($this->getUrl($route, $params));
    }

    /**
     * Generate url-encoded url by route and parameters
     *
     * @param   string $route
     * @param   RouteParams $params
     * @return  string
     */
    public function getUrlEncoded($route = '', $params = [])
    {
        return Mage::helper('core')->urlEncode($this->getUrl($route, $params));
    }

    /**
     * Retrieve url of skins file
     *
     * @param   string $file path to file in skin
     * @param   array{_area?: string, _package?: string, _theme?: string, _secure?: bool} $params the area, the
     *          design package and the theme to read the file from, and true for a secure URL
     * @return  string
     */
    public function getSkinUrl($file = null, array $params = [])
    {
        return Mage::getDesign()->getSkinUrl($file, $params);
    }

    /**
     * Retrieve messages block
     *
     * @return Mage_Core_Block_Messages
     */
    public function getMessagesBlock()
    {
        if (is_null($this->_messagesBlock)) {
            return $this->getLayout()->getMessagesBlock();
        }
        return $this->_messagesBlock;
    }

    /**
     * Set messages block
     *
     * @return  $this
     */
    public function setMessagesBlock(Mage_Core_Block_Messages $block)
    {
        $this->_messagesBlock = $block;
        return $this;
    }

    /**
     * Return block helper
     *
     * @param string $type
     * @return Mage_Core_Block_Abstract
     */
    public function getHelper($type)
    {
        return $this->getLayout()->getBlockSingleton($type);
    }

    /**
     * Returns helper object
     *
     * @param string $name
     * @return Mage_Core_Helper_Abstract
     */
    public function helper($name)
    {
        if ($this->getLayout()) {
            return $this->getLayout()->helper($name);
        }
        return Mage::helper($name);
    }

    /**
     * Retrieve formatting date
     *
     * @param string|int|DateTimeInterface|null $date
     * @param string $format
     * @param bool $withTime
     * @return string
     */
    public function formatDate($date = null, $format = Mage_Core_Model_Locale::FORMAT_TYPE_SHORT, $withTime = false)
    {
        /** @var Mage_Core_Helper_Data $helper */
        $helper = $this->helper('core');
        return $helper->formatDate($date, $format, $withTime);
    }

    /**
     * Retrieve formatting timezone date
     *
     * @param string|int|DateTimeInterface|null $date
     */
    public function formatTimezoneDate(
        $date = null,
        string $format = Mage_Core_Model_Locale::FORMAT_TYPE_SHORT,
        bool $withTime = false,
        bool $useTimezone = true,
    ): string {
        /** @var Mage_Core_Helper_Data $helper */
        $helper = $this->helper('core');
        return $helper->formatTimezoneDate($date, $format, $withTime, $useTimezone);
    }

    /**
     * Retrieve formatting time
     *
     * @param   string|DateTimeInterface|null $time
     * @param   string $format
     * @param   bool $showDate
     * @return  string
     */
    public function formatTime($time = null, $format = Mage_Core_Model_Locale::FORMAT_TYPE_SHORT, $showDate = false)
    {
        /** @var Mage_Core_Helper_Data $helper */
        $helper = $this->helper('core');
        return $helper->formatTime($time, $format, $showDate);
    }

    /**
     * @param string $role ARIA role, see https://developer.mozilla.org/en-US/docs/Web/Accessibility/ARIA/Reference/Roles
     */
    public function getIconSvg(string $name, string $variant = 'outline', string $role = 'none'): string
    {
        return $this->helper('core')->getIconSvg($name, $variant, $role);
    }

    /**
     * @param array<string, string> $attributes the values of the SVG attributes to replace, by attribute name
     */
    public function getIconDataUrl(string $name, string $variant = 'outline', array $attributes = []): string
    {
        $svg = $this->getIconSvg($name, $variant);

        if ($attributes) {
            $attributesSearch = $attributesReplace = [];
            foreach ($attributes as $key => $value) {
                $attributesSearch[] = "/$key=\".*?\"/";
                $attributesReplace[] = "$key=\"$value\"";
            }
            $svg = preg_replace($attributesSearch, $attributesReplace, $svg);
        }

        return "url('data:image/svg+xml,{$svg}')";
    }

    /**
     * Retrieve module name of block
     *
     * @return string
     */
    public function getModuleName()
    {
        $module = $this->getData('module_name');
        if (is_null($module)) {
            $class = static::class;
            $module = strstr($class, '_Block', true) ?: '';
            $this->setData('module_name', $module);
        }
        return $module;
    }

    /**
     * Helper getter for translations
     *
     * @return Mage_Core_Helper_Abstract
     */
    public function getTranslationHelper()
    {
        return $this->_translationHelper ?? $this->helper('core');
    }

    /**
     * Helper setter for translations
     *
     * @param Mage_Core_Helper_Abstract $helper
     * @return $this
     */
    public function setTranslationHelper($helper)
    {
        if ($helper instanceof Mage_Core_Helper_Abstract) {
            $this->_translationHelper = $helper;
        }
        return $this;
    }

    /**
     * Translate block sentence
     *
     * @return string
     */
    public function __()
    {
        $args = func_get_args();
        if ($this->_translationHelper instanceof Mage_Core_Helper_Abstract) {
            return $this->_translationHelper->__(...$args);
        }
        $expr = new Mage_Core_Model_Translate_Expr((string) array_shift($args), $this->getModuleName());
        array_unshift($args, $expr);
        return $this->_getApp()->getTranslator()->translate($args);
    }

    /**
     * Escape html entities
     *
     * @param null|string|string[] $data
     * @param null|string[] $allowedTags
     * @return ($data is array ? array<?string> : ?string)
     */
    public function escapeHtml($data, $allowedTags = null)
    {
        return $this->helper('core')->escapeHtml($data, $allowedTags);
    }

    /**
     * Wrapper for escapeHtml() function with keeping original value
     *
     * @param string[]|null $allowedTags
     * @see Mage_Core_Model_Security_HtmlEscapedString::getUnescapedValue()
     */
    public function escapeHtmlAsObject(string $data, ?array $allowedTags = null): Mage_Core_Model_Security_HtmlEscapedString
    {
        return new Mage_Core_Model_Security_HtmlEscapedString($data, $allowedTags);
    }

    /**
     * Wrapper for escapeHtml() function with keeping original value
     *
     * @param string[] $data
     * @param string[]|null $allowedTags
     * @return Mage_Core_Model_Security_HtmlEscapedString[]
     *
     *  @see Mage_Core_Model_Security_HtmlEscapedString::getUnescapedValue()
     */
    public function escapeHtmlArrayAsObject(array $data, ?array $allowedTags = null): array
    {
        $result = [];
        foreach ($data as $key => $string) {
            $result[$key] = $this->escapeHtmlAsObject($string, $allowedTags);
        }

        return $result;
    }

    /**
     * Wrapper for standard strip_tags() function with extra functionality for html entities
     *
     * @param string $data
     * @param string $allowableTags
     * @param bool $allowHtmlEntities
     * @return string
     */
    public function stripTags($data, $allowableTags = null, $allowHtmlEntities = false)
    {
        return $this->helper('core')->stripTags($data, $allowableTags, $allowHtmlEntities);
    }

    /**
     * Escape html entities in url
     *
     * @param string $data
     * @return string
     */
    public function escapeUrl($data)
    {
        return $this->helper('core')->escapeUrl($data);
    }

    /**
     * Escape quotes inside html attributes
     * Use $addSlashes = false for escaping js that inside html attribute (onClick, onSubmit etc)
     *
     * @param  string $data
     * @param  bool $addSlashes
     * @return string
     */
    public function quoteEscape($data, $addSlashes = false)
    {
        return $this->helper('core')->quoteEscape($data, $addSlashes);
    }

    /** @see Mage_Core_Helper_Abstract::jsEscape() */
    public function jsEscape(mixed $data): string
    {
        return $this->helper('core')->jsEscape($data);
    }

    /** @see Mage_Core_Helper_Abstract::jsQuoteEscape() */
    public function jsQuoteEscape(string $data, string $quote = '\''): string
    {
        return $this->helper('core')->jsQuoteEscape($data, $quote);
    }

    /**
     * Encode the mixed $valueToEncode into the JSON format
     *
     * @see Mage_Core_Helper_Data::jsonEncode()
     */
    public function jsonEncode(mixed $valueToEncode): string
    {
        return Mage::helper('core')->jsonEncode($valueToEncode);
    }

    /**
     * Decodes the given $encodedValue string which is encoded in the JSON format
     *
     * @see Mage_Core_Helper_Data::jsonDecode()
     * @throws JsonException
     */
    public function jsonDecode(string $encodedValue, bool $associative = true): mixed
    {
        return Mage::helper('core')->jsonDecode($encodedValue, $associative);
    }

    /**
     * Alias for getName method.
     *
     * @return string
     */
    public function getNameInLayout()
    {
        return $this->_nameInLayout;
    }

    /**
     * Get children blocks count
     * @return int
     */
    public function countChildren()
    {
        return count($this->_children);
    }

    /**
     * Get cache key informative items
     * Provide string array key to share specific info item with FPC placeholder
     *
     * @return array<int|string, mixed>
     */
    public function getCacheKeyInfo()
    {
        return [
            $this->getNameInLayout(),
        ];
    }

    /**
     * Get Key for caching block content
     *
     * @return string
     */
    public function getCacheKey()
    {
        if ($this->hasData('cache_key')) {
            $cacheKey = $this->getData('cache_key');
            if (!str_starts_with($cacheKey, self::CACHE_KEY_PREFIX)) {
                $cacheKey = self::CACHE_KEY_PREFIX . $cacheKey;
                $this->setData('cache_key', $cacheKey);
            }

            return $cacheKey;
        }
        /**
         * don't prevent recalculation by saving generated cache key
         * because of ability to render single block instance with different data
         */
        $key = $this->getCacheKeyInfo();
        //ksort($key);  // ignore order
        $key = array_values($key); // ignore array keys
        $key = implode('|', $key);
        $key = sha1($key);
        return $key;
    }

    /**
     * Get tags array for saving cache
     *
     * @return array<int|string, mixed>
     */
    public function getCacheTags()
    {
        $tagsCache = $this->_getApp()->loadCache($this->_getTagsCacheKey());
        if ($tagsCache) {
            $tags = json_decode($tagsCache);
        }
        if (!isset($tags) || !is_array($tags) || empty($tags)) {
            $tags = $this->hasData(self::CACHE_TAGS_DATA_KEY) ? $this->getData(self::CACHE_TAGS_DATA_KEY) : [];
            if (!in_array(self::CACHE_GROUP, $tags)) {
                $tags[] = self::CACHE_GROUP;
            }
        }
        return array_unique($tags);
    }

    /**
     * Add tag to block
     *
     * @param string|array<int, string> $tag
     * @return $this
     */
    public function addCacheTag($tag)
    {
        $tag = is_array($tag) ? $tag : [$tag];
        $tags = $this->hasData(self::CACHE_TAGS_DATA_KEY)
            ? array_merge($this->getData(self::CACHE_TAGS_DATA_KEY), $tag) : $tag;
        $this->setData(self::CACHE_TAGS_DATA_KEY, $tags);
        return $this;
    }

    /**
     * Add tags from specified model to current block
     *
     * @return $this
     */
    public function addModelTags(Mage_Core_Model_Abstract $model)
    {
        $cacheTags = $model->getCacheIdTags();
        if ($cacheTags !== false) {
            $this->addCacheTag($cacheTags);
        }
        return $this;
    }

    /**
     * Get block cache lifetime
     *
     * @return int|null
     */
    public function getCacheLifetime()
    {
        if (!$this->hasData('cache_lifetime')) {
            return null;
        }
        return $this->getData('cache_lifetime');
    }

    /**
     * Retrieve Session Form Key
     *
     * @return string
     */
    public function getFormKey()
    {
        return Mage::getSingleton('core/session')->getFormKey();
    }

    /**
     * Load block html from cache storage
     *
     * @return string | false
     */
    protected function _loadCache()
    {
        if (is_null($this->getCacheLifetime()) || !$this->_getApp()->useCache(self::CACHE_GROUP)) {
            return false;
        }
        $cacheKey = $this->getCacheKey();
        /** @var Mage_Core_Model_Session $session */
        $session = Mage::getSingleton('core/session');
        $cacheData = $this->_getApp()->loadCache($cacheKey);
        if ($cacheData) {
            $cacheData = str_replace(
                $this->_getFormKeyPlaceholder($cacheKey),
                $session->getFormKey(),
                $cacheData,
            );
        }
        return $cacheData;
    }

    /**
     * Save block content to cache storage
     *
     * @param string $data
     * @return $this|false
     */
    protected function _saveCache($data)
    {
        if (is_null($this->getCacheLifetime()) || !$this->_getApp()->useCache(self::CACHE_GROUP)) {
            return false;
        }
        $cacheKey = $this->getCacheKey();
        /** @var Mage_Core_Model_Session $session */
        $session = Mage::getSingleton('core/session');
        $data = str_replace(
            $session->getFormKey(),
            $this->_getFormKeyPlaceholder($cacheKey),
            $data,
        );

        $tags = $this->getCacheTags();
        // A lifetime of false or 0 uses the default lifetime of the cache
        $lifetime = (int) $this->getCacheLifetime() ?: null;

        $this->_getApp()->saveCache($data, $cacheKey, $tags, $lifetime);
        $this->_getApp()->saveCache(
            json_encode($tags),
            $this->_getTagsCacheKey($cacheKey),
            $tags,
            $lifetime,
        );
        return $this;
    }

    /**
     * Get cache key for tags
     *
     * @param string $cacheKey
     * @return string
     */
    protected function _getTagsCacheKey($cacheKey = null)
    {
        $cacheKey = empty($cacheKey) ? $this->getCacheKey() : $cacheKey;
        $cacheKey = md5($cacheKey . '_tags');
        return $cacheKey;
    }

    /**
     * Get form key placeholder for cache
     */
    protected function _getFormKeyPlaceholder(?string $cacheKey = null): string
    {
        $cacheKey ??= $this->getCacheKey();

        return '<!--FORM_KEY=' . $cacheKey . '-->';
    }

    /**
     * Collect and retrieve items tags.
     * Item should implement Mage_Core_Model_Abstract::getCacheIdTags method
     *
     * @param iterable<Mage_Core_Model_Abstract> $items
     * @return list<string>
     */
    public function getItemsTags($items)
    {
        $tags = [];
        foreach ($items as $item) {
            $itemTags = $item->getCacheIdTags();
            if ($itemTags === false) {
                continue;
            }
            $tags = array_merge($tags, $itemTags);
        }
        return $tags;
    }

    /**
     * Checks is request Url is secure
     *
     * @return bool
     */
    protected function _isSecure()
    {
        return $this->_getApp()->getFrontController()->getRequest()->isSecure();
    }

    public function isModuleEnabled(?string $moduleName = null, string $helperAlias = 'core'): bool
    {
        $moduleName ??= $this->getModuleName();

        return Mage::helper($helperAlias)->isModuleEnabled($moduleName);
    }

    /**
     * Check whether the module output is enabled
     *
     * Because many module blocks belong to Adminhtml module,
     * the feature "Disable module output" doesn't cover Admin area
     */
    public function isModuleOutputEnabled(?string $moduleName = null, string $helperAlias = 'core'): bool
    {
        $moduleName ??= $this->getModuleName();

        return Mage::helper($helperAlias)->isModuleOutputEnabled($moduleName);
    }

    public function getPosition(): ?int
    {
        $value = $this->getData('position');
        return $value === null ? null : (int) $value;
    }

    public function setAdditionalHtml(?string $value): static
    {
        return $this->setData('additional_html', $value);
    }

    /**
     * @param array<string, mixed>|null $value the parameters of a block directive, by name. A parameter that
     *                                         names a template variable can hold any value.
     */
    public function setBlockParams(?array $value): static
    {
        return $this->setData('block_params', $value);
    }

    public function setCacheLifetime(int|false|null $value): static
    {
        return $this->setData('cache_lifetime', $value);
    }

    public function setCacheKey(?string $value): static
    {
        return $this->setData('cache_key', $value);
    }

    /**
     * @param list<string> $value
     */
    public function setCacheTags(array $value): static
    {
        return $this->setData('cache_tags', $value);
    }

    public function setClass(?string $value): static
    {
        return $this->setData('class', $value);
    }

    public function setDisabled(?bool $value = true): static
    {
        return $this->setData('disabled', $value);
    }

    public function setLabel(?string $value): static
    {
        return $this->setData('label', $value);
    }

    public function setOnclick(?string $value): static
    {
        return $this->setData('onclick', $value);
    }

    public function setTemplate(?string $value): static
    {
        return $this->setData('template', $value);
    }
}
