<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Block_Messages extends Mage_Core_Block_Template
{
    /**
     * Messages collection
     *
     * @var Mage_Core_Model_Message_Collection
     */
    protected $_messages;

    /**
     * Store first level html tag name for messages html output
     *
     * @var string
     */
    protected $_messagesFirstLevelTagName = 'ul';

    /**
     * Store second level html tag name for messages html output
     *
     * @var string
     */
    protected $_messagesSecondLevelTagName = 'li';

    /**
     * Store content wrapper html tag name for messages html output
     *
     * @var string
     */
    protected $_messagesContentWrapperTagName = 'span';

    /**
     * Storage for used types of message storages
     *
     * @var list<string>
     */
    protected array $_usedStorageTypes = ['core/session'];

    #[\Override]
    protected function _prepareLayout()
    {
        $this->addMessages(Mage::getSingleton('core/session')->getMessages(true));
        return parent::_prepareLayout();
    }

    #[\Deprecated(message: 'message text is always escaped, so this flag no longer does anything', since: '26.9')]
    public function setEscapeMessageFlag(?bool $flag = true): self
    {
        return $this;
    }

    public function setMessages(Mage_Core_Model_Message_Collection $messages): self
    {
        $this->_messages = $messages;
        return $this;
    }

    public function addMessages(Mage_Core_Model_Message_Collection $messages): self
    {
        foreach ($messages->getItems() as $message) {
            $this->getMessageCollection()->add($message);
        }
        return $this;
    }

    public function getMessageCollection(): Mage_Core_Model_Message_Collection
    {
        if (!($this->_messages instanceof Mage_Core_Model_Message_Collection)) {
            $this->_messages = Mage::getModel('core/message_collection');
        }
        return $this->_messages;
    }

    public function addMessage(Mage_Core_Model_Message_Abstract $message): self
    {
        $this->getMessageCollection()->add($message);
        return $this;
    }

    /** @see Mage_Core_Model_Message::error() for the text, the arguments and the escaping */
    public function addError(string $text, string|\Maho\Message\Link|null ...$args): self
    {
        return $this->addMessage(Mage::getSingleton('core/message')->error($text, ...$args));
    }

    /** @see Mage_Core_Model_Message::warning() for the text, the arguments and the escaping */
    public function addWarning(string $text, string|\Maho\Message\Link|null ...$args): self
    {
        return $this->addMessage(Mage::getSingleton('core/message')->warning($text, ...$args));
    }

    /** @see Mage_Core_Model_Message::notice() for the text, the arguments and the escaping */
    public function addNotice(string $text, string|\Maho\Message\Link|null ...$args): self
    {
        return $this->addMessage(Mage::getSingleton('core/message')->notice($text, ...$args));
    }

    /** @see Mage_Core_Model_Message::success() for the text, the arguments and the escaping */
    public function addSuccess(string $text, string|\Maho\Message\Link|null ...$args): self
    {
        return $this->addMessage(Mage::getSingleton('core/message')->success($text, ...$args));
    }

    /**
     * @return Mage_Core_Model_Message_Abstract[]
     */
    public function getMessages(?string $type = null): array
    {
        return $this->getMessageCollection()->getItems($type);
    }

    public function getHtml(?string $type = null): string
    {
        $html = '<' . $this->_messagesFirstLevelTagName . ' id="admin_messages">';
        foreach ($this->getMessages($type) as $message) {
            $html .= '<' . $this->_messagesSecondLevelTagName . ' class="' . $message->getType() . '-msg">'
                . $this->_getMessageHtml($message)
                . '</' . $this->_messagesSecondLevelTagName . '>';
        }
        $html .= '</' . $this->_messagesFirstLevelTagName . '>';
        return $html;
    }

    public function getGroupedHtml(): string
    {
        $types = [
            Mage_Core_Model_Message::ERROR,
            Mage_Core_Model_Message::WARNING,
            Mage_Core_Model_Message::NOTICE,
            Mage_Core_Model_Message::SUCCESS,
        ];
        $html = '';
        foreach ($types as $type) {
            if ($messages = $this->getMessages($type)) {
                if (!$html) {
                    $html .= '<' . $this->_messagesFirstLevelTagName . ' class="messages">';
                }
                $html .= '<' . $this->_messagesSecondLevelTagName . ' class="' . $type . '-msg">';
                $html .= '<' . $this->_messagesFirstLevelTagName . '>';

                foreach ($messages as $message) {
                    $html .= '<' . $this->_messagesSecondLevelTagName . '>';
                    $html .= '<' . $this->_messagesContentWrapperTagName . '>';
                    $html .= $this->_getMessageHtml($message);
                    $html .= '</' . $this->_messagesContentWrapperTagName . '>';
                    $html .= '</' . $this->_messagesSecondLevelTagName . '>';
                }
                $html .= '</' . $this->_messagesFirstLevelTagName . '>';
                $html .= '</' . $this->_messagesSecondLevelTagName . '>';
            }
        }
        if ($html) {
            $html .= '</' . $this->_messagesFirstLevelTagName . '>';
        }
        $this->_messages = $this->getMessageCollection()->clear();
        return $html;
    }

    /**
     * Render one message as HTML. This method escapes the text and each argument.
     * A \Maho\Message\Link argument becomes an anchor. A newline becomes a line break.
     */
    protected function _getMessageHtml(Mage_Core_Model_Message_Abstract $message): string
    {
        $html = $message->formatText(
            (string) $this->escapeHtml((string) $message->getCode()),
            $this->_renderMessageArg(...),
            Mage::logException(...),
        );

        return nl2br($html, false);
    }

    /**
     * Render one message argument as HTML. An argument of a wrong type throws a TypeError.
     * formatText() catches it, logs it, and returns the text without substitution.
     */
    protected function _renderMessageArg(string|\Maho\Message\Link|null $arg): string
    {
        if ($arg instanceof \Maho\Message\Link) {
            return '<a href="' . $this->escapeUrl($arg->url) . '">' . $this->escapeHtml($arg->label) . '</a>';
        }

        return (string) $this->escapeHtml((string) $arg);
    }

    #[\Override]
    protected function _toHtml(): string
    {
        return $this->getGroupedHtml();
    }

    public function setMessagesFirstLevelTagName(string $tagName): void
    {
        $this->_messagesFirstLevelTagName = $tagName;
    }

    public function setMessagesSecondLevelTagName(string $tagName): void
    {
        $this->_messagesSecondLevelTagName = $tagName;
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function getCacheKeyInfo(): array
    {
        return [
            'storage_types' => serialize($this->_usedStorageTypes),
        ];
    }

    public function addStorageType(string $type): void
    {
        $this->_usedStorageTypes[] = $type;
    }
}
