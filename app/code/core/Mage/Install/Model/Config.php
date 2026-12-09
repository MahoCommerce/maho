<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Install
 */

declare(strict_types=1);

class Mage_Install_Model_Config extends Maho\Simplexml\Config
{
    public const string XML_PATH_WIZARD_STEPS     = 'wizard/steps';
    public const string XML_PATH_CHECK_WRITEABLE  = 'check/filesystem/writeable';
    public const string XML_PATH_CHECK_EXTENSIONS = 'check/php/extensions';

    /** @var array<string, array<string, string>> */
    protected array $_optionsMapping = [self::XML_PATH_CHECK_WRITEABLE => [
        'app_etc' => 'etc_dir',
        'var'     => 'var_dir',
        'media'   => 'media_dir',
    ]];

    public function __construct()
    {
        parent::__construct();
        $this->loadString('<?xml version="1.0"?><config></config>');
        Mage::getConfig()->loadModulesConfiguration('install.xml', $this);
    }

    /**
     * Get array of wizard steps
     *
     * [$index => Maho\DataObject ]
     *
     * @return array<Maho\DataObject>
     */
    public function getWizardSteps(): array
    {
        $steps = [];
        foreach ((array) $this->getNode(self::XML_PATH_WIZARD_STEPS) as $stepName => $step) {
            $stepObject = new Maho\DataObject((array) $step);
            $stepObject->setName($stepName);
            $steps[] = $stepObject;
        }
        return $steps;
    }

    /**
     * Retrieve writable full paths for checking
     *
     * @return array<string, array{path: string, existence?: string, recursive?: string}>
     */
    public function getWritableFullPathsForCheck(): array
    {
        $paths = [];
        $items = $this->getNode(self::XML_PATH_CHECK_WRITEABLE);
        if ($items === false) {
            return $paths;
        }

        if (isset($items->app_etc)) {
            $app_etc = BP . $items->app_etc->path;
            if (!file_exists($app_etc)) {
                @mkdir(BP . $items->app_etc->path, 0744, true);
            }
        }

        foreach ($items->children() as $nodeKey => $item) {
            if (isset($this->_optionsMapping[self::XML_PATH_CHECK_WRITEABLE][$nodeKey])) {
                $configKey = $this->_optionsMapping[self::XML_PATH_CHECK_WRITEABLE][$nodeKey];
                $value = ['path' => Mage::app()->getConfig()->getOptions()->getData($configKey)];
            } else {
                $value = ['path' => dirname((string) Mage::getRoot()) . $item->path];
            }
            if (isset($item->existence)) {
                $value['existence'] = (string) $item->existence;
            }
            if (isset($item->recursive)) {
                $value['recursive'] = (string) $item->recursive;
            }
            $paths[$nodeKey] = $value;
        }

        return $paths;
    }

    /**
     * Retrieve required PHP extensions. A key with a list needs one of the extensions in the list.
     *
     * @return array<string, list<string>>
     */
    public function getExtensionsForCheck(): array
    {
        $res = [];
        $items = (array) $this->getNode(self::XML_PATH_CHECK_EXTENSIONS);

        foreach ($items as $name => $value) {
            if (!empty($value)) {
                $res[$name] = [];
                foreach ($value as $subname => $subvalue) {
                    $res[$name][] = $subname;
                }
            } else {
                $res[$name] = (array) $value;
            }
        }

        return $res;
    }
}
