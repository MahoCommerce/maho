<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * Validator for custom layout update
 *
 * Validator checked XML validation and protected expressions
 */
class Mage_Adminhtml_Model_LayoutUpdate_Validator
{
    public const string XML_INVALID                             = 'invalidXml';
    public const string INVALID_TEMPLATE_PATH                   = 'invalidTemplatePath';
    public const string INVALID_BLOCK_NAME                      = 'invalidBlockName';
    public const string PROTECTED_ATTR_HELPER_IN_TAG_ACTION_VAR = 'protectedAttrHelperInActionVar';

    /**
     * The Varien SimpleXml object
     *
     * @var \Maho\Simplexml\Element
     */
    protected $_value;

    /**
     * XPath expression for checking layout update
     *
     * @var array<string>
     */
    protected array $_disallowedXPathExpressions = [];

    /**
     * Disallowed template name
     *
     * @var array<string>
     */
    protected array $_disallowedBlock = [];

    /**
     * @var Mage_Core_Model_Layout_Validator
     */
    protected $_validator;

    /**
     * Protected expressions
     *
     * @var array<string, string> the XPath expressions, by error code
     */
    protected array $_protectedExpressions = [];

    /**
     * @var array<string, string> the error messages, by error code
     */
    protected array $_messageTemplates = [];

    public function __construct()
    {
        $this->_initMessageTemplates();
        $this->_initValidator();
    }

    /**
     * Returns array of validation failure messages
     *
     * @return array<string>
     */
    public function getMessages(): array
    {
        return $this->_validator->getMessages();
    }

    /**
     * Returns true if and only if $value meets the validation requirements
     *
     * If $value fails validation, then this method returns false, and
     * getMessages() will return an array of messages that explain why the
     * validation failed.
     *
     * @throws Exception            Throw exception when xml object is not
     *                              instance of \Maho\Simplexml\Element
     * @param \Maho\Simplexml\Element|string $value
     * @return bool
     */
    public function isValid($value)
    {
        return $this->_validator->isValid($value);
    }

    /**
     * Initialize the validator instance with populated template messages
     */
    protected function _initValidator(): void
    {
        $this->_validator = Mage::getModel('core/layout_validator');
        $this->_disallowedBlock = $this->_validator->getDisallowedBlocks();
        $this->_protectedExpressions = $this->_validator->getProtectedExpressions();
        $this->_disallowedXPathExpressions = $this->_validator->getDisallowedXpathValidationExpression();
        $this->_validator->setMessages($this->_messageTemplates);
    }

    /**
     * Initialize messages templates with translating
     *
     * @return Mage_Adminhtml_Model_LayoutUpdate_Validator
     */
    protected function _initMessageTemplates()
    {
        if (!$this->_messageTemplates) {
            $this->_messageTemplates = [
                self::PROTECTED_ATTR_HELPER_IN_TAG_ACTION_VAR
                    => Mage::helper('adminhtml')->__('Helper attributes should not be used in custom layout updates.'),
                self::XML_INVALID => Mage::helper('adminhtml')->__('XML data is invalid.'),
                self::INVALID_TEMPLATE_PATH => Mage::helper('adminhtml')->__(
                    'Invalid template path used in layout update.',
                ),
                self::INVALID_BLOCK_NAME => Mage::helper('adminhtml')->__('Disallowed block name for frontend.'),
                Mage_Core_Model_Layout_Validator::INVALID_XML_OBJECT_EXCEPTION
                    => Mage::helper('adminhtml')->__('XML object is not instance of "\Maho\Simplexml\Element".'),
            ];
        }
        return $this;
    }

    /**
     * Returns xPath for validate incorrect path to template
     *
     * @return string xPath for validate incorrect path to template
     */
    protected function _getXpathValidationExpression()
    {
        return $this->_validator->getXpathValidationExpression();
    }

    /**
     * Returns xPath for validate incorrect block name
     * @return string xPath for validate incorrect block name
     */
    #[\Deprecated(message: 'isValid() checks the blocks with _hasDisallowedBlock()', since: '26.11')]
    protected function _getXpathBlockValidationExpression()
    {
        return $this->_validator->getXpathBlockValidationExpression();
    }

    /**
     * Validate template path for preventing access to the directory above
     * If template path value has "../" @throws Exception
     *
     * @param array<\Maho\Simplexml\Element> $templatePaths
     */
    protected function _validateTemplatePath(array $templatePaths): void
    {
        $this->_validator->validateTemplatePath($templatePaths);
    }
}
