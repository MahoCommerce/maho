<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 * @phpstan-import-type FilterOption from Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Select
 * @phpstan-import-type IconDefinition from Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Iconoptions
 * One action of an action column, with these keys and the other attributes of the link.
 * - url: the URL, or its route and parameters
 * - field: the name of the URL parameter that gets the value of the row
 * - popup: true to open the URL in a new window
 * @phpstan-type GridAction array{caption?: string, url?: string|array{base: string, params?: array<string, scalar|null>}, field?: string, popup?: bool, confirm?: string, ...<string, string|bool>}
 * One action of an action column, as the grid configuration gives it
 * @phpstan-type GridActionData array<string, string|bool|array<string, string|array<string, scalar|null>>>
 * One setting of a grid column in the grid configuration
 * @phpstan-type GridColumnSetting string|bool|StringTree|null
 * The settings of a grid column, as addColumn() takes them. The keys are the setters of the column and of its
 * filter and renderer.
 * @phpstan-type GridColumnData array{
 *     header?: string,
 *     header_export?: string,
 *     header_css_class?: string,
 *     column_css_class?: string,
 *     inline_css?: string,
 *     style?: string,
 *     index?: string|list<string>,
 *     filter_index?: string,
 *     type?: string,
 *     width?: int|string,
 *     align?: string,
 *     sortable?: bool|null,
 *     filter?: string|bool|null,
 *     renderer?: string,
 *     options?: array<int|string, string>,
 *     option_groups?: array<array-key, FilterOption>,
 *     icons?: array<int|string, IconDefinition>,
 *     show_missing_option_values?: bool,
 *     currency?: string,
 *     currency_code?: string|null,
 *     rate?: float|int|string|null,
 *     total?: string,
 *     totals_label?: string,
 *     subtotals_label?: string,
 *     actions?: list<GridActionData>,
 *     frame_callback?: callable,
 *     filter_condition_callback?: callable,
 *     default?: string,
 *     getter?: string,
 *     format?: string,
 *     name?: string,
 *     field_name?: string,
 *     html_name?: string,
 *     values?: list<int|string>,
 *     attributes?: array<array-key, Mage_Catalog_Model_Product_Type_Configurable_Attribute>,
 *     selected?: list<string>,
 *     editable?: bool,
 *     validate_class?: string,
 *     is_system?: bool,
 *     escape?: bool,
 *     nl2br?: bool,
 *     truncate?: int,
 *     lineLength?: int|string,
 *     separator?: string,
 *     html_decorators?: list<string>,
 *     gmtoffset?: bool,
 *     filter_time?: bool,
 *     period_type?: string|null,
 *     visibility_filter?: string|array<array-key, string>,
 *     store_view?: bool|null,
 *     store_all?: bool,
 *     display_deleted?: bool|null,
 *     skipAllStoresLabel?: bool,
 *     source?: string,
 *     label?: string,
 *     use_index?: bool,
 *     with_empty?: bool,
 *     no_link?: bool,
 *     copyable?: bool,
 *     sort?: bool,
 *     dir?: string,
 *     ...<string, GridColumnSetting>
 * }
 */
class Mage_Adminhtml_Block_Widget_Grid_Column extends Mage_Adminhtml_Block_Widget
{
    protected ?Mage_Adminhtml_Block_Widget_Grid $_grid = null;
    protected ?Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract $_renderer = null;
    protected ?Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract $_filter = null;
    protected ?string $_type = null;
    protected ?string $_cssClass = null;

    /**
     * @param Mage_Adminhtml_Block_Widget_Grid $grid
     * @return $this
     */
    public function setGrid($grid)
    {
        $this->_grid = $grid;
        $this->getFilter();
        return $this;
    }

    /**
     * @return Mage_Adminhtml_Block_Widget_Grid
     */
    public function getGrid()
    {
        return $this->_grid;
    }

    /**
     * @return bool
     */
    public function isLast()
    {
        return $this->getId() == $this->getGrid()->getLastColumnId();
    }

    /**
     * @return string
     */
    public function getHtmlProperty()
    {
        return $this->getRenderer()->renderProperty();
    }

    /**
     * @return string
     */
    public function getHeaderHtml()
    {
        return $this->getRenderer()->renderHeader();
    }

    /**
     * @return string|null
     */
    public function getCssClass()
    {
        if (is_null($this->_cssClass)) {
            if ($this->getAlign()) {
                $this->_cssClass .= 'a-' . $this->getAlign();
            }
            // Add a custom css class for column
            if ($this->hasData('column_css_class')) {
                $this->_cssClass .= ' ' . $this->getData('column_css_class');
            }
            if ($this->getEditable()) {
                $this->_cssClass .= ' editable';
            }
            // Add css class for sorted columns
            if ($this->hasData('dir')) {
                $this->_cssClass .= ' sorted';
            }
        }

        return $this->_cssClass;
    }

