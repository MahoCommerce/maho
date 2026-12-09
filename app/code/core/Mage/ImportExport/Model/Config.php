<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

declare(strict_types=1);

class Mage_ImportExport_Model_Config
{
    /**
     * Get data about models from specified config key.
     *
     * @throws Mage_Core_Exception
     * @return array<string, array{model: string, label: string}>
     */
    public static function getModels(string $configKey): array
    {
        $entities = [];

        foreach (Mage::getConfig()->getNode($configKey)->asCanonicalArray() as $entityType => $entityParams) {
            if (empty($entityParams['model_token'])) {
                Mage::throwException(Mage::helper('importexport')->__('Node does not has model token tag'));
            }
            $entities[$entityType] = [
                'model' => $entityParams['model_token'],
                'label' => empty($entityParams['label']) ? $entityType : $entityParams['label'],
            ];
        }
        return $entities;
    }

    /**
     * Get model params as combo-box options.
     *
     * @param bool $withEmpty OPTIONAL Include 'Please Select' option or not
     * @return list<array{value: string, label: string}>
     */
    public static function getModelsComboOptions(string $configKey, bool $withEmpty = false): array
    {
        $options = [];

        if ($withEmpty) {
            $options[] = ['label' => Mage::helper('importexport')->__('-- Please Select --'), 'value' => ''];
        }
        foreach (self::getModels($configKey) as $type => $params) {
            $options[] = ['value' => $type, 'label' => $params['label']];
        }
        return $options;
    }

    /**
     * Get model params as array of options.
     *
     * @param bool $withEmpty OPTIONAL Include 'Please Select' option or not
     * @return array<int|string, string>
     */
    public static function getModelsArrayOptions(string $configKey, bool $withEmpty = false): array
    {
        $options = [];
        if ($withEmpty) {
            $options[0] = Mage::helper('importexport')->__('-- Please Select --');
        }
        foreach (self::getModels($configKey) as $type => $params) {
            $options[$type] = $params['label'];
        }
        return $options;
    }
}
