<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ProductAlert
 */

declare(strict_types=1);

class Mage_ProductAlert_Model_Observer
{
    /**
     * Error email template configuration
     */
    public const string XML_PATH_ERROR_TEMPLATE   = 'catalog/productalert_cron/error_email_template';

    /**
     * Error email identity configuration
     */
    public const string XML_PATH_ERROR_IDENTITY   = 'catalog/productalert_cron/error_email_identity';

    /**
     * 'Send error emails to' configuration
     */
    public const string XML_PATH_ERROR_RECIPIENT  = 'catalog/productalert_cron/error_email';

    /**
     * Allow price alert
     */
    public const string XML_PATH_PRICE_ALLOW      = 'catalog/productalert/allow_price';

    /**
     * Allow stock alert
     */
    public const string XML_PATH_STOCK_ALLOW      = 'catalog/productalert/allow_stock';

    /**
     * Website collection array
     *
     * @var array<int, Mage_Core_Model_Website>|null
     */
    protected ?array $_websites = null;

    /**
     * Warning (exception) errors array
     *
     * @var list<string>
     */
    protected array $_errors = [];

    /**
     * Retrieve website collection array
     *
     * @return Mage_Core_Model_Website[]
     */
    protected function _getWebsites(): ?array
    {
        if (is_null($this->_websites)) {
            try {
                $this->_websites = Mage::app()->getWebsites();
            } catch (Exception $e) {
                $this->_errors[] = $e->getMessage();
            }
        }
        return $this->_websites;
    }

    /**
     * Process price emails
     */
    protected function _processPrice(Mage_ProductAlert_Model_Email $emailAlertModel): static
    {
        $emailAlertModel->setType('price');
        $originalStore = Mage::app()->getStore();
        foreach ($this->_getWebsites() as $website) {
            /** @var Mage_Core_Model_Website $website */

            if (!$website->getDefaultGroup() || !$website->getDefaultGroup()->getDefaultStore()) {
                continue;
            }
            if (!Mage::getStoreConfig(self::XML_PATH_PRICE_ALLOW, $website->getDefaultGroup()->getDefaultStore()->getId())) {
                continue;
            }
            try {
                $collection = Mage::getModel('productalert/price')
                    ->getCollection()
                    ->addWebsiteFilter($website->getId())
                    ->setCustomerOrder();
            } catch (Exception $e) {
                $this->_errors[] = $e->getMessage();
                return $this;
            }

            $previousCustomer = null;
            $emailAlertModel->setWebsite($website);
            Mage::app()->setCurrentStore($website->getDefaultGroup()->getDefaultStore());
            /** @var Mage_ProductAlert_Model_Price $alert */
            foreach ($collection as $alert) {
                try {
                    if (!$previousCustomer || $previousCustomer->getId() != $alert->getCustomerId()) {
                        $customer = Mage::getModel('customer/customer')->load($alert->getCustomerId());
                        if ($previousCustomer) {
                            $emailAlertModel->send();
                        }
                        if (!$customer->getId()) {
                            continue;
                        }
                        $previousCustomer = $customer;
                        $emailAlertModel->clean();
                        $emailAlertModel->setCustomer($customer);
                    } else {
                        $customer = $previousCustomer;
                    }

                    $product = Mage::getModel('catalog/product')
                        ->setStoreId($website->getDefaultStore()->getId())
                        ->load($alert->getProductId());
                    if (!$product) {
                        continue;
                    }
                    $product->setCustomerGroupId($customer->getGroupId());
                    // The load ran for the group of the cron, so a module that sets a price for the group sets it again
                    Mage::dispatchEvent('catalog_product_customer_group_set_after', ['product' => $product]);
                    if ($alert->getPrice() > $product->getFinalPrice()) {
                        $productPrice = $product->getFinalPrice();
                        $crossedOutPrice = $product->getCrossedOutPrice();
                        // The cart rounds the price to cents before it adds the tax, as the price template does.
                        $store = $website->getDefaultStore();
                        $product->setFinalPrice(Mage::helper('tax')->getPrice($product, $store->roundPrice($productPrice)));
                        $product->setPrice(Mage::helper('tax')->getPrice($product, $store->roundPrice($product->getPrice())));
                        if ($product->hasData('crossed_out_price')) {
                            // The final price now has the tax, so the comparison with the price of the history ends here
                            $product->setCrossedOutFinalPrice(null)->setCrossedOutPrice(
                                $crossedOutPrice === null ? null : Mage::helper('tax')->getPrice($product, $store->roundPrice($crossedOutPrice)),
                            );
                        }
                        $emailAlertModel->addPriceProduct($product);

                        $alert->setPrice($productPrice);
                        $alert->setLastSendDate(Mage::app()->getLocale()->formatDateForDb('now'));
                        $alert->setSendCount($alert->getSendCount() + 1);
                        $alert->setStatus(1);
                        $alert->save();
                    }
                } catch (Exception $e) {
                    $this->_errors[] = $e->getMessage();
                }
            }
            if ($previousCustomer) {
                try {
                    $emailAlertModel->send();
                } catch (Exception $e) {
                    $this->_errors[] = $e->getMessage();
                }
            }
        }
        Mage::app()->setCurrentStore($originalStore);
        return $this;
    }

