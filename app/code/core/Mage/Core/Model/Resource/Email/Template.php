<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Abstract<Mage_Core_Model_Email_Template>
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Core_Model_Resource_Email_Template extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/email_template', 'template_id');
    }

    /**
     * Load by template code from DB.
     *
     * @return array<string, DbValue>
     */
    public function loadByCode(string $templateCode): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getMainTable())
            ->where('template_code = :template_code');
        $result = $this->_getReadAdapter()->fetchRow($select, ['template_code' => $templateCode]);

        if (!$result) {
            return [];
        }
        return $result;
    }

    /**
     * Check usage of template code in other templates
     */
    public function checkCodeUsage(Mage_Core_Model_Email_Template $template): bool
    {
        if ($template->getTemplateActual() != 0 || is_null($template->getTemplateActual())) {
            $select = $this->_getReadAdapter()->select()
                ->from($this->getMainTable(), 'COUNT(*)')
                ->where('template_code = :template_code');
            $bind = [
                'template_code' => $template->getTemplateCode(),
            ];

            $templateId = $template->getId();
            if ($templateId) {
                $select->where('template_id != :template_id');
                $bind['template_id'] = $templateId;
            }

            $result = $this->_getReadAdapter()->fetchOne($select, $bind);
            if ($result) {
                return true;
            }
        }
        return false;
    }

    /**
     * Set template type, added at and modified at time
     *
     * @param Mage_Core_Model_Email_Template $object
     */
    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        if ($object->isObjectNew()) {
            $object->setAddedAt(Mage::app()->getLocale()->formatDateForDb('now'));
        }
        $object->setModifiedAt(Mage::app()->getLocale()->formatDateForDb('now'));
        $object->setTemplateType((int) $object->getTemplateType());

        return parent::_beforeSave($object);
    }

    /**
     * Retrieve config scope and scope id of specified email template by email paths
     *
     * @param list<string> $paths
     * @return list<array{scope: string, scope_id: int, path: string}>
     */
    public function getSystemConfigByPathsAndTemplateId(array $paths, int|string $templateId): array
    {
        $orWhere = [];
        $pathesCounter = 1;
        $bind = [];
        foreach ($paths as $path) {
            $pathAlias = 'path_' . $pathesCounter;
            $orWhere[] = 'path = :' . $pathAlias;
            $bind[$pathAlias] = $path;
            $pathesCounter++;
        }
        $bind['template_id'] = $templateId;
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('core/config_data'), ['scope', 'scope_id', 'path'])
            ->where('value LIKE :template_id')
            ->where(implode(' OR ', $orWhere));

        return array_map(
            static fn(array $row): array => [
                'scope' => (string) $row['scope'],
                'scope_id' => (int) $row['scope_id'],
                'path' => (string) $row['path'],
            ],
            $this->_getReadAdapter()->fetchAll($select, $bind),
        );
    }
}
