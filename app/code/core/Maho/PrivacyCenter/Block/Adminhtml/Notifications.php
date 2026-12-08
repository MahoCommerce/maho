<?php

/**
 * The notices at the top of each admin page about the privacy requests that need an action.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Block_Adminhtml_Request_Grid as Grid;

class Maho_PrivacyCenter_Block_Adminhtml_Notifications extends Mage_Adminhtml_Block_Template
{
    #[\Override]
    protected ?string $_template = 'privacycenter/notifications.phtml';

    /**
     * The notices to show, each with its text and the URL of the grid that lists its requests.
     *
     * @return list<array{text: string, url: string}>
     */
    public function getNotices(): array
    {
        if (!Mage::getSingleton('admin/session')->isAllowed('customer/privacy')) {
            return [];
        }
        $helper = Mage::helper('privacycenter');
        $notices = [];
        $awaitingApproval = $this->getCollection()->addAwaitingApprovalFilter()->getSize();
        if ($awaitingApproval > 0) {
            $notices[] = [
                'text' => $helper->__('Erasure requests that wait for your approval: %d.', $awaitingApproval),
                'url' => $this->getGridUrl(['status' => Grid::FILTER_AWAITING_APPROVAL]),
            ];
        }
        $deadline = new DateTimeImmutable('now', new DateTimeZone('UTC'))->modify(sprintf('+%d days', Grid::DUE_SOON_DAYS));
        $dueSoon = $this->getCollection()->addDueBeforeFilter($deadline)->getSize();
        if ($dueSoon > 0) {
            $notices[] = [
                'text' => $helper->__('Privacy requests that need an answer in %d days or less: %d. The GDPR gives the store one month to answer.', Grid::DUE_SOON_DAYS, $dueSoon),
                'url' => $this->getGridUrl(['reply_by' => Grid::FILTER_DUE_SOON]),
            ];
        }
        return $notices;
    }

    protected function getCollection(): Maho_PrivacyCenter_Model_Resource_Request_Collection
    {
        return Mage::getResourceModel('privacycenter/request_collection');
    }

    /**
     * @param array<string, string> $filter
     */
    protected function getGridUrl(array $filter): string
    {
        return $this->getUrl('adminhtml/customer_privacy/index', ['_query' => ['filter' => base64_encode(http_build_query($filter))]]);
    }
}
