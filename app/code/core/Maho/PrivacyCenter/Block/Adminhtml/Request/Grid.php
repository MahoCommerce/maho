<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Request as Request;
use Maho_PrivacyCenter_Model_Resource_Request_Collection as Collection;

class Maho_PrivacyCenter_Block_Adminhtml_Request_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    /** The value of the Status filter that keeps the erasures that wait for an approval. */
    public const string FILTER_AWAITING_APPROVAL = 'awaiting_approval';

    /** The value of the Reply By filter that keeps the requests whose answer is late. */
    public const string FILTER_LATE = 'late';

    /** The value of the Reply By filter that keeps the requests whose answer is late or due in the next 7 days. */
    public const string FILTER_DUE_SOON = 'due_soon';

    /** The number of days before the deadline when a request is due soon. */
    public const int DUE_SOON_DAYS = 7;

    public function __construct()
    {
        parent::__construct();
        $this->setId('privacyRequestGrid');
        $this->setDefaultSort('created_at');
        $this->setDefaultDir('DESC');
        $this->setSaveParametersInSession(true);
        $this->setUseAjax(true);
    }

    #[\Override]
    protected function _prepareCollection()
    {
        $this->setCollection(Mage::getResourceModel('privacycenter/request_collection'));
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns()
    {
        $helper = Mage::helper('privacycenter');
        $this->addColumn('request_id', [
            'header' => $helper->__('ID'),
            'index' => 'request_id',
            'type' => 'number',
            'width' => '60px',
        ]);
        $this->addColumn('created_at', [
            'header' => $helper->__('Created'),
            'index' => 'created_at',
            'type' => 'datetime',
            'width' => '160px',
        ]);
        if (!Mage::app()->isSingleStoreMode()) {
            $this->addColumn('store_id', [
                'header' => $helper->__('Store View'),
                'index' => 'store_id',
                'type' => 'store',
                'store_view' => true,
            ]);
        }
        $this->addColumn('type', [
            'header' => $helper->__('Type'),
            'index' => 'type',
            'type' => 'options',
            'options' => Mage::getModel('privacycenter/source_type')->toOptionHash(),
            'width' => '120px',
        ]);
        $this->addColumn('email', [
            'header' => $helper->__('Email'),
            'index' => 'email',
        ]);
        $this->addColumn('customer_id', [
            'header' => $helper->__('Customer'),
            'index' => 'customer_id',
            'width' => '100px',
            'frame_callback' => $this->decorateCustomer(...),
        ]);
        $this->addColumn('status', [
            'header' => $helper->__('Status'),
            'index' => 'status',
            'type' => 'options',
            'options' => Mage::getModel('privacycenter/source_status')->toOptionHash()
                + [self::FILTER_AWAITING_APPROVAL => $helper->__('Awaiting Approval')],
            'width' => '140px',
            'filter_condition_callback' => $this->filterStatus(...),
        ]);
        $this->addColumn('reply_by', [
            'header' => $helper->__('Reply By'),
            'index' => 'confirmed_at',
            'type' => 'options',
            'options' => [
                self::FILTER_DUE_SOON => $helper->__('Due in %d Days or Less', self::DUE_SOON_DAYS),
                self::FILTER_LATE => $helper->__('Late'),
            ],
            'width' => '140px',
            'frame_callback' => $this->decorateReplyBy(...),
            'filter_condition_callback' => $this->filterReplyBy(...),
        ]);
        $this->addColumn('scheduled_at', [
            'header' => $helper->__('Erasure Date'),
            'index' => 'scheduled_at',
            'type' => 'datetime',
            'width' => '160px',
        ]);
        $this->addColumn('approved_at', [
            'header' => $helper->__('Approved'),
            'index' => 'approved_at',
            'type' => 'datetime',
            'width' => '160px',
        ]);
        $this->addColumn('processed_at', [
            'header' => $helper->__('Processed'),
            'index' => 'processed_at',
            'type' => 'datetime',
            'width' => '160px',
        ]);
        $this->addExportType('*/*/exportCsv', $helper->__('CSV'));
        return parent::_prepareColumns();
    }

    /**
     * @param string|null $value
     * @param Maho_PrivacyCenter_Model_Request $row
     * @param Mage_Adminhtml_Block_Widget_Grid_Column $column
     * @param bool $isExport
     */
    public function decorateCustomer($value, $row, $column, $isExport): string
    {
        if (!$row->getCustomerId()) {
            return $isExport ? '' : Mage::helper('privacycenter')->__('Guest');
        }
        if ($isExport) {
            return (string) $row->getCustomerId();
        }
        $url = $this->getUrl('*/customer/edit', ['id' => $row->getCustomerId()]);
        return '<a href="' . $this->escapeUrl($url) . '">#' . (int) $row->getCustomerId() . '</a>';
    }

    /**
     * The date when the answer to $request is due: one month after its confirmation. An open request has one.
     */
    public function getReplyBy(Request $request): ?DateTimeImmutable
    {
        $confirmedAt = $request->getConfirmedAt();
        if ($confirmedAt === null || !in_array($request->getStatus(), [Request::STATUS_CONFIRMED, Request::STATUS_PROCESSING], true)) {
            return null;
        }
        return new DateTimeImmutable($confirmedAt, new DateTimeZone('UTC'))
            ->modify(sprintf('+%d days', Maho_PrivacyCenter_Helper_Data::RESPONSE_DAYS));
    }

    /**
     * @param string|null $value
     * @param Request $row
     * @param Mage_Adminhtml_Block_Widget_Grid_Column $column
     * @param bool $isExport
     */
    public function decorateReplyBy($value, $row, $column, $isExport): string
    {
        $replyBy = $this->getReplyBy($row);
        if ($replyBy === null) {
            return '';
        }
        $utc = $replyBy->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
        if ($isExport) {
            return $utc;
        }
        $date = $this->escapeHtml(Mage::helper('core')->formatDate($utc, Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($replyBy < $now) {
            return '<span class="d-badge d-badge-error whitespace-nowrap">' . $date . '</span>';
        }
        if ($replyBy < $now->modify(sprintf('+%d days', self::DUE_SOON_DAYS))) {
            return '<span class="d-badge d-badge-warning whitespace-nowrap">' . $date . '</span>';
        }
        return $date;
    }

    protected function filterStatus(Collection $collection, Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $value = $column->getFilter()->getValue();
        if ($value === self::FILTER_AWAITING_APPROVAL) {
            $collection->addAwaitingApprovalFilter();
        } elseif (is_string($value) && $value !== '') {
            $collection->addFieldToFilter('main_table.status', $value);
        }
    }

    protected function filterReplyBy(Collection $collection, Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        match ($column->getFilter()->getValue()) {
            self::FILTER_LATE => $collection->addDueBeforeFilter($now),
            self::FILTER_DUE_SOON => $collection->addDueBeforeFilter($now->modify(sprintf('+%d days', self::DUE_SOON_DAYS))),
            default => null,
        };
    }

    #[\Override]
    protected function _prepareMassaction(): static
    {
        if (!Mage::getSingleton('admin/session')->isAllowed('customer/privacy/process')) {
            return $this;
        }
        $helper = Mage::helper('privacycenter');
        $this->setMassactionIdField('request_id');
        $this->getMassactionBlock()->setFormFieldName('request');
        $this->getMassactionBlock()->addItem('approve', [
            'label' => $helper->__('Approve'),
            'url' => $this->getUrl('*/*/massApprove'),
            'confirm' => $helper->__('Approve the selected erasure requests? Each one runs at the end of its cooling-off period.'),
        ]);
        $this->getMassactionBlock()->addItem('reject', [
            'label' => $helper->__('Reject'),
            'url' => $this->getUrl('*/*/massReject'),
            'confirm' => $helper->__('Reject the selected requests?'),
        ]);
        return $this;
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/*/view', ['id' => $row->getId()]);
    }

    #[\Override]
    public function getGridUrl(): string
    {
        return $this->getUrl('*/*/grid', ['_current' => true]);
    }
}
