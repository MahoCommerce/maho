<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * One part of the breadcrumb of a config path that uses the email template.
 * - url: the URL of the config section, only on the parts that link to it
 * - scope: the website or store view of the config value, only on the last part
 * @phpstan-type PathPart array{title: string, url?: string, scope?: string}
 */
class Mage_Adminhtml_Block_System_Email_Template_Edit extends Mage_Adminhtml_Block_Widget
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('system/email/template/edit.phtml');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'back_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Back'),
                        'onclick' => "window.location.href = '" . $this->getUrl('*/*') . "'",
                        'class'   => 'back',
                    ],
                ),
        );

        $this->setChild(
            'reset_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Reset'),
                        'onclick' => 'window.location.href = window.location.href',
                    ],
                ),
        );

        $this->setChild(
            'delete_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Delete'),
                        'onclick' => 'templateControl.deleteTemplate();',
                        'class'   => 'delete',
                    ],
                ),
        );

        $this->setChild(
            'to_plain_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Convert to Plain Text'),
                        'onclick' => 'templateControl.stripTags();',
                        'id'      => 'convert_button',
                    ],
                ),
        );

        $this->setChild(
            'to_builder_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Convert to Email Builder'),
                        'onclick' => 'templateControl.convertToBuilder();',
                        'id'      => 'convert_to_builder_button',
                        'style'   => 'display:none',
                    ],
                ),
        );

        $this->setChild(
            'to_html_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Return Html Version'),
                        'onclick' => 'templateControl.unStripTags();',
                        'id'      => 'convert_button_back',
                        'style'   => 'display:none',
                    ],
                ),
        );

        $this->setChild(
            'preview_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Preview Template'),
                        'onclick' => 'templateControl.preview();',
                    ],
                ),
        );

        $this->setChild(
            'save_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Save'),
                        'onclick' => 'templateControl.save();',
                        'class'   => 'save',
                    ],
                ),
        );

        $this->setChild(
            'load_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData(
                    [
                        'label'   => Mage::helper('adminhtml')->__('Load Template'),
                        'onclick' => 'templateControl.load();',
                        'type'    => 'button',
                        'class'   => 'save',
                    ],
                ),
        );

        $this->setChild(
            'form',
            $this->getLayout()->createBlock('adminhtml/system_email_template_edit_form'),
        );
        return parent::_prepareLayout();
    }

    public function getBackButtonHtml(): string
    {
        return $this->getChildHtml('back_button');
    }

    public function getToggleButtonHtml(): string
    {
        return $this->getChildHtml('toggle_button');
    }

    public function getResetButtonHtml(): string
    {
        return $this->getChildHtml('reset_button');
    }

    public function getToPlainButtonHtml(): string
    {
        return $this->getChildHtml('to_plain_button');
    }

    public function getToHtmlButtonHtml(): string
    {
        return $this->getChildHtml('to_html_button');
    }

    public function getToBuilderButtonHtml(): string
    {
        return $this->getChildHtml('to_builder_button');
    }

    public function getSaveButtonHtml(): string
    {
        return $this->getChildHtml('save_button');
    }

    public function getPreviewButtonHtml(): string
    {
        return $this->getChildHtml('preview_button');
    }

    public function getDeleteButtonHtml(): string
    {
        return $this->getChildHtml('delete_button');
    }

    public function getLoadButtonHtml(): string
    {
        return $this->getChildHtml('load_button');
    }

    /**
     * Return edit flag for block
     */
    public function getEditMode(): int|string|null
    {
        return $this->getEmailTemplate()->getId();
    }

    /**
     * Return header text for form
     */
    public function getHeaderText(): string
    {
        if ($this->getEditMode()) {
            return Mage::helper('adminhtml')->__('Edit Email Template');
        }
        return  Mage::helper('adminhtml')->__('New Email Template');
    }

    /**
     * Return form block HTML
     */
    public function getFormHtml(): string
    {
        return $this->getChildHtml('form');
    }

    /**
     * Return action url for form
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('*/*/save', ['_current' => true]);
    }

    /**
     * Return preview action url for form
     */
    public function getPreviewUrl(): string
    {
        return $this->getUrl('*/*/preview');
    }

    public function isTextType(): bool
    {
        return $this->getEmailTemplate()->isPlain();
    }

    /**
     * Return delete url for customer group
     */
    public function getDeleteUrl(): string
    {
        return $this->getUrl('*/*/delete', ['_current' => true]);
    }

    /**
     * Retrieve email template model
     */
    public function getEmailTemplate(): ?Mage_Core_Model_Email_Template
    {
        return Mage::registry('current_email_template');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getLocaleOptions(): array
    {
        return Mage::app()->getLocale()->getOptionLocales();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getTemplateOptions(): array
    {
        return Mage_Core_Model_Email_Template::getDefaultTemplatesAsOptionsArray();
    }

    public function getCurrentLocale(): string
    {
        return Mage::app()->getLocale()->getLocaleCode();
    }

    /**
     * Load template url
     */
    public function getLoadUrl(): string
    {
        return $this->getUrl('*/*/defaultTemplate');
    }

    /**
     * Get paths of where current template is used as default
     *
     * @return ($asJSON is true ? string : list<list<PathPart>>)
     */
    public function getUsedDefaultForPaths(bool $asJSON = true): string|array
    {
        $paths = $this->getEmailTemplate()->getSystemConfigPathsWhereUsedAsDefault();
        $pathsParts = $this->_getSystemConfigPathsParts($paths);
        if ($asJSON) {
            return Mage::helper('core')->jsonEncode($pathsParts);
        }
        return $pathsParts;
    }

    /**
     * Get paths of where current template is currently used
     *
     * @return ($asJSON is true ? string : list<list<PathPart>>)
     */
    public function getUsedCurrentlyForPaths(bool $asJSON = true): string|array
    {
        $paths = $this->getEmailTemplate()->getSystemConfigPathsWhereUsedCurrently();
        $pathsParts = $this->_getSystemConfigPathsParts($paths);
        if ($asJSON) {
            return Mage::helper('core')->jsonEncode($pathsParts);
        }
        return $pathsParts;
    }

    /**
     * Convert xml config paths to decorated names
     *
     * @param list<array{path: string, scope?: string, scope_id?: int|string}> $paths the config paths that use the template, with the scope and the scope ID of the config rows as the database gives them
     * @return list<list<PathPart>>
     */
    protected function _getSystemConfigPathsParts(array $paths): array
    {
        $result = $prefixParts = [];
        $scopeLabel = Mage::helper('adminhtml')->__('GLOBAL');
        if ($paths !== []) {
            // create prefix path parts
            $prefixParts[] = [
                'title' => Mage::getSingleton('admin/config')->getMenuItemLabel('system'),
            ];
            $prefixParts[] = [
                'title' => Mage::getSingleton('admin/config')->getMenuItemLabel('system/config'),
                'url' => $this->getUrl('adminhtml/system_config/'),
            ];

            $pathParts = $prefixParts;
            foreach ($paths as $pathData) {
                [$sectionName, $groupName, $fieldName] = explode('/', $pathData['path']);
                $urlParams = ['section' => $sectionName];
                if (isset($pathData['scope']) && isset($pathData['scope_id'])) {
                    switch ($pathData['scope']) {
                        case 'stores':
                            $store = Mage::app()->getStore($pathData['scope_id']);
                            $urlParams['website'] = $store->getWebsite()->getCode();
                            $urlParams['store'] = $store->getCode();
                            $scopeLabel = $store->getWebsite()->getName() . '/' . $store->getName();
                            break;
                        case 'websites':
                            $website = Mage::app()->getWebsite($pathData['scope_id']);
                            if ($website) {
                                $urlParams['website'] = $website->getCode();
                                $scopeLabel = $website->getName();
                            }
                            break;
                        default:
                            break;
                    }
                }
                $pathParts[] = [
                    'title' => Mage::getSingleton('adminhtml/config')->getSystemConfigNodeLabel($sectionName),
                    'url' => $this->getUrl('adminhtml/system_config/edit', $urlParams),
                ];
                $pathParts[] = [
                    'title' => Mage::getSingleton('adminhtml/config')->getSystemConfigNodeLabel($sectionName, $groupName),
                ];
                $pathParts[] = [
                    'title' => Mage::getSingleton('adminhtml/config')->getSystemConfigNodeLabel($sectionName, $groupName, $fieldName),
                    'scope' => $scopeLabel,
                ];
                $result[] = $pathParts;
                $pathParts = $prefixParts;
            }
        }
        return $result;
    }

    /**
     * Return original template code of current template
     */
    public function getOrigTemplateCode(): ?string
    {
        return $this->getEmailTemplate()->getOrigTemplateCode();
    }
}
