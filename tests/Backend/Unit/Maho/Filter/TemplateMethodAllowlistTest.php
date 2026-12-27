<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @param list<array{0: string, 1: string}> $allowed
 */
function templateFilterWithAllowedMethods(array $allowed, ArrayObject $refused): \Maho\Filter\Template
{
    return new class ($allowed, $refused) extends \Maho\Filter\Template {
        /**
         * @param list<array{0: string, 1: string}> $allowed
         */
        public function __construct(array $allowed, private readonly ArrayObject $refused)
        {
            $this->allowedVariableMethods = array_map(
                static fn(array $pair): array => [$pair[0], strtolower($pair[1])],
                $allowed,
            );
        }

        #[\Override]
        protected function logDisallowedMethodCall(object $object, string $method): void
        {
            $this->refused->append($method);
        }
    };
}

function templateRecordingObject(ArrayObject $calls): \Maho\DataObject
{
    return new class ($calls) extends \Maho\DataObject {
        public function __construct(private readonly ArrayObject $calls)
        {
            parent::__construct(['plain' => 'plain-data']);
        }

        public function getSecret(): string
        {
            $this->calls->append('getSecret');
            return func_num_args() === 0 ? 'getter:secret' : 'getter-with-arguments';
        }

        public function isActive(): string
        {
            $this->calls->append('isActive');
            return 'yes';
        }

        public function hasThing(): string
        {
            $this->calls->append('hasThing');
            return 'yes';
        }

        public function declaredMethod(string ...$args): string
        {
            $this->calls->append('declaredMethod');
            return 'declared:' . implode(',', $args);
        }

        public function getConfigData(string $field): string
        {
            $this->calls->append('getConfigData');
            return 'config:' . $field;
        }

        #[\Override]
        public function getDataUsingMethod($key, $args = null): mixed
        {
            $this->calls->append('getDataUsingMethod');
            return parent::getDataUsingMethod($key, $args);
        }

        #[\Override]
        public function setData($key, $value = null): static
        {
            if ($key === 'code') {
                $this->calls->append('setData');
            }
            return parent::setData($key, $value);
        }

        #[\Override]
        public function unsetData($key = null): static
        {
            $this->calls->append('unsetData');
            return parent::unsetData($key);
        }

        public function addBcc(string $email): static
        {
            $this->calls->append('addBcc');
            return $this;
        }

        public function decrypt(string $data): string
        {
            $this->calls->append('decrypt');
            return 'plaintext';
        }
    };
}

