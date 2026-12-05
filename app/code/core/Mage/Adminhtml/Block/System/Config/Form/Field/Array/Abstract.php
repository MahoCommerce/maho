<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * One column of the field rows.
 * - size: the size attribute of the input, false for none
 * - renderer: the block that renders the cell, false for a text input
 * @phpstan-type ArrayColumn array{label: string, size: int|string|false, style: ?string, class: ?string, renderer: Mage_Core_Block_Abstract|false}
 */
abstract class Mage_Adminhtml_Block_System_Config_Form_Field_Array_Abstract extends Mage_Adminhtml_Block_System_Config_Form_Field
{
    /**
     * Grid columns
     *
     * @var array<string, ArrayColumn> the columns of the rows, by column name
     */
    protected array $_columns = [];

    /**
     * Enable the "Add after" button or not
     *
     * @var bool
     */
    protected $_addAfter = true;

    /**
     * Label of add button
     *
     * @var string
     */
    protected $_addButtonLabel;

    /**
     * Rows cache
     *
     * @var array<string, \Maho\DataObject>|null the rows of the field, by row ID
     */
    private ?array $_arrayRowsCache = null;

    /**
     * Indication whether block is prepared to render or no
     *
     * @var bool
     */
    protected $_isPreparedToRender = false;

    /**
     * Check if columns are defined, set template
     */
    public function __construct()
    {
        if (!$this->_addButtonLabel) {
            $this->_addButtonLabel = Mage::helper('adminhtml')->__('Add');
        }
        parent::__construct();
        if (!$this->getTemplate()) {
            $this->setTemplate('system/config/form/field/array.phtml');
        }
    }

    /**
     * Add a column to array-grid
     *
     * @param array{label?: string, size?: int|string, style?: string, class?: string, renderer?: Mage_Core_Block_Abstract} $params
     */
    public function addColumn(string $name, array $params): void
    {
        $this->_columns[$name] = [
            'label'     => empty($params['label']) ? 'Column' : $params['label'],
            'size'      => empty($params['size']) ? false : $params['size'],
            'style'     => empty($params['style']) ? null : $params['style'],
            'class'     => empty($params['class']) ? null : $params['class'],
            'renderer'  => false,
        ];
        if (!empty($params['renderer'])) {
            $this->_columns[$name]['renderer'] = $params['renderer'];
        }
    }

    /**
     * Get the grid and scripts contents
     *
     * @return string
     */
    #[\Override]
    protected function _getElementHtml(\Maho\Data\Form\Element\AbstractElement $element)
    {
        $this->setElement($element);
        $html = $this->_toHtml();
        $this->_arrayRowsCache = null; // doh, the object is used as singleton!
        return $html;
    }

    /**
     * Prepare existing row data object
     */
    protected function _prepareArrayRow(\Maho\DataObject $row): void
    {
        // override in descendants
    }

    /**
     * Obtain existing data from form element
     *
     * Each row will be instance of \Maho\DataObject
     *
     * @return array<string, \Maho\DataObject> the rows of the field, by row ID
     */
    public function getArrayRows(): array
    {
        if ($this->_arrayRowsCache !== null) {
            return $this->_arrayRowsCache;
        }
        $result = [];
        /** @var \Maho\Data\Form\Element\AbstractElement $element */
        $element = $this->getElement();
        if ($element->getValue() && is_array($element->getValue())) {
            foreach ($element->getValue() as $rowId => $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($row as $key => $value) {
                    $row[$key] = $this->escapeHtml($value);
                }
                $rowId = Mage_Adminhtml_Model_System_Config_Backend_Serialized_Array::getUniqueSafeRowKey($rowId, $result);
                $row['_id'] = $rowId;
                $result[$rowId] = new \Maho\DataObject($row);
                $this->_prepareArrayRow($result[$rowId]);
            }
        }
        $this->_arrayRowsCache = $result;
        return $this->_arrayRowsCache;
    }

    /**
     * Render array cell for JavaScript template
     *
     * @param string $columnName
     * @return string
     */
    protected function _renderCellTemplate($columnName)
    {
        if (empty($this->_columns[$columnName])) {
            throw new Exception('Wrong column name specified.');
        }
        $column     = $this->_columns[$columnName];
        $inputName  = $this->getElement()->getName() . '[#{_id}][' . $columnName . ']';

        if ($column['renderer']) {
            return $column['renderer']->setInputName($inputName)->setColumnName($columnName)->setColumn($column)
                ->toHtml();
        }

        return '<input type="text" name="' . $inputName . '" value="#{' . $columnName . '}" '
            . ($column['size'] ? 'size="' . $column['size'] . '"' : '') . ' class="'
            . ($column['class'] ?? 'input-text') . '"'
            . (isset($column['style']) ? ' style="' . $column['style'] . '"' : '') . '>';
    }

    /**
     * @return array<string, ArrayColumn> the columns of the rows, by column name
     */
    public function getColumns(): array
    {
        return $this->_columns;
    }

    public function getAddAfter(): bool
    {
        return $this->_addAfter;
    }

    public function getAddButtonLabel(): string
    {
        return $this->_addButtonLabel;
    }

    /**
     * Prepare to render
     */
    protected function _prepareToRender(): void
    {
        // Override in descendants to add columns, change add button label etc
    }

    /**
     * Render block HTML
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        if (!$this->_isPreparedToRender) {
            $this->_prepareToRender();
            $this->_isPreparedToRender = true;
        }
        if (empty($this->_columns)) {
            throw new Exception('At least one column must be defined.');
        }
        return parent::_toHtml();
    }
}
