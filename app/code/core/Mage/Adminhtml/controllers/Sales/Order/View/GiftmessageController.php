<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Sales_Order_View_GiftmessageController extends Mage_Adminhtml_Controller_Action
{
<<<<<<< HEAD
    /**
     * ACL resource
     * @see Mage_Adminhtml_Controller_Action::_isAllowed()
     */
    public const ADMIN_RESOURCE = 'sales/order';
=======
    public const string ADMIN_RESOURCE = 'sales/order/actions/view';

    /**
     * The gift message fields that the order view posts. Another field, such as gift_message_id,
     * changes which message the save writes.
     */
    protected const array GIFTMESSAGE_FIELDS = ['type', 'sender', 'recipient', 'message'];
>>>>>>> 358034a5 (Fixed the security issues that OpenMage 20.19.2 fixed: admin permissions, escaping, attribute codes, legacy API, layout updates and Dataflow profiles (#2045))

    /**
     * Additional initialization
     */
    #[\Override]
    protected function _construct()
    {
        $this->setUsedModuleName('Mage_Sales');
    }

    #[Maho\Config\Route('/admin/sales_order_view_giftmessage/save')]
    public function saveAction(): void
    {
        $error = null;
        try {
            $giftmessages = $this->getRequest()->getParam('giftmessage');
            if (is_array($giftmessages) && $giftmessages !== []) {
                $giftmessages = $this->_filterGiftmessages($giftmessages, $this->_getOrderEntityIds());
                if ($giftmessages === null) {
                    Mage::throwException(Mage::helper('giftmessage')->__('An error occurred while saving the gift message.'));
                }
            }

            $this->_getGiftmessageSaveModel()
                ->setGiftmessages($giftmessages)
                ->saveAllInOrder();
        } catch (Mage_Core_Exception $e) {
            $error = $e->getMessage();
            $this->_getSession()->addError($error);
        } catch (Exception) {
            $error = Mage::helper('giftmessage')->__('An error occurred while saving the gift message.');
            $this->_getSession()->addError($error);
        }

        if ($this->getRequest()->getParam('type') == 'order_item') {
            $this->getResponse()->setBody(
                $error === null && $this->_getGiftmessageSaveModel()->getSaved() ? 'YES' : 'NO',
            );
        } else {
            $this->getResponse()->setBody(
                $error ?? Mage::helper('giftmessage')->__('The gift message has been saved.'),
            );
        }
    }

    /**
     * Return the posted gift messages with only the fields of GIFTMESSAGE_FIELDS, or null when
     * a message does not belong to the order or to one of its items.
     *
     * The order view posts the messages of one order. A message of type "order" has the order ID
     * as its key, and a message of type "order_item" has the ID of an order item.
     *
     * @param array<mixed> $giftmessages
     * @param array{order_id: int, item_ids: list<int>}|null $order
     * @return array<int, array<string, mixed>>|null
     */
    protected function _filterGiftmessages(array $giftmessages, ?array $order): ?array
    {
        if ($order === null) {
            return null;
        }

        $result = [];
        foreach ($giftmessages as $entityId => $giftmessage) {
            if (!is_array($giftmessage) || (string) (int) $entityId !== (string) $entityId) {
                return null;
            }

            $belongsToOrder = match ($giftmessage['type'] ?? null) {
                'order' => (int) $entityId === $order['order_id'],
                'order_item' => in_array((int) $entityId, $order['item_ids'], true),
                default => false,
            };
            if (!$belongsToOrder) {
                return null;
            }

            $result[(int) $entityId] = array_intersect_key($giftmessage, array_flip(static::GIFTMESSAGE_FIELDS));
        }

        return $result;
    }

    /**
     * Return the ID and the item IDs of the order that the entity and type parameters name.
     *
     * @return array{order_id: int, item_ids: list<int>}|null
     */
    protected function _getOrderEntityIds(): ?array
    {
        $request = $this->getRequest();
        $entityId = (int) $request->getParam('entity');
        $orderId = match ($request->getParam('type')) {
            'order' => $entityId,
            'order_item' => (int) Mage::getModel('sales/order_item')->load($entityId)->getOrderId(),
            default => 0,
        };
        if ($orderId === 0) {
            return null;
        }

        $order = Mage::getModel('sales/order')->load($orderId);
        if (!$order->getId()) {
            return null;
        }

        $itemIds = [];
        foreach ($order->getItemsCollection() as $item) {
            $itemIds[] = (int) $item->getId();
        }

        return ['order_id' => (int) $order->getId(), 'item_ids' => $itemIds];
    }

    /**
     * Retrieve gift message save model
     *
     * @return Mage_Adminhtml_Model_Giftmessage_Save
     */
    protected function _getGiftmessageSaveModel()
    {
        return Mage::getSingleton('adminhtml/giftmessage_save');
    }
}
