<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Install
 */

declare(strict_types=1);

class Mage_Install_Model_Installer extends Maho\DataObject
{
    /**
     * Installer host response used to check urls
     */
    public const string INSTALLER_HOST_RESPONSE   = 'MAGENTO';

    /**
     * Installer data model used to store data between installation steps
     */
    protected Mage_Install_Model_Session|Mage_Install_Model_Installer_Data|null $_dataModel = null;

    /**
     * Checking install status of application
     */
    public function isApplicationInstalled(): bool
    {
        return Mage::isInstalled();
    }

    /**
     * Get data model
     *
     * @return Mage_Install_Model_Session|Mage_Install_Model_Installer_Data
     */
    public function getDataModel(): \Mage_Install_Model_Session|\Mage_Install_Model_Installer_Data|null
    {
        if (is_null($this->_dataModel)) {
            $this->setDataModel(Mage::getSingleton('install/session'));
        }
        return $this->_dataModel;
    }

    /**
     * Set data model to store data between installation steps
     *
     * @param Mage_Install_Model_Session|Mage_Install_Model_Installer_Data $model
     * @return $this
     */
    public function setDataModel(Maho\DataObject $model): static
    {
        $this->_dataModel = $model;
        return $this;
    }

    /**
     * Check server settings
     */
    public function checkServer(): bool
    {
        try {
            Mage::getModel('install/installer_filesystem')->install();

            Mage::getModel('install/installer_env')->install();
            $result = true;
        } catch (Exception) {
            $result = false;
        }
        $this->setData('server_check_status', $result);
        return $result;
    }

    /**
     * Retrieve server checking result status
     *
     * @return bool
     */
    public function getServerCheckStatus(): ?bool
    {
        $status = $this->getData('server_check_status');
        $status ??= $this->checkServer();
        return $status;
    }

    /**
     * Installation config data
     *
     * @param array<string, mixed> $data
     */
    public function installConfig(array $data): static
    {
        $data['db_active'] = true;

        $data = Mage::getSingleton('install/installer_db')->checkDbConnectionData($data);

        Mage::getSingleton('install/installer_config')
            ->setConfigData($data)
            ->install();
        return $this;
    }

    /**
     * Database installation
     *
     * @return $this
     */
    public function installDb(): static
    {
        /** @var \Maho\Db\Adapter\AdapterInterface $adapter */
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_setup');
        \Maho\Db\Schema\Applier::applyAll($adapter);
        \Maho\Db\Schema\Status::markApplied($adapter);

        Mage_Core_Model_Resource_Setup::applyAllUpdates();
        $data = $this->getDataModel()->getConfigData();

        /**
         * Saving host information into DB
         */
        $setupModel = new Mage_Core_Model_Resource_Setup('core_setup');

        $unsecureBaseUrl = Mage::getBaseUrl('web');
        if (!empty($data['unsecure_base_url'])) {
            $unsecureBaseUrl = $data['unsecure_base_url'];
            $setupModel->setConfigData(Mage_Core_Model_Store::XML_PATH_UNSECURE_BASE_URL, $unsecureBaseUrl);
        }

        if (!empty($data['use_secure'])) {
            $setupModel->setConfigData(Mage_Core_Model_Store::XML_PATH_SECURE_IN_FRONTEND, '1');
            $setupModel->setConfigData(Mage_Core_Model_Store::XML_PATH_SECURE_BASE_URL, $data['secure_base_url']);
            if (!empty($data['use_secure_admin'])) {
                $setupModel->setConfigData(Mage_Core_Model_Store::XML_PATH_SECURE_IN_ADMINHTML, '1');
            }
        } elseif (!empty($data['unsecure_base_url'])) {
            $setupModel->setConfigData(Mage_Core_Model_Store::XML_PATH_SECURE_BASE_URL, $unsecureBaseUrl);
        }

        /**
         * Saving locale information into DB
         */
        $locale = $this->getDataModel()->getLocaleData();
        if (!empty($locale['locale'])) {
            $setupModel->setConfigData(Mage_Core_Model_Locale::XML_PATH_DEFAULT_LOCALE, $locale['locale']);
        }
        if (!empty($locale['timezone'])) {
            $setupModel->setConfigData(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE, $locale['timezone']);
        }
        if (!empty($locale['currency'])) {
            $setupModel->setConfigData(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE, $locale['currency']);
            $setupModel->setConfigData(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_DEFAULT, $locale['currency']);
            $setupModel->setConfigData(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_ALLOW, $locale['currency']);
        }

        Mage_Core_Model_Resource_Setup::applyAllDataUpdates();

        return $this;
    }

    /**
     * Load the admin user with the username in $data, or a new user when there is none, and add $data to it.
     *
     * @param array<string, mixed> $data
     */
    public function prepareAdministrator(array $data): Mage_Admin_Model_User
    {
        $user = Mage::getModel('admin/user')
            ->load($data['username'], 'username');
        $user->addData($data);
        return $user;
    }

    /**
     * Validate $user and add each error to the data model. Return the errors, or an empty array when $user is valid.
     *
     * @return array<int|string, string> the error messages, by field name or by position
     */
    public function validateAdministrator(Mage_Admin_Model_User $user): array
    {
        $result = $user->validate();
        if ($result === true) {
            return [];
        }
        foreach ($result as $error) {
            $this->getDataModel()->addError($error);
        }
        return $result;
    }

    /**
     * Create admin user.
     * Parameter can be prepared user model or array of data.
     * Returns TRUE or throws exception.
     *
     * @param array<string, string>|Mage_Admin_Model_User $data
     */
    public function createAdministrator(\Mage_Admin_Model_User|array $data): bool
    {
        $user = Mage::getModel('admin/user')
            ->load('admin', 'username');
        if ($user && $user->getPassword() == '4297f44b13955235245b2497399d7a93') {
            $user->delete();
        }

        //to support old logic checking if real data was passed
        if (is_array($data)) {
            $data = $this->prepareAdministrator($data);
            if ($this->validateAdministrator($data) !== []) {
                throw new Exception(Mage::helper('install')->__('Please correct the user data and try again.'));
            }
        }

        //run time flag to force saving entered password
        $data->setForceNewPassword(true);
        /** @var Mage_Admin_Service_User $service */
        $service = Mage::getService('admin/user');
        $roleId = $service->getDefaultRoleId()
            ?? throw new Exception(Mage::helper('install')->__('No admin role found'));
        $service->save($data, $roleId);

        return true;
    }

    /**
     * Validating encryption key.
     * Returns TRUE or array of error messages.
     *
     * @return string[]|true
     */
    public function validateEncryptionKey(string $key): true|array
    {
        if (!$key || Mage::helper('core')->validateKeyAsHex($key)) {
            return true;
        }

        $error = Mage::helper('install')->__(
            'The encryption key must be %d hexadecimal characters long.',
            Mage_Core_Model_Encryption::KEY_LENGTH_HEX,
        );
        $this->getDataModel()->addError($error);

        return [$error];
    }

    public function installEnryptionKey(): self
    {
        Mage::getSingleton('install/installer_config')->replaceTmpEncryptKey();
        return $this;
    }

    public function finish(): self
    {
        Mage::getSingleton('install/installer_config')->replaceTmpInstallDate();
        Mage::app()->cleanCache();

        $cacheData = [];
        foreach (Mage::helper('core')->getCacheTypes() as $type => $label) {
            $cacheData[$type] = 1;
        }
        Mage::app()->saveUseCache($cacheData);
        return $this;
    }
}
