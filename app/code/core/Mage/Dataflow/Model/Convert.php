<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ContainerVars from Mage_Dataflow_Model_Convert_Container_Interface
 */
class Mage_Dataflow_Model_Convert
{
    /**
     * @param ContainerVars $vars
     */
    public static function convert(string $class, string $method, mixed $data, array $vars = []): mixed
    {
        $action = new Mage_Dataflow_Model_Convert_Action();
        $action->setParam('method', $method)->setParam('class', $class);

        $container = $action->getContainer();
        $container->setData($data)->setVar($vars);

        $action->run();
        return $container->getData();
    }
}
