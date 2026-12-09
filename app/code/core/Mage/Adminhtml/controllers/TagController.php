<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_TagController extends Mage_Adminhtml_Controller_Action
{
    protected function _initAction(): static
    {
        $this->loadLayout()
            ->_setActiveMenu('catalog/tag')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Catalog'), Mage::helper('adminhtml')->__('Catalog'))
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Tags'), Mage::helper('adminhtml')->__('Tags'));

        return $this;
    }

    /**
     * Prepare tag model for manipulation
     *
     * @return Mage_Tag_Model_Tag|false | false
     */
    protected function _initTag(): Mage_Tag_Model_Tag|false
    {
        $model = Mage::getModel('tag/tag');
        $storeId = $this->getRequest()->getParam('store');
        $storeId = $storeId === null ? null : (int) $storeId;
        $model->setStoreId($storeId);

        if (($id = $this->getRequest()->getParam('tag_id'))) {
            $model->setAddBasePopularity();
            $model->load($id);
            $model->setStoreId($storeId);

            if (!$model->getId()) {
                return false;
            }
        }

        Mage::register('current_tag', $model);
        return $model;
    }

    /**
     * Show grid action
     */
    #[Maho\Config\Route('/admin/tag/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('Catalog'))
             ->_title($this->__('Tags'))
             ->_title($this->__('All Tags'));

        $this->_initAction()
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('All Tags'), Mage::helper('adminhtml')->__('All Tags'))
            ->_setActiveMenu('catalog/tag/all')
            ->renderLayout();
    }

    /**
     * Action to draw grid loaded by ajax
     */
    #[Maho\Config\Route('/admin/tag/ajaxGrid')]
    public function ajaxGridAction(): void
    {
        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * Action to draw pending tags grid loaded by ajax
     */
    #[Maho\Config\Route('/admin/tag/ajaxPendingGrid')]
    public function ajaxPendingGridAction(): void
    {
        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * New tag action
     */
    #[Maho\Config\Route('/admin/tag/new')]
    public function newAction(): void
    {
        $this->_forward('edit');
    }

    /**
     * Edit tag action
     */
    #[Maho\Config\Route('/admin/tag/edit')]
    public function editAction(): void
    {
        $this->_title($this->__('Catalog'))
             ->_title($this->__('Tags'));

        if (!(int) $this->getRequest()->getParam('store')) {
            $this->_redirect('*/*/*/', ['store' => Mage::app()->getAnyStoreView()->getId(), '_current' => true]);
            return;
        }

        if (!($model = $this->_initTag())) {
            Mage::getSingleton('adminhtml/session')->addError(Mage::helper('adminhtml')->__('Wrong tag was specified.'));
            $this->_redirect('*/*/index', ['store' => $this->getRequest()->getParam('store')]);
            return;
        }

        // set entered data if was error when we do save
        $data = Mage::getSingleton('adminhtml/session')->getTagData(true);
        if (!empty($data)) {
            $model->addData($data);
        }

        $this->_title($model->getId() ? $model->getName() : $this->__('New Tag'));

        Mage::register('tag_tag', $model);

        $this->_initAction()->renderLayout();
    }

    /**
     * Save tag action
     */
    #[Maho\Config\Route('/admin/tag/save')]
    public function saveAction(): void
    {
        if ($postData = $this->getRequest()->getPost()) {
            $data = [];
            $data['name']               = trim((string) $postData['tag_name']);
            $data['status']             = $postData['tag_status'];
            $data['base_popularity']    = $postData['base_popularity'] ?? 0;
            $data['store']              = $postData['store_id'];

            if (!$model = $this->_initTag()) {
                Mage::getSingleton('adminhtml/session')->addError(Mage::helper('adminhtml')->__('Wrong tag was specified.'));
                $this->_redirect('*/*/index', ['store' => $data['store']]);
                return;
            }

            $model->addData($data);

            if (isset($postData['tag_assigned_products'])) {
                $productIds = Mage::helper('adminhtml/js')->decodeGridSerializedInput(
                    (string) $postData['tag_assigned_products'],
                );
                $model->setData('tag_assigned_products', $productIds);
            }

            try {
                $model->save();

                Mage::getSingleton('adminhtml/session')->addSuccess(Mage::helper('adminhtml')->__('The tag has been saved.'));
                Mage::getSingleton('adminhtml/session')->setTagData(false);

                if (($continue = $this->getRequest()->getParam('continue'))) {
                    $this->_redirect('*/tag/edit', ['tag_id' => $model->getId(), 'store' => $model->getStoreId(), 'ret' => $continue]);
                    return;
                }
                $this->_redirect('*/tag/' . $this->getRequest()->getParam('ret', 'index'));
                return;
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                Mage::getSingleton('adminhtml/session')->setTagData($data);

                $this->_redirect('*/*/edit', ['tag_id' => $model->getId(), 'store' => $model->getStoreId()]);
                return;
            }
        }

        $this->_redirect('*/tag/index', ['_current' => true]);
    }

    /**
     * Delete tag action
     */
    #[Maho\Config\Route('/admin/tag/delete')]
    public function deleteAction(): void
    {
        $model   = $this->_initTag();
        $session = Mage::getSingleton('adminhtml/session');

        if ($model && $model->getId()) {
            try {
                $model->delete();
                $session->addSuccess(Mage::helper('adminhtml')->__('The tag has been deleted.'));
            } catch (Exception $e) {
                $session->addError($e->getMessage());
            }
        } else {
            $session->addError(Mage::helper('adminhtml')->__('Unable to find a tag to delete.'));
        }

        $this->getResponse()->setRedirect($this->getUrl('*/tag/' . $this->getRequest()->getParam('ret', 'index')));
    }

    /**
     * Pending tags
     */
    #[Maho\Config\Route('/admin/tag/pending')]
    public function pendingAction(): void
    {
        $this->_title($this->__('Catalog'))
             ->_title($this->__('Tags'))
             ->_title($this->__('Pending Tags'));

        $this->_initAction()
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Pending Tags'), Mage::helper('adminhtml')->__('Pending Tags'))
            ->_setActiveMenu('catalog/tag/pending')
            ->renderLayout();
    }

    /**
     * Assigned products (with serializer block)
     */
    #[Maho\Config\Route('/admin/tag/assigned')]
    public function assignedAction(): void
    {
        $this->_title($this->__('Tags'))->_title($this->__('Assigned'));

        $this->_initTag();
        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * Assigned products grid
     */
    #[Maho\Config\Route('/admin/tag/assignedGridOnly')]
    public function assignedGridOnlyAction(): void
    {
        $this->_initTag();
        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * Tagged products
     */
    #[Maho\Config\Route('/admin/tag/product')]
    public function productAction(): void
    {
        $this->_initTag();
        $this->loadLayout();
        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/tag/customer')]
    public function customerAction(): void
    {
        $this->_initTag();
        $this->loadLayout();
        $this->renderLayout();
    }

    /**
     * Massaction for removing tags
     */
    #[Maho\Config\Route('/admin/tag/massDelete')]
    public function massDeleteAction(): void
    {
        $tagIds = $this->getRequest()->getParam('tag');
        if (!is_array($tagIds)) {
            Mage::getSingleton('adminhtml/session')->addError($this->__('Please select tag(s).'));
        } else {
            try {
                foreach ($tagIds as $tagId) {
                    $tag = Mage::getModel('tag/tag')->load($tagId);
                    $tag->delete();
                }
                Mage::getSingleton('adminhtml/session')->addSuccess(
                    $this->__('Total of %d record(s) have been deleted.', count($tagIds)),
                );
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
            }
        }

        $this->_redirect('*/*/' . $this->getRequest()->getParam('ret', 'index'));
    }

    /**
     * Massaction for changing status of selected tags
     */
    #[Maho\Config\Route('/admin/tag/massStatus')]
    public function massStatusAction(): void
    {
        $tagIds = $this->getRequest()->getParam('tag');
        if (!is_array($tagIds)) {
            // No products selected
            Mage::getSingleton('adminhtml/session')->addError($this->__('Please select tag(s).'));
        } else {
            try {
                $status = $this->getRequest()->getParam('status');
                $status = $status === null ? null : (int) $status;
                foreach ($tagIds as $tagId) {
                    $tag = Mage::getModel('tag/tag')
                        ->load($tagId)
                        ->setStatus($status);
                    $tag->save();
                }
                Mage::getSingleton('adminhtml/session')->addSuccess(
                    $this->__('Total of %d record(s) have been updated.', count($tagIds)),
                );
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
            }
        }
        $ret = $this->getRequest()->getParam('ret') ?: 'index';
        $this->_redirect('*/*/' . $ret);
    }

    #[\Override]
    protected function _isAllowed(): bool
    {
        $session = Mage::getSingleton('admin/session');
        $action = strtolower((string) $this->getRequest()->getActionName());
        return match ($action) {
            'index', 'ajaxgrid' => $session->isAllowed('catalog/tag/all'),
            'pending', 'ajaxpendinggrid' => $session->isAllowed('catalog/tag/pending'),
            // Both grids use these actions. Pending Tags allows them only for tags that are still pending.
            'new', 'edit', 'save', 'delete', 'assigned', 'assignedgridonly', 'product', 'customer',
            'massdelete', 'massstatus' => $session->isAllowed('catalog/tag/all')
                || ($session->isAllowed('catalog/tag/pending') && $this->_isPendingTagRequest()),
            default => $session->isAllowed('catalog/tag'),
        };
    }

    /**
     * Return true when the request names one or more tags in tag or tag_id, and all of them exist and are pending.
     */
    protected function _isPendingTagRequest(): bool
    {
        $request = $this->getRequest();
        $tagIds = $request->getParam('tag');
        $tagIds = is_array($tagIds) ? $tagIds : [];
        if ($request->getParam('tag_id') !== null) {
            $tagIds[] = $request->getParam('tag_id');
        }

        $validIds = [];
        foreach ($tagIds as $tagId) {
            $tagId = is_scalar($tagId) ? filter_var($tagId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($tagId === false) {
                return false;
            }
            $validIds[$tagId] = $tagId;
        }
        if ($validIds === []) {
            return false;
        }
        $tagIds = array_values($validIds);

        $statuses = $this->_getTagStatuses($tagIds);
        if (count($statuses) !== count($tagIds)) {
            return false;
        }
        return array_all($statuses, fn(?int $status): bool => $status === Mage_Tag_Model_Tag::STATUS_PENDING);
    }

    /**
     * Return the status of each tag that exists, with the tag ID as key.
     *
     * @param int[] $tagIds
     * @return array<int, int>
     */
    protected function _getTagStatuses(array $tagIds): array
    {
        $collection = Mage::getResourceModel('tag/tag_collection')
            ->addFieldToFilter('main_table.tag_id', ['in' => $tagIds]);
        $statuses = [];
        foreach ($collection as $tag) {
            $statuses[(int) $tag->getId()] = (int) $tag->getStatus();
        }

        return $statuses;
    }
}
