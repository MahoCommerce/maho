<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Install
 */

declare(strict_types=1);

use Maho\DataObject;

class Mage_Install_Block_Configuration_Database extends Mage_Core_Block_Template
{
    /**
     * Array of Database blocks keyed by name
     *
     * @var array<string, array{block: string, template: string, instance: Mage_Install_Block_Configuration_Database_Type|null}>
     */
    protected array $databases = [];

    /**
     * Adding customized database block template for database model type
     */
    public function addDatabaseBlock(string $type, string $block, string $template): self
    {
        $this->databases[$type] = [
            'block' => $block,
            'template' => $template,
            'instance' => null,
        ];

        return $this;
    }

    public function getDatabaseBlock(string $type): false|Mage_Install_Block_Configuration_Database_Type
    {
        return isset($this->databases[$type]) ? $this->getDatabaseBlockInstance($type) : false;
    }

    /**
     * @return list<Mage_Install_Block_Configuration_Database_Type>
     */
    public function getDatabaseBlocks(): array
    {
        $databases = [];
        foreach (array_keys($this->databases) as $type) {
            $databases[] = $this->getDatabaseBlockInstance($type);
        }
        return $databases;
    }

    /**
     * Create the block of the database $type that addDatabaseBlock() added, or return the block that this method created before.
     */
    protected function getDatabaseBlockInstance(string $type): Mage_Install_Block_Configuration_Database_Type
    {
        if ($this->databases[$type]['instance'] === null) {
            $block = $this->getLayout()->createBlock($this->databases[$type]['block']);
            if (!$block instanceof Mage_Install_Block_Configuration_Database_Type) {
                throw new UnexpectedValueException(sprintf(
                    'The block of the database type "%s" must extend %s.',
                    $type,
                    Mage_Install_Block_Configuration_Database_Type::class,
                ));
            }
            $block->setTemplate($this->databases[$type]['template'])->setIdPrefix($type);
            $this->databases[$type]['instance'] = $block;
        }
        return $this->databases[$type]['instance'];
    }

    public function getFormData(): DataObject
    {
        $data = $this->getData('form_data');
        if ($data === null) {
            $data = Mage::getSingleton('install/session')->getConfigData(true);
            if (empty($data)) {
                $data = Mage::getModel('install/installer_config')->getFormData();
            } else {
                $data = new DataObject($data);
            }
            $this->setFormData($data);
        }
        return $data;
    }
}
