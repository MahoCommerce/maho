<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Newsletter_Queue_Edit_Form extends Mage_Adminhtml_Block_Widget_Form
{
    /**
     * Prepare form for newsletter queue editing.
     * Form can be run from newsletter template grid by option "Queue newsletter"
     * or from  newsletter queue grid by edit option.
     */
    #[\Override]
    protected function _prepareForm(): static
    {
        /** @var Mage_Newsletter_Model_Queue $queue */
        $queue = Mage::getSingleton('newsletter/queue');

        $form = new \Maho\Data\Form();

        $fieldset = $form->addFieldset('base_fieldset', [
            'legend'    =>  Mage::helper('newsletter')->__('Queue Information'),
            'class'    =>  'fieldset-wide',
        ]);

        $outputFormat = Mage::app()->getLocale()->getDateTimeFormat(Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM);

        if ($queue->getQueueStatus() == Mage_Newsletter_Model_Queue::STATUS_NEVER) {
            $fieldset->addField('date', 'date', [
                'name'      =>    'start_at',
                'time'      =>    true,
                'format'    =>    $outputFormat,
                'label'     =>    Mage::helper('newsletter')->__('Queue Date Start'),
            ]);

            if (!Mage::app()->isSingleStoreMode()) {
                $fieldset->addField('stores', 'multiselect', [
                    'name'          => 'stores[]',
                    'label'         => Mage::helper('newsletter')->__('Subscribers From'),
                    'values'        => Mage::getSingleton('adminhtml/system_store')->getStoreValuesForForm(),
                    'value'         => $queue->getStores(),
                ]);
            } else {
                $fieldset->addField('stores', 'hidden', [
                    'name'      => 'stores[]',
                    'value'     => Mage::app()->getStore(true)->getId(),
                ]);
            }

            if (Mage::helper('core')->isModuleEnabled('Maho_CustomerSegmentation')) {
                $segmentIds = Mage::helper('customersegmentation')
                    ->getQueueSegmentIds($queue->getCustomerSegmentIds());

                $fieldset->addField('customer_segments', 'multiselect', [
                    'name'     => 'customer_segments[]',
                    'label'    => Mage::helper('newsletter')->__('Customer Segments'),
                    'title'    => Mage::helper('newsletter')->__('Customer Segments'),
                    'values'   => $this->getCustomerSegmentOptions($segmentIds),
                    'value'    => $segmentIds,
                ]);
            }
        } else {
            $fieldset->addField('date', 'date', [
                'name'      => 'start_at',
                'time'      => true,
                'disabled'  => true,
                'style'     => 'width:38%;',
                'format'    => $outputFormat,
                'label'     => Mage::helper('newsletter')->__('Queue Date Start'),
            ]);

            if (!Mage::app()->isSingleStoreMode()) {
                $fieldset->addField('stores', 'multiselect', [
                    'name'          => 'stores[]',
                    'label'         => Mage::helper('newsletter')->__('Subscribers From'),
                    'required'      => true,
                    'values'        => Mage::getSingleton('adminhtml/system_store')->getStoreValuesForForm(),
                    'value'         => $queue->getStores(),
                ]);
            } else {
                $fieldset->addField('stores', 'hidden', [
                    'name'      => 'stores[]',
                    'value'     => Mage::app()->getStore(true)->getId(),
                ]);
            }
        }

        if ($queue->getQueueStartAt()) {
            $form->getElement('date')->setValue(
                Mage::app()->getLocale()->utcToStore(null, $queue->getQueueStartAt()),
            );
        }

        $fieldset->addField('subject', 'text', [
            'name'      => 'subject',
            'label'     => Mage::helper('newsletter')->__('Subject'),
            'required'  => true,
            'value'     => (
                $queue->isNew() ? $queue->getTemplate()->getTemplateSubject() : $queue->getNewsletterSubject()
            ),
        ]);

        $fieldset->addField('sender_name', 'text', [
            'name'      => 'sender_name',
            'label'     => Mage::helper('newsletter')->__('Sender Name'),
            'title'     => Mage::helper('newsletter')->__('Sender Name'),
            'required'  => true,
            'value'     => (
                $queue->isNew() ? $queue->getTemplate()->getTemplateSenderName() : $queue->getNewsletterSenderName()
            ),
        ]);

        $fieldset->addField('sender_email', 'text', [
            'name'      => 'sender_email',
            'label'     => Mage::helper('newsletter')->__('Sender Email'),
            'title'     => Mage::helper('newsletter')->__('Sender Email'),
            'class'     => 'validate-email',
            'required'  => true,
            'value'     => (
                $queue->isNew() ? $queue->getTemplate()->getTemplateSenderEmail() : $queue->getNewsletterSenderEmail()
            ),
        ]);

        $wysiwygConfig = $this->getLayout()->createBlock('adminhtml/newsletter_template_edit_form')->getEditorConfig($queue);
        // The page builder of a builder newsletter reads the type
        $fieldset->addField('template_type', 'hidden', [
            'value' => $queue->isBuilder() ? Mage_Core_Model_Template::TYPE_BUILDER : Mage_Core_Model_Template::TYPE_HTML,
        ]);

        if ($queue->isNew()) {
            $fieldset->addField('text', 'editor', [
                'name'      => 'text',
                'label'     => Mage::helper('newsletter')->__('Message'),
                'state'     => 'html',
                'required'  => true,
                'value'     => $queue->getTemplate()->getTemplateText(),
                'style'     => 'height:24em;',
                'config'    => $wysiwygConfig,
            ]);

            $fieldset->addField('styles', 'textarea', [
                'name'          => 'styles',
                'label'         => Mage::helper('newsletter')->__('Newsletter Styles'),
                'container_id'  => 'field_newsletter_styles',
                'value'         => $queue->getTemplate()->getTemplateStyles(),
            ]);
        } elseif (Mage_Newsletter_Model_Queue::STATUS_NEVER != $queue->getQueueStatus()) {
            $fieldset->addField('text', 'textarea', [
                'name'      =>    'text',
                'label'     =>    Mage::helper('newsletter')->__('Message'),
                'value'     =>    $queue->getNewsletterText(),
            ]);

            $fieldset->addField('styles', 'textarea', [
                'name'          => 'styles',
                'label'         => Mage::helper('newsletter')->__('Newsletter Styles'),
                'value'         => $queue->getNewsletterStyles(),
            ]);

            $form->getElement('text')->setDisabled(true)->setRequired(false);
            $form->getElement('styles')->setDisabled(true)->setRequired(false);
            $form->getElement('subject')->setDisabled(true)->setRequired(false);
            $form->getElement('sender_name')->setDisabled(true)->setRequired(false);
            $form->getElement('sender_email')->setDisabled(true)->setRequired(false);
            $form->getElement('stores')->setDisabled(true);
        } else {
            $fieldset->addField('text', 'editor', [
                'name'      =>    'text',
                'label'     =>    Mage::helper('newsletter')->__('Message'),
                'state'     => 'html',
                'required'  => true,
                'value'     =>    $queue->getNewsletterText(),
                'style'     => 'height: 600px;',
                'config'    => $wysiwygConfig,
            ]);

            $fieldset->addField('styles', 'textarea', [
                'name'          => 'styles',
                'label'         => Mage::helper('newsletter')->__('Newsletter Styles'),
                'value'         => $queue->getNewsletterStyles(),
                'style'         => 'height: 300px;',
            ]);
        }

        $form->setUseContainer(true);
        $this->setForm($form);
        return $this;
    }

    /**
     * Active segments plus the ones the campaign already names: an option the
     * campaign holds but the form drops is deselected on the next save, which
     * would silently widen the audience back to the whole store.
     * Only called if CustomerSegmentation module is enabled
     *
     * @param list<int> $selectedIds
     * @return list<array{value: int, label: string}> the segments, with the segment ID as the value
     */
    protected function getCustomerSegmentOptions(array $selectedIds = []): array
    {
        $collection = Mage::getResourceModel('customersegmentation/segment_collection')
            ->setOrder('name', 'ASC');

        if ($selectedIds === []) {
            $collection->addFieldToFilter('is_active', 1);
        } else {
            $collection->addFieldToFilter(
                ['is_active', 'segment_id'],
                [['eq' => 1], ['in' => $selectedIds]],
            );
        }

        $options = [];
        $known = [];
        foreach ($collection as $segment) {
            $segmentId = (int) $segment->getId();
            $known[] = $segmentId;
            $options[] = [
                'value' => $segmentId,
                'label' => $segment->getName(),
            ];
        }

        // A deleted segment stays an option, so saving names it instead of the form
        // dropping it silently, and deselecting it stays the admin's explicit choice.
        foreach (array_diff($selectedIds, $known) as $deletedId) {
            $options[] = [
                'value' => $deletedId,
                'label' => Mage::helper('newsletter')->__('Segment #%s (deleted)', $deletedId),
            ];
        }

        return $options;
    }
}
