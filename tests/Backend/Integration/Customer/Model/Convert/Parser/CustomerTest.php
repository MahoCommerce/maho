<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('leaves the reset token and the confirmation key out of the Dataflow customer export', function () {
    $customer = Mage::getModel('customer/customer')
        ->setWebsiteId(1)
        ->setStoreId(1)
        ->setGroupId(1)
        ->setFirstname('Token')
        ->setLastname('Export')
        ->setEmail('dataflow-token-' . bin2hex(random_bytes(4)) . '@example.com')
        ->setConfirmation('confirmation-key')
        ->save();
    $customer->changeResetPasswordLinkToken('0123456789abcdef0123456789abcdef');

    $export = new class extends Mage_Dataflow_Model_Batch_Export {
        /** @var list<array<string, mixed>> */
        public array $rows = [];

        #[\Override]
        public function save()
        {
            $this->rows[] = $this->getBatchData();
            return $this;
        }
    };
    $parser = Mage::getModel('customer/convert_parser_customer');
    new ReflectionProperty($parser, '_batchExport')->setValue($parser, \Maho\DataObject\Cache::singleton()->save($export));

    try {
        $parser->setData([(int) $customer->getId()])->unparse();
    } finally {
        Mage::register('isSecureArea', true, true);
        $customer->delete();
        Mage::unregister('isSecureArea');
    }

    expect($export->rows)->toHaveCount(1)
        ->and($export->rows[0])->toHaveKey('email')
        ->and(array_intersect(array_keys($export->rows[0]), ['rp_token', 'rp_token_created_at', 'confirmation']))->toBe([]);
});
