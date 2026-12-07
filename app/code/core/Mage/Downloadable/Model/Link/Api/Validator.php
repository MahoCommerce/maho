<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

class Mage_Downloadable_Model_Link_Api_Validator
{
    /**
     * Acceptable resourceTypes array
     * @var list<string>
     */
    protected array $_types = ['link', 'sample'];

    /**
     * Acceptable upload types array
     * @var list<string>
     */
    protected array $_uploadTypes = ['file', 'url'];

    /**
     * List of all attributes and names endings of validation functions
     *
     * @var array<string, array<string, string|array<string, string>>>
     */
    protected array $_defaultAttributes = [
        'link' => [
            'title' => 'Title',                         // $1
            'price' => 'Price',                         // $2
            'number_of_downloads' => 'NumOfDownloads',  // if no set is_unlimited to 1 $3
            'is_unlimited' => 'Unlimited',              // 1|0 $4
            'is_shareable' => 'Shareable',              // 1|0|2 (2) $5
            'type' => 'UploadType',                     // file|url (file) $6
            'file' => 'File',                           // [name, base64_content] $7
            'link_url' => 'Url',                        // URL $8
            'sort_order' => 'Order',                    // int (0) $9
            'sample' => [
                'type' => 'UploadType',                 // file|url (file) $6
                'file' => 'File',                       // array(name, base64_content) $7
                'url' => 'Url',                          // URL $8
            ],
        ],
        'sample' => [
            'title' => 'Title',                         // $1
            'type' => 'UploadType',                     // file|url (file) $6
            'file' => 'File',                           // [name, base64_content] $7
            'sample_url' => 'Url',                      // URL $8
            'sort_order' => 'Order',                     // int (0) $9
        ],
    ];

    /**
     * Get resource types
     *
     * @return list<string>
     */
    public function getResourceTypes(): array
    {
        return $this->_types;
    }

    /**
     * Validate resourceType, it should be one of (links|samples|link_samples)
     *
     * @param string $type
     */
    public function validateType(mixed $type): bool
    {
        if (!in_array($type, $this->getResourceTypes())) {
            throw new Exception('unknown_resource_type');
        }
        return true;
    }

    /**
     * Validate all parameters and loads default values for omitted parameters.
     *
     * @param array<string, mixed> $resource
     */
    public function validateAttributes(array &$resource, string $resourceType): void
    {
        $fields = $this->_defaultAttributes[$resourceType];
        $this->_dispatch($resource, $fields);

        $this->completeCheck($resource, $resourceType);
    }

    /**
     * Final check
     *
     * @param array<string, mixed> $resource
     */
    public function completeCheck(array &$resource, string $resourceType): void
    {
        if ($resourceType == 'link') {
            if ($resource['type'] == 'file') {
                $this->validateFileDetails($resource['file']);
            }
            if ($resource['type'] == 'url' && empty($resource['link_url'])) {
                throw new Exception('empty_url');
            }
            // sample
            if ($resource['sample']['type'] == 'file') {
                $this->validateFileDetails($resource['sample']['file']);
            }
            if ($resource['sample']['type'] == 'url' && empty($resource['sample']['url'])) {
                throw new Exception('empty_url');
            }
        }
        if ($resourceType == 'sample') {
            if ($resource['type'] == 'file') {
                $this->validateFileDetails($resource['file']);
            }
            if ($resource['type'] == 'url' && empty($resource['sample_url'])) {
                throw new Exception('empty_url');
            }
        }
    }

    /**
     * Validate variable, in case of fault throw exception
     */
    public function validateFileDetails(mixed &$var): void
    {
        if (!isset($var['name']) || !is_string($var['name']) || $var['name'] === '') {
            throw new Exception('no_filename');
        }
        if (!isset($var['base64_content'])
            || !is_string($var['base64_content'])
            || $var['base64_content'] === ''
        ) {
            throw new Exception('no_file_base64_content');
        }
    }

    /**
     * Runs all checks.
     *
     * @param array<string, mixed> $resource
     * @param array<string, string|array<string, string>> $fields
     */
    protected function _dispatch(array &$resource, array $fields): void
    {
        foreach ($fields as $name => $validator) {
            if (is_string($validator) && $validator !== '' && array_key_exists($name, $resource)) {
                $call = 'validate' . $validator;
                $this->$call($resource[$name]);
            }
            if (is_array($validator)) {
                $this->_dispatch($resource[$name], $validator);
            }
        }
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param string $var
     */
    public function validateTitle(mixed &$var): void
    {
        if (!is_string($var) || $var === '') {
            throw new Exception('no_title');
        }
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param float $var
     */
    public function validatePrice(mixed &$var): void
    {
        $var = is_numeric($var) ? (float) $var : (float) 0;
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param int $var
     */
    public function validateNumOfDownloads(mixed &$var): void
    {
        $var = is_numeric($var) ? (int) $var : 0;
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param int|bool $var
     * @param-out int $var
     */
    public function validateUnlimited(mixed &$var): void
    {
        $var = ((is_numeric($var) && $var >= 0 && $var <= 1) || (is_bool($var))) ? (int) $var : 0;
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param int $var
     */
    public function validateShareable(mixed &$var): void
    {
        $var = (is_numeric($var) && $var >= 0 && $var <= 2) ? (int) $var : 2;
    }

    /**
     * Validate variable, in case of fault loads default entity.
     */
    public function validateFile(mixed &$var): void
    {
        $var = is_array($var) ? $var : null;
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param string $var
     */
    public function validateUrl(mixed &$var): void
    {
        if (is_string($var) && $var !== '') {
            try {
                \Maho\Security\OutboundUrl::parse($var);
            } catch (\Maho\Security\OutboundUrlException) {
                throw new Exception('url_not_valid');
            }
        } else {
            $var = '';
        }
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param int $var
     */
    public function validateOrder(mixed &$var): void
    {
        $var = is_numeric($var) ? (int) $var : 0;
    }

    /**
     * Validate variable, in case of fault loads default entity.
     *
     * @param string $var
     */
    public function validateUploadType(mixed &$var): void
    {
        $var = in_array($var, $this->_uploadTypes) ? $var : 'file';
    }
}
