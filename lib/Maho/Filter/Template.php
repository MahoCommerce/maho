<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

namespace Maho\Filter;

use Maho\Filter\Template\Tokenizer\Parameter;
use Maho\Filter\Template\Tokenizer\Variable;
use Maho\DataObject;

class Template
{
    /**
     * Cunstruction regular expression
     */
    public const string CONSTRUCTION_PATTERN = '/{{([a-z]{0,10})(.*?)}}/si';

    /**
     * Cunstruction logic regular expression
     */
    public const string CONSTRUCTION_DEPEND_PATTERN = '/{{depend\s*(.*?)}}(.*?){{\\/depend\s*}}/si';
    public const string CONSTRUCTION_IF_PATTERN = '/{{if\s*(.*?)}}(.*?)({{else}}(.*?))?{{\\/if\s*}}/si';

    /**
     * Config node with the methods that a template expression can call with arguments.
     *
     * Each child declares one method of one class, and the subclasses get it too:
     * <entry_name><class>Mage_Sales_Model_Order</class><method>getCreatedAtFormated</method></entry_name>
     */
    public const string XML_PATH_VARIABLE_METHODS = 'global/template/variable_methods';

    /**
     * Name of a method that a template expression can call with no arguments
     */
    public const string VARIABLE_GETTER_PATTERN = '/^(?:get|is|has)/i';

    /**
     * Number of template expressions that the filters evaluate now. A getter can render a template of its own.
     */
    protected static int $variableProcessingDepth = 0;

    /**
     * @var list<array{0: string, 1: string}>|null pairs of a class name and a lower-case method name
     */
    protected ?array $allowedVariableMethods = null;

    /**
     * Assigned template variables
     *
     * @var array<string, mixed>
     */
    protected $_templateVars = [];

    /**
     * Template processor
     *
     * @var callable|null
     */
    protected $_templateProcessor = null;

    /**
     * Include processor
     *
     * @var callable|null
     */
    protected $_includeProcessor = null;

    /**
     * Sets template variables that's can be called through {var ...} statement
     *
     * @param array<string, mixed> $variables
     */
    public function setVariables(array $variables): static
    {
        foreach ($variables as $name => $value) {
            $this->_templateVars[$name] = $value;
        }
        return $this;
    }

    /**
     * Sets the proccessor of templates. Templates are directives that include email templates based on system
     * configuration path.
     *
     * @param callable $callback it must return string
     */
    public function setTemplateProcessor(callable $callback): static
    {
        $this->_templateProcessor = $callback;
        return $this;
    }

    /**
     * Sets the proccessor of templates.
     *
     * @return callable|null
     */
    public function getTemplateProcessor()
    {
        return is_callable($this->_templateProcessor) ? $this->_templateProcessor : null;
    }

    /**
     * Sets the proccessor of includes.
     *
     * @param callable $callback it must return string
     */
    public function setIncludeProcessor(callable $callback): static
    {
        $this->_includeProcessor = $callback;
        return $this;
    }

    /**
     * Sets the proccessor of includes.
     *
     * @return callable|null
     */
    public function getIncludeProcessor()
    {
        return is_callable($this->_includeProcessor) ? $this->_includeProcessor : null;
    }

    /**
     * Filter the string as template.
     *
     * @param string $value
     * @return string
     */
    public function filter($value)
    {
        if ($value === null) {
            return '';
        }

        // "depend" and "if" operands should be first
        $directives = [
            self::CONSTRUCTION_DEPEND_PATTERN => 'dependDirective',
            self::CONSTRUCTION_IF_PATTERN     => 'ifDirective',
        ];
        foreach ($directives as $pattern => $directive) {
            $value = $this->replaceDirectives($pattern, $value, [$this, $directive]);
        }

        return $this->replaceDirectives(self::CONSTRUCTION_PATTERN, $value, function (array $construction) {
            $callback = [$this, $construction[1] . 'Directive'];
            return is_callable($callback) ? $callback($construction) : $construction[0];
        });
    }

    /**
     * Replace each match of $pattern in $value with the result of $callback.
     *
     * The scan runs one time over $value. A directive result is never scanned again, so a
     * variable value that contains directive text stays literal text.
     */
    protected function replaceDirectives(string $pattern, string $value, callable $callback): string
    {
        $result = preg_replace_callback(
            $pattern,
            fn(array $construction): string => (string) $callback($construction),
            $value,
        );

        // On a PCRE error, such as the backtrack limit, return the text unchanged.
        return $result ?? $value;
    }

