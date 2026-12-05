<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Newsletter_Subscriber extends Mage_Adminhtml_Block_Template
{
    /**
     * @var Mage_Newsletter_Model_Resource_Queue_Collection|null
     */
    protected $_queueCollection = null;

    /**
     * @param array<string, mixed> $args
     */
    public function __construct(array $args = [])
    {
        parent::__construct($args);
        $this->setTemplate('newsletter/subscriber/list.phtml');
    }

    /**
     * Prepares block to render
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeToHtml()
    {
        $this->setChild('grid', $this->getLayout()->createBlock('adminhtml/newsletter_subscriber_grid', 'grid'));
        return parent::_beforeToHtml();
    }

    /**
     * Return queue collection with loaded neversent queues
     *
     * @return Mage_Newsletter_Model_Resource_Queue_Collection
     */
    public function getQueueCollection()
    {
        $this->_queueCollection ??= Mage::getResourceSingleton('newsletter/queue_collection')
            ->addTemplateInfo()
            ->addOnlyUnsentFilter()
            ->load();

        return $this->_queueCollection;
    }

    public function getShowQueueAdd(): bool
    {
        return (bool) $this->getChild('grid')->getShowQueueAdd();
    }

    /**
     * Return list of neversent queues for select
     *
     * @return list<array{value: mixed, label: mixed, ...<string, mixed>}>
     */
    public function getQueueAsOptions(): array
    {
        return $this->getQueueCollection()->toOptionArray();
    }
}
