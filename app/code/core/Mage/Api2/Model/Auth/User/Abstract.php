<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Api2
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
abstract class Mage_Api2_Model_Auth_User_Abstract
{
    /**
     * Customer/Admin identifier
     */
    protected ?int $_userId = null;

    /**
     * User Role
     */
    protected ?int $_role = null;

    /**
     * Retrieve user human-readable label
     */
    public function getLabel(): string
    {
        return $this->getType();
    }

    /**
     * Retrieve user role
     */
    abstract public function getRole(): int;

    /**
     * Retrieve user type
     */
    abstract public function getType(): string;

    /**
     * Retrieve user identifier
     */
    public function getUserId(): int
    {
        return $this->_userId;
    }

    /**
     * Set user identifier
     *
     * @param int $userId User identifier
     */
    public function setUserId(mixed $userId): Mage_Api2_Model_Auth_User_Abstract
    {
        $this->_userId = $userId;

        return $this;
    }
}