describe('Methods that a template expression can call', function (): void {
    beforeEach(function (): void {
        $this->calls = new ArrayObject();
        $this->refused = new ArrayObject();
        $this->object = templateRecordingObject($this->calls);
        $this->filter = templateFilterWithAllowedMethods([[$this->object::class, 'declaredMethod']], $this->refused);
        $this->filter->setVariables(['object' => $this->object]);
    });

    it('calls an allowed method', function (string $directive, string $expected, array $expectedCalls): void {
        expect($this->filter->filter($directive))->toBe($expected)
            ->and($this->calls->getArrayCopy())->toBe($expectedCalls)
            ->and($this->refused->getArrayCopy())->toBe([]);
    })->with([
        'property access' => ['{{var object.secret}}', 'getter:secret', ['getSecret']],
        'getter with no arguments' => ['{{var object.getSecret()}}', 'getter:secret', ['getSecret']],
        'is with no arguments' => ['{{var object.isActive()}}', 'yes', ['isActive']],
        'has with no arguments' => ['{{var object.hasThing()}}', 'yes', ['hasThing']],
        'magic getter with no arguments' => ['{{var object.getPlain()}}', 'plain-data', []],
        'declared method with arguments' => ['{{var object.declaredMethod("a", "b")}}', 'declared:a,b', ['declaredMethod']],
        'declared method in another letter case' => ['{{var object.DECLAREDMETHOD("a")}}', 'declared:a', ['declaredMethod']],
    ]);

    it('refuses a method that is not allowed, and logs it', function (string $directive, string $expected, string $method): void {
        expect($this->filter->filter($directive))->toBe($expected)
            ->and($this->calls->getArrayCopy())->toBe([])
            ->and($this->refused->getArrayCopy())->toBe([$method]);
    })->with([
        'getter with arguments' => ['{{var object.getSecret("x")}}', '', 'getSecret'],
        'getConfigData with arguments' => ['{{var object.getConfigData("payment/authorizenet/trans_key")}}', '', 'getConfigData'],
        'getConfigData in another letter case' => ['{{var object.GETCONFIGDATA("trans_key")}}', '', 'GETCONFIGDATA'],
        'getDataUsingMethod' => ['{{var object.getDataUsingMethod("secret", "x")}}', '', 'getDataUsingMethod'],
        'getter with no arguments that requires one' => ['{{var object.getDataUsingMethod()}}', '', 'getDataUsingMethod'],
        'getDataUsingMethod in another letter case' => ['{{var object.getdatausingmethod("config_data", "trans_key")}}', '', 'getdatausingmethod'],
        'setter' => ['{{var object.setData("code", "x").getSecret()}}', '', 'setData'],
        'method with no arguments that is not a getter' => ['{{var object.unsetData().getSecret()}}', '', 'unsetData'],
        'method that changes the object' => ['{{var object.addBcc("attacker@example.com")}}', '', 'addBcc'],
        'decrypt' => ['{{var object.decrypt("0:3:abc")}}', '', 'decrypt'],
        'refused call in a depend block' => ['{{depend object.addBcc("attacker@example.com")}}sent{{/depend}}', '', 'addBcc'],
        'refused call in an if block' => ['{{if object.addBcc("attacker@example.com")}}sent{{else}}refused{{/if}}', 'refused', 'addBcc'],
    ]);

    it('allows a declared method only on the declared class and its subclasses', function (): void {
        $other = templateFilterWithAllowedMethods([[Mage_Core_Model_Store::class, 'declaredMethod']], $this->refused);
        $other->setVariables(['object' => $this->object]);
        expect($other->filter('{{var object.declaredMethod("a")}}'))->toBe('')
            ->and($this->calls->getArrayCopy())->toBe([]);

        $parent = templateFilterWithAllowedMethods([[\Maho\DataObject::class, 'declaredMethod']], $this->refused);
        $parent->setVariables(['object' => $this->object]);
        expect($parent->filter('{{var object.declaredMethod("a")}}'))->toBe('declared:a');
    });

    it('refuses changePassword() of a customer', function (): void {
        $customer = new class extends Mage_Customer_Model_Customer {
            public bool $changed = false;

            #[\Override]
            public function changePassword(#[\SensitiveParameter] $newPassword): static
            {
                $this->changed = true;
                return $this;
            }
        };
        $filter = new \Maho\Filter\Template();
        $filter->setVariables(['customer' => $customer]);

        expect($filter->filter("{{var customer.changePassword('attacker-password')}}"))->toBe('')
            ->and($customer->changed)->toBeFalse();
    });

    it('refuses decrypt() of a payment', function (): void {
        $payment = Mage::getModel('payment/info');
        $encrypted = Mage::helper('core')->encrypt('card-secret');
        $filter = new \Maho\Filter\Template();
        $filter->setVariables(['payment' => $payment]);

        expect($filter->filter("{{var payment.decrypt('{$encrypted}')}}"))->toBe('');
    });

    it('refuses the methods of the email template that change its recipients', function (): void {
        $template = Mage::getModel('core/email_template');
        $template->setTemplateType(Mage_Core_Model_Email_Template::TYPE_HTML);
        $template->setTemplateText(
            '{{depend this.addBcc("attacker@example.com")}}bcc{{/depend}}'
            . '{{var this.setReplyTo("attacker@example.com").getTemplateType()}}'
            . '{{var this.setReturnPath("attacker@example.com").getTemplateType()}}',
        );

        $template->getProcessedTemplate(['customer' => new \Maho\DataObject(['name' => 'Customer'])]);

        expect((new ReflectionProperty($template, '_bccEmails'))->getValue($template))->toBe([]);
    });

    it('reads the core entries from the config', function (): void {
        $declared = array_map(
            static fn(array $pair): string => $pair[0] . '::' . $pair[1],
            (new \Maho\Filter\Template())->getAllowedVariableMethods(),
        );

        expect($declared)->toContain(
            'Mage_Core_Model_Store::getconfig',
            'Mage_Core_Model_Store::geturl',
            'Mage_Customer_Model_Address_Abstract::format',
            'Mage_Sales_Model_Order::getcreatedatformated',
        );
    });
});

describe('isProcessingVariable()', function (): void {
    it('is true while an expression runs, also in a nested one, and false after it, also after an exception', function (): void {
        $object = new class extends \Maho\DataObject {
            /** @var list<bool> */
            public array $seen = [];

            public function getState(): string
            {
                $this->seen[] = \Maho\Filter\Template::isProcessingVariable();
                $nested = new \Maho\Filter\Template();
                $nested->setVariables(['inner' => $this]);
                $nested->filter('{{var inner.getInner()}}');
                $this->seen[] = \Maho\Filter\Template::isProcessingVariable();
                return 'state';
            }

            public function getInner(): string
            {
                $this->seen[] = \Maho\Filter\Template::isProcessingVariable();
                return 'inner';
            }

            public function getBroken(): never
            {
                throw new RuntimeException('broken');
            }
        };
        $filter = new \Maho\Filter\Template();
        $filter->setVariables(['object' => $object]);

        expect(\Maho\Filter\Template::isProcessingVariable())->toBeFalse()
            ->and($filter->filter('{{var object.getState()}}'))->toBe('state')
            ->and($object->seen)->toBe([true, true, true])
            ->and(\Maho\Filter\Template::isProcessingVariable())->toBeFalse();

        expect(fn(): string => $filter->filter('{{var object.getBroken()}}'))->toThrow(RuntimeException::class, 'broken')
            ->and(\Maho\Filter\Template::isProcessingVariable())->toBeFalse();
    });

    it('makes a model save throw in the plain filter', function (): void {
        $object = new class extends \Maho\DataObject {
            public function getSaved(): string
            {
                Mage::getModel('core/observer')->secureVarProcessing(new \Maho\Event\Observer());
                return 'saved';
            }
        };
        $filter = new \Maho\Filter\Template();
        $filter->setVariables(['object' => $object]);

        expect(fn(): string => $filter->filter('{{var object.getSaved()}}'))->toThrow(Mage_Core_Exception::class);
    });

    it('keeps the email filter working when a getter renders another email template', function (): void {
        $object = new class extends \Maho\DataObject {
            public function getOuter(): string
            {
                $nested = Mage::getModel('core/email_template_filter');
                $nested->setVariables(['object' => $this]);
                return 'outer+' . $nested->filter('{{var object.getInner()}}');
            }

            public function getInner(): string
            {
                return \Maho\Filter\Template::isProcessingVariable() ? 'inner' : 'not-processing';
            }
        };
        $filter = Mage::getModel('core/email_template_filter');
        $filter->setVariables(['object' => $object]);

        expect($filter->filter('{{var object.getOuter()}}'))->toBe('outer+inner')
            ->and(\Maho\Filter\Template::isProcessingVariable())->toBeFalse();
    });
});
