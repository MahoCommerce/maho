<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

/**
 * A widget type that the admin can insert, with these keys.
 * - name: the label of the widget
 * - code: the code of the widget in widget.xml
 * - type: the block type of the widget
 * - description: the description of the widget
 * @phpstan-type WidgetInfo array{name: string, code: string, type: string, description: string}
 */
class Mage_Widget_Model_Widget extends \Maho\DataObject
{
    /**
     * Load Widgets XML config from widget.xml files and cache it
     *
     * @return \Maho\Simplexml\Config
     */
    public function getXmlConfig()
    {
        $cachedXml = Mage::app()->loadCache('widget_config');
        if ($cachedXml) {
            $xmlConfig = new \Maho\Simplexml\Config($cachedXml);
        } else {
            $config = new \Maho\Simplexml\Config();
            $config->loadString('<?xml version="1.0"?><widgets></widgets>');
            Mage::getConfig()->loadModulesConfiguration('widget.xml', $config);
            $xmlConfig = $config;
            if (Mage::app()->useCache('config')) {
                Mage::app()->saveCache(
                    $config->getXmlString(),
                    'widget_config',
                    [Mage_Core_Model_Config::CACHE_TAG],
                );
            }
        }
        return $xmlConfig;
    }

    /**
     * Whether each widget type checked so far is declared in a widget.xml, by type
     *
     * @var array<string, bool>
     */
    protected array $_declaredTypes = [];

    /**
     * Return widget XML config element based on its type
     *
     * The type is compared as a string and never goes into an XPath expression.
     *
     * @param string $type Widget type
     * @return null|\Maho\Simplexml\Element
     */
    public function getXmlElementByType($type)
    {
        if (!is_string($type) || $type === '') {
            return null;
        }

        $widgets = $this->getXmlConfig()->getNode();
        if (!$widgets instanceof \Maho\Simplexml\Element) {
            return null;
        }

        foreach ($widgets->children() as $element) {
            if ($element->getAttribute('type') === $type) {
                return $element;
            }
        }

        return null;
    }

    /**
     * Check if a widget.xml of an enabled module declares the widget type
     *
     * The result for each type stays for the rest of the request. resetDeclaredTypes() clears it.
     */
    public function isWidgetTypeDeclared(mixed $type): bool
    {
        if (!is_string($type) || $type === '') {
            return false;
        }

        return $this->_declaredTypes[$type] ??= $this->getXmlElementByType($type) !== null;
    }

    /**
     * Clear the results of isWidgetTypeDeclared(), so that the next check reads the widget config again
     */
    public function resetDeclaredTypes(): static
    {
        $this->_declaredTypes = [];
        return $this;
    }

    /**
     * Wrapper for getXmlElementByType method
     *
     * @param string $type Widget type
     * @return null|\Maho\Simplexml\Element
     */
    public function getConfigAsXml($type)
    {
        return $this->getXmlElementByType($type);
    }

    /**
     * Return widget XML configuration as \Maho\DataObject and makes some data preparations
     *
     * @param string $type Widget type
     * @return \Maho\DataObject
     */
    public function getConfigAsObject($type)
    {
        $xml = $this->getConfigAsXml($type);

        $object = new \Maho\DataObject();
        if ($xml === null) {
            return $object;
        }

        // Save all nodes to object data
        $object->setType($type);
        $object->setData($xml->asCanonicalArray());

        // Set module for translations etc.
        $module = $xml->getAttribute('module');
        if ($module) {
            $object->setModule($module);
        }

        // Correct widget parameters and convert its data to objects
        $params = $object->getData('parameters');
        $newParams = [];
        if (is_array($params)) {
            $sortOrder = 0;
            foreach ($params as $key => $data) {
                if (is_array($data)) {
                    $data['key'] = $key;
                    $data['sort_order'] = isset($data['sort_order']) ? (int) $data['sort_order'] : $sortOrder;

                    // prepare values (for drop-dawns) specified directly in configuration
                    $values = [];
                    if (isset($data['values']) && is_array($data['values'])) {
                        foreach ($data['values'] as $value) {
                            if (isset($value['label']) && isset($value['value'])) {
                                $values[] = $value;
                            }
                        }
                    }
                    $data['values'] = $values;

                    // prepare helper block object
                    if (isset($data['helper_block'])) {
                        $helper = new \Maho\DataObject();
                        if (isset($data['helper_block']['data']) && is_array($data['helper_block']['data'])) {
                            $helper->addData($data['helper_block']['data']);
                        }
                        if (isset($data['helper_block']['type'])) {
                            $helper->setType($data['helper_block']['type']);
                        }
                        $data['helper_block'] = $helper;
                    }

                    $newParams[$key] = new \Maho\DataObject($data);
                    $sortOrder++;
                }
            }
        }
        uasort($newParams, $this->_sortParameters(...));
        $object->setData('parameters', $newParams);

        return $object;
    }

