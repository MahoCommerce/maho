<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

class Mage_Core_Helper_Http extends Mage_Core_Helper_Abstract
{
    public const XML_NODE_REMOTE_ADDR_HEADERS  = 'global/remote_addr_headers';

    #[\Override]
    protected $_moduleName = 'Mage_Core';

    /**
     * Remote address cache
     * @var string|null
     */
    protected $_remoteAddr;

    /**
     * Validate and retrieve user and password from HTTP
<<<<<<< HEAD
     * @param array|null $headers
     * @return array
=======
     * @param array<string, mixed>|null $headers the server variables to read, $_SERVER when null
     * @return array{string, string}
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))
     */
    public function authValidate($headers = null)
    {
<<<<<<< HEAD
        if (!is_null($headers)) {
            $_SERVER = $headers;
        }
=======
        $server = $headers ?? $_SERVER;
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))

        if (isset($server['PHP_AUTH_USER'], $server['PHP_AUTH_PW'])) {
            $credentials = [(string) $server['PHP_AUTH_USER'], (string) $server['PHP_AUTH_PW']];
        } else {
            // IIS Note:: For HTTP Authentication to work with IIS,
            // the PHP directive cgi.rfc2616_headers must be set to 0 (the default value).
<<<<<<< HEAD
            $auth = $_SERVER['HTTP_AUTHORIZATION'];
            [$user, $pass] = explode(':', base64_decode(substr($auth, strpos($auth, ' ') + 1)));
        } elseif (!empty($_SERVER['Authorization'])) {
            $auth = $_SERVER['Authorization'];
            [$user, $pass] = explode(':', base64_decode(substr($auth, strpos($auth, ' ') + 1)));
=======
            $credentials = $this->parseBasicAuthorization($this->getAuthorizationHeader($server));
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))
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
     * @return array
     */
    public function getRemoteAddrHeaders()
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
    public function getRemoteAddr($ipToLong = false)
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
    public function getServerAddr($ipToLong = false)
    {
        $address = $this->_getRequest()->getServer('SERVER_ADDR');
        if (!$address) {
            return false;
        }
        return $ipToLong ? inet_pton($address) : $address;
    }

    /**
     * Retrieve HTTP "clean" value
     *
     * @param string $var
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    protected function _getHttpCleanValue($var, $clean = true)
    {
        $value = $this->_getRequest()->getServer($var, '');
        if ($clean) {
            $value = Mage::helper('core/string')->cleanString($value);
        }

        return $value;
    }

    /**
     * Retrieve HTTP HOST
     *
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    public function getHttpHost($clean = true)
    {
        return $this->_getHttpCleanValue('HTTP_HOST', $clean);
    }

    /**
     * Retrieve HTTP USER AGENT
     *
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    public function getHttpUserAgent($clean = true)
    {
        return $this->_getHttpCleanValue('HTTP_USER_AGENT', $clean);
    }

    /**
     * Retrieve HTTP ACCEPT LANGUAGE
     *
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    public function getHttpAcceptLanguage($clean = true)
    {
        return $this->_getHttpCleanValue('HTTP_ACCEPT_LANGUAGE', $clean);
    }

    /**
     * Retrieve HTTP ACCEPT CHARSET
     *
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    public function getHttpAcceptCharset($clean = true)
    {
        return $this->_getHttpCleanValue('HTTP_ACCEPT_CHARSET', $clean);
    }

    /**
     * Retrieve HTTP REFERER
     *
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    public function getHttpReferer($clean = true)
    {
        return $this->_getHttpCleanValue('HTTP_REFERER', $clean);
    }

    /**
     * Returns the REQUEST_URI taking into account
     * platform differences between Apache and IIS
     *
     * @param bool $clean clean non UTF-8 characters
     * @return string
     */
    public function getRequestUri($clean = false)
    {
        $uri = $this->_getRequest()->getRequestUri();
        if ($clean) {
            $uri = Mage::helper('core/string')->cleanString($uri);
        }
        return $uri;
    }

    /**
     * Validate IP address
     *
     * @param string $address
     * @return bool
     */
    public function validateIpAddr($address)
    {
        return preg_match('#^(1?\d{1,2}|2([0-4]\d|5[0-5]))(\.(1?\d{1,2}|2([0-4]\d|5[0-5]))){3}$#', $address);
    }
}
