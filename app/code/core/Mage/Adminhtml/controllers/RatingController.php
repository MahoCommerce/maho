<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_RatingController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'catalog/reviews_ratings/ratings';

    #[Maho\Config\Route('/admin/rating/index')]
    public function indexAction(): void
    {
        $this->_initEnityId();
        $this->loadLayout();

        $this->_setActiveMenu('catalog/reviews_ratings/ratings');
        $this->_addBreadcrumb(Mage::helper('adminhtml')->__('Manage Ratings'), Mage::helper('adminhtml')->__('Manage Ratings'));
        $this->_addContent($this->getLayout()->createBlock('adminhtml/rating_rating'));

        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/rating/edit')]
    public function editAction(): void
    {
        $this->_initEnityId();
        $this->loadLayout();

        $ratingModel = Mage::getModel('rating/rating');
        if ($this->getRequest()->getParam('id')) {
            $ratingModel->load($this->getRequest()->getParam('id'));
        }

        $this->_title($ratingModel->getId() ? $ratingModel->getRatingCode() : $this->__('New Rating'));

        $this->_setActiveMenu('catalog/reviews_ratings/ratings');
        $this->_addBreadcrumb(Mage::helper('adminhtml')->__('Manage Ratings'), Mage::helper('adminhtml')->__('Manage Ratings'));

        $this->_addContent($this->getLayout()->createBlock('adminhtml/rating_edit'))
            ->_addLeft($this->getLayout()->createBlock('adminhtml/rating_edit_tabs'));
        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/rating/new')]
    public function newAction(): void
    {
        $this->_forward('edit');
    }

    /**
     * Save rating
     */
    #[Maho\Config\Route('/admin/rating/save')]
    public function saveAction(): void
    {
        $this->_initEnityId();

        if ($this->getRequest()->getPost()) {
            try {
                $ratingModel = Mage::getModel('rating/rating');
                $ratingCode = $this->getRequest()->getParam('rating_code');
                $entityId = Mage::registry('entityId');
                $ratingModel->setRatingCode($ratingCode === null ? null : (string) $ratingCode)
                    ->setRatingCodes($this->getRequest()->getParam('rating_codes'))
                    ->setStores((array) $this->getRequest()->getParam('stores'))
                    ->setPosition((int) $this->getRequest()->getParam('position'))
                    ->setId($this->getRequest()->getParam('id'))
                    ->setEntityId($entityId === null ? null : (int) $entityId);

                /** @var Mage_Rating_Service_Rating $service */
                $service = Mage::getService('rating/rating');
                $service->save($ratingModel);

                Mage::getSingleton('adminhtml/session')->addSuccess(Mage::helper('adminhtml')->__('The rating has been saved.'));
                Mage::getSingleton('adminhtml/session')->setRatingData(false);

                $this->_redirect('*/*/');
                return;
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                Mage::getSingleton('adminhtml/session')->setRatingData($this->getRequest()->getPost());
                $this->_redirect('*/*/edit', ['id' => $this->getRequest()->getParam('id')]);
                return;
            }
        }
        $this->_redirect('*/*/');
    }

    #[Maho\Config\Route('/admin/rating/delete')]
    public function deleteAction(): void
    {
        if ($this->getRequest()->getParam('id') > 0) {
            try {
                /** @var Mage_Rating_Service_Rating $service */
                $service = Mage::getService('rating/rating');
                $service->delete($service->getById((int) $this->getRequest()->getParam('id')));
                Mage::getSingleton('adminhtml/session')->addSuccess(Mage::helper('adminhtml')->__('The rating has been deleted.'));
                $this->_redirect('*/*/');
            } catch (Exception $e) {
                Mage::getSingleton('adminhtml/session')->addError($e->getMessage());
                $this->_redirect('*/*/edit', ['id' => $this->getRequest()->getParam('id')]);
            }
        }
        $this->_redirect('*/*/');
    }

    protected function _initEnityId(): void
    {
        $this->_title($this->__('Catalog'))
             ->_title($this->__('Reviews and Ratings'))
             ->_title($this->__('Manage Ratings'));

        Mage::register('entityId', Mage::getModel('rating/rating_entity')->getIdByCode('product'));
    }
}