    /**
     * Return filtered list of widgets as SimpleXml object
     *
     * @param array<string, string|int> $filters Key-value array of filters for widget node properties
     * @return \Maho\Simplexml\Element
     */
    public function getWidgetsXml(array $filters = [])
    {
        $widgets = $this->getXmlConfig()->getNode();
        $result = clone $widgets;

        // filter widgets by params
        if ($filters !== []) {
            foreach ($widgets as $code => $widget) {
                try {
                    $reflection = new ReflectionObject($widget);
                    foreach ($filters as $field => $value) {
                        if (!$reflection->hasProperty($field) || (string) $widget->{$field} != $value) {
                            throw new Exception();
                        }
                    }
                } catch (Exception) {
                    unset($result->{$code});
                    continue;
                }
            }
        }

        return $result;
    }

    /**
     * Return list of widgets as array
     *
     * @param array<string, string|int> $filters Key-value array of filters for widget node properties
     * @return list<WidgetInfo>
     */
    public function getWidgetsArray(array $filters = []): array
    {
        if ($filters === [] && $this->_getData('widgets_array')) {
            return $this->_getData('widgets_array');
        }
        $result = [];
        /** @var \Maho\Simplexml\Element $widget */
        foreach ($this->getWidgetsXml($filters) as $widget) {
            $helper = $widget->getAttribute('module') ?: 'widget';
            $helper = Mage::helper($helper);
            $type = $widget->getAttribute('type');
            if ($type === null) {
                continue;
            }
            $widgetName = $widget->getName();
            $result[$widgetName] = [
                'name'          => $helper->__((string) $widget->name),
                'code'          => $widgetName,
                'type'          => $type,
                'description'   => $helper->__((string) $widget->description),
            ];
        }
        usort($result, $this->_sortWidgets(...));
        if ($filters === []) {
            $this->setData('widgets_array', $result);
        }
        return $result;
    }

    /**
     * Return widget presentation code in WYSIWYG editor
     *
     * @param string $type Widget Type
     * @param array<string, string|list<string>> $params Pre-configured Widget Params
     * @return string Widget directive ready to parse
     */
    public function getWidgetDeclaration(string $type, array $params = []): string
    {
        $directive = '{{widget type="' . $type . '"';

        foreach ($params as $name => $value) {
            // Retrieve default option value if pre-configured
            if (is_array($value)) {
                $value = implode(',', $value);
            } elseif (trim($value) == '') {
                $widget = $this->getConfigAsObject($type);
                $parameters = $widget->getParameters();
                if (isset($parameters[$name]) && is_object($parameters[$name])) {
                    $value = $parameters[$name]->getValue();
                }
            }
            if ($value) {
                $directive .= sprintf(' %s="%s"', $name, $value);
            }
        }
        $directive .= '}}';

        return $directive;
    }

    /**
     * Return list of required JS files to be included on the top of the page before insertion plugin loaded
     *
     * @return list<string>
     */
    public function getWidgetsRequiredJsFiles(): array
    {
        $result = [];
        foreach ($this->getWidgetsXml() as $widget) {
            if ($widget->js) {
                foreach (explode(',', (string) $widget->js) as $js) {
                    $result[] = $js;
                }
            }
        }
        return $result;
    }

    /**
     * Encode string to valid HTML id element, based on base64 encoding
     *
     * @param string $string
     * @return string
     */
    protected function _idEncode($string)
    {
        return strtr(base64_encode($string), '+/=', ':_-');
    }

    /**
     * User-defined widgets sorting by Name
     *
     * @param WidgetInfo $a
     * @param WidgetInfo $b
     */
    protected function _sortWidgets(array $a, array $b): int
    {
        return strcmp($a['name'], $b['name']);
    }

    /**
     * Widget parameters sort callback
     *
     * @param \Maho\DataObject $a
     * @param \Maho\DataObject $b
     * @return int
     */
    protected function _sortParameters($a, $b)
    {
        $aOrder = (int) $a->getData('sort_order');
        $bOrder = (int) $b->getData('sort_order');
        return $aOrder <=> $bOrder;
    }
}
