<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Newsletter_TemplateController extends Mage_Adminhtml_Controller_Action
{
    /**
     * Check is allowed access
     */
    #[\Override]
    protected function _isAllowed(): bool
    {
        return Mage::getSingleton('admin/session')
            ->isAllowed('newsletter/template');
    }

    /**
     * Set title of page
     */
    protected function _setTitle(): static
    {
        return $this->_title($this->__('Newsletter'))->_title($this->__('Newsletter Templates'));
    }

    /**
     * View Templates list
     */
    #[Maho\Config\Route('/admin/newsletter_template/index')]
    public function indexAction(): void
    {
        $this->_setTitle();

        if ($this->getRequest()->getQuery('ajax')) {
            $this->_forward('grid');
            return;
        }
        $this->loadLayout();
        $this->_setActiveMenu('newsletter/template');
        $this->_addBreadcrumb(Mage::helper('newsletter')->__('Newsletter Templates'), Mage::helper('newsletter')->__('Newsletter Templates'));
        $this->_addContent($this->getLayout()->createBlock('adminhtml/newsletter_template', 'template'));
        $this->renderLayout();
    }

    /**
     * JSON Grid Action
     */
    #[Maho\Config\Route('/admin/newsletter_template/grid')]
    public function gridAction(): void
    {
        $this->loadLayout();
        $grid = $this->getLayout()->createBlock('adminhtml/newsletter_template_grid')
            ->toHtml();
        $this->getResponse()->setBody($grid);
    }

    /**
     * Create new Newsletter Template
     */
    #[Maho\Config\Route('/admin/newsletter_template/new')]
    public function newAction(): void
    {
        $this->_forward('edit');
    }

    /**
     * Edit Newsletter Template
     */
    #[Maho\Config\Route('/admin/newsletter_template/edit')]
    public function editAction(): void
    {
        $this->_setTitle();

        $model = Mage::getModel('newsletter/template');
        if ($id = $this->getRequest()->getParam('id')) {
            $model->load($id);
        }

        Mage::register('_current_template', $model);

        $this->loadLayout();
        $this->_setActiveMenu('newsletter/template');

        if ($model->getId()) {
            $breadcrumbTitle = Mage::helper('newsletter')->__('Edit Template');
            $breadcrumbLabel = $breadcrumbTitle;
        } else {
            $breadcrumbTitle = Mage::helper('newsletter')->__('New Template');
            $breadcrumbLabel = Mage::helper('newsletter')->__('Create Newsletter Template');
        }

        $this->_title($model->getId() ? $model->getTemplateCode() : $this->__('New Template'));

        $this->_addBreadcrumb($breadcrumbLabel, $breadcrumbTitle);

        // restore data
        if ($values = $this->_getSession()->getData('newsletter_template_form_data', true)) {
            $model->addData($values);
        } elseif (!$model->getId()) {
            $model->loadDefault();
        }

        if ($editBlock = $this->getLayout()->getBlock('template_edit')) {
            $editBlock->setEditMode($model->getId() > 0);
        }

        $this->renderLayout();
    }

    /**
     * Drop Newsletter Template
     */
    #[Maho\Config\Route('/admin/newsletter_template/drop')]
    public function dropAction(): void
    {
        $this->getResponse()->setHeader('Content-Security-Policy', 'sandbox allow-popups allow-popups-to-escape-sandbox', true);
        $request = $this->getRequest();
        if ($request->getParam('text') && !$request->getPost('text')) {
            $this->getResponse()->setRedirect($this->getUrl('*/newsletter_template'));
        }
        $this->loadLayout('newsletter_template_preview');
        $this->renderLayout();
    }

    /**
     * Save Newsletter Template
     */
    #[Maho\Config\Route('/admin/newsletter_template/save')]
    public function saveAction(): void
    {
        $request = $this->getRequest();
        if (!$request->isPost()) {
            $this->getResponse()->setRedirect($this->getUrl('*/newsletter_template'));
        }
        $template = Mage::getModel('newsletter/template');

        if ($id = (int) $request->getParam('id')) {
            $template->load($id);
        }

        try {
            $allowedHtmlTags = ['text', 'styles'];
            if (Mage::helper('adminhtml')->hasTags($request->getParams(), $allowedHtmlTags)) {
                Mage::throwException(Mage::helper('adminhtml')->__('Invalid template data.'));
            }

            $template->addData($request->getParams())
                ->setTemplateSubject($request->getParam('subject'))
                ->setTemplateCode($request->getParam('code'))
                ->setTemplateSenderEmail($request->getParam('sender_email'))
                ->setTemplateSenderName($request->getParam('sender_name'))
                ->setTemplateText($request->getParam('text'))
                ->setTemplateStyles($request->getParam('styles'))
                ->setModifiedAt(Mage::app()->getLocale()->formatDateForDb('now'));

            $type = (int) $request->getParam('template_type');
            if ($request->getParam('_change_type_flag')) {
                $template->setTemplateType(Mage_Core_Model_Template::TYPE_TEXT);
                $template->setTemplateStyles('');
            } elseif (in_array($type, [Mage_Core_Model_Template::TYPE_HTML, Mage_Core_Model_Template::TYPE_BUILDER], true)) {
                $template->setTemplateType($type);
            } elseif (!$template->getId()) {
                $template->setTemplateType(Mage_Core_Model_Template::TYPE_HTML);
            } else {
                // addData() above took any template_type of the request
                $template->setTemplateType((int) $template->getOrigData('template_type'));
            }
            if ($this->getRequest()->getParam('_save_as_flag')) {
                $template->setId(null);
            }
            $template->save();
            $this->_redirect('*/*');
        } catch (Mage_Core_Exception $e) {
            $this->_getSession()->addError(nl2br($e->getMessage()));
            $this->_getSession()->setData(
                'newsletter_template_form_data',
                $this->getRequest()->getParams(),
            );
        } catch (Exception $e) {
            $this->_getSession()->addException($e, Mage::helper('adminhtml')->__('An error occurred while saving this template.'));
            $this->_getSession()->setData('newsletter_template_form_data', $this->getRequest()->getParams());
        }
        $this->_forward('new');
    }

    /**
     * Delete newsletter Template
     */
    #[Maho\Config\Route('/admin/newsletter_template/delete')]
    public function deleteAction(): void
    {
        $template = Mage::getModel('newsletter/template')
            ->load($this->getRequest()->getParam('id'));
        if ($template->getId()) {
            try {
                // Check if template is used by email sequences
                $sequenceCount = Mage::getResourceModel('customersegmentation/emailSequence_collection')
                    ->addFieldToFilter('template_id', $template->getId())
                    ->getSize();

                if ($sequenceCount > 0) {
                    Mage::throwException(
                        Mage::helper('newsletter')->__(
                            'Cannot delete this template. It is currently used by %d email automation sequence(s). Please reassign or delete those sequences first.',
                            $sequenceCount,
                        ),
                    );
                }

                $template->delete();
                $this->_getSession()->addSuccess(
                    Mage::helper('newsletter')->__('The newsletter template has been deleted.'),
                );
            } catch (Mage_Core_Exception $e) {
                $this->_getSession()->addError($e->getMessage());
            } catch (Exception $e) {
                $this->_getSession()->addException($e, Mage::helper('adminhtml')->__('An error occurred while deleting this template.'));
            }
        }
        $this->_redirect('*/*');
    }

    /**
     * Preview Newsletter template
     */
    #[Maho\Config\Route('/admin/newsletter_template/preview')]
    public function previewAction(): void
    {
        $this->_setTitle();
        $this->loadLayout();

        $data = $this->getRequest()->getParams();
        if (empty($data) || !isset($data['id'])) {
            $this->_forward('noRoute');
            return;
        }

        // set default value for selected store
        $data['preview_store_id'] = Mage::app()->getAnyStoreView()->getId();

        $this->getLayout()->getBlock('preview_form')->setFormData($data);
        $this->renderLayout();
    }

    /**
     * WYSIWYG variable chooser action for newsletter templates
     */
    #[Maho\Config\Route('/admin/newsletter_template/wysiwygVariable')]
    public function wysiwygVariableAction(): void
    {
        $this->getResponse()
            ->setHeader('Content-Type', 'application/json', true)
            ->setBody(
                Mage::helper('core')->jsonEncode(
                    $this->getLayout()
                        ->createBlock('adminhtml/newsletter_template_edit_form')
                        ->getNewsletterVariables(),
                ),
            );
    }
}
