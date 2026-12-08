<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Dataflow_Model_Session_Adapter_Iterator extends Mage_Dataflow_Model_Convert_Adapter_Abstract
{
    #[\Override]
    public function load(): static
    {
        return $this;
    }

    #[\Override]
    public function save(): static
    {
        return $this;
    }

    public function walk(): void
    {
        $sessionId = Mage::registry('current_dataflow_session_id');
        $import = Mage::getResourceModel('dataflow/import');
        $total = $import->loadTotalBySessionId((int) $sessionId);

        $callbacks = [];
        if ($mapperCb = $this->_parseCallback($this->getVar('mapper'), 'mapRow', Mage_Dataflow_Model_Convert_Mapper_Interface::class)) {
            $callbacks[] = $mapperCb;
        }
        if ($adapterCb = $this->_parseCallback($this->getVar('adapter'), 'saveRow', Mage_Dataflow_Model_Convert_Adapter_Interface::class)) {
            $callbacks[] = $adapterCb;
        }
        $callbacks[] = $this->updateProgress(...);

        echo $this->_getProgressBarHtml($sessionId === null ? null : (int) $sessionId, (int) $total['cnt']);

        Mage::getModel('core/resource_iterator')
            ->walk($import->select((int) $sessionId), $callbacks);
    }

    protected function _getProgressBarHtml(?int $sessionId, int $totalRows): string
    {
        $helper = Mage::helper('dataflow');
        return '
<li>
    <div style="position:relative">
        <div id="progress_bar_' . $sessionId
            . '" style="position:absolute;background:green;height:2px; width:0; top:-2px; left:-2px; overflow:hidden; ">
        </div>
        <div>
            ' . $helper->__('Total records: %s', '<strong>' . $totalRows . '</strong>') . ',
            ' . $helper->__('Processed records: %s', '<strong><span id="records_processed_'
                  . $sessionId . '">0</span></strong>') . ',
            ' . $helper->__('ETA: %s', '<strong><span id="finish_eta_' . $sessionId . '">N/A</span></strong>') . ',
            ' . $helper->__('Memory Used: %s', '<strong><span id="memory_' . $sessionId . '">'
            . memory_get_usage(true) . '</span></strong>') . '
        </div>
    </div>
</li>
<script>
function updateProgress(sessionId, idx, time, memory) {
    var total_rows = ' . $totalRows . ';
    var elapsed_time = time-' . time() . ';
    var total_time = Math.round(elapsed_time*total_rows/idx);
    var eta = total_time-elapsed_time;
    var eta_str = "";
    var eta_hours = Math.floor(eta/3600);
    var eta_minutes = Math.floor(eta/60)%60;

    if (total_rows==idx) {
        eta_str = \'' . $helper->jsQuoteEscape($helper->__('Done')) . ' \';
    } else if (!eta_hours && !eta_minutes) {
        eta_str = \'' . $helper->jsQuoteEscape($helper->__('Less than a minute')) . '\';
    } else {
        if (eta_hours) {
            eta_str += eta_hours+" "+(eta_hours>1 ? \''
            . $helper->jsQuoteEscape($helper->__('hours')) . '\' : \''
            . $helper->jsQuoteEscape($helper->__('hour')) . '\'");
        }
        if (eta_minutes) {
            eta_str += eta_minutes+" "+(eta_minutes>1 ? \''
            . $helper->jsQuoteEscape($helper->__('minutes'))
            . '\' : \'' . $helper->jsQuoteEscape($helper->__('minute')) . '\');
        }
    }

    document.getElementById("records_processed_' . $sessionId . '").innerHTML= idx;
    document.getElementById("finish_eta_' . $sessionId . '").innerHTML = eta_str;
    document.getElementById("memory_' . $sessionId . '").innerHTML = memory;
    document.getElementById("progress_bar_' . $sessionId . '").style.width = (idx/total_rows*100)+"%";
}
</script>';
    }

    /**
     * @param array{idx: int, row: array<string, DbValue>, memory?: string} $args
     * @return array{}
     */
    public function updateProgress(array $args): array
    {
        $memory = empty($args['memory']) ? '' : $args['memory'];
        echo '<script>updateProgress("'
            . $args['row']['session_id'] . '", "' . $args['idx'] . '", "' . time() . '", "' . $memory . '");</script>';
        echo '<li>' . $memory . '</li>';

        return [];
    }

    /**
     * Create the model that $callback names, when it implements $interface. Do not create any other class.
     *
     * @param array<mixed>|string|null $callback
     * @param class-string $interface
     * @return array{object, string}|false
     */
    protected function _parseCallback(array|string|null $callback, ?string $defaultMethod, string $interface): array|false
    {
        if (!is_string($callback) || !preg_match('#^([a-z0-9_/]+)(::([a-z0-9_]+))?$#i', $callback, $match)) {
            return false;
        }
        $className = Mage::getConfig()->getModelClassName($match[1]);
        if (!is_subclass_of($className, $interface) || !new ReflectionClass($className)->isInstantiable()) {
            return false;
        }
        $model = Mage::getModel($match[1]);
        if (!$model instanceof $interface) {
            return false;
        }
        if (!($method = ($match[3] ?? '') ?: $defaultMethod)) {
            return false;
        }
        return [$model, $method];
    }
}
