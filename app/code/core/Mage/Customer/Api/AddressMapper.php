<?php

/**
 * Reads the address fields of an API request and writes them into a customer address, for each API type.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api;

use Maho\ApiPlatform\Http\RequestInput;

final class AddressMapper
{
    /**
     * Write the address arguments of a GraphQL mutation into $dto. An argument that the mutation leaves out keeps the
     * value of $dto.
     *
     * @param array<string, mixed> $args
     */
    public static function fromGraphQlArgs(Address $dto, array $args): Address
    {
        $input = RequestInput::of($args);
        $strings = [
            'firstName' => 'firstname', 'lastName' => 'lastname', 'city' => 'city',
            'postcode' => 'postcode', 'countryId' => 'countryId', 'telephone' => 'telephone',
        ];
        foreach ($strings as $arg => $property) {
            $value = $input->string($arg);
            if ($value !== null) {
                $dto->{$property} = $value;
            }
        }
        if (isset($args['street'])) {
            $dto->street = is_array($args['street']) ? $input->stringList('street') : $input->string('street');
        }
        foreach (['region', 'company'] as $property) {
            if (array_key_exists($property, $args)) {
                $dto->{$property} = $input->string($property);
            }
        }
        $hadRegionId = $dto->regionId !== null;
        if (array_key_exists('regionId', $args)) {
            $dto->regionId = $input->int('regionId');
        }
        self::matchRegion($dto, isset($args['region']), isset($args['regionId']), $hadRegionId);
        foreach (['isDefaultBilling', 'isDefaultShipping'] as $flag) {
            $value = $input->bool($flag);
            if ($value !== null) {
                $dto->{$flag} = $value;
            }
        }
        // Without the argument the stored values stay: apply() would check them against the form of the current group
        $dto->customAttributes = $input->array('customAttributes');
        return $dto;
    }

    /**
     * The region ID wins over the region name, so a change of one of them alone removes the stored value of the other.
     * An empty ID changes nothing in an address that had no ID.
     */
    public static function matchRegion(Address $address, bool $isRegionSent, bool $isRegionIdSent, bool $hadRegionId): void
    {
        $isRegionIdSent = $isRegionIdSent && ($hadRegionId || $address->regionId);
        if ($isRegionSent && !$isRegionIdSent) {
            $address->regionId = null;
        } elseif ($isRegionIdSent && !$isRegionSent) {
            $address->region = null;
        }
    }

    /**
     * Write $data into $address, without the default flags and the custom attributes.
     */
    public static function write(\Mage_Customer_Model_Address $address, Address $data): void
    {
        self::normalizeAddressData($data);
        $address->setFirstname($data->firstname);
        $address->setLastname($data->lastname);
        $address->setCompany($data->company);
        $address->setStreet($data->street);
        $address->setCity($data->city);
        $address->setRegion($data->region);
        $address->setRegionId($data->regionId);
        $address->setPostcode($data->postcode);
        $address->setCountryId($data->countryId);
        $address->setTelephone($data->telephone);

        $optional = [
            'prefix' => $data->prefix,
            'middlename' => $data->middlename,
            'suffix' => $data->suffix,
            'fax' => $data->fax,
            'vat_id' => $data->vatId,
        ];
        foreach ($optional as $field => $value) {
            $address->setData($field, $value === '' ? null : $value);
        }
    }

    /**
     * Normalize address data types from frontend input
     * - street: string -> array
     * - regionId: string -> int|null
     * - region code or name -> regionId, when regionId is empty
     */
    private static function normalizeAddressData(Address $data): void
    {
        if (is_string($data->street)) {
            $data->street = [$data->street];
        }

        if ($data->regionId !== null && !is_int($data->regionId)) {
            $data->regionId = $data->regionId !== '' ? (int) $data->regionId : null;
        }

        if (!$data->regionId && $data->region) {
            $regionId = \Mage::getModel('directory/region')->loadByCodeOrName($data->region, $data->countryId)->getId();
            $data->regionId = $regionId ? (int) $regionId : null;
        }
    }
}
