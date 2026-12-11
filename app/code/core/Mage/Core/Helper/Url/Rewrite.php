<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Helper_Url_Rewrite extends Mage_Core_Helper_Abstract
{
    /**
     * Validation error constants
     */
<<<<<<< HEAD
    public const VERR_MANYSLASHES = 1; // Too many slashes in a row of request path, e.g. '///foo//'
    public const VERR_ANCHOR = 2;      // Anchor is not supported in request path, e.g. 'foo#bar'
=======
    public const int VERR_MANYSLASHES = 1; // Too many slashes in a row of request path, e.g. '///foo//'
    public const int VERR_ANCHOR = 2;      // Anchor is not supported in request path, e.g. 'foo#bar'
    public const int VERR_CHARACTERS = 3;  // Character not allowed in request path, e.g. 'foo"bar' or 'foo&#39;bar'

    /**
     * Whitespace, control characters, quotes, angle brackets, backslash, backtick and HTML character references.
     * A template prints a URL in an HTML attribute, where a character reference becomes its character.
     * A bare & stays allowed.
     */
    private const string INVALID_CHARACTERS_PATTERN = '/[\x00-\x20\x7F"\'<>\\\\`]|&(?:#|[a-z][a-z0-9]*;)/i';
>>>>>>> e1fb32f4 (Fixed the security issues of OpenMage 20.19.5 that also affect Maho: script in the admin order view, discounts kept after a payment change, and unescaped customer text in emails (#2133))

    /**
     * Allowed request path length
     */
    public const TARGET_PATH_ALLOWED_LENGTH = 255;

    #[\Override]
    protected $_moduleName = 'Mage_Core';

    /**
     * Core func to validate request path
     * If something is wrong with a path it throws localized error message and error code,
     * that can be checked to by wrapper func to alternate error message
     *
     * @throws Mage_Core_Exception
     * @param string $requestPath
     * @return bool
     */
    protected function _validateRequestPath($requestPath)
    {
        if (strlen($requestPath) > self::TARGET_PATH_ALLOWED_LENGTH) {
            throw new Mage_Core_Exception(
                $this->__('Request path length exceeds allowed %s symbols.', self::TARGET_PATH_ALLOWED_LENGTH),
            );
        }
        if (preg_match(self::INVALID_CHARACTERS_PATTERN, $requestPath) === 1) {
            throw new Mage_Core_Exception(
                $this->__('Request path cannot contain whitespace, control characters, quotes, angle brackets, backslashes, backticks or HTML character references.'),
                self::VERR_CHARACTERS,
            );
        }
        if (str_contains($requestPath, '//')) {
            throw new Mage_Core_Exception(
                $this->__('Two and more slashes together are not permitted in request path'),
                self::VERR_MANYSLASHES,
            );
        }
        if (str_contains($requestPath, '#')) {
            throw new Mage_Core_Exception(
                $this->__('Anchor symbol (#) is not supported in request path'),
                self::VERR_ANCHOR,
            );
        }
        return true;
    }

    /**
     * Validates request path
     * Either returns TRUE (success) or throws error (validation failed)
     *
     * @param string $requestPath
     * @return bool
     */
    public function validateRequestPath($requestPath)
    {
        $this->_validateRequestPath($requestPath);
        return true;
    }

    /**
     * Validates suffix for url rewrites to inform user about errors in it
     * Either returns TRUE (success) or throws error (validation failed)
     *
     * @throws Mage_Core_Exception|Exception
     * @param string $suffix
     * @return bool
     */
    public function validateSuffix($suffix)
    {
        try {
            $this->_validateRequestPath((string) $suffix); // Suffix itself must be a valid request path
        } catch (Exception $e) {
            // Make message saying about suffix, not request path
            switch ($e->getCode()) {
                case self::VERR_MANYSLASHES:
                    throw new Mage_Core_Exception($this->__('Two and more slashes together are not permitted in url rewrite suffix'));
                case self::VERR_ANCHOR:
                    throw new Mage_Core_Exception($this->__('Anchor symbol (#) is not supported in url rewrite suffix'));
                case self::VERR_CHARACTERS:
                    throw new Mage_Core_Exception($this->__('Url rewrite suffix cannot contain whitespace, control characters, quotes, angle brackets, backslashes, backticks or HTML character references.'));
            }
            throw $e;
        }
        return true;
    }
}
