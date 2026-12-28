<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

class Mage_Dataflow_Model_Convert_Adapter_Http extends Mage_Dataflow_Model_Convert_Adapter_Abstract
{
    #[\Override]
    public function load(): static
    {
        if ($_FILES === []) {
            echo '<form method="POST" enctype="multipart/form-data">';
            echo 'File to upload: <input type="file" name="io_file"> <input type="submit" value="Upload">';
            echo '</form>';
            exit;
        }
        if (!empty($_FILES['io_file']['tmp_name']) && is_string($_FILES['io_file']['tmp_name'])) {
            $this->setData(file_get_contents($_FILES['io_file']['tmp_name']));
        }
        return $this;
    }

    #[\Override]
    public function save(): static
    {
        if ($this->getVars()) {
            foreach ($this->getVars() as $key => $value) {
                header($key . ': ' . $value);
            }
        }
        echo $this->getData();
        return $this;
    }

    public function loadFile(): static
    {
        if ($_FILES === []) {
            echo '<form method="POST" enctype="multipart/form-data">';
            echo 'File to upload: <input type="file" name="io_file"> <input type="submit" value="Upload">';
            echo '</form>';
            exit;
        }
        if (!empty($_FILES['io_file']['tmp_name'])) {
            $uploader = Mage::getModel('core/file_uploader', 'io_file');
            $uploader->setAllowedExtensions(['csv','xml']);
            $path = Mage::getBaseDir('tmp') . '/';
            $uploader->save($path);
            if ($uploadFile = $uploader->getUploadedFileName()) {
                $session = Mage::getModel('dataflow/session');
                $session->setCreatedDate(date(Mage_Core_Model_Locale::DATETIME_FORMAT));
                $session->setDirection('import');
                $session->setUserId(Mage::getSingleton('admin/session')->getUser()->getId());
                $session->save();
                $sessionId = $session->getId();
                $newFilename = 'import_' . $sessionId . '_' . $uploadFile;
                rename($path . $uploadFile, $path . $newFilename);
                $session->setFile($newFilename);
                $session->save();
                $this->setData(file_get_contents($path . $newFilename));
                Mage::helper('dataflow')->storeUpload($path . $newFilename, $newFilename);
                Mage::register('current_dataflow_session_id', $sessionId);
            }
        }
        return $this;
    }
}