    /**
     * @param array<int, string> $construction
     */
    public function varDirective(array $construction): string
    {
        if (count($this->_templateVars) == 0) {
            // If template preprocessing
            return $construction[0];
        }

        $replacedValue = $this->_getVariable($construction[2], '');
        if ($replacedValue instanceof \DateTimeInterface) {
            $replacedValue = $replacedValue->format('Y-m-d H:i:s');
        }
        return (string) $replacedValue;
    }

    /**
     * @param array<int, string> $construction
     */
    public function includeDirective(array $construction): string
    {
        // Processing of {include template=... [...]} statement
        $includeParameters = $this->_getIncludeParameters($construction[2]);
        if (!isset($includeParameters['template']) || !$this->getIncludeProcessor()) {
            // Not specified template or not seted include processor
            $replacedValue = '{Error in include processing}';
        } else {
            // Including of template
            $templateCode = $includeParameters['template'];
            unset($includeParameters['template']);
            $includeParameters = array_merge_recursive($includeParameters, $this->_templateVars);
            $replacedValue = ($this->getIncludeProcessor())($templateCode, $includeParameters);
        }
        return $replacedValue;
    }

    /**
     * This directive allows email templates to be included inside other email templates using the following syntax:
     * {{template config_path="<PATH>"}}, where <PATH> equals the XPATH to the system configuration value that contains
     * the value of the email template. For example "sales_email/order/template", which is stored in the
     * Mage_Sales_Model_Order::sales_email/order/template. This directive is useful to include things like a global
     * header/footer.
     *
     * @param array<int, string> $construction
     * @return mixed|string
     */
    public function templateDirective(array $construction)
    {
        // Processing of {template config_path=... [...]} statement
        $templateParameters = $this->_getIncludeParameters($construction[2]);
        if (!isset($templateParameters['config_path']) || !$this->getTemplateProcessor()) {
            $replacedValue = '{Error in template processing}';
        } else {
            // Including of template
            $configPath = $templateParameters['config_path'];
            unset($templateParameters['config_path']);
            $templateParameters = array_merge_recursive($templateParameters, $this->_templateVars);
            $replacedValue = ($this->getTemplateProcessor())($configPath, $templateParameters);
        }
        return $replacedValue;
    }

    /**
     * @param array<int, string> $construction
     */
    public function dependDirective(array $construction): string
    {
        if (count($this->_templateVars) == 0) {
            // If template preprocessing
            return $construction[0];
        }

        if ($this->isEmptyConditionValue($this->_getVariable($construction[1], ''))) {
            return '';
        }
        return $construction[2];
    }

    /**
     * @param array<int, string> $construction
     */
    public function ifDirective(array $construction): string
    {
        if (count($this->_templateVars) == 0) {
            return $construction[0];
        }

        if ($this->isEmptyConditionValue($this->_getVariable($construction[1], ''))) {
            if (isset($construction[3]) && isset($construction[4])) {
                return $construction[4];
            }
            return '';
        }
        return $construction[2];
    }

    /**
     * Return whether {{depend}} and {{if}} treat $value as false. The int 0 and the string "0" from the database
     * are false, as in PHP. A decimal such as "0.0000" is true.
     */
    protected function isEmptyConditionValue(mixed $value): bool
    {
        return in_array($value, [null, false, '', '0', 0, 0.0, []], true);
    }

    /**
     * Return associative array of include construction.
     *
     * @param string $value raw parameters
     * @return array<string, mixed>
     */
    protected function _getIncludeParameters($value)
    {
        $tokenizer = new Parameter();
        $tokenizer->setString($value);
        $params = $tokenizer->tokenize();
        foreach ($params as $key => $value) {
            if (str_starts_with($value, '$')) {
                $params[$key] = $this->_getVariable(substr($value, 1), null);
            }
        }
        return $params;
    }

