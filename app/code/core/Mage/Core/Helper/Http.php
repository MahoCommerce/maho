<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Helper_Http extends Mage_Core_Helper_Abstract
{
    public const string XML_NODE_REMOTE_ADDR_HEADERS  = 'global/remote_addr_headers';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Core';

    /**
     * Remote address cache
     */
    protected ?string $_remoteAddr = null;

    /**
     * Validate and retrieve user and password from HTTP
     * @param array<string, mixed>|null $headers the server variables to read, $_SERVER when null
     * @return array{string, string}
     */
    public function authValidate(?array $headers = null): array
    {
        $server = $headers ?? $_SERVER;

        if (isset($server['PHP_AUTH_USER'], $server['PHP_AUTH_PW'])) {
            $credentials = [(string) $server['PHP_AUTH_USER'], (string) $server['PHP_AUTH_PW']];
        } else {
            // IIS Note:: For HTTP Authentication to work with IIS,
            // the PHP directive cgi.rfc2616_headers must be set to 0 (the default value).
            $credentials = $this->parseBasicAuthorization($this->getAuthorizationHeader($server));
        }

        if ($credentials === null || $credentials[0] === '' || $credentials[1] === '') {
            $this->authFailed();
        }

        return $credentials;
    }

    /**
     * Read the user-id and the password from the value of an Authorization header with the Basic scheme (RFC 7617).
     * The password can contain a colon, the user-id cannot. Return null for another scheme or invalid credentials.
     *
     * @return array{string, string}|null
     */
    public function parseBasicAuthorization(string $header): ?array
    {
        if (!preg_match('/^Basic[ \t]+(\S+)$/i', trim($header), $matches)) {
            return null;
        }

        $decoded = base64_decode($matches[1], true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return null;
        }

        [$user, $password] = explode(':', $decoded, 2);

        return [$user, $password];
    }

    /**
     * Find the Authorization header in the server variables. CGI setups can rename it, for example to REDIRECT_HTTP_AUTHORIZATION.
     *
     * @param array<string, mixed> $server
     */
    protected function getAuthorizationHeader(array $server): string
    {
        if (!empty($server['HTTP_AUTHORIZATION']) && is_string($server['HTTP_AUTHORIZATION'])) {
            return $server['HTTP_AUTHORIZATION'];
        }

        foreach ($server as $key => $value) {
            if (str_ends_with((string) $key, 'HTTP_AUTHORIZATION') && !empty($value) && is_string($value)) {
                return $value;
            }
        }

        return is_string($server['Authorization'] ?? null) ? $server['Authorization'] : '';
    }

    /**
     * Send auth failed Headers and exit
     */
    public function authFailed(): never
    {
        Mage::app()->getResponse()
            ->setHttpResponseCode(401)
            ->setHeader('WWW-Authenticate', 'Basic realm="RSS Feeds"')
            ->setBody('<h1>401 Unauthorized</h1>')
            ->sendResponse();
        exit;
    }

    /**
     * Retrieve Remote Addresses Additional check Headers
     *
     * @return list<string>
     */
    public function getRemoteAddrHeaders(): array
    {
        $headers = [];
        $element = Mage::getConfig()->getNode(self::XML_NODE_REMOTE_ADDR_HEADERS);
        if ($element instanceof Mage_Core_Model_Config_Element) {
            foreach ($element->children() as $node) {
                $headers[] = (string) $node;
            }
        }

        return $headers;
    }

    /**
     * Retrieve Client Remote Address
     *
     * @param bool $ipToLong converting IP to long format
     * @return false|string IPv4|long
     */
    public function getRemoteAddr(bool $ipToLong = false): string|false
    {
        if (is_null($this->_remoteAddr)) {
            $headers = $this->getRemoteAddrHeaders();
            foreach ($headers as $var) {
                if ($var != 'REMOTE_ADDR' && $this->_getRequest()->getServer($var, false)) {
                    $this->_remoteAddr = $_SERVER[$var];
                    break;
                }
            }

            if (!$this->_remoteAddr) {
                $this->_remoteAddr = $this->_getRequest()->getServer('REMOTE_ADDR');
            }
        }

        if (!$this->_remoteAddr) {
            return false;
        }

        if (str_contains($this->_remoteAddr, ',')) {
            $ipList = explode(',', $this->_remoteAddr);
            $this->_remoteAddr = trim(reset($ipList));
        }

        return $ipToLong ? inet_pton($this->_remoteAddr) : $this->_remoteAddr;
    }

    /**
     * Retrieve Server IP address
     *
     * @param bool $ipToLong converting IP to long format
     * @return false|string IPv4|long
     */
    public function getServerAddr(bool $ipToLong = false): string|false
    {
        $address = $this->_getRequest()->getServer('SERVER_ADDR');
        if (!$address) {
            return false;
        }
        return $ipToLong ? inet_pton((string) $address) : $address;
    }

    /**
     * Retrieve HTTP "clean" value
     *
     * @param bool $clean clean non UTF-8 characters
     */
    protected function _getHttpCleanValue(string $var, bool $clean = true): ?string
    {
        $value = $this->_getRequest()->getServer($var, '');
        if ($clean) {
            $value = Mage::helper('core/string')->cleanString($value);
        }

        return $value;
    }

    /**
     * @param bool $clean clean non UTF-8 characters
     */
    public function getHttpHost(bool $clean = true): string
    {
        return $this->_getHttpCleanValue('HTTP_HOST', $clean);
    }

    /**
     * @param bool $clean clean non UTF-8 characters
     */
    public function getHttpUserAgent(bool $clean = true): string
    {
        return $this->_getHttpCleanValue('HTTP_USER_AGENT', $clean);
    }

    /**
     * @param bool $clean clean non UTF-8 characters
     */
    public function getHttpAcceptLanguage(bool $clean = true): string
    {
        return $this->_getHttpCleanValue('HTTP_ACCEPT_LANGUAGE', $clean);
    }

    /**
     * @param bool $clean clean non UTF-8 characters
     */
    public function getHttpAcceptCharset(bool $clean = true): string
    {
        return $this->_getHttpCleanValue('HTTP_ACCEPT_CHARSET', $clean);
    }

    /**
     * @param bool $clean clean non UTF-8 characters
     */
    public function getHttpReferer(bool $clean = true): string
    {
        return $this->_getHttpCleanValue('HTTP_REFERER', $clean);
    }

    /**
     * Returns the REQUEST_URI taking into account
     * platform differences between Apache and IIS
     *
     * @param bool $clean clean non UTF-8 characters
     */
    public function getRequestUri(bool $clean = false): ?string
    {
        $uri = $this->_getRequest()->getRequestUri();
        if ($clean) {
            $uri = (string) Mage::helper('core/string')->cleanString($uri);
        }
        return $uri;
    }

    /**
     * Validate IP address
     */
    public function validateIpAddr(string $address): int|false
    {
        return preg_match('#^(1?\d{1,2}|2([0-4]\d|5[0-5]))(\.(1?\d{1,2}|2([0-4]\d|5[0-5]))){3}$#', $address);
    }
}
