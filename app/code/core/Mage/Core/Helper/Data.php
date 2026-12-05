<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2016-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class Mage_Core_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_DEFAULT_COUNTRY              = 'general/country/default';
    public const string XML_PATH_PROTECTED_FILE_EXTENSIONS    = 'general/file/protected_extensions';
    public const string XML_PATH_ENCRYPTION_MODEL             = 'global/helpers/core/encryption_model';
    public const string XML_PATH_DEV_ALLOW_IPS                = 'dev/restrict/allow_ips';
    public const string XML_PATH_CACHE_BETA_TYPES             = 'global/cache/betatypes';
    public const string XML_PATH_MIME_TYPES                   = 'global/mime/types';

    /**
     * Extensions that stay protected when a saved general/file/protected_extensions value leaves them out.
     */
    public const array PROTECTED_FILE_EXTENSIONS_MINIMUM = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
        'pl', 'py', 'cgi', 'sh', 'asp', 'aspx', 'jsp', 'htaccess', 'shtml',
    ];

    #[\Deprecated(message: 'only ipRateLimiter() uses it', since: '26.9')]
    public const int RATE_LIMIT_TIMEFRAME                  = 30;

    public const string CHARS_LOWERS                          = 'abcdefghijklmnopqrstuvwxyz';
    public const string CHARS_UPPERS                          = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    public const string CHARS_DIGITS                          = '0123456789';
    public const string CHARS_SPECIALS                        = '!$*+-.=?@^_|~';
    public const string CHARS_PASSWORD_LOWERS                 = 'abcdefghjkmnpqrstuvwxyz';
    public const string CHARS_PASSWORD_UPPERS                 = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    public const string CHARS_PASSWORD_DIGITS                 = '23456789';
    public const string CHARS_PASSWORD_SPECIALS               = '!$*-.=?@_';

    /**
     * Config paths to merchant country code and merchant VAT number
     */
    public const string XML_PATH_MERCHANT_COUNTRY_CODE = 'general/store_information/merchant_country';
    public const string XML_PATH_MERCHANT_VAT_NUMBER = 'general/store_information/merchant_vat_number';
    public const string XML_PATH_EU_COUNTRIES_LIST = 'general/country/eu_countries';

    /**
     * Const for correct dividing decimal values
     */
    public const int DIVIDE_EPSILON = 10000;

    #[\Override]
    protected $_moduleName = 'Mage_Core';

    /**
     * @var Mage_Core_Model_Encryption
     */
    protected $_encryptor = null;

    /** @var list<string> */
    protected array $_allowedFormats = [
        Mage_Core_Model_Locale::FORMAT_TYPE_FULL,
        Mage_Core_Model_Locale::FORMAT_TYPE_LONG,
        Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM,
        Mage_Core_Model_Locale::FORMAT_TYPE_SHORT,
    ];

    /**
     * @return Mage_Core_Model_Encryption
     */
    public function getEncryptor()
    {
        if ($this->_encryptor === null) {
            $encryptionModel = (string) Mage::getConfig()->getNode(self::XML_PATH_ENCRYPTION_MODEL);
            if ($encryptionModel) {
                $this->_encryptor = new $encryptionModel();
            } else {
                $this->_encryptor = Mage::getModel('core/encryption');
            }

            $this->_encryptor->setHelper($this);
        }
        return $this->_encryptor;
    }

    /**
     * Convert and format price value for current application store
     *
     * @param   float $value
     * @param   bool $format
     * @param   bool $includeContainer
     * @return  mixed
     */
    public static function currency($value, $format = true, $includeContainer = true)
    {
        return self::currencyByStore($value, null, $format, $includeContainer);
    }

    /**
     * Convert and format price value for specified store
     *
     * @param   float $value
     * @param   int|Mage_Core_Model_Store $store
     * @param   bool $format
     * @param   bool $includeContainer
     * @return  mixed
     */
    public static function currencyByStore($value, $store = null, $format = true, $includeContainer = true)
    {
        try {
            if (!($store instanceof Mage_Core_Model_Store)) {
                $store = Mage::app()->getStore($store);
            }

            $value = $store->convertPrice($value, $format, $includeContainer);
        } catch (Exception $e) {
            $value = $e->getMessage();
        }

        return $value;
    }

    /**
     * Format and convert currency using current store option
     *
     * @param   float $value
     * @param   bool $includeContainer
     * @return  string
     */
    public function formatCurrency($value, $includeContainer = true)
    {
        return self::currency($value, true, $includeContainer);
    }

    /**
     * Formats price
     *
     * @param float $price
     * @param bool $includeContainer
     * @return string
     */
    public function formatPrice($price, $includeContainer = true)
    {
        return Mage::app()->getStore()->formatPrice($price, $includeContainer);
    }

    /**
     * Render a byte count in the largest unit that keeps it readable, e.g. "1.5 KB".
     * Binary units (1 KB = 1024 B), since every caller measures storage or memory.
     */
    public function formatFileSize(int $bytes, int $precision = 2): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / 1024 ** $unit, $unit === 0 ? 0 : $precision) . ' ' . $units[$unit];
    }

    /**
     * Format date for display using the store's locale and timezone.
     *
     * Produces locale-aware output (e.g. "April 16, 2026" in en_US, "16 avril 2026" in fr_FR).
     * For machine-readable formats, use DateTime::format() directly instead.
     *
     * @param   string|int|DateTimeInterface|null   $date If empty, return current datetime.
     * @param   string                      $format   See Mage_Core_Model_Locale::FORMAT_TYPE_* constants
     * @param   bool                        $withTime Whether to include time
     * @return  string
     */
    public function formatDate($date = null, $format = Mage_Core_Model_Locale::FORMAT_TYPE_SHORT, $withTime = false)
    {
        return $this->formatTimezoneDate($date, $format, $withTime);
    }

    /**
     * Format date for display using the store's locale and timezone.
     *
     * Produces locale-aware output (e.g. "April 16, 2026" in en_US, "16 avril 2026" in fr_FR).
     * For machine-readable formats, use DateTime::format() directly instead.
     *
     * @param   string|int|DateTimeInterface|null   $date The date to format. Can be:
     *                                            - null: Uses current time
     *                                            - int: Unix timestamp (assumes UTC)
     *                                            - string: Date string (e.g., "2025-08-01 09:24:18")
     *                                            - DateTimeInterface: Existing DateTime/DateTimeImmutable object
     * @param   string                      $format Display format constant:
     *                                            - FORMAT_TYPE_SHORT: Brief format (e.g., "8/1/25")
     *                                            - FORMAT_TYPE_MEDIUM: Standard format (e.g., "Aug 1, 2025")
     *                                            - FORMAT_TYPE_LONG: Detailed format (e.g., "August 1, 2025")
     *                                            - FORMAT_TYPE_FULL: Complete format (e.g., "Thursday, August 1, 2025")
     * @param   bool                        $withTime Whether to include time in the output
     *                                            - true: "Aug 1, 2025, 10:24:18 AM"
     *                                            - false: "Aug 1, 2025"
     * @param   bool                        $useTimezone Whether to convert the date to store timezone
     *                                            - true: Converts from UTC to store timezone before formatting
     *                                            - false: Formats the date in its current timezone (typically UTC)
     * @return  string                      Formatted date string according to locale settings
     */
    public function formatTimezoneDate(
        string|int|DateTimeInterface|null $date = null,
        string $format = Mage_Core_Model_Locale::FORMAT_TYPE_SHORT,
        bool $withTime = false,
        bool $useTimezone = true,
    ): string {
        if (!in_array($format, $this->_allowedFormats, true)) {
            return is_string($date) ? $date : '';
        }

        $locale = Mage::app()->getLocale();
        if (empty($date)) {
            $date = $useTimezone
                ? $locale->utcToStore(null, time())
                : new DateTime('@' . time());
        } elseif (is_int($date)) {
            $date = $useTimezone
                ? $locale->utcToStore(null, $date)
                : new DateTime('@' . $date);
        } elseif (!$date instanceof DateTimeInterface) {
            if (($time = strtotime($date)) !== false) {
                $date = $useTimezone
                    ? $locale->utcToStore(null, $time)
                    : new DateTime('@' . $time);
            } else {
                return '';
            }
        }

        $dateStyle = match ($format) {
            Mage_Core_Model_Locale::FORMAT_TYPE_SHORT => IntlDateFormatter::SHORT,
            Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM => IntlDateFormatter::MEDIUM,
            Mage_Core_Model_Locale::FORMAT_TYPE_LONG => IntlDateFormatter::LONG,
            Mage_Core_Model_Locale::FORMAT_TYPE_FULL => IntlDateFormatter::FULL,
            default => IntlDateFormatter::SHORT,
        };
        $timeStyle = $withTime ? $dateStyle : IntlDateFormatter::NONE;

        $formatter = new IntlDateFormatter(
            $locale->getLocaleCode(),
            $dateStyle,
            $timeStyle,
            $date->getTimezone(),
        );

        return $formatter->format($date);
    }

    /**
     * Format time using current locale options
     *
     * @param   string|DateTimeInterface|null $time
     * @param   string                        $format
     * @param   bool                          $showDate
     * @return  string
     */
    public function formatTime($time = null, $format = Mage_Core_Model_Locale::FORMAT_TYPE_SHORT, $showDate = false)
    {
        if (!in_array($format, $this->_allowedFormats, true)) {
            return $time;
        }

        $locale = Mage::app()->getLocale();
        if (is_null($time)) {
            $date = $locale->utcToStore(null, time());
        } elseif ($time instanceof DateTimeInterface) {
            $date = $time;
        } else {
            $date = $locale->utcToStore(null, strtotime($time));
        }

        // Use IntlDateFormatter to format with locale-specific patterns
        $dateStyle = $showDate ? match ($format) {
            Mage_Core_Model_Locale::FORMAT_TYPE_SHORT => IntlDateFormatter::SHORT,
            Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM => IntlDateFormatter::MEDIUM,
            Mage_Core_Model_Locale::FORMAT_TYPE_LONG => IntlDateFormatter::LONG,
            Mage_Core_Model_Locale::FORMAT_TYPE_FULL => IntlDateFormatter::FULL,
            default => IntlDateFormatter::SHORT,
        } : IntlDateFormatter::NONE;
        $timeStyle = match ($format) {
            Mage_Core_Model_Locale::FORMAT_TYPE_SHORT => IntlDateFormatter::SHORT,
            Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM => IntlDateFormatter::MEDIUM,
            Mage_Core_Model_Locale::FORMAT_TYPE_LONG => IntlDateFormatter::LONG,
            Mage_Core_Model_Locale::FORMAT_TYPE_FULL => IntlDateFormatter::FULL,
            default => IntlDateFormatter::SHORT,
        };

        $formatter = new IntlDateFormatter(
            $locale->getLocaleCode(),
            $dateStyle,
            $timeStyle,
            $date->getTimezone(),
        );

        return $formatter->format($date);
    }

    /**
     * Encrypt data using application key
     */
    public function encrypt(string $data): string
    {
        if (!Mage::isInstalled()) {
            return $data;
        }
        return $this->getEncryptor()->encrypt($data);
    }

    /**
     * Decrypt data using application key
     *
     * Return an empty string while a template filter evaluates an expression. A template has no
     * use for a secret, and an admin role that can edit a template cannot always see the secrets.
     */
    public function decrypt(?string $data): string
    {
        if (\Maho\Filter\Template::isProcessingVariable()) {
            return '';
        }
        if (!Mage::isInstalled()) {
            return $data;
        }
        return $this->getEncryptor()->decrypt($data);
    }

    /**
     * Idempotent encryption: decrypts first to get plaintext, then encrypts.
     * Safe to call on both plaintext and already-encrypted values.
     */
    public function encryptIdempotent(string $data): string
    {
        $decrypted = $this->tryDecrypt($data);
        $plaintext = $decrypted ?? $data;
        return $this->encrypt($plaintext);
    }

    /**
     * Attempt to decrypt data, returning null on failure instead of logging exceptions.
     * Useful when the value may or may not be encrypted.
     * Return an empty string while a template filter evaluates an expression, as decrypt() does.
     */
    public function tryDecrypt(?string $data): ?string
    {
        if (\Maho\Filter\Template::isProcessingVariable()) {
            return '';
        }
        if ($data === null || $data === '' || !Mage::isInstalled()) {
            return null;
        }

        $minBase64Len = (int) ceil((SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) * 4 / 3);
        if (strlen($data) < $minBase64Len || !preg_match('#^[A-Za-z0-9+/=]+$#', $data)) {
            return null;
        }

        $result = $this->getEncryptor()->decrypt($data);
        return ($result !== '') ? $result : null;
    }

    /**
     * True when the configured encryptor predates libsodium, i.e. the store still
     * runs on mahocommerce/module-mcrypt-compat. That module replaces this class'
     * encryptor wholesale, so key format is Blowfish's business, not sodium's.
     */
    public function isLegacyEncryptor(): bool
    {
        return !method_exists($this->getEncryptor(), 'validateKeyAsHex');
    }

    public function validateKey(#[\SensitiveParameter] string $key): bool
    {
        try {
            return $this->getEncryptor()->validateKey($key) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    public function validateKeyAsHex(#[\SensitiveParameter] string $key): bool
    {
        return !$this->isLegacyEncryptor() && $this->getEncryptor()->validateKeyAsHex($key);
    }

    /**
     * @param int $len
     * @param string|null $chars
     * @return string
     */
    public function getRandomString($len, $chars = null)
    {
        $chars ??= self::CHARS_LOWERS . self::CHARS_UPPERS . self::CHARS_DIGITS;
        $str = '';
        for ($i = 0, $lc = strlen($chars) - 1; $i < $len; $i++) {
            $str .= $chars[random_int(0, $lc)];
        }
        return $str;
    }

    /**
     * Generate salted hash from password
     *
     * @param string $password
     * @param string|int|bool $salt
     * @return string
     */
    public function getHash(#[\SensitiveParameter] $password, $salt = false)
    {
        return $this->getEncryptor()->getHash($password, $salt);
    }

    /**
     * Generate a password hash in the current hash version, for admin users, customers and API keys
     */
    public function getHashPassword(#[\SensitiveParameter] string $password): string
    {
        return $this->getEncryptor()->getHashPassword($password);
    }

    /**
     * Whether a stored credential should be re-hashed on next login: a legacy digest,
     * or a bcrypt hash that no longer matches the current default algorithm and cost.
     *
     * Deliberately takes no password: only the shape of the stored hash matters, and running
     * password_verify() again would repeat the bcrypt cost already paid to authenticate.
     * Also deliberately not the encryptor's business: that class is replaceable
     * (XML_PATH_ENCRYPTION_MODEL, mahocommerce/module-mcrypt-compat), this runs inside
     * every successful login, and every encryptor mints bcrypt for HASH_VERSION_LATEST.
     */
    public function hashNeedsUpgrade(#[\SensitiveParameter] string $hash): bool
    {
        $algo = password_get_info($hash)['algo'];
        if ($algo === null) {
            return true;
        }
        // bcrypt is the format Maho mints, so track it against the current default;
        // other password_hash() formats (argon2) are imported credentials, leave them alone
        return $algo === PASSWORD_BCRYPT && password_needs_rehash($hash, PASSWORD_DEFAULT);
    }

    /**
     * @param string $password
     * @param string $hash
     * @return bool
     * @throws Exception
     */
    public function validateHash(#[\SensitiveParameter] $password, $hash)
    {
        return $this->getEncryptor()->validateHash($password, $hash);
    }

    /**
     * Get the hash version used for newly generated hashes.
     *
     * @return int
     */
    public function getVersionHash(Mage_Core_Model_Encryption $encryptionModel)
    {
        return $encryptionModel::HASH_VERSION_LATEST;
    }

    /**
     * Retrieve store identifier
     *
     * @param   bool|int|Mage_Core_Model_Store|null|string $store
     * @return  int
     */
    public function getStoreId($store = null)
    {
        return Mage::app()->getStore($store)->getId();
    }

    /**
     * @param string $string
     * @param bool $german
     * @return false|string
     */
    public function removeAccents($string, $german = false)
    {
        static $replacements;
        $setKey = (int) $german;

        if (empty($replacements[$setKey])) {
            $subst = [
                // single ISO-8859-1 letters
                192 => 'A', 193 => 'A', 194 => 'A', 195 => 'A', 196 => 'A', 197 => 'A', 199 => 'C',
                208 => 'D', 200 => 'E', 201 => 'E', 202 => 'E', 203 => 'E', 204 => 'I', 205 => 'I',
                206 => 'I', 207 => 'I', 209 => 'N', 210 => 'O', 211 => 'O', 212 => 'O', 213 => 'O',
                214 => 'O', 216 => 'O', 138 => 'S', 217 => 'U', 218 => 'U', 219 => 'U', 220 => 'U',
                221 => 'Y', 142 => 'Z', 224 => 'a', 225 => 'a', 226 => 'a', 227 => 'a', 228 => 'a',
                229 => 'a', 231 => 'c', 232 => 'e', 233 => 'e', 234 => 'e', 235 => 'e', 236 => 'i',
                237 => 'i', 238 => 'i', 239 => 'i', 241 => 'n', 240 => 'o', 242 => 'o', 243 => 'o',
                244 => 'o', 245 => 'o', 246 => 'o', 248 => 'o', 154 => 's', 249 => 'u', 250 => 'u',
                251 => 'u', 252 => 'u', 253 => 'y', 255 => 'y', 158 => 'z',
                // HTML entities
                258 => 'A', 260 => 'A', 262 => 'C', 268 => 'C', 270 => 'D', 272 => 'D', 280 => 'E',
                282 => 'E', 286 => 'G', 304 => 'I', 313 => 'L', 317 => 'L', 321 => 'L', 323 => 'N',
                327 => 'N', 336 => 'O', 340 => 'R', 344 => 'R', 346 => 'S', 350 => 'S', 354 => 'T',
                356 => 'T', 366 => 'U', 368 => 'U', 377 => 'Z', 379 => 'Z', 259 => 'a', 261 => 'a',
                263 => 'c', 269 => 'c', 271 => 'd', 273 => 'd', 281 => 'e', 283 => 'e', 287 => 'g',
                305 => 'i', 322 => 'l', 314 => 'l', 318 => 'l', 324 => 'n', 328 => 'n', 337 => 'o',
                341 => 'r', 345 => 'r', 347 => 's', 351 => 's', 357 => 't', 355 => 't', 367 => 'u',
                369 => 'u', 378 => 'z', 380 => 'z',
                // ligatures
                198 => 'Ae', 230 => 'ae', 140 => 'Oe', 156 => 'oe', 223 => 'ss',
            ];

            if ($german) {
                // umlauts
                $subst = [
                    196 => 'Ae', 228 => 'ae', 214 => 'Oe', 246 => 'oe', 220 => 'Ue', 252 => 'ue',
                ] + $subst;
            }

            $replacements[$setKey] = [];
            foreach ($subst as $k => $v) {
                $replacements[$setKey][$k < 256 ? chr($k) : '&#' . $k . ';'] = $v;
            }
        }

        // convert string from default database format (UTF-8)
        // to encoding which replacement arrays made with (ISO-8859-1)
        if ($s = @iconv('UTF-8', 'ISO-8859-1', $string)) {
            $string = $s;
        }

        // Replace
        $string = strtr($string, $replacements[$setKey]);

        return $string;
    }

    /**
     * @param null|string|bool|int|Mage_Core_Model_Store $storeId
     * @return bool
     */
    public function isDevAllowed($storeId = null)
    {
        $allow = true;

        $allowedIps = Mage::getStoreConfig(self::XML_PATH_DEV_ALLOW_IPS, $storeId);
        $remoteAddr = Mage::helper('core/http')->getRemoteAddr();
        if (!empty($allowedIps) && !empty($remoteAddr)) {
            $allowedIps = preg_split('#\s*,\s*#', $allowedIps, -1, PREG_SPLIT_NO_EMPTY);
            if (!in_array($remoteAddr, $allowedIps)
                && !in_array(Mage::helper('core/http')->getHttpHost(), $allowedIps)
            ) {
                $allow = false;
            }
        }

        return $allow;
    }

    /**
     * Get information about available cache types
     *
     * @return array<string, string> the label of each cache type, by code
     */
    public function getCacheTypes()
    {
        $types = [];
        $config = Mage::getConfig()->getNode(Mage_Core_Model_Cache::XML_PATH_TYPES);
        foreach ($config->children() as $type => $node) {
            $types[$type] = (string) $node->label;
        }
        return $types;
    }

    /**
     * Get information about available cache beta types
     *
     * @return array<string, string> the label of each cache type, by code
     */
    public function getCacheBetaTypes()
    {
        $types = [];
        $config = Mage::getConfig()->getNode(self::XML_PATH_CACHE_BETA_TYPES);
        if ($config) {
            foreach ($config->children() as $type => $node) {
                $types[$type] = (string) $node->label;
            }
        }
        return $types;
    }

    /**
     * Copy each field of $fieldset that has an $aspect node from $source to $target.
     * The $aspect node gives the name of the field in $target. The value '*' keeps the name of the field.
     * Return false when $source is null, such as the shipping address of a virtual order.
     *
     * @param string $fieldset
     * @param string $aspect
     * @param string $root
     * @return bool
     */
    public function copyFieldset($fieldset, $aspect, ?\Maho\DataObject $source, \Maho\DataObject $target, $root = 'global')
    {
        if ($source === null) {
            return false;
        }
        $fields = Mage::getConfig()->getFieldset($fieldset, $root);
        if (!$fields) {
            return false;
        }

        $result = false;
        foreach ($fields as $code => $node) {
            if (empty($node->$aspect)) {
                continue;
            }

            $value = $source->getDataUsingMethod($code);

            $targetCode = (string) $node->$aspect;
            $targetCode = $targetCode == '*' ? $code : $targetCode;

            $target->setDataUsingMethod($targetCode, $value);

            $result = true;
        }

        $eventName = sprintf('core_copy_fieldset_%s_%s', $fieldset, $aspect);
        Mage::dispatchEvent($eventName, [
            'target' => $target,
            'source' => $source,
            'root'   => $root,
        ]);

        return $result;
    }

    /**
     * Transform an assoc array to SimpleXMLElement object
     * Array has some limitations. Appropriate exceptions will be thrown
     *
     * @param array<string, mixed> $array
     * @param string $rootName
     * @return SimpleXMLElement
     * @throws Exception
     */
    public function assocToXml(array $array, $rootName = '_')
    {
        if (empty($rootName) || is_numeric($rootName)) {
            throw new Exception('Root element must not be empty or numeric');
        }

        $xmlstr = <<<XML
<?xml version='1.0' encoding='UTF-8' standalone='yes'?>
<$rootName></$rootName>
XML;
        $xml = new SimpleXMLElement($xmlstr);
        foreach (array_keys($array) as $key) {
            if (is_numeric($key)) {
                throw new Exception('Array root keys must not be numeric.');
            }
        }
        return self::_assocToXml($array, $rootName, $xml);
    }

    /**
     * Function, that actually recursively transforms array to xml
     *
     * @param array<array-key, mixed> $array
     * @param string $rootName
     * @return SimpleXMLElement
     * @throws Exception
     */
    private function _assocToXml(array $array, $rootName, SimpleXMLElement &$xml)
    {
        $hasNumericKey = false;
        $hasStringKey  = false;
        foreach ($array as $key => $value) {
            if (!is_array($value)) {
                if (is_string($key)) {
                    if ($key === $rootName) {
                        throw new Exception('Associative key must not be the same as its parent associative key.');
                    }
                    $hasStringKey = true;
                    $xml->$key = $value;
                } elseif (is_int($key)) {
                    $hasNumericKey = true;
                    $xml->{$rootName}[$key] = $value;
                }
            } else {
                self::_assocToXml($value, $key, $xml->$key);
            }
        }
        if ($hasNumericKey && $hasStringKey) {
            throw new Exception('Associative and numeric keys must not be mixed at one level.');
        }
        return $xml;
    }

    /**
     * Transform SimpleXMLElement to associative array
     * SimpleXMLElement must be conform structure, generated by assocToXml()
     *
     * @return array<string, string|list<string>|array<string, mixed>>
     */
    public function xmlToAssoc(SimpleXMLElement $xml)
    {
        $array = [];
        foreach ($xml as $key => $value) {
            if (isset($value->$key)) {
                $i = 0;
                foreach ($value->$key as $v) {
                    $array[$key][$i++] = (string) $v;
                }
            } else {
                // try to transform it into string value, trimming spaces between elements
                $array[$key] = trim((string) $value);
                if (empty($array[$key]) && !empty($value)) {
                    $array[$key] = self::xmlToAssoc($value);
                } else { // untrim strings values
                    $array[$key] = (string) $value;
                }
            }
        }
        return $array;
    }

    /**
     * Encode the mixed $valueToEncode into the JSON format
     *
     * @param mixed $valueToEncode
     * @return string
     * @throws JsonException
     */
    public function jsonEncode($valueToEncode)
    {
        return json_encode($valueToEncode, JSON_THROW_ON_ERROR);
    }

    /**
     * Decodes the given $encodedValue string which is
     * encoded in the JSON format
     *
     * switch added to prevent exceptions in json_decode
     *
     * @param string $encodedValue
     * @param bool $associative When true, JSON objects will be returned as associative arrays
     * @return mixed
     * @throws JsonException
     */
    public function jsonDecode($encodedValue, $associative = true)
    {
        $encodedValue = match ($encodedValue) {
            null => 'null',
            true => 'true',
            false => 'false',
            '' => '""',
            default => $encodedValue,
        };

        return json_decode($encodedValue, $associative, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Generate a hash from unique ID
     * @param string $prefix
     * @return string
     */
    public function uniqHash($prefix = '')
    {
        return $prefix . bin2hex(random_bytes(16));
    }

    /**
     * Return default country code
     *
     * @param Mage_Core_Model_Store|string|int $store
     * @return string
     */
    public function getDefaultCountry($store = null)
    {
        return Mage::getStoreConfig(self::XML_PATH_DEFAULT_COUNTRY, $store);
    }

    /**
     * Return the protected file extensions in lower case, with PROTECTED_FILE_EXTENSIONS_MINIMUM always included.
     *
     * The configured value is a list of nodes, or a comma-separated string when a store saved its own value.
     *
     * @return list<string>
     */
    public function getProtectedFileExtensions(Mage_Core_Model_Store|string|int|null $store = null): array
    {
        $configured = Mage::getStoreConfig(self::XML_PATH_PROTECTED_FILE_EXTENSIONS, $store);
        $configured = is_array($configured) ? $configured : explode(',', (string) $configured);

        $extensions = [];
        foreach ($configured as $extension) {
            if (is_scalar($extension)) {
                $extensions[] = strtolower(trim((string) $extension));
            }
        }

        return array_values(array_unique(array_filter(
            array_merge(self::PROTECTED_FILE_EXTENSIONS_MINIMUM, $extensions),
            fn(string $extension): bool => $extension !== '',
        )));
    }

    /**
     * Retrieve merchant country code
     *
     * @param Mage_Core_Model_Store|string|int|null $store
     * @return string
     */
    public function getMerchantCountryCode($store = null)
    {
        return (string) Mage::getStoreConfig(self::XML_PATH_MERCHANT_COUNTRY_CODE, $store);
    }

    /**
     * Retrieve merchant VAT number
     *
     * @param Mage_Core_Model_Store|string|int|null $store
     * @return string
     */
    public function getMerchantVatNumber($store = null)
    {
        return (string) Mage::getStoreConfig(self::XML_PATH_MERCHANT_VAT_NUMBER, $store);
    }

    /**
     * Check whether specified country is in EU countries list
     *
     * @param string $countryCode
     * @param null|int $storeId
     * @return bool
     */
    public function isCountryInEU($countryCode, $storeId = null)
    {
        $euCountries = explode(',', Mage::getStoreConfig(self::XML_PATH_EU_COUNTRIES_LIST, $storeId));
        return in_array($countryCode, $euCountries);
    }

    /**
     * Returns the floating point remainder (modulo) of the division of the arguments
     *
     * @param float|int $dividend
     * @param float|int $divisor
     * @return float|int
     */
    public function getExactDivision($dividend, $divisor)
    {
        $epsilon = $divisor / self::DIVIDE_EPSILON;

        $remainder = fmod($dividend, $divisor);
        if (abs($remainder - $divisor) < $epsilon || abs($remainder) < $epsilon) {
            $remainder = 0;
        }

        return $remainder;
    }

    /**
     * Escaping CSV-data
     *
     * Security enhancement for CSV data processing by Excel-like applications.
     * @see https://bugzilla.mozilla.org/show_bug.cgi?id=1054702
     *
     * @template TKey of array-key
     * @param array<TKey, string|int|float|null> $data
     * @return array<TKey, string|int|float|null>
     */
    public function getEscapedCSVData(array $data)
    {
        if (Mage::getStoreConfigFlag(Mage_ImportExport_Model_Export_Adapter_Csv::CONFIG_ESCAPING_FLAG)) {
            foreach ($data as $key => $value) {
                $value = (string) $value;

                $firstLetter = substr($value, 0, 1);
                if ($firstLetter && in_array($firstLetter, ['=', '+', '-', '@'])) {
                    $data[$key] = ' ' . $value;
                }
            }
        }
        return $data;
    }

    /**
     * UnEscapes CSV data
     *
     * @param mixed $data
     * @return mixed array
     */
    public function unEscapeCSVData($data)
    {
        if (is_array($data) && Mage::getStoreConfigFlag(Mage_ImportExport_Model_Export_Adapter_Csv::CONFIG_ESCAPING_FLAG)) {
            foreach ($data as $key => $value) {
                $value = (string) $value;

                if (preg_match("/^ [=\-+@]/", $value)) {
                    $data[$key] = ltrim($value);
                }
            }
        }
        return $data;
    }

    #[\Deprecated(message: 'since 25.5.0')]
    public function isFormKeyEnabled(): bool
    {
        return true;
    }

    /**
     * Rate limiter scoped to the request client. Core resolves the identity (IP/session) from
     * $scope, so callers never read the remote address or session id themselves. $namespace
     * separates one feature's budget from another's. A non-positive $maxAttempts disables it.
     */
    public function rateLimiter(
        string $namespace,
        int $maxAttempts,
        int $windowSeconds,
        \Maho\Security\RateLimitScope $scope = \Maho\Security\RateLimitScope::Client,
    ): \Maho\Security\RateLimiter {
        $identity = $this->resolveRateLimitIdentity($scope);
        return new \Maho\Security\RateLimiter("{$namespace}:{$identity}", $maxAttempts, $windowSeconds);
    }

    /**
     * Collapse the aliases of one inbox, so that a limit for each recipient does not miss subaddresses
     * (local+tag@) or the dot variants of Gmail. Use the result as the value of rateLimiterBy().
     */
    public function normalizeEmail(#[\SensitiveParameter]
        string $email): string
    {
        $email = strtolower(trim($email));
        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            return $email;
        }

        $local = substr($email, 0, $atPos);
        $domain = substr($email, $atPos + 1);

        $plusPos = strpos($local, '+');
        if ($plusPos !== false) {
            $local = substr($local, 0, $plusPos);
        }
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
        }

        return $local . '@' . $domain;
    }

    /**
     * Rate limiter keyed by a caller-owned domain value (email, store id, order reference) rather
     * than by request identity. The caller passes a value it already holds; nothing is read from
     * the request. A non-positive $maxAttempts disables it.
     */
    public function rateLimiterBy(
        string $namespace,
        string $value,
        int $maxAttempts,
        int $windowSeconds,
    ): \Maho\Security\RateLimiter {
        return new \Maho\Security\RateLimiter("{$namespace}:{$value}", $maxAttempts, $windowSeconds);
    }

    /**
     * Read every MIME type of one or more file extensions. A browser can send any of them for
     * the same file, so an accept attribute and an upload validator need them all. The first
     * entry is the most common one, so use it where only one value is allowed.
     *
     * A type that global/mime/types declares is added to the built-in list, and it comes first.
     *
     * @param list<string>|string $extensions An array, or one string that holds a comma separated list
     * @return list<string>
     */
    public function getMimeTypes(array|string $extensions): array
    {
        if (is_string($extensions)) {
            $extensions = explode(',', $extensions);
        }

        $mimeTypes = [];
        foreach ($extensions as $extension) {
            $extension = strtolower(trim($extension));

            if ($configured = $this->getConfiguredMimeType($extension)) {
                $mimeTypes[] = $configured;
            }
            array_push($mimeTypes, ...MimeTypes::getDefault()->getMimeTypes($extension));
        }

        return array_values(array_unique($mimeTypes));
    }

    /**
     * Read the MIME type that global/mime/types declares for one extension.
     * Answer null when the node declares none.
     *
     * A merchant declares a type there for a format that the built-in map does not hold, or
     * holds less exactly. Content sniffing reads a container format as zip, so a declared
     * type is the more exact answer and a caller can prefer it.
     */
    public function getConfiguredMimeType(string $extension): ?string
    {
        return $this->getConfiguredMimeTypes()[strtolower(trim($extension))] ?? null;
    }

    /**
     * Read global/mime/types. An XML node name cannot start with a digit, so each node name
     * is the letter x and then the extension: <xheic>image/heic</xheic> declares heic.
     * The node holds a handful of entries at most, so this reads it on each call.
     *
     * @return array<string, string> extension => MIME type
     */
    private function getConfiguredMimeTypes(): array
    {
        // getNode() answers false when the node is absent, so do not use the null-safe operator.
        $node = Mage::getConfig()->getNode(self::XML_PATH_MIME_TYPES);

        $configured = [];
        foreach ($node ? $node->children() : [] as $name => $mimeType) {
            $configured[strtolower(substr((string) $name, 1))] = (string) $mimeType;
        }

        return $configured;
    }


    /**
     * IP limiter fixed at one request per RATE_LIMIT_TIMEFRAME seconds. Returns null when the
     * client IP is unknown; callers treat null as "not limited". The store-config keys that
     * governed it (system/rate_limit/active and /timeframe) are gone, so the values are fixed.
     */
    #[\Deprecated(message: 'use rateLimiter() with a per-endpoint system/rate_limit/<key> budget', since: '26.9')]
    public function ipRateLimiter(): ?\Maho\Security\RateLimiter
    {
        $ip = Mage::helper('core/http')->getRemoteAddr();
        if (!$ip) {
            return null;
        }
        return new \Maho\Security\RateLimiter("ip:{$ip}", 1, self::RATE_LIMIT_TIMEFRAME);
    }

    protected function resolveRateLimitIdentity(\Maho\Security\RateLimitScope $scope): string
    {
        return match ($scope) {
            \Maho\Security\RateLimitScope::Ip => (string) Mage::helper('core/http')->getRemoteAddr(),
            \Maho\Security\RateLimitScope::Session => (string) Mage::getSingleton('core/session')->getSessionId(),
            \Maho\Security\RateLimitScope::Client => (string) (Mage::helper('core/http')->getRemoteAddr()
                ?: Mage::getSingleton('core/session')->getSessionId()),
        };
    }

    /**
     * Per-install hidden trap field name for honeypot anti-spam.
     *
     * Derived deterministically from the encryption key, so the same
     * install always returns the same name (frontend can cache it),
     * and different installs return different names (so a bot that
     * scrapes one Maho install can't blanket-target all of them).
     *
     * Defeats random spambot armies. For targeted attackers (who can
     * scrape the rendered form), pair with captcha, that's what the
     * `api_captcha_config` / `api_verify_captcha` events are for.
     */
    public function getHoneypotFieldName(): string
    {
        return '_h_' . substr(hash('sha256', Mage::getEncryptionKeyAsHex() . 'honeypot'), 0, 8);
    }

    /**
     * Honeypot check: returns true when the request body contains a
     * non-empty value in the install-specific trap field returned by
     * `getHoneypotFieldName()`.
     *
     * The enable/disable toggle is the caller's concern: gate this call
     * behind your own module setting. Works for any request shape that
     * exposes form data as an array, so it's usable from web controllers
     * (`$request->getPost()`) and API processors (decoded JSON body) alike.
     *
     * @param array<array-key, mixed> $body
     */
    public function isHoneypotTriggered(array $body): bool
    {
        $field = $this->getHoneypotFieldName();
        $value = $body[$field] ?? null;
        if (is_array($value)) {
            return $value !== [];
        }
        return trim((string) $value) !== '';
    }

    /**
     * Ask the CAPTCHA module of the store to check the token in $fields. $fields is what the client sent: the form
     * POST or the body of the API request. A service calls this for every transport, and the CAPTCHA module finds
     * its own field. Without a CAPTCHA module, each request passes.
     *
     * @param array<array-key, mixed> $fields
     * @return string|null the error message, or null when the CAPTCHA module accepts the request
     */
    public function getCaptchaError(array $fields): ?string
    {
        $result = new \Maho\DataObject(['verified' => true, 'error' => '']);
        Mage::dispatchEvent('api_verify_captcha', ['result' => $result, 'data' => $fields]);

        return $result->getVerified() ? null : ((string) $result->getError() ?: $this->__('Incorrect CAPTCHA.'));
    }

    /**
     * @param array<array-key, mixed> $fields see getCaptchaError()
     * @throws Mage_Core_Exception_Input with an error on captcha_token when the CAPTCHA module refuses the token
     */
    public function assertCaptcha(array $fields): void
    {
        $error = $this->getCaptchaError($fields);
        if ($error !== null) {
            throw new Mage_Core_Exception_Input()->addError('captcha_token', $error);
        }
    }

    /**
     * Visually-hidden honeypot trap field markup, ready to echo inside a `<form>`.
     *
     * Renders the install-specific field from `getHoneypotFieldName()` so every
     * caller emits an identical, correctly-named trap. The enable/disable toggle
     * stays the caller's concern: gate this behind your own module setting.
     */
    public function getHoneypotFieldHtml(): string
    {
        $field = $this->getHoneypotFieldName();
        $label = $this->escapeHtml($this->__('Leave this field empty'));
        return '<div aria-hidden="true" style="position:absolute;left:-9999px;height:0;overflow:hidden;">'
            . '<label for="' . $field . '">' . $label . '</label>'
            . '<input name="' . $field . '" id="' . $field . '" value="" type="text" tabindex="-1" autocomplete="off">'
            . '</div>';
    }

    /**
     * Filter value using specified filter type
     */
    public function filter(mixed $value, string $filter, mixed ...$args): mixed
    {
        return match ($filter) {
            'email' => $this->filterEmail($value),
            'url' => $this->filterUrl($value),
            'int' => $this->filterInt($value),
            'float' => $this->filterFloat($value),
            'alnum' => $this->filterAlnum($value, $args[0] ?? false),
            'alpha' => $this->filterAlpha($value),
            'digits' => $this->filterDigits($value),
            'striptags' => $this->filterStripTags($value, $args[0] ?? null),
            default => $value,
        };
    }

    /**
     * Sanitize email address by removing invalid characters
     */
    public function filterEmail(mixed $value): string
    {
        return filter_var($value, FILTER_SANITIZE_EMAIL) ?: '';
    }

    /**
     * Sanitize URL by removing invalid characters
     */
    public function filterUrl(mixed $value): string
    {
        return filter_var($value, FILTER_SANITIZE_URL) ?: '';
    }

    /**
     * Extract integer from value, removing all non-digit characters except +/-
     */
    public function filterInt(mixed $value): int
    {
        return (int) filter_var($value, FILTER_SANITIZE_NUMBER_INT);
    }

    /**
     * Extract float from value, keeping digits, +/-, and decimal point
     */
    public function filterFloat(mixed $value): float
    {
        return (float) filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    }

    /**
     * Keep only alphanumeric characters (a-z, A-Z, 0-9)
     */
    public function filterAlnum(mixed $value, bool $allowWhitespace = false): string
    {
        $pattern = $allowWhitespace ? '/[^a-zA-Z0-9\s]/' : '/[^a-zA-Z0-9]/';
        return preg_replace($pattern, '', (string) $value);
    }

    /**
     * Keep only alphabetic characters (a-z, A-Z)
     */
    public function filterAlpha(mixed $value): string
    {
        return preg_replace('/[^a-zA-Z]/', '', (string) $value);
    }

    /**
     * Keep only digits (0-9)
     */
    public function filterDigits(mixed $value): string
    {
        return preg_replace('/[^0-9]/', '', (string) $value);
    }

    /**
     * Remove HTML and PHP tags, optionally allowing specific tags
     *
     * @param list<string>|string|null $allowedTags
     */
    public function filterStripTags(mixed $value, array|string|null $allowedTags = null): string
    {
        return strip_tags((string) $value, $allowedTags);
    }

    /**
     * Convert each date of $fields in $data from the short date format of the locale to the
     * internal format. An empty value stays as it is.
     *
     * @template T of array
     * @param T $data
     * @param array<array-key, string> $fields
     * @return T
     */
    public function filterDates(array $data, array $fields): array
    {
        $filter = new \Maho\Data\Form\Filter\Date(Mage::app()->getLocale()->getDateFormat(Mage_Core_Model_Locale::FORMAT_TYPE_SHORT));
        foreach ($fields as $field) {
            if (!empty($field) && isset($data[$field]) && $data[$field] !== '') {
                $data[$field] = $filter->inputFilter($data[$field]);
            }
        }
        return $data;
    }


    /**
     * Check if value is a valid IP address (IPv4 or IPv6)
     */
    public function isValidIp(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    public function getMailerDsn(): string
    {
        $coreHelper = Mage::helper('core');
        $emailTransport = Mage::getStoreConfig('system/smtp/enabled');
        $user = urlencode($coreHelper->decrypt(Mage::getStoreConfig('system/smtp/username')));
        $pass = urlencode($coreHelper->decrypt(Mage::getStoreConfig('system/smtp/password')));
        $host = Mage::getStoreConfig('system/smtp/host');
        $port = Mage::getStoreConfig('system/smtp/port');
        $region = Mage::getStoreConfig('system/smtp/region');

        $dsn = match ($emailTransport) {
            'smtp' => "$emailTransport://$user:$pass@$host:$port",
            'ses+smtp' => "$emailTransport://$user:$pass@default",
            'ses+https' => "$emailTransport://$user:$pass@default",
            'ses+api' => "$emailTransport://$user:$pass@default",
            'azure+api' => "$emailTransport://$user:$pass@default",
            'brevo+smtp' => "$emailTransport://$user:$pass@default",
            'brevo+api' => "$emailTransport://$pass@default",
            'infobip+smtp' => "$emailTransport://$pass@$host",
            'infobip+api' => "$emailTransport://$pass@default",
            'mailgun+smtp' => "$emailTransport://$user:$pass@default",
            'mailgun+https' => "$emailTransport://$pass:$host@default",
            'mailgun+api' => "$emailTransport://$pass:$host@default",
            'mailjet+smtp' => "$emailTransport://$user:$pass@default",
            'mailjet+api' => "$emailTransport://$user:$pass@default",
            'mailomat+smtp' => "$emailTransport://$user:$pass@default",
            'mailomat+api' => "$emailTransport://$pass@default",
            'mailpace+api' => "$emailTransport://$pass@default",
            'mailersend+smtp' => "$emailTransport://$user:$pass@default",
            'mailersend+api' => "$emailTransport://$pass@default",
            'mailtrap+smtp' => "$emailTransport://$pass@default",
            'mailtrap+api' => "$emailTransport://$pass@default",
            'mandrill+smtp' => "$emailTransport://$user:$pass@default",
            'mandrill+https' => "$emailTransport://$pass@default",
            'mandrill+api' => "$emailTransport://$pass@default",
            'postal+api' => "$emailTransport://$pass@$host",
            'postmark+smtp' => "$emailTransport://$pass@default",
            'postmark+api' => "$emailTransport://$pass@default",
            'resend+smtp' => "$emailTransport://resend:$pass@default",
            'resend+api' => "$emailTransport://$pass@default",
            'scaleway+smtp' => "$emailTransport://$user:$pass@default",
            'scaleway+api' => "$emailTransport://$user:$pass@default",
            'sendgrid+smtp' => "$emailTransport://$pass@default",
            'sendgrid+api' => "$emailTransport://$pass@default",
            'sweego+smtp' => "$emailTransport://$user:$pass@$host:$port",
            'sweego+api' => "$emailTransport://$pass@default",
            'sendmail' => 'native://default',
            default => '',
        };

        if ($region) {
            $dsn .= "?region=$region";
        }

        return $dsn;
    }

    public function getMailTransport(): ?TransportInterface
    {
        $dsn = $this->getMailerDsn();
        if (!$dsn) {
            return null;
        }

        $transport = Transport::fromDsn($dsn);

        if (Mage::getStoreConfigFlag('system/smtp/log_enabled')) {
            $transport = new Mage_Core_Model_Email_LoggingTransport($transport);
        }

        return $transport;
    }

    /**
     * Symfony validator instance
     */
    private static ?ValidatorInterface $symfonyValidator = null;

    /**
     * Get Symfony validator instance
     */
    private function getSymfonyValidator(): ValidatorInterface
    {
        self::$symfonyValidator ??= Validation::createValidator();
        return self::$symfonyValidator;
    }

    /**
     * Check if email address is valid using Symfony Email constraint
     */
    public function isValidEmail(#[\SensitiveParameter] mixed $value): bool
    {
        $violations = $this->getSymfonyValidator()->validate((string) $value, new Assert\Email());
        return count($violations) === 0;
    }

    /**
     * Check if value is not blank using Symfony NotBlank constraint
     */
    public function isValidNotBlank(mixed $value): bool
    {
        $violations = $this->getSymfonyValidator()->validate($value, new Assert\NotBlank());
        return count($violations) === 0;
    }

    /**
     * Check if string matches regex pattern using Symfony Regex constraint
     */
    public function isValidRegex(string $value, string $pattern): bool
    {
        $violations = $this->getSymfonyValidator()->validate($value, new Assert\Regex(pattern: $pattern));
        return count($violations) === 0;
    }

    /**
     * Check if string length is valid using Symfony Length constraint
     */
    public function isValidLength(string $value, ?int $min = null, ?int $max = null): bool
    {
        $violations = $this->getSymfonyValidator()->validate($value, new Assert\Length(min: $min, max: $max));
        return count($violations) === 0;
    }

    /**
     * Check if numeric value is in valid range using Symfony Range constraint
     */
    public function isValidRange(mixed $value, int|float|null $min = null, int|float|null $max = null): bool
    {
        $violations = $this->getSymfonyValidator()->validate($value, new Assert\Range(min: $min, max: $max));
        return count($violations) === 0;
    }

    /**
     * Check if URL format is valid using Symfony Url constraint
     */
    public function isValidUrl(mixed $value): bool
    {
        $violations = $this->getSymfonyValidator()->validate((string) $value, new Assert\Url(requireTld: false));
        return count($violations) === 0;
    }


    /**
     * Check if date format is valid using Symfony Date constraint
     */
    public function isValidDate(string $date): bool
    {
        $violations = $this->getSymfonyValidator()->validate($date, new Assert\Date());
        return count($violations) === 0;
    }

    /**
     * Check if datetime format is valid using Symfony DateTime constraint
     */
    public function isValidDateTime(string $datetime): bool
    {
        $violations = $this->getSymfonyValidator()->validate($datetime, new Assert\DateTime());
        return count($violations) === 0;
    }

    /**
     * Generic validation method that returns boolean result using Symfony constraints
     */
    public function isValid(mixed $value, mixed $constraint): bool
    {
        $violations = $this->getSymfonyValidator()->validate($value, $constraint);
        return count($violations) === 0;
    }

    /**
     * Return a "⚠️ Install <package>" hint when the given Composer package
     * isn't installed, or '' when it is. Used by system-config sources that
     * surface optional dependencies inline (SMTP transports, AI providers).
     *
     * @param string $package one package, or a comma-separated list when a feature
     *                        needs several. Only the missing ones are named.
     * @param string $separator string inserted before the warning - " " for
     *                          dropdown labels, "<br>" for heading rows.
     */
    public function packageInstallWarning(string $package, string $separator = ' '): string
    {
        $missing = array_filter(
            array_map(trim(...), explode(',', $package)),
            static fn(string $name): bool => $name !== '' && !\Composer\InstalledVersions::isInstalled($name),
        );
        if ($missing === []) {
            return '';
        }
        // Result lands in raw admin <option> labels and config UI strings;
        // escape so a community provider supplying an arbitrary package
        // name can't inject HTML.
        return $separator . '⚠️ Install ' . htmlspecialchars(implode(' ', $missing), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Get SVG icon content
     *
     * @param string $name Icon name (e.g., 'circle-x', 'plus', etc.)
     * @param string $variant Icon variant: 'outline' or 'filled'
     * @param string $role ARIA role, see https://developer.mozilla.org/en-US/docs/Web/Accessibility/ARIA/Reference/Roles
     * @return string SVG icon HTML or empty string if not found
     */
    public function getIconSvg(string $name, string $variant = 'outline', string $role = 'none'): string
    {
        $name = basename(strtolower($name));
        if (!preg_match('/^[a-z0-9-]+$/', $name)) {
            return '';
        }
        $variant = in_array($variant, ['outline', 'filled']) ? $variant : 'outline';

        $cache = Mage::app()->getCache();
        $cacheId = "MAHO_ICON_{$variant}_{$name}";
        $useCache = Mage::app()->useCache('icons');

        if ($useCache && $cachedIcon = $cache->load($cacheId)) {
            $cachedIcon = str_replace('<svg ', '<svg role="' . $role . '" ', $cachedIcon);
            return $cachedIcon;
        }

        $packageName = 'mahocommerce/icons';
        try {
            $installPath = \Composer\InstalledVersions::getInstallPath($packageName);
        } catch (OutOfBoundsException) {
            return '';
        }
        if ($installPath === null) {
            return '';
        }

        // A caller can ask for an icon that may not exist, such as the brand of a browser, and fall back on ''.
        $iconSvg = @file_get_contents("$installPath/icons/$variant/$name.svg", false);
        if ($iconSvg === false) {
            return '';
        }

        if ($useCache) {
            $cache->save($iconSvg, $cacheId, ['ICONS']);
        }

        $iconSvg = str_replace('<svg ', '<svg role="' . $role . '" ', $iconSvg);
        return $iconSvg;
    }

    /**
     * Config paths whose values are stored encrypted.
     *
     * @return string[]
     */
    public function getEncryptedConfigPaths(): array
    {
        return Mage::getSingleton('adminhtml/config')->getEncryptedNodeEntriesPaths();
    }

    /**
     * Re-encrypt columns in a table using batched queries to avoid memory exhaustion.
     *
     * @param string[] $columns
     */
    public function recryptTable(
        string $table,
        string $primaryKey,
        array $columns,
        callable $encryptCallback,
        callable $decryptCallback,
        int $batchSize = 1000,
        ?\Symfony\Component\Console\Output\OutputInterface $output = null,
    ): bool {
        $readConnection = Mage::getSingleton('core/resource')->getConnection('core_read');
        $writeConnection = Mage::getSingleton('core/resource')->getConnection('core_write');
        $lastId = 0;

        $tableColumns = array_keys($readConnection->describeTable($table));
        foreach (array_diff($columns, $tableColumns) as $column) {
            $message = "recryptTable: column '$column' not found in table '$table', skipping";
            Mage::log($message, Mage::LOG_WARNING);
            $output?->writeln("<comment>WARNING: $message</comment>");
        }
        $columns = array_values(array_intersect($columns, $tableColumns));
        if (empty($columns)) {
            return false;
        }

        $quotedPk = $readConnection->quoteIdentifier($primaryKey);

        while (true) {
            $select = $readConnection->select()
                ->from($table, array_merge([$primaryKey], $columns))
                ->where("$quotedPk > ?", $lastId)
                ->order("$quotedPk ASC")
                ->limit($batchSize);

            $conditions = [];
            foreach ($columns as $column) {
                $conditions[] = $readConnection->quoteIdentifier($column) . ' IS NOT NULL AND '
                    . $readConnection->quoteIdentifier($column) . " != ''";
            }
            $select->where(implode(' OR ', $conditions));

            $rows = $readConnection->fetchAll($select);
            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                $updateData = [];
                foreach ($columns as $column) {
                    if ($row[$column] !== null && $row[$column] !== '') {
                        $decrypted = $decryptCallback($row[$column]);
                        if ($decrypted !== '') {
                            $updateData[$column] = $encryptCallback($decrypted);
                        }
                    }
                }
                if (!empty($updateData)) {
                    $writeConnection->update(
                        $table,
                        $updateData,
                        ["$quotedPk = ?" => $row[$primaryKey]],
                    );
                }
                $lastId = $row[$primaryKey];
            }

            unset($rows);
        }

        return true;
    }

    /**
     * Validate that all encrypted values in a table can be decrypted successfully.
     * Returns an array of failures (empty array = all good).
     *
     * @param string[] $columns
     * @return array<int, array{table: string, primary_key: mixed, column: string}>
     */
    public function validateDecryptTable(
        string $table,
        string $primaryKey,
        array $columns,
        callable $decryptCallback,
        int $batchSize = 1000,
    ): array {
        $readConnection = Mage::getSingleton('core/resource')->getConnection('core_read');
        $lastId = 0;
        $failures = [];

        $tableColumns = array_keys($readConnection->describeTable($table));
        $columns = array_values(array_intersect($columns, $tableColumns));
        if (empty($columns)) {
            return [];
        }

        $quotedPk = $readConnection->quoteIdentifier($primaryKey);

        while (true) {
            $select = $readConnection->select()
                ->from($table, array_merge([$primaryKey], $columns))
                ->where("$quotedPk > ?", $lastId)
                ->order("$quotedPk ASC")
                ->limit($batchSize);

            $conditions = [];
            foreach ($columns as $column) {
                $conditions[] = $readConnection->quoteIdentifier($column) . ' IS NOT NULL AND '
                    . $readConnection->quoteIdentifier($column) . " != ''";
            }
            $select->where(implode(' OR ', $conditions));

            $rows = $readConnection->fetchAll($select);
            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                foreach ($columns as $column) {
                    if ($row[$column] !== null && $row[$column] !== '') {
                        $decrypted = $decryptCallback($row[$column]);
                        if ($decrypted === '') {
                            $failures[] = [
                                'table' => $table,
                                'primary_key' => $row[$primaryKey],
                                'column' => $column,
                            ];
                        }
                    }
                }
                $lastId = $row[$primaryKey];
            }

            unset($rows);
        }

        return $failures;
    }
}
