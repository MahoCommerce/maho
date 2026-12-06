<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

/**
 * @phpstan-import-type WidgetParameters from Mage_Widget_Model_Widget_Instance
 * @phpstan-import-type PageGroupPost from Mage_Widget_Model_Widget_Instance
 */
class Mage_Widget_Adminhtml_Widget_InstanceController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'cms/widget_instance';

    /**
     * Session getter
     *
     * @return Mage_Adminhtml_Model_Session
     */
    #[\Override]
    protected function _getSession()
    {
        return Mage::getSingleton('adminhtml/session');
    }

    /**
     * Load layout, set active menu and breadcrumbs
     *
     * @return $this
     */
    protected function _initAction(): static
    {
        $this->loadLayout()
            ->_setActiveMenu('cms/widget_instance')
            ->_addBreadcrumb(
                Mage::helper('widget')->__('CMS'),
                Mage::helper('widget')->__('CMS'),
            )
            ->_addBreadcrumb(
                Mage::helper('widget')->__('Manage Widget Instances'),
                Mage::helper('widget')->__('Manage Widget Instances'),
            );
        return $this;
    }

    /**
     * Init widget instance object and set it to registry
     *
     * @return Mage_Widget_Model_Widget_Instance|bool
     * @throws Mage_Core_Exception
     */
    protected function _initWidgetInstance()
    {
        $this->_title($this->__('CMS'))->_title($this->__('Widgets'));

        /** @var Mage_Widget_Model_Widget_Instance $widgetInstance */
        $widgetInstance = Mage::getModel('widget/widget_instance');

        $instanceId = $this->getRequest()->getParam('instance_id');
        $type       = $this->getRequest()->getParam('type');
        $package    = $this->getRequest()->getParam('package');
        $theme      = $this->getRequest()->getParam('theme');

        if ($instanceId) {
            $widgetInstance->load($instanceId);
            if (!$widgetInstance->getId()) {
                $this->_getSession()->addError(Mage::helper('widget')->__('Wrong widget instance specified.'));
                return false;
            }
        } else {
            $packageTheme = $package . '/' . $theme == '/' ? null : $package . '/' . $theme;
            $widgetInstance->setType($type)
                ->setPackageTheme($packageTheme);
            // Without a type, the form shows the Settings tab to pick one
            if ($type !== null && $type !== '' && !$widgetInstance->isTypeDeclared()) {
                $this->_getSession()->addError(Mage::helper('widget')->__('Wrong widget type specified.'));
                return false;
            }
        }
        Mage::register('current_widget_instance', $widgetInstance);
        return $widgetInstance;
    }

    /**
     * Widget Instances Grid
     */
    #[Maho\Config\Route('/admin/widget_instance/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('CMS'))->_title($this->__('Widgets'));

        $this->_initAction()
            ->renderLayout();
    }

    /**
     * New widget instance action (forward to edit action)
     */
    #[Maho\Config\Route('/admin/widget_instance/new')]
    public function newAction(): void
    {
        $this->_forward('edit');
    }

    /**
     * Edit widget instance action
     */
    #[Maho\Config\Route('/admin/widget_instance/edit')]
    public function editAction(): void
    {
        $widgetInstance = $this->_initWidgetInstance();
        if (!$widgetInstance) {
            $this->_redirect('*/*/');
            return;
        }

        if ($widgetInstance->getId() !== null && !$widgetInstance->isTypeDeclared()) {
            $this->_getSession()->addError(Mage::helper('widget')->__(
                'No enabled module declares the type of this widget instance, so you cannot save it. Delete it, or enable the module that gives this widget type.',
            ));
        }

        $this->_title($widgetInstance->getId() ? $widgetInstance->getTitle() : $this->__('New Instance'));

        $this->_initAction();
        $this->renderLayout();
    }

    /**
     * Validate action
     */
    #[Maho\Config\Route('/admin/widget_instance/validate')]
    public function validateAction(): void
    {
        $widgetInstance = $this->_initWidgetInstance();
        $result = $widgetInstance
            ? $widgetInstance->validate()
            : Mage::helper('widget')->__('Wrong widget type specified.');
        if ($result !== true && is_string($result)) {
            $this->_getSession()->addError($result);
            $this->_initLayoutMessages('adminhtml/session');
            $errorHtml = $this->getLayout()->getMessagesBlock()->getGroupedHtml();
            $this->getResponse()->setBodyJson(['error' => true, 'message' => $errorHtml]);
        } else {
            $this->getResponse()->setBodyJson(['error' => false]);
        }
    }

    /**
     * Save action
     */
    #[Maho\Config\Route('/admin/widget_instance/save')]
    public function saveAction(): void
    {
        $widgetInstance = $this->_initWidgetInstance();
        if (!$widgetInstance || !$this->_validatePostData($widgetInstance, $this->getRequest()->getPost())) {
            $this->_redirect('*/*/');
            return;
        }
        $widgetInstance->setTitle($this->getRequest()->getPost('title'))
            ->setStoreIds(array_values(array_map(intval(...), (array) $this->getRequest()->getPost('store_ids', [0]))))
            ->setSortOrder($this->getRequest()->getPost('sort_order', 0))
            ->setPageGroups($this->getRequest()->getPost('widget_instance'))
            ->setWidgetParameters($this->_prepareParameters());
        try {
            $widgetInstance->save();
            $this->_getSession()->addSuccess(
                Mage::helper('widget')->__('The widget instance has been saved.'),
            );
            if ($this->getRequest()->getParam('back', false)) {
                $this->_redirect('*/*/edit', [
                    'instance_id' => $widgetInstance->getId(),
                    '_current' => true,
                ]);
            } else {
                $this->_redirect('*/*/');
            }
            return;
        } catch (Mage_Core_Exception $e) {
            $this->_getSession()->addError($e->getMessage());
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_getSession()->addError($this->__('An error occurred during saving a widget: %s', $e->getMessage()));
        }
        $this->_redirect('*/*/edit', ['_current' => true]);
    }

    /**
     * Delete Action
     * @throws Mage_Core_Exception|Throwable
     */
    #[Maho\Config\Route('/admin/widget_instance/delete')]
    public function deleteAction(): void
    {
        $widgetInstance = $this->_initWidgetInstance();
        if ($widgetInstance) {
            try {
                $widgetInstance->delete();
                $this->_getSession()->addSuccess(
                    Mage::helper('widget')->__('The widget instance has been deleted.'),
                );
            } catch (Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            }
        }
        $this->_redirect('*/*/');
    }

    /**
     * Categories chooser Action (Ajax request)
     */
    #[Maho\Config\Route('/admin/widget_instance/categories')]
    public function categoriesAction(): void
    {
        $selected = $this->getRequest()->getParam('selected', '');
        $isAnchorOnly = $this->getRequest()->getParam('is_anchor_only', 0);
        $chooser = $this->getLayout()
            ->createBlock('adminhtml/catalog_category_widget_chooser')
            ->setUseMassaction(true)
            ->setId(Mage::helper('core')->uniqHash('categories'))
            ->setIsAnchorOnly($isAnchorOnly)
            ->setSelectedCategories(explode(',', $selected));
        $this->getResponse()->setBody($chooser->toHtml());
    }

    /**
     * Products chooser Action (Ajax request)
     */
    #[Maho\Config\Route('/admin/widget_instance/products')]
    public function productsAction(): void
    {
        $selected = $this->getRequest()->getParam('selected', '');
        $productTypeId = $this->getRequest()->getParam('product_type_id', '');
        $chooser = $this->getLayout()
            ->createBlock('adminhtml/catalog_product_widget_chooser')
            ->setName(Mage::helper('core')->uniqHash('products_grid_'))
            ->setUseMassaction(true)
            ->setProductTypeId($productTypeId)
            ->setSelectedProducts(explode(',', $selected));
        /** @var Mage_Adminhtml_Block_Widget_Grid_Serializer $serializer */
        $serializer = $this->getLayout()->createBlock('adminhtml/widget_grid_serializer');
        $serializer->initSerializerBlock($chooser, 'getSelectedProducts', 'selected_products', 'selected_products');
        $this->getResponse()->setBody($chooser->toHtml() . $serializer->toHtml());
    }

    /**
     * Blocks Action (Ajax request)
     */
    #[Maho\Config\Route('/admin/widget_instance/blocks')]
    public function blocksAction(): void
    {
        $widgetInstance = $this->_initWidgetInstance();
        if (!$widgetInstance) {
            $this->getResponse()->setBody('');
            return;
        }
        $layout = (string) $this->getRequest()->getParam('layout');
        $selected = $this->getRequest()->getParam('selected');
        $blocksChooser = $this->getLayout()
            ->createBlock('widget/adminhtml_widget_instance_edit_chooser_block')
            ->setArea($widgetInstance->getArea())
            ->setPackage($widgetInstance->getPackage())
            ->setTheme($widgetInstance->getTheme())
            ->setLayoutHandle($layout)
            ->setSelected($selected)
            ->setAllowedBlocks($widgetInstance->getWidgetSupportedBlocks());
        $this->getResponse()->setBody($blocksChooser->toHtml());
    }

    /**
     * Templates Chooser Action (Ajax request)
     */
    #[Maho\Config\Route('/admin/widget_instance/template')]
    public function templateAction(): void
    {
        $widgetInstance = $this->_initWidgetInstance();
        if (!$widgetInstance) {
            $this->getResponse()->setBody('');
            return;
        }
        $block = $this->getRequest()->getParam('block');
        $selected = $this->getRequest()->getParam('selected');
        $templateChooser = $this->getLayout()
            ->createBlock('widget/adminhtml_widget_instance_edit_chooser_template')
            ->setSelected($selected)
            ->setWidgetTemplates($widgetInstance->getWidgetSupportedTemplatesByBlock($block));
        $this->getResponse()->setBody($templateChooser->toHtml());
    }

    /**
     * Return the widget parameters of the POST data. In each array value, keep only the strings: the form sends no nested arrays.
     *
     * @return WidgetParameters
     */
    protected function _prepareParameters(): array
    {
        $result = [];
        $parameters = $this->getRequest()->getPost('parameters');
        if (is_array($parameters) && count($parameters)) {
            foreach ($parameters as $key => $value) {
                $result[Mage::helper('core')->stripTags($key)] = is_array($value) ? array_values(array_filter($value, is_string(...))) : $value;
            }
        }
        return $result;
    }

    /**
     * Validates update xml post data
     *
     * @param array<string, string|array<int|string, string|PageGroupPost>> $data the POST data of the form
     */
    protected function _validatePostData(Mage_Widget_Model_Widget_Instance $widgetInstance, array $data): bool
    {
        $errorNo = true;
        if (!empty($data['widget_instance']) && is_array($data['widget_instance'])) {
            $validatorCustomLayout = Mage::getModel('adminhtml/layoutUpdate_validator');
            foreach ($data['widget_instance'] as $pageGroup) {
                try {
                    // The same check as in _beforeSave(), so that both skip the same page groups
                    $pageGroupData = $widgetInstance->validatePageGroup($pageGroup);
                    if ($pageGroupData === null) {
                        continue;
                    }

                    $layoutXml = $widgetInstance->generateLayoutUpdateXml(
                        $pageGroupData['block'] ?? '',
                        $pageGroupData['template'] ?? '',
                    );
                    if ($layoutXml !== '' && !$validatorCustomLayout->isValid($layoutXml)) {
                        $errorNo = false;
                    }
                } catch (Exception $exception) {
                    Mage::logException($exception);
                    $this->_getSession()->addError(
                        $this->__('An error occurred during POST data validation: %s', $exception->getMessage()),
                    );
                    $errorNo = false;
                }
            }
            foreach ($validatorCustomLayout->getMessages() as $message) {
                $this->_getSession()->addError($message);
            }
        }
        return $errorNo;
    }
}
