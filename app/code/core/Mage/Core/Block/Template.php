<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2015-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Block_Template extends Mage_Core_Block_Abstract
{
    public const string XML_PATH_DEBUG_TEMPLATE_HINTS_ADMIN        = 'dev/debug/template_hints_admin';
    public const string XML_PATH_DEBUG_TEMPLATE_HINTS_BLOCKS_ADMIN = 'dev/debug/template_hints_blocks_admin';
    public const string XML_PATH_DEBUG_TEMPLATE_HINTS              = 'dev/debug/template_hints';
    public const string XML_PATH_DEBUG_TEMPLATE_HINTS_BLOCKS       = 'dev/debug/template_hints_blocks';
    public const string XML_PATH_TEMPLATE_ALLOW_SYMLINK            = 'dev/template/allow_symlink';

    /**
     * View scripts directory
     *
     * @var string
     */
    protected $_viewDir = '';

    /**
     * Assigned variables for view
     *
     * @var array<string, mixed>
     */
    protected $_viewVars = [];

    protected ?string $_baseUrl = null;

    protected ?string $_jsUrl = null;

    protected static ?bool $_showTemplateHintsAdmin = null;
    protected static ?bool $_showTemplateHintsBlocksAdmin = null;
    protected static ?bool $_showTemplateHints = null;
    protected static ?bool $_showTemplateHintsBlocks = null;

    /**
     * Path to template file in theme.
     *
     * @var string
     */
    protected $_template = '';

    /**
     * Internal constructor, that is called from real constructor
     *
     * @return void
     */
    #[\Override]
    protected function _construct()
    {
        parent::_construct();

        /*
         * In case template was passed through constructor
         * we assign it to block's property _template
         * Mainly for those cases when block created
         * not via Mage_Core_Model_Layout::addBlock()
         */
        if ($this->hasData('template')) {
            $this->setTemplate($this->getData('template'));
        }
    }

    /**
     * Get relevant path to template
     *
     * @return string
     */
    public function getTemplate()
    {
        return $this->_template;
    }

    /**
     * Set path to template used for generating block's output.
     */
    #[\Override]
    public function setTemplate(?string $value): static
    {
        $this->_template = $value;
        return $this;
    }

    /**
     * Get absolute path to template
     *
     * @return string
     */
    public function getTemplateFile()
    {
        $params = ['_relative' => true];
        $area = $this->getTemplateArea();
        if ($area !== null) {
            $params['_area'] = $area;
        }
        return Mage::getDesign()->getTemplateFilename($this->getTemplate(), $params);
    }

    /**
     * Return the area of getArea() for the template file, or null to use the area of the design package.
     *
     * The area is a directory of the design, so only a plain area name counts. A block outside the admin area
     * cannot use the admin area, because a custom layout update can set the "area" data of a storefront block.
     */
    protected function getTemplateArea(): ?string
    {
        $area = $this->getArea();
        if (!is_string($area) || preg_match('/^[a-z]+$/D', $area) !== 1) {
            return null;
        }
        if ($area === Mage_Core_Model_App_Area::AREA_ADMINHTML
            && Mage::getDesign()->getArea() !== Mage_Core_Model_App_Area::AREA_ADMINHTML
        ) {
            return null;
        }
        return $area;
    }

    /**
     * Get design area
     * @return string
     */
    public function getArea()
    {
        return $this->_getData('area');
    }

    /**
     * Assign variable
     *
     * @param   string|array<string, mixed> $key
     * @param   mixed $value
     * @return  $this
     */
    public function assign($key, $value = null)
    {
        if (is_array($key)) {
            foreach ($key as $k => $v) {
                $this->assign($k, $v);
            }
        } else {
            $this->_viewVars[$key] = $value;
        }
        return $this;
    }

    /**
     * Set template location directory
     *
     * @param string $dir
     * @return $this
     */
    public function setScriptPath($dir)
    {
        if (!str_contains($dir, '..') && ($dir === Mage::getBaseDir('design') || str_starts_with(realpath($dir), realpath(Mage::getBaseDir('design'))))) {
            $this->_viewDir = $dir;
        } else {
            Mage::log('Not valid script path:' . $dir, Mage::LOG_CRITICAL, null, true);
        }
        return $this;
    }

    /**
     * Check if direct output is allowed for block
     *
     * @return bool
     */
    public function getDirectOutput()
    {
        if ($this->getLayout()) {
            return $this->getLayout()->getDirectOutput();
        }
        return false;
    }

    /**
     * @return bool
     */
    public function getShowTemplateHintsAdmin()
    {
        if (is_null(self::$_showTemplateHintsAdmin)) {
            self::$_showTemplateHintsAdmin = Mage::getStoreConfig(self::XML_PATH_DEBUG_TEMPLATE_HINTS_ADMIN)
                && Mage::helper('core')->isDevAllowed();
            self::$_showTemplateHintsBlocksAdmin = Mage::getStoreConfig(self::XML_PATH_DEBUG_TEMPLATE_HINTS_BLOCKS_ADMIN)
                && Mage::helper('core')->isDevAllowed();
        }
        return self::$_showTemplateHintsAdmin;
    }

    /**
     * @return bool
     */
    public function getShowTemplateHints()
    {
        if (is_null(self::$_showTemplateHints)) {
            self::$_showTemplateHints = Mage::getStoreConfig(self::XML_PATH_DEBUG_TEMPLATE_HINTS)
                && Mage::helper('core')->isDevAllowed();
            self::$_showTemplateHintsBlocks = Mage::getStoreConfig(self::XML_PATH_DEBUG_TEMPLATE_HINTS_BLOCKS)
                && Mage::helper('core')->isDevAllowed();
        }
        return self::$_showTemplateHints;
    }

    /**
     * Retrieve block cache status
     */
    private function _getCacheHintStatusColor(): string
    {
        if (!is_null($this->getCacheLifetime())) {
            return 'green';
        }
        $currentParentBlock = $this;
        $i = 0;
        while ($i++ < 20 && $currentParentBlock instanceof Mage_Core_Block_Abstract) {
            if (!is_null($currentParentBlock->getCacheLifetime())) {
                return 'orange'; // not cached, but within cached
            }
            $currentParentBlock = $currentParentBlock->getParentBlock();
        }
        return 'red';
    }

    /**
     * Whether this block renders the document skeleton (doctype/html or the
     * head, including blocks rendered inside the head): template hints must
     * never wrap those, as stray divs there derail the HTML parser
     */
    private function isDocumentSkeletonBlock(): bool
    {
        if ($this instanceof Mage_Page_Block_Html || $this instanceof Mage_Page_Block_Html_Head) {
            return true;
        }
        $block = $this->getParentBlock();
        $i = 0;
        while ($i++ < 20 && $block instanceof Mage_Core_Block_Abstract) {
            if ($block instanceof Mage_Page_Block_Html_Head) {
                return true;
            }
            $block = $block->getParentBlock();
        }
        return false;
    }

    /**
     * Retrieve block view from file (template)
     *
     * @return  string
     */
    public function fetchView(string $fileName)
    {
        \Maho\Profiler::start($fileName);

        // EXTR_SKIP protects from overriding
        // already defined variables
        extract($this->_viewVars, EXTR_SKIP);
        $do = $this->getDirectOutput();

        $hints = Mage::app()->getStore()->isAdmin() ? $this->getShowTemplateHintsAdmin() : $this->getShowTemplateHints();

        // Never wrap the document skeleton: a <div> before <html> or inside
        // <head> makes the HTML parser eject the whole head into the body,
        // breaking stylesheets, the viewport meta and the rendered layout
        if ($hints && $this->isDocumentSkeletonBlock()) {
            $hints = false;
        }

        if (!$do) {
            ob_start();
        }
        if ($hints) {
            $cacheHintStatusColor = $this->_getCacheHintStatusColor();
            $fileNameForHint = str_replace(MAHO_ROOT_DIR . '/', '', $fileName);
            echo <<<HTML
<div style="position:relative; border:1px dotted {$cacheHintStatusColor}; margin:6px 2px; padding:18px 2px 2px 2px; zoom:1;">
<div style="position:absolute; left:0; top:0; padding:2px 5px; background:{$cacheHintStatusColor}; color:white; font:normal 11px Arial;
text-align:left !important; z-index:998;text-transform: none;" onmouseover="this.style.zIndex='999'"
onmouseout="this.style.zIndex='998'" title="{$fileNameForHint}">{$fileNameForHint}</div>
HTML;
            if (Mage::app()->getStore()->isAdmin() ? self::$_showTemplateHintsBlocksAdmin : self::$_showTemplateHintsBlocks) {
                $thisClass = static::class;
                echo <<<HTML
<div style="position:absolute; right:0; top:0; padding:2px 5px; background:{$cacheHintStatusColor}; color:blue; font:normal 11px Arial;
text-align:left !important; z-index:998;text-transform: none;" onmouseover="this.style.zIndex='999'" onmouseout="this.style.zIndex='998'"
title="{$thisClass}">{$thisClass}</div>
HTML;
            }
        }

        try {
            if (!str_contains($this->_viewDir . DS . $fileName, '..')
                && ($this->_viewDir == Mage::getBaseDir('design') || str_starts_with(realpath($this->_viewDir), realpath(Mage::getBaseDir('design'))))
            ) {
                $fileToInclude = Maho::findFile($fileName);
                if (!$fileToInclude) {
                    $fileToInclude = Maho::findFile($this->_viewDir . DS . $fileName);
                }
                if ($fileToInclude && is_file($fileToInclude)) {
                    include $fileToInclude;
                } else {
                    Mage::log('Template file not found: ' . $fileName . ' class: ' . static::class, Mage::LOG_CRITICAL, null, true);
                }
            } else {
                $thisClass = static::class;
                Mage::log('Not valid template file:' . $fileName . ' class: ' . $thisClass, Mage::LOG_CRITICAL, null, true);
            }
        } catch (Throwable $e) {
            if (!$do) {
                ob_get_clean();
                $do = true;
            }
            if (Mage::getIsDeveloperMode()) {
                throw $e;
            }
            Mage::logException($e);
        }

        if ($hints) {
            echo '</div>';
        }

        if (!$do) {
            $html = ob_get_clean();
        } else {
            $html = '';
        }
        \Maho\Profiler::stop($fileName);
        return $html;
    }

    /**
     * Render block
     *
     * @return string
     */
    public function renderView()
    {
        $this->setScriptPath(Mage::getBaseDir('design'));
        return $this->fetchView((string) $this->getTemplateFile());
    }

    /**
     * Render block HTML
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        if (!$this->getTemplate()) {
            return '';
        }
        return $this->renderView();
    }

    /**
     * Get base url of the application
     *
     * @return string
     */
    public function getBaseUrl()
    {
        if (!$this->_baseUrl) {
            $this->_baseUrl = Mage::getBaseUrl();
        }
        return $this->_baseUrl;
    }

    /**
     * Get url of base javascript file
     *
     * To get url of skin javascript file use getSkinUrl()
     *
     * @param string $fileName
     * @return string
     */
    public function getJsUrl($fileName = '')
    {
        if (!$this->_jsUrl) {
            $this->_jsUrl = Mage::getBaseUrl('js');
        }
        return $this->_jsUrl . $fileName;
    }

    /**
     * Get data from specified object
     *
     * @param string $key
     * @return mixed
     */
    public function getObjectData(\Maho\DataObject $object, $key)
    {
        return $object->getDataUsingMethod((string) $key);
    }

    /**
     * @return array<int|string, mixed>
     */
    #[\Override]
    public function getCacheKeyInfo()
    {
        return [
            'BLOCK_TPL',
            Mage::app()->getStore()->getCode(),
            $this->getTemplateFile(),
            'template' => $this->getTemplate(),
        ];
    }

    public function setContentHeading(?string $value): static
    {
        return $this->setData('content_heading', $value);
    }

    public function setDestElementId(?string $value): static
    {
        return $this->setData('dest_element_id', $value);
    }

    public function setFormAction(?string $value): static
    {
        return $this->setData('form_action', $value);
    }

    public function setIdSuffix(?string $value): static
    {
        return $this->setData('id_suffix', $value);
    }

    public function setProduct(?Mage_Catalog_Model_Product $value): static
    {
        return $this->setData('product', $value);
    }

    public function setDisplayMinimalPrice(?bool $value = true): static
    {
        return $this->setData('display_minimal_price', $value);
    }
}