    /**
     * Return variable value for var construction
     *
     * @param string $value raw parameters
     * @param string|null $default default value
     * @return string
     */
    protected function _getVariable($value, $default = '{no_value_defined}')
    {
        \Maho\Profiler::start('email_template_proccessing_variables');
        $result = $default;
        self::$variableProcessingDepth++;
        try {
            $tokenizer = new Variable();
            $tokenizer->setString($value);
            $stackVars = $tokenizer->tokenize();
            $last = 0;
            for ($i = 0; $i < count($stackVars); $i++) {
                if ($i == 0 && isset($this->_templateVars[$stackVars[$i]['name']])) {
                    // Getting of template value
                    $stackVars[$i]['variable'] = & $this->_templateVars[$stackVars[$i]['name']];
                } elseif (isset($stackVars[$i - 1]['variable']) && $stackVars[$i - 1]['variable'] instanceof DataObject) {
                    $object = $stackVars[$i - 1]['variable'];
                    if ($stackVars[$i]['type'] == 'property') {
                        $caller = 'get' . uc_words($stackVars[$i]['name'], '');
                        $stackVars[$i]['variable'] = method_exists($object, $caller)
                            ? $object->$caller()
                            : $object->getData($stackVars[$i]['name']);
                    } elseif ($stackVars[$i]['type'] == 'method') {
                        $method = $stackVars[$i]['name'];
                        $args = $stackVars[$i]['args'] ?? [];
                        if (method_exists($object, $method) || str_starts_with($method, 'get')) {
                            if ($this->isMethodCallAllowed($object, $method, $args)) {
                                $stackVars[$i]['variable'] = $object->{$method}(...$args);
                            } else {
                                $this->logDisallowedMethodCall($object, $method);
                            }
                        }
                    }
                    $last = $i;
                }
            }

            if (isset($stackVars[$last]['variable'])) {
                // If value for construction exists set it
                $result = $stackVars[$last]['variable'];
            }
        } finally {
            self::$variableProcessingDepth--;
            \Maho\Profiler::stop('email_template_proccessing_variables');
        }
        return $result;
    }

    /**
     * Return true when a template expression can call $method on $object with $args.
     *
     * A method that a module declares under XML_PATH_VARIABLE_METHODS for the class of $object, or
     * for a parent class, takes any arguments. Any other method must have a name that starts with
     * get, is or has, and the template must give it no arguments.
     *
     * @param list<float|string> $args
     */
    protected function isMethodCallAllowed(object $object, string $method, array $args): bool
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $method) !== 1) {
            return false;
        }

        // A call with too few arguments throws ArgumentCountError, which the filters do not catch
        if (method_exists($object, $method)
            && new \ReflectionMethod($object, $method)->getNumberOfRequiredParameters() > count($args)
        ) {
            return false;
        }

        $methodKey = strtolower($method);
        foreach ($this->getAllowedVariableMethods() as [$class, $allowedMethod]) {
            if ($allowedMethod === $methodKey && $object instanceof $class) {
                return true;
            }
        }

        return $args === [] && preg_match(self::VARIABLE_GETTER_PATTERN, $method) === 1;
    }

    /**
     * Return the methods that a template expression can call with arguments.
     *
     * @return list<array{0: string, 1: string}> pairs of a class name and a lower-case method name
     */
    public function getAllowedVariableMethods(): array
    {
        if ($this->allowedVariableMethods === null) {
            $this->allowedVariableMethods = [];
            $node = \Mage::getConfig()?->getNode(self::XML_PATH_VARIABLE_METHODS);
            if ($node) {
                foreach ($node->children() as $entry) {
                    $class = trim((string) $entry->class);
                    $method = trim((string) $entry->method);
                    if ($class !== '' && $method !== '') {
                        $this->allowedVariableMethods[] = [$class, strtolower($method)];
                    }
                }
            }
        }

        return $this->allowedVariableMethods;
    }

    /**
     * Return true while a filter evaluates a template expression.
     *
     * Code that returns a secret, such as a decrypted value, returns nothing while this is true.
     */
    public static function isProcessingVariable(): bool
    {
        return self::$variableProcessingDepth > 0;
    }

    /**
     * Write a refused method call to the system log, so that the merchant can find the template.
     */
    protected function logDisallowedMethodCall(object $object, string $method): void
    {
        \Mage::log(sprintf(
            'Security problem: a template called %s::%s(), which is not allowed. To allow it, declare the method under %s.',
            $object::class,
            preg_replace('/[^A-Za-z0-9_]/', '?', $method),
            self::XML_PATH_VARIABLE_METHODS,
        ), \Mage::LOG_WARNING);
    }
}