    /**
     * @return string|null
     */
    public function getCssProperty()
    {
        return $this->getRenderer()->renderCss();
    }

    /**
     * @return string|null
     */
    public function getHeaderCssClass()
    {
        $class = $this->getData('header_css_class');
        if (($this->getSortable() === false) || ($this->getGrid()->getSortable() === false)) {
            $class .= ' no-link';
        }
        if ($this->isLast()) {
            $class .= ' last';
        }
        if ($this->hasData('dir')) {
            $class .= ' sorted';
        }
        return $class;
    }

    /**
     * @return string
     */
    public function getHeaderHtmlProperty()
    {
        $str = '';
        if ($class = $this->getHeaderCssClass()) {
            $str .= ' class="' . $class . '"';
        }

        return $str;
    }

    /**
     * Retrieve row column field value for display
     *
     * @return  string
     */
    public function getRowField(\Maho\DataObject $row)
    {
        $renderedValue = $this->getRenderer()->render($row);
        if ($this->getHtmlDecorators()) {
            $renderedValue = $this->_applyDecorators($renderedValue, $this->getHtmlDecorators());
        }

        /*
         * if column has determined callback for framing call
         * it before give away rendered value
         *
         * callback_function($renderedValue, $row, $column, $isExport)
         * should return new version of rendered value
         */
        $frameCallback = $this->getFrameCallback();
        if (self::isBoundCallback($frameCallback)) {
            $renderedValue = call_user_func($frameCallback, (string) $renderedValue, $row, $this, false);
        }

        if ($this->getCopyable() && $text = $this->getRenderer()->getCopyableText($row)) {
            $renderedValue = '<span data-copy-text="' . $this->quoteEscape($text) . '">' . $renderedValue . '</span>';
        }

        return $renderedValue;
    }

    /**
     * Retrieve row column field value for export
     *
     * @return  string
     */
    public function getRowFieldExport(\Maho\DataObject $row)
    {
        $renderedValue = $this->getRenderer()->renderExport($row);

        /*
         * if column has determined callback for framing call
         * it before give away rendered value
         *
         * callback_function($renderedValue, $row, $column, $isExport)
         * should return new version of rendered value
         */
        $frameCallback = $this->getFrameCallback();
        if (self::isBoundCallback($frameCallback)) {
            $renderedValue = call_user_func($frameCallback, (string) $renderedValue, $row, $this, true);
        }

        return $renderedValue;
    }

    /**
     * Return true when $callback is a closure, an invokable object or an [object, method] array. Column
     * options can come from layout XML, which can give a string such as "Class::method" but not an object.
     */
    public static function isBoundCallback(mixed $callback): bool
    {
        if (is_object($callback)) {
            return is_callable($callback);
        }
        return is_array($callback)
            && count($callback) === 2
            && is_object($callback[0] ?? null)
            && is_callable($callback);
    }

    /**
     * Decorate rendered cell value
     *
     * @param list<string> $decorators
     */
    protected function &_applyDecorators(string $value, array $decorators): string
    {
        if (empty($decorators)) {
            return $value;
        }
        switch (array_shift($decorators)) {
            case 'nobr':
                $value = '<span class="nobr">' . $value . '</span>';
                break;
        }
        if (!empty($decorators)) {
            return $this->_applyDecorators($value, $decorators);
        }
        return $value;
    }

    public function setRenderer(Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract $renderer): static
    {
        $this->_renderer = $renderer;
        return $this;
    }

    /**
     * @return string
     */
    protected function _getRendererByType()
    {
        $type = strtolower($this->getType());
        $renderers = $this->getGrid()->getColumnRenderers();

        if (is_array($renderers) && isset($renderers[$type])) {
            return $renderers[$type];
        }

        $rendererClass = match ($type) {
            'date' => 'adminhtml/widget_grid_column_renderer_date',
            'datetime' => 'adminhtml/widget_grid_column_renderer_datetime',
            'number' => 'adminhtml/widget_grid_column_renderer_number',
            'currency' => 'adminhtml/widget_grid_column_renderer_currency',
            'price' => 'adminhtml/widget_grid_column_renderer_price',
            'country' => 'adminhtml/widget_grid_column_renderer_country',
            'concat' => 'adminhtml/widget_grid_column_renderer_concat',
            'action' => 'adminhtml/widget_grid_column_renderer_action',
            'options' => 'adminhtml/widget_grid_column_renderer_options',
            'checkbox' => 'adminhtml/widget_grid_column_renderer_checkbox',
            'massaction' => 'adminhtml/widget_grid_column_renderer_massaction',
            'radio' => 'adminhtml/widget_grid_column_renderer_radio',
            'input' => 'adminhtml/widget_grid_column_renderer_input',
            'select' => 'adminhtml/widget_grid_column_renderer_select',
            'text' => 'adminhtml/widget_grid_column_renderer_longtext',
            'store' => 'adminhtml/widget_grid_column_renderer_store',
            'wrapline' => 'adminhtml/widget_grid_column_renderer_wrapline',
            'theme' => 'adminhtml/widget_grid_column_renderer_theme',
            default => 'adminhtml/widget_grid_column_renderer_text',
        };
        return $rendererClass;
    }

