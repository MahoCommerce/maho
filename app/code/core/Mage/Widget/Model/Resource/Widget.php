<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

declare(strict_types=1);

class Mage_Widget_Model_Resource_Widget extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('widget/widget', 'widget_id');
    }

    /**
     * Retrieves pre-configured parameters for widget
     *
     * @return array{widget_id: int, widget_code: ?string, widget_type: ?string, parameters: array<string, mixed>}|false
     */
    public function loadPreconfiguredWidget(int $widgetId): array|false
    {
        $readAdapter = $this->_getReadAdapter();
        $select = $readAdapter->select()
            ->from($this->getMainTable())
            ->where($this->getIdFieldName() . '=:' . $this->getIdFieldName());
        $bind = [$this->getIdFieldName() => $widgetId];
        $widget = $readAdapter->fetchRow($select, $bind);
        if ($widget === false) {
            return false;
        }
        $parameters = $widget['parameters'] ? unserialize((string) $widget['parameters'], ['allowed_classes' => false]) : [];
        return [
            'widget_id' => (int) $widget['widget_id'],
            'widget_code' => $widget['widget_code'] === null ? null : (string) $widget['widget_code'],
            'widget_type' => $widget['widget_type'] === null ? null : (string) $widget['widget_type'],
            'parameters' => is_array($parameters) ? $parameters : [],
        ];
    }
}
