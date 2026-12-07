<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

class Mage_Review_Block_Form extends Mage_Core_Block_Template
{
    public function __construct()
    {
        $customerSession = Mage::getSingleton('customer/session');

        parent::__construct();

        $data =  Mage::getSingleton('review/session')->getFormData(true);
        $data = new \Maho\DataObject($data);

        // add logged in customer name as nickname
        if (!$data->getNickname()) {
            $customer = $customerSession->getCustomer();
            if ($customer && $customer->getId()) {
                $data->setNickname($customer->getFirstname());
            }
        }

        $this->setAllowWriteReviewFlag(
            $customerSession->isLoggedIn()
            || Mage::helper('review')->getIsGuestAllowToWrite(),
        );

        if (!$this->getAllowWriteReviewFlag()) {
            $this->setLoginLink(
                Mage::getUrl('customer/account/login/', [
                    Mage_Customer_Helper_Data::REFERER_QUERY_PARAM_NAME => Mage::helper('core')->urlEncode(
                        Mage::getUrl('*/*/*', ['_current' => true])
                        . '#review-form',
                    ),
                ]),
            );
        }

        $this->setTemplate('review/form.phtml')
            ->assign('data', $data)
            ->assign('messages', Mage::getSingleton('review/session')->getMessages(true));
    }

    /**
     * @return false|Mage_Catalog_Model_Product|Mage_Core_Model_Abstract
     * @throws Exception
     */
    public function getProductInfo(): false|object
    {
        $product = Mage::registry('current_product');
        if (is_object($product) && ($product->getId() == $this->getRequest()->getParam('id'))) {
            return $product;
        }

        $product = Mage::getModel('catalog/product');
        return $product->load($this->getRequest()->getParam('id'));
    }

    public function getFormActionUrl(): string
    {
        $productId = Mage::app()->getRequest()->getParam('id', false);
        return Mage::getUrl('review/product/post', ['id' => $productId, '_secure' => $this->_isSecure()]);
    }

    /**
     * @return Mage_Rating_Model_Resource_Rating_Collection|null null when Mage_Rating is disabled
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getRatings(): ?Mage_Rating_Model_Resource_Rating_Collection
    {
        if (!Mage::helper('review')->isModuleEnabled('Mage_Rating')) {
            return null;
        }
        return Mage::getModel('rating/rating')
            ->getResourceCollection()
            ->addEntityFilter('product')
            ->setPositionOrder()
            ->addRatingPerStoreName(Mage::app()->getStore()->getId())
            ->setStoreFilter(Mage::app()->getStore()->getId())
            ->load()
            ->addOptionToItems();
    }

    public function getAllowWriteReviewFlag(): ?bool
    {
        $value = $this->getData('allow_write_review_flag');
        return $value === null ? null : (bool) $value;
    }

    public function setAllowWriteReviewFlag(?bool $value = true): static
    {
        return $this->setData('allow_write_review_flag', $value);
    }

    public function setLoginLink(?string $value): static
    {
        return $this->setData('login_link', $value);
    }
}