    /**
     * Retrieve column renderer
     *
     * @return Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
     */
    public function getRenderer()
    {
        if (!$this->_renderer) {
            $rendererClass = $this->getData('renderer');
            if (!$rendererClass) {
                $rendererClass = $this->_getRendererByType();
            }
            /** @var Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract $renderer */
            $renderer = $this->getLayout()->createBlock($rendererClass);
            $this->_renderer = $renderer->setColumn($this);
        }
        return $this->_renderer;
    }

    /**
     * @param string $filterClass
     * @return void
     */
    public function setFilter($filterClass)
    {
        /** @var Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract|false $filter */
        $filter = $this->getLayout()->createBlock($filterClass);
        if ($filter === false) {
            return;
        }
        $this->_filter = $filter->setColumn($this);
    }

    /**
     * @return string
     */
    protected function _getFilterByType()
    {
        $type = strtolower($this->getType());
        $filters = $this->getGrid()->getColumnFilters();
        if (is_array($filters) && isset($filters[$type])) {
            return $filters[$type];
        }

        $filterClass = match ($type) {
            'datetime' => 'adminhtml/widget_grid_column_filter_datetime',
            'date' => 'adminhtml/widget_grid_column_filter_date',
            'range', 'number', 'currency' => 'adminhtml/widget_grid_column_filter_range',
            'price' => 'adminhtml/widget_grid_column_filter_price',
            'country' => 'adminhtml/widget_grid_column_filter_country',
            'options' => 'adminhtml/widget_grid_column_filter_select',
            'massaction' => 'adminhtml/widget_grid_column_filter_massaction',
            'checkbox' => 'adminhtml/widget_grid_column_filter_checkbox',
            'radio' => 'adminhtml/widget_grid_column_filter_radio',
            'store' => 'adminhtml/widget_grid_column_filter_store',
            'theme' => 'adminhtml/widget_grid_column_filter_theme',
            default => 'adminhtml/widget_grid_column_filter_text',
        };
        return $filterClass;
    }

    /**
     * @return Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract|false
     */
    public function getFilter()
    {
        if (!$this->_filter) {
            $filterClass = $this->getData('filter');
            if ($filterClass === false) {
                return false;
            }
            if (!$filterClass) {
                $filterClass = $this->_getFilterByType();
                if ($filterClass === false) {
                    return false;
                }
            }
            $this->setFilter($filterClass);
        }

        return $this->_filter ?? false;
    }

    /**
     * @return string
     */
    public function getFilterHtml()
    {
        if ($this->getFilter()) {
            return $this->getFilter()->getHtml();
        }

        return '&nbsp;';
    }

    /**
     * Retrieve Header Name for Export
     *
     * @return string
     */
    public function getExportHeader()
    {
        if ($this->getHeaderExport()) {
            return $this->getHeaderExport();
        }
        return $this->getHeader();
    }

    public function getType(): string
    {
        return (string) $this->_getData('type');
    }

    /**
     * @return list<GridAction>|null
     */
    public function getActions(): ?array
    {
        return $this->getData('actions');
    }

    /**
     * @param list<GridAction>|null $value
     */
    public function setActions(?array $value): static
    {
        return $this->setData('actions', $value);
    }

    public function getCopyable(): ?bool
    {
        $value = $this->getData('copyable');
        return $value === null ? null : (bool) $value;
    }

    public function setCopyable(?bool $value = true): static
    {
        return $this->setData('copyable', $value);
    }

    public function getDir(): ?string
    {
        $value = $this->getData('dir');
        return $value === null ? null : (string) $value;
    }

    public function getFilterConditionCallback(): ?callable
    {
        return $this->getData('filter_condition_callback');
    }

    public function getFilterIndex(): ?string
    {
        $value = $this->getData('filter_index');
        return $value === null ? null : (string) $value;
    }

    public function setFormat(?string $value): static
    {
        return $this->setData('format', $value);
    }

    /**
     * A concat renderer column indexes several fields at once, so this is a list there.
     *
     * @return list<string>|string|null
     */
    public function getIndex(): array|string|null
    {
        return $this->getData('index');
    }

    public function getNoLink(): ?bool
    {
        $value = $this->getData('no_link');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return list<string>|null
     */
    public function getSelected(): ?array
    {
        return $this->getData('selected');
    }

    /**
     * @param list<string>|null $value
     */
    public function setSelected(?array $value): static
    {
        return $this->setData('selected', $value);
    }
}
