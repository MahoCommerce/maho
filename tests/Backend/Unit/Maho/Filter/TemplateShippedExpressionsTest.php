<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Return the files that hold the templates that Maho ships: the locale and design files, and the
 * install, upgrade and data scripts and the config.xml files that write templates.
 *
 * @return list<string>
 */
function shippedTemplateFiles(): array
{
    $files = [];
    foreach (['app/locale', 'app/design', 'app/code'] as $dir) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            Mage::getBaseDir() . '/' . $dir,
            FilesystemIterator::SKIP_DOTS,
        ));
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            $isTemplate = $dir !== 'app/code'
                || preg_match('#/(data|sql)/.+\.php$|/etc/config\.xml$#', $path) === 1;
            if ($isTemplate && str_contains((string) file_get_contents($path), '{{')) {
                $files[] = $path;
            }
        }
    }
    return $files;
}

describe('Template expressions that Maho ships', function (): void {
    it('call only the methods that the filter allows', function (): void {
        $declared = [];
        foreach ((new \Maho\Filter\Template())->getAllowedVariableMethods() as [$class, $method]) {
            $declared[$method][] = $class;
        }
        // The class of each receiver of a call with arguments in the shipped templates
        $receivers = [
            'order' => Mage_Sales_Model_Order::class,
            'store' => Mage_Core_Model_Store::class,
            'billing_address' => Mage_Customer_Model_Address_Abstract::class,
            'billingaddress' => Mage_Customer_Model_Address_Abstract::class,
            'getbillingaddress' => Mage_Customer_Model_Address_Abstract::class,
            'shipping_address' => Mage_Customer_Model_Address_Abstract::class,
            'shippingaddress' => Mage_Customer_Model_Address_Abstract::class,
            'getshippingaddress' => Mage_Customer_Model_Address_Abstract::class,
        ];

        $files = shippedTemplateFiles();
        expect(count($files))->toBeGreaterThan(0);

        $calls = 0;
        $refused = [];
        foreach ($files as $file) {
            $text = str_replace(['\\"', "\\'"], ['"', "'"], (string) file_get_contents($file));
            preg_match_all('/{{\s*(?:var|depend|if)\s+([^}|]+)|=\$([^\s}"]+)/i', $text, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $expression = trim($match[2] ?? '') !== '' ? trim($match[2]) : trim($match[1]);
                $tokenizer = new \Maho\Filter\Template\Tokenizer\Variable();
                $tokenizer->setString($expression);
                $tokens = $tokenizer->tokenize();
                foreach ($tokens as $index => $token) {
                    if ($token['type'] !== 'method') {
                        continue;
                    }
                    $calls++;
                    $args = $token['args'] ?? [];
                    $receiverClass = $receivers[strtolower($tokens[$index - 1]['name'] ?? '')] ?? null;
                    $allowed = ($args === [] && preg_match(\Maho\Filter\Template::VARIABLE_GETTER_PATTERN, $token['name']) === 1)
                        || ($receiverClass !== null && array_any(
                            $declared[strtolower($token['name'])] ?? [],
                            static fn(string $class): bool => is_a($receiverClass, $class, true),
                        ));
                    if (!$allowed) {
                        $refused[] = basename($file) . ': ' . ($tokens[$index - 1]['name'] ?? '?') . '.' . $token['name'] . '()';
                    }
                }
            }
        }

        expect($calls)->toBeGreaterThan(0)
            ->and($refused)->toBe([]);
    });

    it('render the declared methods that they call', function (): void {
        $order = new Mage_Sales_Model_Order();
        $order->setCreatedAt('2026-01-02 03:04:05');
        $address = new class extends Mage_Sales_Model_Order_Address {
            #[\Override]
            public function format($type): string
            {
                return 'formatted as ' . $type;
            }
        };
        $store = Mage::app()->getStore();
        $filter = Mage::getModel('core/email_template_filter');
        $filter->setVariables(['order' => $order, 'address' => $address, 'store' => $store]);

        expect($filter->filter("{{var address.format('html')}}"))->toBe('formatted as html')
            ->and($filter->filter("{{var order.getCreatedAtFormated('long')}}"))->toBe($order->getCreatedAtFormated('long'))
            ->and($filter->filter("{{var order.getCreatedAtFormated('long')}}"))->not->toBe('')
            ->and($filter->filter("{{var store.getUrl('customer/account/')}}"))->toContain('customer/account')
            ->and($filter->filter("{{var store.getConfig('general/locale/code')}}"))->toBe((string) $store->getConfig('general/locale/code'));
    });
});
