<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Exception extends Exception
{
    /** @var array<string, list<Mage_Core_Model_Message_Abstract>> */
    protected array $_messages = [];

    /**
     * @return $this
     */
    public function addMessage(Mage_Core_Model_Message_Abstract $message): static
    {
        $this->_messages[$message->getType()] ??= [];
        $this->_messages[$message->getType()][] = $message;
        return $this;
    }

    /**
     * @return list<Mage_Core_Model_Message_Abstract>
     */
    public function getMessages(string $type = ''): array
    {
        if ($type == '') {
            $arrRes = [];
            foreach ($this->_messages as $messages) {
                $arrRes = array_merge($arrRes, $messages);
            }
            return $arrRes;
        }
        return $this->_messages[$type] ?? [];
    }

    /**
     * Set or append a message to existing one
     *
     * @param string $message
     * @param bool $append
     * @return $this
     */
    public function setMessage($message, $append = false): static
    {
        if ($append) {
            $this->message .= $message;
        } else {
            $this->message = $message;
        }
        return $this;
    }
}
