<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_AdminActivityLog
 */

declare(strict_types=1);

class Maho_AdminActivityLog_Model_Login extends Mage_Core_Model_Abstract
{
    public const string TYPE_LOGIN = 'login';
    public const string TYPE_LOGOUT = 'logout';
    public const string TYPE_FAILED = 'failed';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('adminactivitylog/login');
    }

    public function logLogin(Mage_Admin_Model_User $user): self
    {
        if (!Mage::helper('adminactivitylog')->shouldLogAuth()) {
            return $this;
        }

        $this->setData([
            'user_id' => $user->getId(),
            'username' => $user->getUsername(),
            'type' => self::TYPE_LOGIN,
            'ip_address' => Mage::helper('core/http')->getRemoteAddr(),
            'user_agent' => Mage::helper('core/http')->getHttpUserAgent(),
        ]);
        $this->save();

        return $this;
    }

    public function logLogout(Mage_Admin_Model_User $user): self
    {
        if (!Mage::helper('adminactivitylog')->shouldLogAuth()) {
            return $this;
        }

        $this->setData([
            'user_id' => $user->getId(),
            'username' => $user->getUsername(),
            'type' => self::TYPE_LOGOUT,
            'ip_address' => Mage::helper('core/http')->getRemoteAddr(),
            'user_agent' => Mage::helper('core/http')->getHttpUserAgent(),
        ]);
        $this->save();

        return $this;
    }

    public function logFailedLogin(#[\SensitiveParameter] string $username, string $reason = ''): self
    {
        if (!Mage::helper('adminactivitylog')->shouldLogFailedAuth()) {
            return $this;
        }

        $this->setData([
            'username' => $username,
            'type' => self::TYPE_FAILED,
            'failure_reason' => $reason,
            'ip_address' => Mage::helper('core/http')->getRemoteAddr(),
            'user_agent' => Mage::helper('core/http')->getHttpUserAgent(),
        ]);
        $this->save();

        return $this;
    }

    #[\Override]
    protected function _beforeSave(): static
    {
        if (!$this->getId()) {
            $this->setCreatedAt(Mage::app()->getLocale()->formatDateForDb('now'));
        }
        return parent::_beforeSave();
    }
}