    /**
     * Process stock emails
     */
    protected function _processStock(Mage_ProductAlert_Model_Email $emailAlertModel): static
    {
        $emailAlertModel->setType('stock');
        $originalStore = Mage::app()->getStore();

        foreach ($this->_getWebsites() as $website) {
            /** @var Mage_Core_Model_Website $website */

            if (!$website->getDefaultGroup() || !$website->getDefaultGroup()->getDefaultStore()) {
                continue;
            }
            if (!Mage::getStoreConfig(self::XML_PATH_STOCK_ALLOW, $website->getDefaultGroup()->getDefaultStore()->getId())) {
                continue;
            }
            try {
                $collection = Mage::getModel('productalert/stock')
                    ->getCollection()
                    ->addWebsiteFilter($website->getId())
                    ->addStatusFilter(0)
                    ->setCustomerOrder();
            } catch (Exception $e) {
                $this->_errors[] = $e->getMessage();
                return $this;
            }

            $previousCustomer = null;
            $emailAlertModel->setWebsite($website);
            Mage::app()->setCurrentStore($website->getDefaultGroup()->getDefaultStore());
            /** @var Mage_ProductAlert_Model_Stock $alert */
            foreach ($collection as $alert) {
                try {
                    if (!$previousCustomer || $previousCustomer->getId() != $alert->getCustomerId()) {
                        $customer = Mage::getModel('customer/customer')->load($alert->getCustomerId());
                        if ($previousCustomer) {
                            $emailAlertModel->send();
                        }
                        if (!$customer->getId()) {
                            continue;
                        }
                        $previousCustomer = $customer;
                        $emailAlertModel->clean();
                        $emailAlertModel->setCustomer($customer);
                    } else {
                        $customer = $previousCustomer;
                    }

                    $product = Mage::getModel('catalog/product')
                        ->setStoreId($website->getDefaultStore()->getId())
                        ->load($alert->getProductId());

                    if (!$product) {
                        continue;
                    }

                    $product->setCustomerGroupId($customer->getGroupId());
                    // The load ran for the group of the cron, so a module that sets a price for the group sets it again
                    Mage::dispatchEvent('catalog_product_customer_group_set_after', ['product' => $product]);

                    if ($product->isSalable()) {
                        $emailAlertModel->addStockProduct($product);

                        $alert->setSendDate(Mage::app()->getLocale()->formatDateForDb('now'));
                        $alert->setSendCount($alert->getSendCount() + 1);
                        $alert->setStatus(1);
                        $alert->save();
                    }
                } catch (Exception $e) {
                    $this->_errors[] = $e->getMessage();
                }
            }

            if ($previousCustomer) {
                try {
                    $emailAlertModel->send();
                } catch (Exception $e) {
                    $this->_errors[] = $e->getMessage();
                }
            }
        }
        Mage::app()->setCurrentStore($originalStore);

        return $this;
    }

    /**
     * Send email to administrator if error
     */
    protected function _sendErrorEmail(): static
    {
        if (count($this->_errors)) {
            if (!Mage::getStoreConfig(self::XML_PATH_ERROR_TEMPLATE)) {
                return $this;
            }

            $sender = Mage::getStoreConfig(self::XML_PATH_ERROR_IDENTITY);
            $recipient = Mage::getStoreConfig(self::XML_PATH_ERROR_RECIPIENT);
            $emailTemplate = Mage::getModel('core/email_template');
            /** @var Mage_Core_Model_Email_Template $emailTemplate */
            $emailTemplate->setDesignConfig(['area'  => 'backend'])
                ->sendTransactional(
                    Mage::getStoreConfig(self::XML_PATH_ERROR_TEMPLATE),
                    $sender === null ? null : (string) $sender,
                    $recipient === null ? null : (string) $recipient,
                    null,
                    ['warnings' => implode("\n", $this->_errors)],
                );

            $this->_errors = [];
        }
        return $this;
    }

    /**
     * Run process send product alerts
     */
    #[Maho\Config\CronJob('catalog_product_alert', configPath: 'crontab/jobs/catalog_product_alert/schedule/cron_expr')]
    public function process(): static
    {
        $email = Mage::getModel('productalert/email');
        $this->_processPrice($email);
        $this->_processStock($email);
        $this->_sendErrorEmail();

        return $this;
    }
}
