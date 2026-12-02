<?php

/**
 * Reads one kind of personal data of a subject, for the export of its data. The config node
 * global/privacycenter/exporters lists the exporters.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

abstract class Maho_PrivacyCenter_Model_Export_AbstractExporter
{
    /** The fields that an export never holds: secrets that prove an identity, not personal data. */
    protected const array SECRET_FIELDS = [
        'password_hash', 'password', 'password_confirmation', 'rp_token', 'rp_token_created_at', 'twofa_secret',
        'confirmation', 'protect_code', 'subscriber_confirm_code', 'sharing_code', 'token_hash',
    ];

    /** The fields of an order address or a cart address. */
    protected const array ADDRESS_FIELDS = [
        'prefix', 'firstname', 'middlename', 'lastname', 'suffix', 'company', 'street', 'city', 'region',
        'postcode', 'country_id', 'telephone', 'email', 'vat_id',
    ];

    /**
     * The title of the section in the export, which a person reads.
     */
    abstract public function getLabel(): string;

    /**
     * The data of $subject: one record as an array with string keys, or a list of records as a list or a generator.
     * Each value is a scalar, null, or an array of the same shape. The archive writes each record of a generator
     * before it reads the next one, so a section that can be large yields its records.
     *
     * @return iterable<array-key, mixed>
     */
    abstract public function export(Maho_PrivacyCenter_Model_Subject $subject): iterable;

    /**
     * The fields of $data without the secrets and without the values that are not data, such as objects.
     *
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    protected function clean(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (in_array($key, self::SECRET_FIELDS, true)) {
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = $this->clean($value);
            } elseif ($value === null || is_scalar($value)) {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }

    protected function getConnection(): \Maho\Db\Adapter\AdapterInterface
    {
        return Mage::getSingleton('core/resource')->getConnection('core_read');
    }

    protected function getTable(string $alias): string
    {
        return Mage::getSingleton('core/resource')->getTableName($alias);
    }

    /**
     * The SKU and the name of each product of $productIds that still exists, by product ID.
     *
     * @param list<int> $productIds
     * @return array<int, array{sku: ?string, name: ?string}>
     */
    protected function getProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $products = Mage::getResourceModel('catalog/product_collection')
            ->addAttributeToSelect('name')
            ->addIdFilter(array_values(array_unique($productIds)));
        $data = [];
        foreach ($products as $product) {
            $data[(int) $product->getId()] = ['sku' => $product->getSku(), 'name' => $product->getName()];
        }
        return $data;
    }

    /**
     * The IP address in $value as text. The log tables store it in the binary form of inet_pton().
     */
    protected function formatBinaryIp(mixed $value): ?string
    {
        if (!is_string($value) || !in_array(strlen($value), [4, 16], true)) {
            return null;
        }
        return inet_ntop($value) ?: null;
    }
}
