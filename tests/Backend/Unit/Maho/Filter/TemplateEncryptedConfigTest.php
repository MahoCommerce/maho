<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A template expression reads no secret, through any method that it calls.
 */
describe('Secrets in a template expression', function (): void {
    beforeEach(function (): void {
        $this->secret = 'template-secret-' . bin2hex(random_bytes(4));
        $this->storeCode = Mage::app()->getStore()->getCode();
        $this->paths = [
            // Encrypted backend model on the config.xml node: the store decrypts it
            'paypal/credentials/client_secret',
            // Encrypted only in system.xml: the store returns the stored value
            'system/smtp/password',
        ];
        $config = Mage::getConfig();
        $this->originals = [];
        foreach ($this->paths as $path) {
            $fullPath = 'stores/' . $this->storeCode . '/' . $path;
            $node = $config->getNode($fullPath);
            $this->originals[$fullPath] = $node === false ? null : (string) $node;
            $config->setNode($fullPath, Mage::helper('core')->encrypt($this->secret));
        }
        $node = $config->getNode('stores/' . $this->storeCode . '/paypal/credentials/client_secret');
        if (!isset($node['backend_model'])) {
            $node->addAttribute('backend_model', 'adminhtml/system_config_backend_encrypted');
        }

        $this->createStore = function (): Mage_Core_Model_Store {
            $store = Mage::getModel('core/store');
            $store->setCode($this->storeCode);
            return $store;
        };
        $this->createReader = fn(Mage_Core_Model_Store $store): \Maho\DataObject => new class ($store) extends \Maho\DataObject {
            public function __construct(private readonly Mage_Core_Model_Store $store)
            {
                parent::__construct();
            }

            public function getSecret(): string
            {
                return (string) $this->store->getConfig('paypal/credentials/client_secret');
            }

            public function getGroupSecret(): string
            {
                $group = $this->store->getConfig('paypal/credentials');
                return is_array($group) ? (string) ($group['client_secret'] ?? '') : 'no-group';
            }

            public function getDecrypted(): string
            {
                return Mage::helper('core')->decrypt(Mage::helper('core')->encrypt('decrypted'));
            }

            public function getTryDecrypted(): string
            {
                return (string) Mage::helper('core')->tryDecrypt(Mage::helper('core')->encrypt('decrypted'));
            }
        };
        $this->createFilter = function (array $variables): Mage_Core_Model_Email_Template_Filter {
            $filter = Mage::getModel('core/email_template_filter');
            $filter->setVariables($variables);
            return $filter;
        };
    });

    afterEach(function (): void {
        $config = Mage::getConfig();
        foreach ($this->originals as $fullPath => $value) {
            if ($value !== null) {
                $config->setNode($fullPath, $value);
                continue;
            }
            $parent = $config->getNode(dirname($fullPath));
            if ($parent !== false) {
                unset($parent->{basename($fullPath)});
            }
        }
    });

    it('does not return an encrypted value from store.getConfig() in any letter case of the method name', function (string $method): void {
        $store = ($this->createStore)();
        $filter = ($this->createFilter)(['store' => $store]);

        expect($filter->filter("{{var store.{$method}('paypal/credentials/client_secret')}}"))->toBe('')
            ->and($filter->filter("{{var store.{$method}('system/smtp/password')}}"))->toBe('')
            ->and($store->getConfig('paypal/credentials/client_secret'))->toBe($this->secret);
    })->with(['getConfig', 'getconfig', 'GETCONFIG', 'GetConfig']);

    it('does not return an encrypted value through an attribute selector in the path', function (string $directive): void {
        $filter = ($this->createFilter)(['store' => ($this->createStore)()]);

        expect($filter->filter($directive))->toBe('');
    })->with([
        'on the field' => ["{{var store.getConfig('paypal/credentials/client_secret@x=')}}"],
        'on the group' => ["{{var store.getConfig('paypal/credentials@x=/client_secret')}}"],
        'in a condition' => ["{{depend store.getConfig('system/smtp/password@x=')}}set{{/depend}}"],
    ]);

    it('hides an encrypted value that a getter reads, before and after the store caches it', function (): void {
        $store = ($this->createStore)();
        $filter = ($this->createFilter)(['reader' => ($this->createReader)($store)]);

        expect($filter->filter('{{var reader.getSecret()}}'))->toBe('')
            ->and($store->getConfig('paypal/credentials/client_secret'))->toBe($this->secret)
            ->and($filter->filter('{{var reader.getSecret()}}'))->toBe('')
            ->and($filter->filter('{{depend reader.getSecret()}}set{{/depend}}'))->toBe('')
            ->and($store->getConfig('paypal/credentials/client_secret'))->toBe($this->secret);
    });

    it('hides an encrypted value in the group that contains it, before and after the store caches it', function (): void {
        $store = ($this->createStore)();
        $filter = ($this->createFilter)(['reader' => ($this->createReader)($store)]);

        expect($filter->filter('{{var reader.getGroupSecret()}}'))->toBe('')
            ->and($store->getConfig('paypal/credentials')['client_secret'])->toBe($this->secret)
            ->and($filter->filter('{{var reader.getGroupSecret()}}'))->toBe('')
            ->and($store->getConfig('paypal/credentials')['client_secret'])->toBe($this->secret);
    });

    it('returns a value that is not encrypted', function (): void {
        $store = ($this->createStore)();
        $filter = ($this->createFilter)(['store' => $store]);

        expect($filter->filter("{{var store.getConfig('general/locale/code')}}"))
            ->toBe((string) $store->getConfig('general/locale/code'))
            ->not->toBe('');
    });

    it('makes decrypt() and tryDecrypt() return an empty string', function (): void {
        $payment = Mage::getModel('payment/info');
        $payment->setData('cc_number_enc', Mage::helper('core')->encrypt('4111111111111111'));
        $filter = ($this->createFilter)(['reader' => ($this->createReader)(($this->createStore)()), 'payment' => $payment]);

        expect($filter->filter('{{var reader.getDecrypted()}}'))->toBe('')
            ->and($filter->filter('{{var reader.getTryDecrypted()}}'))->toBe('')
            ->and($filter->filter('{{var payment.cc_number}}'))->toBe('')
            ->and($filter->filter('{{var payment.getCcNumber()}}'))->toBe('')
            ->and(Mage::helper('core')->decrypt(Mage::helper('core')->encrypt('decrypted')))->toBe('decrypted');
    });

    it('hides a card number that an earlier read decrypted into the payment data', function (): void {
        $payment = Mage::getModel('payment/info');
        $payment->setData('cc_number_enc', Mage::helper('core')->encrypt('4111111111111111'));
        $payment->setData('cc_cid_enc', Mage::helper('core')->encrypt('123'));
        $filter = ($this->createFilter)(['payment' => $payment]);

        expect($payment->getCcNumber())->toBe('4111111111111111')
            ->and($payment->getData('cc_cid'))->toBe('123')
            ->and($filter->filter('{{var payment.cc_number}}'))->toBe('')
            ->and($filter->filter('{{var payment.getCcNumber()}}'))->toBe('')
            ->and($filter->filter('{{var payment.cc_cid}}'))->toBe('')
            ->and($payment->getCcNumber())->toBe('4111111111111111');
    });
});
