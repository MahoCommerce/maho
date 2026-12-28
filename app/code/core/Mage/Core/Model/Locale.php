<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * The names of the days of the week in the locale, in three widths. The key is the English day name in lowercase,
 * such as monday. A value is false when the formatter fails.
 * @phpstan-type DayNames array{format: array{wide: array<string, string|false>, abbreviated: array<string, string|false>, narrow: array<string, string|false>}}
 * The names of the months in the locale, in three widths. The key is the month number from 1 to 12. A value is
 * false when the formatter fails.
 * @phpstan-type MonthNames array{format: array{wide: array<int, string|false>, abbreviated: array<int, string|false>, narrow: array<int, string|false>}}
 * The ICU date or time pattern of the locale for each format length. A value is false when the formatter fails.
 * @phpstan-type FormatPatterns array{full: string|false, long: string|false, medium: string|false, short: string|false}
 */
class Mage_Core_Model_Locale extends \Maho\DataObject
{
    public const string DEFAULT_LOCALE    = 'en_US';
    public const string DEFAULT_TIMEZONE  = 'UTC';
    public const string DEFAULT_CURRENCY  = 'USD';

    /**
     * Date format constants
     */
    public const string DATETIME_FORMAT = 'Y-m-d H:i:s';
    public const string DATE_FORMAT = 'Y-m-d';
    public const string HTML5_DATETIME_FORMAT = 'Y-m-d\TH:i';

    /**
     * Weight unit constants
     */
    public const string WEIGHT_KILOGRAM = 'kg';
    public const string WEIGHT_POUND = 'lb';
    public const string WEIGHT_OUNCE = 'oz';
    public const string WEIGHT_GRAM = 'g';
    public const string WEIGHT_TON = 't';

    /** Merchant-facing weight unit spellings, mapped to the WEIGHT_* aliases the converters expect. */
    protected const array WEIGHT_UNIT_ALIASES = [
        'lbs' => self::WEIGHT_POUND,
        'lb' => self::WEIGHT_POUND,
        'kgs' => self::WEIGHT_KILOGRAM,
        'kg' => self::WEIGHT_KILOGRAM,
        'g' => self::WEIGHT_GRAM,
        'oz' => self::WEIGHT_OUNCE,
        't' => self::WEIGHT_TON,
    ];

    /**
     * Length unit constants
     */
    public const string LENGTH_METER = 'm';
    public const string LENGTH_CENTIMETER = 'cm';
    public const string LENGTH_MILLIMETER = 'mm';
    public const string LENGTH_INCH = 'in';
    public const string LENGTH_FOOT = 'ft';
    public const string LENGTH_YARD = 'yd';
    public const string LENGTH_MILE = 'mi';
    public const string LENGTH_KILOMETER = 'km';

    /**
     * XML path constants
     */
    public const string XML_PATH_DEFAULT_LOCALE   = 'general/locale/code';
    public const string XML_PATH_DEFAULT_TIMEZONE = 'general/locale/timezone';
    public const string XML_PATH_WEIGHT_UNIT      = 'general/locale/weight_unit';
    public const string XML_PATH_ALLOW_CODES      = 'global/locale/allow/codes';
    public const string XML_PATH_ALLOW_CURRENCIES = 'global/locale/allow/currencies';
    public const string XML_PATH_ALLOW_CURRENCIES_INSTALLED = 'system/currency/installed';
    public const string XML_PATH_FALLBACK         = 'global/locale/fallback';

    /**
     * Date and time format codes
     */
    public const string FORMAT_TYPE_FULL  = 'full';
    public const string FORMAT_TYPE_LONG  = 'long';
    public const string FORMAT_TYPE_MEDIUM = 'medium';
    public const string FORMAT_TYPE_SHORT = 'short';

    /**
     * Default locale code
     */
    protected ?string $_defaultLocale = null;

    protected ?string $_localeCode = null;

    /**
     * Emulated locales stack, false for an emulate() that changed nothing
     *
     * @var list<string|false>
     */
    protected array $_emulatedLocales = [];

    /**
     * The translator state before each emulate(), null for an emulate() that changed nothing
     *
     * @var list<Mage_Core_Model_Translate_State|null>
     */
    private array $emulatedTranslatorStates = [];

    /** @var array<string, array<string, NumberFormatter>> the currency formatters, by locale code and currency code */
    protected static array $_currencyCache = [];
    /** @var NumberFormatter[] */
    protected static array $_numberFormatterCache = [];

    /**
     * Set default locale code
     */
    public function setDefaultLocale(string $locale): self
    {
        $this->_defaultLocale = $locale;
        return $this;
    }

    /**
     * REtrieve default locale code
     */
    public function getDefaultLocale(): string
    {
        if (!$this->_defaultLocale) {
            $locale = Mage::getStoreConfig(self::XML_PATH_DEFAULT_LOCALE);
            if (!$locale) {
                $locale = self::DEFAULT_LOCALE;
            }
            $this->_defaultLocale = $locale;
        }
        return $this->_defaultLocale;
    }

    public function setLocale(?string $locale = null): self
    {
        if ($locale !== null) {
            $this->_localeCode = $locale;
        } else {
            $this->_localeCode = $this->getDefaultLocale();
        }
        Mage::dispatchEvent('core_locale_set_locale', ['locale' => $this]);
        return $this;
    }

    /**
     * Retrieve timezone code
     */
    public function getTimezone(): string
    {
        return self::DEFAULT_TIMEZONE;
    }

    /**
     * Retrieve currency code
     */
    public function getCurrency(): string
    {
        return self::DEFAULT_CURRENCY;
    }

    /**
     * Retrieve locale object (compatibility method - returns locale code instead)
     */
    public function getLocale(): string
    {
        return $this->getLocaleCode();
    }

    public function getLocaleCode(): string
    {
        if ($this->_localeCode === null) {
            $this->setLocale();
        }
        return $this->_localeCode;
    }

    /**
     * Return the locale that gives the translations that $localeCode does not have, or null when there is none.
     * The language pack of $localeCode declares it in its app/etc/modules/*.xml file.
     */
    public function getFallbackLocale(string $localeCode): ?string
    {
        $node = $localeCode === '' ? false : Mage::getConfig()->getNode(self::XML_PATH_FALLBACK . '/' . $localeCode);
        return $node ? (string) $node : null;
    }

    /**
     * Specify current locale code
     */
    public function setLocaleCode(string $code): self
    {
        $this->_localeCode = $code;
        return $this;
    }

    /**
     * Get options array for locale dropdown in current locale
     *
     * @return list<array{value: string, label: string}>
     */
    public function getOptionLocales(): array
    {
        return $this->_getOptionLocales();
    }

    /**
     * Get translated to original locale options array for locale dropdown
     *
     * @return list<array{value: string, label: string}>
     */
    public function getTranslatedOptionLocales(): array
    {
        return $this->_getOptionLocales(true);
    }

    /**
     * Get options array for locale dropdown
     *
     * @param bool $translatedName translation flag
     * @return list<array{value: string, label: string}>
     */
    protected function _getOptionLocales(bool $translatedName = false): array
    {
        $options = [];
        $locales = ResourceBundle::getLocales('');

        // Get allowed locales
        $allowed = $this->getAllowLocales();

        // Map of locale aliases (if needed)
        $allowedAliases = [];
        foreach ($allowed as $code) {
            $canonicalized = Locale::canonicalize($code);
            if ($canonicalized !== $code) {
                $allowedAliases[$canonicalized] = $code;
            }
        }

        foreach ($locales as $code) {
            // Check if locale is allowed
            if (!in_array($code, $allowed)) {
                // Check if it's an alias
                if (isset($allowedAliases[$code])) {
                    $code = $allowedAliases[$code];
                } else {
                    continue;
                }
            }

            // Only process locales with country code
            if (!strstr($code, '_')) {
                continue;
            }

            $parsed = Locale::parseLocale($code);
            if (!isset($parsed['language']) || !isset($parsed['region'])) {
                continue;
            }

            // Get language and country names in English
            $languageNameEn = Locale::getDisplayLanguage($code, 'en');
            $countryNameEn = Locale::getDisplayRegion($code, 'en');

            if ($translatedName) {
                // Get translated names
                $languageNameTranslated = Locale::getDisplayLanguage($code, $code);
                $countryNameTranslated = Locale::getDisplayRegion($code, $code);
                $label = "$languageNameTranslated ($countryNameTranslated) / $languageNameEn ($countryNameEn)";
            } else {
                $label = "$languageNameEn ($countryNameEn)";
            }

            $options[] = [
                'value' => $code,
                'label' => $label,
            ];
        }

        return $this->_sortOptionArray($options);
    }

    /**
     * Retrieve timezone option list
     *
     * @return list<array{value: string, label: string}>
     */
    public function getOptionTimezones(): array
    {
        $options = [];
        $timezones = DateTimeZone::listIdentifiers();

        foreach ($timezones as $timezone) {
            $options[] = [
                'label' => $timezone,
                'value' => $timezone,
            ];
        }

        return $this->_sortOptionArray($options);
    }

    /**
     * Retrieve days of week option list. The value is the day number from 0 (Sunday) to 6, or the English
     * day name in lowercase when $preserveCodes is true.
     *
     * @return ($preserveCodes is true ? list<array{label: string|false, value: string}> : list<array{label: string|false, value: int}>)
     */
    public function getOptionWeekdays(bool $preserveCodes = false, bool $ucFirstCode = false): array
    {
        $options = [];
        $locale = $this->getLocaleCode();

        // Create a DateTime object for a known Sunday
        $date = new DateTime('2024-01-07'); // Sunday
        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            null,
            IntlDateFormatter::GREGORIAN,
            'EEEE', // Full weekday name
        );

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $dayName = $formatter->format($date);
            $dayCode = strtolower($date->format('l')); // English day name lowercase

            if ($preserveCodes) {
                $days[$dayCode] = $dayName;
            } else {
                $days[] = $dayName;
            }

            $date->modify('+1 day');
        }

        foreach ($days as $code => $name) {
            $options[] = [
                'label' => $name,
                'value' => $preserveCodes ? ($ucFirstCode ? ucfirst((string) $code) : $code) : $code,
            ];
        }

        return $options;
    }

    /**
     * Retrieve country option list
     *
     * @return list<array{value: string, label: string}>
     */
    public function getOptionCountries(): array
    {
        $options    = [];
        $countries  = $this->getCountryTranslationList();

        foreach ($countries as $code => $name) {
            $options[] = [
                'label' => $name,
                'value' => $code,
            ];
        }
        return $this->_sortOptionArray($options);
    }

    /**
     * Retrieve currency option list
     *
     * @return list<array{value: string, label: string}>
     */
    public function getOptionCurrencies(): array
    {
        $currencies = $this->_getCurrencyList();
        $options = [];
        $allowed = $this->getAllowCurrencies();

        foreach ($currencies as $code => $name) {
            if (!in_array($code, $allowed)) {
                continue;
            }

            $options[] = [
                'label' => $name,
                'value' => $code,
            ];
        }
        return $this->_sortOptionArray($options);
    }

    /**
     * Retrieve all currency option list
     *
     * @return list<array{value: string, label: string}>
     */
    public function getOptionAllCurrencies(): array
    {
        $currencies = $this->_getCurrencyList();
        $options = [];
        foreach ($currencies as $code => $name) {
            $options[] = [
                'label' => $name,
                'value' => $code,
            ];
        }
        return $this->_sortOptionArray($options);
    }

    /**
     * @return array<string, string> the currency names by currency code
     */
    protected function _getCurrencyList(): array
    {
        $locale = $this->getLocaleCode();
        $currencies = [];

        // For regional locales (e.g. en_GB), the ICU bundle only contains
        // locale-specific currency name overrides, not the full list.
        // Load from the root language bundle first, then merge overrides.
        $primaryLanguage = \Locale::getPrimaryLanguage($locale);
        $bundlesToLoad = ($primaryLanguage !== $locale)
            ? [$primaryLanguage, $locale]
            : [$locale];

        foreach ($bundlesToLoad as $bundleLocale) {
            $bundle = ResourceBundle::create($bundleLocale, 'ICUDATA-curr');
            if ($bundle === null) {
                continue;
            }
            $currencyData = $bundle->get('Currencies');
            if ($currencyData === null) {
                continue;
            }
            foreach ($currencyData as $code => $data) {
                if (strlen((string) $code) === 3 && ctype_alpha($code)) {
                    $displayName = $data->get(1);
                    $currencies[$code] = $displayName ?? $code;
                }
            }
        }

        return $currencies;
    }

    /**
     * @param list<array{value: string, label: string}> $option
     * @return list<array{value: string, label: string}>
     */
    protected function _sortOptionArray(array $option): array
    {
        $data = [];
        foreach ($option as $item) {
            $data[$item['value']] = $item['label'];
        }
        Mage::helper('core/string')->sortMultibyte($data, true);
        $option = [];
        foreach ($data as $key => $label) {
            $option[] = [
                'value' => (string) $key,
                'label' => $label,
            ];
        }
        return $option;
    }

    /**
     * Retrieve array of allowed locales
     *
     * @return list<string>
     */
    public function getAllowLocales(): array
    {
        return Mage::getSingleton('core/locale_config')->getAllowedLocales();
    }

    /**
     * Retrieve array of allowed currencies
     *
     * @return list<string>
     */
    public function getAllowCurrencies(): array
    {
        if (Mage::isInstalled()) {
            $data = Mage::app()->getStore()->getConfig(self::XML_PATH_ALLOW_CURRENCIES_INSTALLED);
            return explode(',', (string) $data);
        }
        return Mage::getSingleton('core/locale_config')->getAllowedCurrencies();
    }

    /**
     * Retrieve date format pattern for display purposes (ICU pattern)
     * Use this for frontend forms, user interfaces, display formatting
     */
    public function getDateFormat(?string $type = null): string
    {
        $dateStyle = match ($type) {
            self::FORMAT_TYPE_SHORT => IntlDateFormatter::SHORT,
            self::FORMAT_TYPE_MEDIUM => IntlDateFormatter::MEDIUM,
            self::FORMAT_TYPE_LONG => IntlDateFormatter::LONG,
            self::FORMAT_TYPE_FULL => IntlDateFormatter::FULL,
            default => IntlDateFormatter::SHORT,
        };

        $formatter = new IntlDateFormatter(
            $this->getLocaleCode(),
            $dateStyle,
            IntlDateFormatter::NONE,
        );

        return (string) $formatter->getPattern();
    }


    /**
     * Retrieve short date format with 4-digit year
     */
    public function getDateFormatWithLongYear(): string
    {
        // Always returns 4-digit year format (same as short format)
        return $this->getDateFormat(self::FORMAT_TYPE_SHORT);
    }


    /**
     * @param string|null $period Valid values: ["day", "month", "year"]
     */
    public function getDateFormatByPeriodType(?string $period = null): string
    {
        return match ($period) {
            'month' => 'yyyy-MM',
            'year' => 'yyyy',
            default => $this->getDateFormat(self::FORMAT_TYPE_MEDIUM),
        };
    }


    /**
     * Retrieve time format pattern for display purposes (ICU pattern)
     * Use this for frontend forms, user interfaces, display formatting
     */
    public function getTimeFormat(?string $type = null): string
    {
        $timeStyle = match ($type) {
            self::FORMAT_TYPE_SHORT => IntlDateFormatter::SHORT,
            self::FORMAT_TYPE_MEDIUM => IntlDateFormatter::MEDIUM,
            self::FORMAT_TYPE_LONG => IntlDateFormatter::LONG,
            self::FORMAT_TYPE_FULL => IntlDateFormatter::FULL,
            default => IntlDateFormatter::SHORT,
        };

        $formatter = new IntlDateFormatter(
            $this->getLocaleCode(),
            IntlDateFormatter::NONE,
            $timeStyle,
        );

        return (string) $formatter->getPattern();
    }


    /**
     * Retrieve ISO datetime format
     */
    public function getDateTimeFormat(string $type): string
    {
        return $this->getDateFormat($type) . ' ' . $this->getTimeFormat($type);
    }


    /**
     * @see utcToStore()
     * @see storeToUtc()
     */
    #[\Deprecated(message: 'since 26.5 Use utcToStore() or storeToUtc() instead')]
    public function date(string|int|DateTime|DateTimeImmutable|null $date = null, ?string $part = null, ?string $locale = null, bool $useTimezone = true): DateTime
    {
        if (!is_int($date) && empty($date)) {
            // $date may be false, but DateTime uses strict compare
            $date = null;
        }
        if ($date instanceof DateTimeInterface) {
            // If already a DateTime/DateTimeImmutable, convert to mutable DateTime
            $date = $date instanceof DateTime ? clone $date : DateTime::createFromInterface($date);
        } elseif ($part === null && is_numeric($date)) {
            $date = new DateTime('@' . $date);
            // DateTime created from timestamp always has +00:00 timezone, convert to UTC
            $date->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));
        } elseif ($part !== null) {
            $date = DateTime::createFromFormat($part, $date ?: 'now') ?: new DateTime($date ?: 'now');
        } else {
            $date = new DateTime($date ?: 'now');
        }
        if ($useTimezone) {
            if ($timezone = Mage::app()->getStore()->getConfig(self::XML_PATH_DEFAULT_TIMEZONE)) {
                $date->setTimezone(new DateTimeZone($timezone));
            }
        }

        return $date;
    }

    /**
     * Create mutable DateTime object for current locale
     * Alias for date() method with explicit name
     *
     * @see utcToStore()
     * @see storeToUtc()
     */
    #[\Deprecated(message: 'since 26.5 Use utcToStore() or storeToUtc() instead')]
    public function dateMutable(
        string|int|DateTime|null $date = null,
        ?string $part = null,
        ?string $locale = null,
        bool $useTimezone = true,
    ): DateTime {
        return $this->date($date, $part, $locale, $useTimezone);
    }

    /**
     * Create immutable DateTime object for current locale
     *
     * @see utcToStore()
     * @see storeToUtc()
     */
    #[\Deprecated(message: 'since 26.5 Use utcToStore() or storeToUtc() with DateTimeImmutable::createFromMutable() instead')]
    public function dateImmutable(
        string|int|DateTime|null $date = null,
        ?string $part = null,
        ?string $locale = null,
        bool $useTimezone = true,
    ): DateTimeImmutable {
        $dateTime = $this->date($date, $part, $locale, $useTimezone);
        return DateTimeImmutable::createFromMutable($dateTime);
    }

    /**
     * Create DateTime object with date converted to store timezone and store Locale
     *
     * @see utcToStore()
     *
     * @param   null|string|int|Mage_Core_Model_Store $store Information about store
     * @param   string|int|DateTime|DateTimeImmutable|null $date date in UTC
     * @param   bool $includeTime flag for including time to date
     * @param   string|null $format Format for date parsing/output:
     *                              - null: Use locale default format (returns DateTime)
     *                              - 'html5': Return HTML5 native input format (returns string):
     *                                * type="date": YYYY-MM-DD (e.g., "2024-12-25")
     *                                * type="datetime-local": YYYY-MM-DDTHH:mm (e.g., "2024-12-25T14:30")
     *                              - PHP format strings: 'Y-m-d H:i:s', etc. (returns DateTime)
     */
    #[\Deprecated(message: 'since 26.5 Use utcToStore() instead. Callers should format the result themselves.')]
    public function storeDate(Mage_Core_Model_Store|int|string|null $store = null, string|int|DateTime|DateTimeImmutable|null $date = null, bool $includeTime = false, ?string $format = null): DateTime|string|null
    {
        // Special handling for HTML5 format output when format is 'html5'
        if ($format === 'html5') {
            if (empty($date)) {
                return null;
            }

            try {
                $timezone = Mage::app()->getStore($store)->getConfig(self::XML_PATH_DEFAULT_TIMEZONE);
                $dateObj = $date instanceof DateTimeInterface ? DateTime::createFromInterface($date) : new DateTime($date);
                $dateObj->setTimezone(new DateTimeZone((string) $timezone));
                if (!$includeTime) {
                    $dateObj->setTime(0, 0, 0);
                }

                if ($includeTime) {
                    return $dateObj->format(self::HTML5_DATETIME_FORMAT);
                }
                return $dateObj->format(self::DATE_FORMAT);
            } catch (Exception) {
                return null;
            }
        }

        // Native DateTime handling
        $timezone = Mage::app()->getStore($store)->getConfig(self::XML_PATH_DEFAULT_TIMEZONE);
        if (empty($timezone)) {
            $timezone = self::DEFAULT_TIMEZONE;
        }

        if ($date instanceof DateTime) {
            // Date is already a DateTime object, use as-is
        } elseif ($date instanceof DateTimeImmutable) {
            // Convert DateTimeImmutable to DateTime
            $date = DateTime::createFromInterface($date);
        } elseif ($format && !is_numeric($date)) {
            $date = DateTime::createFromFormat($format, $date) ?: new DateTime($date ?: 'now');
        } elseif (is_numeric($date)) {
            $date = new DateTime('@' . $date);
            // DateTime created from timestamp always has +00:00 timezone, convert to UTC
            $date->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));
        } else {
            $date = new DateTime($date ?: 'now');
        }

        $date->setTimezone(new DateTimeZone($timezone));
        if (!$includeTime) {
            $date->setTime(0, 0, 0);
        }
        return $date;
    }

    /**
     * Create DateTime object with date converted from store's timezone
     * to UTC time zone. Date can be passed in format of store's locale
     * or in format which was passed as parameter.
     *
     * @see storeToUtc()
     *
     * @param Mage_Core_Model_Store|int|string|null $store Information about store
     * @param string|int|DateTime|DateTimeImmutable|null $date date in store's timezone
     * @param bool $includeTime flag for including time to date
     * @param null|string $format Format for date parsing/output:
     *                             - null: Use locale default format (returns DateTime)
     *                             - 'html5': Parse HTML5 native input format (returns string):
     *                               * Accepts: YYYY-MM-DD (from type="date") or YYYY-MM-DDTHH:mm (from type="datetime-local")
     *                               * Returns: YYYY-MM-DD HH:mm:ss (MySQL datetime format)
     *                             - PHP format strings: 'Y-m-d H:i:s', etc. (returns DateTime)
     */
    #[\Deprecated(message: 'since 26.5 Use storeToUtc() instead. Callers should format the result themselves.')]
    public function utcDate(Mage_Core_Model_Store|int|string|null $store, string|int|DateTime|DateTimeImmutable|null $date = null, bool $includeTime = false, ?string $format = null): DateTime|string|null
    {
        // Special handling for HTML5 native input formats
        if ($format === 'html5' && is_string($date)) {
            // Parse date in store timezone so midnight/time values are correct for the store
            $storeTimezone = Mage::app()->getStore($store)->getConfig(self::XML_PATH_DEFAULT_TIMEZONE);
            $storeTz = new DateTimeZone((string) $storeTimezone);

            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $date)) {
                // datetime-local format - validate the datetime
                $dateTime = DateTime::createFromFormat(self::HTML5_DATETIME_FORMAT, substr($date, 0, 16), $storeTz);
                if ($dateTime === false || $dateTime->format(self::HTML5_DATETIME_FORMAT) !== substr($date, 0, 16)) {
                    return null;
                }
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                // date format - validate the date
                $dateTime = DateTime::createFromFormat(self::DATE_FORMAT, $date, $storeTz);
                if ($dateTime === false || $dateTime->format(self::DATE_FORMAT) !== $date) {
                    return null;
                }
                if (!$includeTime) {
                    $dateTime->setTime(0, 0, 0);
                }
            } else {
                return null;
            }

            // Convert to UTC
            $dateTime->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));

            return $dateTime->format(self::DATETIME_FORMAT);
        }

        // Native DateTime handling
        $dateObj = $this->storeDate($store, $date, $includeTime, $format);
        $dateObj->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));
        return $dateObj;
    }

    /**
     * Current UTC datetime as a 'Y-m-d H:i:s' string, suitable for DB columns.
     *
     * The "Utc" suffix is intentional: the whole codebase stores timestamps in UTC, and the method
     * name makes that invariant visible at every call site — no need to check the docblock to know
     * which timezone the returned string is in. Uses gmdate() internally, so the result is UTC
     * regardless of PHP's default timezone.
     *
     * If you need "now" in the store's timezone (for computation or display), call
     * $locale->utcToStore() with no arguments — it returns a DateTime you can format however you want.
     * Do NOT format this method's return value as if it were store-local; it isn't.
     *
     * No companion nowInStoreTimezone() / nowStore() method exists, and that's deliberate:
     *   - A store-local datetime string in a DB column is ambiguous (same string, different instants
     *     across stores) and would violate the "DB is always UTC" invariant this API relies on.
     *   - For computation or display you want a DateTime object, not a string, so you can do
     *     arithmetic or pass it to a locale-aware formatter — utcToStore() already returns that.
     * A nowStore() string method would invite exactly the bug class the UTC-only DB convention is
     * meant to prevent, so the API forces you to reach for utcToStore() instead.
     */
    public static function nowUtc(): string
    {
        return gmdate(self::DATETIME_FORMAT);
    }

    /**
     * Current UTC date (no time) as a 'Y-m-d' string, suitable for date-only DB columns.
     *
     * Same rationale as nowUtc() — the "Utc" suffix encodes the timezone at the call site, and
     * the deliberate absence of a todayInStoreTimezone() / todayStore() counterpart prevents
     * store-local date strings from creeping into DB columns. For "today" in the store's timezone,
     * use $locale->utcToStore()->format('Y-m-d').
     */
    public static function todayUtc(): string
    {
        return gmdate(self::DATE_FORMAT);
    }

    /**
     * Normalize a stored weight unit ("lbs", "kgs") to its WEIGHT_* alias, or '' when unknown.
     * The store setting keeps the merchant spelling, converters need the alias.
     */
    public static function normalizeWeightUnit(?string $unit): string
    {
        return self::WEIGHT_UNIT_ALIASES[strtolower(trim((string) $unit))] ?? '';
    }

    /**
     * The weight unit a store declares, as a WEIGHT_* alias, or '' when unset or unknown.
     */
    public static function getStoreWeightUnit(Mage_Core_Model_Store|int|string|null $store = null): string
    {
        return self::normalizeWeightUnit((string) Mage::getStoreConfig(self::XML_PATH_WEIGHT_UNIT, $store));
    }

    /**
     * Get store timestamp
     *
     * Timestamp will be built with store timezone settings
     *
     * @see utcToStore()
     */
    #[\Deprecated(message: 'since 26.5 Use utcToStore($store) for store-local dates, or time() for real timestamps')]
    public function storeTimeStamp(Mage_Core_Model_Store|int|string|null $store = null): int
    {
        return $this->utcToStore($store)->getTimestamp();
    }

    /**
     * Convert a UTC date to the store's configured timezone.
     *
     * Always returns a DateTimeImmutable object with the store's timezone set.
     * Use PHP's DateTimeImmutable::format() for machine-readable output (e.g. $result->format('Y-m-d')).
     * For locale-aware display formatting, use Mage::helper('core')->formatDate() instead.
     *
     * Note: if $date is a DateTime/DateTimeImmutable, its existing timezone is preserved as the
     * source timezone (i.e. setTimezone converts from the object's current TZ, not necessarily UTC).
     * For correct results, pass DateTime objects that are already in UTC.
     *
     * @param Mage_Core_Model_Store|int|string|null $store Store (null = current store)
     * @param string|int|DateTime|DateTimeImmutable|null $date Date in UTC (null or 'now' = current time)
     */
    public function utcToStore(Mage_Core_Model_Store|int|string|null $store = null, string|int|DateTime|DateTimeImmutable|null $date = null): DateTimeImmutable
    {
        $timezone = Mage::app()->getStore($store)->getConfig(self::XML_PATH_DEFAULT_TIMEZONE) ?: self::DEFAULT_TIMEZONE;
        return $this->parseDate($date, new DateTimeZone(self::DEFAULT_TIMEZONE))
            ->setTimezone(new DateTimeZone($timezone));
    }

    /**
     * Convert a store-timezone date to UTC.
     *
     * Always returns a DateTimeImmutable object with UTC timezone set.
     * Use PHP's DateTimeImmutable::format() for machine-readable output (e.g. $result->format('Y-m-d H:i:s')).
     * For locale-aware display formatting, use Mage::helper('core')->formatDate() instead.
     *
     * Note: if $date is a DateTime/DateTimeImmutable, its existing timezone is preserved as the
     * source timezone (i.e. setTimezone converts from the object's current TZ, not necessarily the
     * store's timezone). For correct results, pass DateTime objects that are already in store TZ.
     *
     * @param Mage_Core_Model_Store|int|string|null $store Store (null = current store)
     * @param string|int|DateTime|DateTimeImmutable|null $date Date in store timezone (null or 'now' = current time)
     */
    public function storeToUtc(Mage_Core_Model_Store|int|string|null $store = null, string|int|DateTime|DateTimeImmutable|null $date = null): DateTimeImmutable
    {
        $timezone = Mage::app()->getStore($store)->getConfig(self::XML_PATH_DEFAULT_TIMEZONE) ?: self::DEFAULT_TIMEZONE;
        return $this->parseDate($date, new DateTimeZone($timezone))
            ->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));
    }

    /**
     * Format any date input to database format string.
     *
     * Does not perform timezone conversion. DateTime/DateTimeImmutable inputs are formatted
     * in their current timezone; string inputs are parsed as UTC; int inputs are formatted
     * as UTC via gmdate(). Callers should ensure the input is already in the desired timezone
     * (typically UTC for strings/ints, or the correct timezone for DateTime objects).
     *
     * @param int|string|DateTime|DateTimeImmutable|null $date Date input
     * @param bool $withTime Whether to include time component
     * @return string|null Formatted date string or null if input is empty
     */
    public function formatDateForDb(int|string|DateTime|DateTimeImmutable|null $date, bool $withTime = true): ?string
    {
        $format = $withTime ? self::DATETIME_FORMAT : self::DATE_FORMAT;

        if ($date instanceof DateTimeInterface) {
            return $date->format($format);
        }

        if (empty($date) && !is_numeric($date)) {
            return null;
        }

        if (!is_numeric($date)) {
            // Parse string dates explicitly as UTC to avoid server-timezone shifts
            // when PHP's default timezone is not UTC
            $dateTime = new DateTime($date, new DateTimeZone(self::DEFAULT_TIMEZONE));
            return $dateTime->format($format);
        }

        return gmdate($format, (int) $date);
    }

    /**
     * Return the UTC `Y-m-d H:i:s` string for $value, a bound of a date range.
     * A date with no time is the whole day, so an upper bound gets the time 23:59:59.
     */
    public function formatDateBoundaryForDb(string $value, bool $isUpperBound): string
    {
        $value = trim($value);
        if ($isUpperBound && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $value .= ' 23:59:59';
        }
        return (string) $this->formatDateForDb($value);
    }

    /**
     * Parse various date input types into a DateTimeImmutable in the given timezone.
     */
    private function parseDate(string|int|DateTime|DateTimeImmutable|null $date, DateTimeZone $timezone): DateTimeImmutable
    {
        if ($date instanceof DateTimeImmutable) {
            return $date;
        }

        if ($date instanceof DateTime) {
            return DateTimeImmutable::createFromMutable($date);
        }

        if (is_int($date) || (is_string($date) && is_numeric($date))) {
            return new DateTimeImmutable('@' . $date)->setTimezone($timezone);
        }

        return new DateTimeImmutable($date ?: 'now', $timezone);
    }

    /**
     * Create NumberFormatter object for current locale configured for currency
     */
    public function currency(string $currency): NumberFormatter
    {
        \Maho\Profiler::start('locale/currency');
        if (!isset(self::$_currencyCache[$this->getLocaleCode()][$currency])) {
            $formatter = new NumberFormatter($this->getLocaleCode(), NumberFormatter::CURRENCY);

            // Set the currency code on the formatter
            $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency);

            // Check for custom currency symbol from CurrencySymbol model
            $customSymbol = false;
            try {
                $currencySymbolModel = Mage::getSingleton('currencysymbol/system_currencysymbol');
                $customSymbol = $currencySymbolModel->getCurrencySymbol($currency, $this->getLocaleCode());
            } catch (Exception) {
                // CurrencySymbol module may not be available, continue with default behavior
            }

            // Get custom options from event
            $options = new \Maho\DataObject();
            if ($customSymbol) {
                $options->setData('symbol', $customSymbol);
            }

            Mage::dispatchEvent('currency_display_options_forming', [
                'currency_options' => $options,
                'base_code' => $currency,
                'locale_code' => $this->getLocaleCode(),
            ]);

            // Apply custom options if any
            if ($options->hasData()) {
                if ($options->hasData('symbol')) {
                    $formatter->setSymbol(NumberFormatter::CURRENCY_SYMBOL, (string) $options->getData('symbol'));
                }
                if ($options->hasData('pattern')) {
                    $formatter->setPattern((string) $options->getData('pattern'));
                }
            }

            self::$_currencyCache[$this->getLocaleCode()][$currency] = $formatter;
        }
        \Maho\Profiler::stop('locale/currency');
        return self::$_currencyCache[$this->getLocaleCode()][$currency];
    }

    /**
     * Format currency value using locale-specific formatting
     */
    public function formatCurrency(float|int|string|null $value, string $currencyCode): string
    {
        return (string) $this->currency($currencyCode)->format((float) $value);
    }

    /**
     * Format price value using store's base currency
     */
    public function formatPrice(float|int|string|null $value, int|string|null $storeId = null): string
    {
        $store = Mage::app()->getStore($storeId);
        $currencyCode = $store->getBaseCurrencyCode();
        return $this->formatCurrency($value, $currencyCode);
    }

    /**
     * Get currency symbol for a given currency code
     */
    public function getCurrencySymbol(string $currencyCode): string
    {
        return $this->currency($currencyCode)->getSymbol(NumberFormatter::CURRENCY_SYMBOL) ?: $currencyCode;
    }

    /**
     * Convert the ICU currency pattern for a currency into a printf-style format with a single %s
     * placeholder, resolving the generic currency placeholders (¤, ¤¤, ¤¤¤) to real symbols.
     */
    public function getCurrencyOutputFormat(string $currencyCode): string
    {
        $formatter = $this->currency($currencyCode);
        $pattern = $formatter->getPattern();

        $pos = strpos($pattern, ';');
        if ($pos !== false) {
            $pattern = substr($pattern, 0, $pos);
        }

        $pattern = (string) preg_replace('/[#0,\.]+/', '%s', $pattern);

        return strtr($pattern, [
            '¤¤¤' => $currencyCode,
            '¤¤' => $formatter->getSymbol(NumberFormatter::INTL_CURRENCY_SYMBOL) ?: $currencyCode,
            '¤' => $this->getCurrencySymbol($currencyCode),
        ]);
    }

    /**
     * Normalize a locale-formatted number string to float
     */
    public function normalizeNumber(string $value): float|false
    {
        self::$_numberFormatterCache[$this->getLocaleCode()] ??= new NumberFormatter(
            $this->getLocaleCode(),
            NumberFormatter::DECIMAL,
        );
        return self::$_numberFormatterCache[$this->getLocaleCode()]->parse($value);
    }

    /**
     * Returns the first found number from an string
     * Parsing depends on given locale (grouping and decimal)
     *
     * Examples for input:
     * '  2345.4356,1234' = 23455456.1234
     * '+23,3452.123' = 233452.123
     * ' 12343 ' = 12343
     * '-9456km' = -9456
     * '0' = 0
     * '2 054,10' = 2054.1
     * '2'054.52' = 2054.52
     * '2,46 GB' = 2.46
     */
    public function getNumber(string|float|int|null $value): ?float
    {
        if (is_null($value)) {
            return null;
        }

        if (!is_string($value)) {
            return (float) $value;
        }

        //trim spaces and apostrophes
        $value = str_replace(['\'', ' '], '', $value);

        $separatorComa = strpos($value, ',');
        $separatorDot  = strpos($value, '.');

        if ($separatorComa !== false && $separatorDot !== false) {
            if ($separatorComa > $separatorDot) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($separatorComa !== false) {
            $value = str_replace(',', '.', $value);
        }

        return (float) $value;
    }

    /**
     * Functions returns array with price formatting info for js function
     * formatCurrency in js/varien/js.js
     *
     * @return array{pattern: string, precision: int, requiredPrecision: int, decimalSymbol: string|false, groupSymbol: string|false, groupLength: int, secondaryGroupLength: int, integerRequired: int}
     */
    public function getJsPriceFormat(): array
    {
        $currencyCode = Mage::app()->getStore()->getCurrentCurrencyCode();
        $formatter = $this->currency($currencyCode);
        $currencyPattern = $formatter->getPattern();

        // Some locales, such as de_AT, separate prices and plain numbers with different symbols
        $decimalSymbol = $formatter->getSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL);
        $groupSymbol = $formatter->getSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL);

        // Parse the CURRENCY pattern to determine precision (not decimal pattern)
        $pos = strpos($currencyPattern, ';');
        if ($pos !== false) {
            $currencyPattern = substr($currencyPattern, 0, $pos);
        }

        // Count decimal places from currency pattern
        $decimalPos = strpos($currencyPattern, '.');
        $totalPrecision = 0;
        $requiredPrecision = 0;

        if ($decimalPos !== false) {
            $decimalPart = substr($currencyPattern, $decimalPos + 1);
            // Count all decimal pattern characters
            $totalPrecision = strlen((string) preg_replace('/[^0#]/', '', $decimalPart));
            // Count required decimal places (0s)
            $requiredPrecision = strlen((string) preg_replace('/[^0]/', '', $decimalPart));
        }

        // The secondary size applies to every group after the first, as in the Indian 14,90,000
        $groupLength = (int) $formatter->getAttribute(NumberFormatter::GROUPING_SIZE) ?: 3;
        $secondaryGroupLength = (int) $formatter->getAttribute(NumberFormatter::SECONDARY_GROUPING_SIZE) ?: $groupLength;

        // Count required integer digits from currency pattern
        $integerPart = $decimalPos !== false ? substr($currencyPattern, 0, $decimalPos) : $currencyPattern;
        $integerRequired = substr_count($integerPart, '0');

        return [
            'pattern' => $this->getCurrencyOutputFormat($currencyCode),
            'precision' => $totalPrecision,
            'requiredPrecision' => $requiredPrecision,
            'decimalSymbol' => $decimalSymbol,
            'groupSymbol' => $groupSymbol,
            'groupLength' => $groupLength,
            'secondaryGroupLength' => $secondaryGroupLength,
            'integerRequired' => $integerRequired,
        ];
    }

    /**
     * Push current locale to stack and replace with locale from specified store
     * Event is not dispatched.
     */
    #[\Deprecated(message: 'use Mage_Core_Model_App::emulate()', since: '27.1')]
    public function emulate(mixed $store): void
    {
        if ($store) {
            $translator = Mage::app()->getTranslator();
            $this->_emulatedLocales[] = $this->getLocaleCode();
            $this->emulatedTranslatorStates[] = $translator->getState();
            $storeId = $store instanceof Mage_Core_Model_Store ? $store->getId() : $store;
            $localeCode = Mage::getStoreConfig(self::XML_PATH_DEFAULT_LOCALE, $storeId);
            $this->_localeCode = $localeCode === null ? null : (string) $localeCode;
            $translator->setLocale($this->_localeCode)->init(Mage_Core_Model_App_Area::AREA_FRONTEND);
        } else {
            $this->_emulatedLocales[] = false;
            $this->emulatedTranslatorStates[] = null;
        }
    }

    /**
     * Put back the locale and the translations that the last emulate() replaced
     */
    #[\Deprecated(message: 'use Mage_Core_Model_App::emulate()', since: '27.1')]
    public function revert(): void
    {
        $translatorState = array_pop($this->emulatedTranslatorStates);
        if ($locale = array_pop($this->_emulatedLocales)) {
            $this->_localeCode = $locale;
            if ($translatorState !== null) {
                Mage::app()->getTranslator()->setState($translatorState);
            }
        }
    }

    /**
     * Returns localized information as array, supported are several
     * types of information.
     * For detailed information about the types look into the documentation
     *
     * @param  ?string             $path   (Optional) Type of information to return
     * @param  ?string             $value  (Optional) Value for detail list
     * @return ($path is 'language'|'script'|'country'|'territory'|'currency'|'currencytoname'|'currencysymbol'|'dateinterval'
     *     ? array<string, string>
     *     : ($path is 'timezone'
     *         ? list<string>
     *         : ($path is 'monthdays'
     *             ? array<string, int>
     *             : ($path is 'days'
     *                 ? DayNames
     *                 : ($path is 'month'
     *                     ? MonthNames
     *                     : ($path is 'dateformat'|'date'|'timeformat'|'time' ? FormatPatterns : array{}))))))
     */
    public function getTranslationList(?string $path = null, ?string $value = null): array
    {
        if ($path === 'country' || $path === 'territory') {
            return $this->getCountryTranslationList();
        }

        $locale = $this->getLocaleCode();

        switch ($path) {
            case 'language':
                $languages = [];
                $bundle = ResourceBundle::create($locale, 'ICUDATA-lang');
                if ($bundle !== null) {
                    $langs = $bundle->get('Languages');
                    if ($langs !== null) {
                        foreach ($langs as $code => $name) {
                            $languages[$code] = $name;
                        }
                    }
                }
                return $languages;

            case 'script':
                $scripts = [];
                $bundle = ResourceBundle::create($locale, 'ICUDATA-lang');
                if ($bundle !== null) {
                    $scriptData = $bundle->get('Scripts');
                    if ($scriptData !== null) {
                        foreach ($scriptData as $code => $name) {
                            $scripts[$code] = $name;
                        }
                    }
                }
                return $scripts;

            case 'territory':
            case 'country':
                return $this->getCountryTranslationList();

            case 'timezone':
                return DateTimeZone::listIdentifiers();

            case 'currency':
            case 'currencytoname':
                return $this->_getCurrencyList();

            case 'currencysymbol':
                $symbols = [];
                $bundle = ResourceBundle::create($locale, 'ICUDATA-curr');
                if ($bundle !== null) {
                    $currencyData = $bundle->get('Currencies');

                    if ($currencyData !== null) {
                        // Get list of all currency codes
                        $allCodes = [];
                        foreach ($currencyData as $code => $data) {
                            if (strlen((string) $code) === 3 && ctype_alpha($code)) {
                                $allCodes[] = $code;
                            }
                        }

                        // Now get the symbol for each code
                        foreach ($allCodes as $code) {
                            $currInfo = $currencyData->get($code);
                            if ($currInfo !== null) {
                                // Get the symbol (at index 0)
                                $symbol = $currInfo->get(0);
                                if ($symbol !== null) {
                                    $symbols[$code] = $symbol;
                                } else {
                                    // Fallback to code
                                    $symbols[$code] = $code;
                                }
                            }
                        }
                    }
                }
                return $symbols;

            case 'monthdays':
                return [
                    'sun' => 0,
                    'mon' => 1,
                    'tue' => 2,
                    'wed' => 3,
                    'thu' => 4,
                    'fri' => 5,
                    'sat' => 6,
                ];

            case 'days':
                // Return days in the format expected by getOptionWeekdays
                $date = new DateTime('2024-01-07'); // Sunday
                $formatter = new IntlDateFormatter(
                    $locale,
                    IntlDateFormatter::NONE,
                    IntlDateFormatter::NONE,
                    null,
                    IntlDateFormatter::GREGORIAN,
                    'EEEE', // Full weekday name
                );

                $days = [
                    'format' => [
                        'wide' => [],
                        'abbreviated' => [],
                        'narrow' => [],
                    ],
                ];

                // Wide format (full names)
                for ($i = 0; $i < 7; $i++) {
                    $dayCode = strtolower($date->format('l'));
                    $formatter->setPattern('EEEE');
                    $days['format']['wide'][$dayCode] = $formatter->format($date);

                    // Abbreviated format
                    $formatter->setPattern('EEE');
                    $days['format']['abbreviated'][$dayCode] = $formatter->format($date);

                    // Narrow format
                    $formatter->setPattern('EEEEE');
                    $days['format']['narrow'][$dayCode] = $formatter->format($date);

                    $date->modify('+1 day');
                }

                return $days;

            case 'month':
                $date = new DateTime('2024-01-01');
                $formatter = new IntlDateFormatter(
                    $locale,
                    IntlDateFormatter::NONE,
                    IntlDateFormatter::NONE,
                    null,
                    IntlDateFormatter::GREGORIAN,
                    'MMMM', // Full month name
                );

                $months = [
                    'format' => [
                        'wide' => [],
                        'abbreviated' => [],
                        'narrow' => [],
                    ],
                ];

                for ($i = 1; $i <= 12; $i++) {
                    // Wide format
                    $formatter->setPattern('MMMM');
                    $months['format']['wide'][$i] = $formatter->format($date);

                    // Abbreviated format
                    $formatter->setPattern('MMM');
                    $months['format']['abbreviated'][$i] = $formatter->format($date);

                    // Narrow format
                    $formatter->setPattern('MMMMM');
                    $months['format']['narrow'][$i] = $formatter->format($date);

                    $date->modify('+1 month');
                }

                return $months;

            case 'dateinterval':
                // Common date interval formats
                return [
                    'year' => 'yyyy',
                    'month' => 'MM',
                    'day' => 'dd',
                    'hour' => 'HH',
                    'minute' => 'mm',
                    'second' => 'ss',
                ];

            case 'dateformat':
            case 'date':
                return [
                    'full' => new IntlDateFormatter($locale, IntlDateFormatter::FULL, IntlDateFormatter::NONE)->getPattern(),
                    'long' => new IntlDateFormatter($locale, IntlDateFormatter::LONG, IntlDateFormatter::NONE)->getPattern(),
                    'medium' => new IntlDateFormatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE)->getPattern(),
                    'short' => new IntlDateFormatter($locale, IntlDateFormatter::SHORT, IntlDateFormatter::NONE)->getPattern(),
                ];

            case 'timeformat':
            case 'time':
                return [
                    'full' => new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::FULL)->getPattern(),
                    'long' => new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::LONG)->getPattern(),
                    'medium' => new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::MEDIUM)->getPattern(),
                    'short' => new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::SHORT)->getPattern(),
                ];

            default:
                return [];
        }
    }

    /**
     * Returns a localized information string, supported are several types of information.
     * For detailed information about the types look into the documentation
     *
     * @param  string             $value  Name to get detailed information about
     * @param  ?string             $path   (Optional) Type of information to return
     * @return string|false The wished information in the given language
     */
    public function getTranslation(string $value, ?string $path = null, ?string $locale = null): string|false
    {
        if ($path === 'country' || $path === 'territory') {
            // If no locale specified, use this locale model's locale
            return $this->getCountryTranslation($value, $locale ?: $this->getLocaleCode());
        }

        $useLocale = $locale ?: $this->getLocaleCode();

        $translation = match ($path) {
            'language' => Locale::getDisplayLanguage($value, $useLocale),
            'script' => Locale::getDisplayScript($value, $useLocale),
            'territory', 'country' => Locale::getDisplayRegion('-' . $value, $useLocale),
            'currency', 'currencytoname' => (function () use ($useLocale, $value): string {
                $bundle = ResourceBundle::create($useLocale, 'ICUDATA-curr');
                if ($bundle !== null) {
                    $currencyData = $bundle->get('Currencies');
                    if ($currencyData !== null) {
                        $currInfo = $currencyData->get($value);
                        if ($currInfo !== null) {
                            $displayName = $currInfo->get(1);
                            if ($displayName !== null) {
                                return $displayName;
                            }
                        }
                    }
                }
                return $value; // Fallback
            })(),
            'currencysymbol' => (function () use ($useLocale, $value): string {
                $bundle = ResourceBundle::create($useLocale, 'ICUDATA-curr');
                if ($bundle !== null) {
                    $currencyData = $bundle->get('Currencies');
                    if ($currencyData !== null) {
                        $currInfo = $currencyData->get($value);
                        if ($currInfo !== null) {
                            $symbol = $currInfo->get(0);
                            if ($symbol !== null) {
                                return $symbol;
                            }
                        }
                    }
                }
                return $value; // Fallback
            })(),
            'timezone' => $value, // PHP doesn't have built-in timezone name translations
            'date', 'dateformat' => ($this->getTranslationList('dateformat'))[$value] ?? false,
            'time', 'timeformat' => ($this->getTranslationList('timeformat'))[$value] ?? false,
            'monthdays' => ($this->getTranslationList('monthdays'))[$value] ?? false,
            default => false,
        };
        return is_int($translation) ? (string) $translation : $translation;
    }

    /**
     * Replace all yy date format to yyyy
     */
    protected function _convertYearTwoDigitTo4(string $currentFormat): string
    {
        return preg_replace('/(\byy\b)/', 'yyyy', $currentFormat);
    }

    /**
     * Returns the localized country name
     *
     * @param string $countryId Country to get detailed information about
     * @param ?string $locale Locale to get translation for, or system locale if null
     */
    public function getCountryTranslation(string $countryId, ?string $locale = null): string|false
    {
        // Always use native ICU data for country translations to ensure proper locale support
        return $this->getNativeCountryName($countryId, $locale);
    }

    /**
     * Returns an array with the name of all countries translated to the given language
     *
     * @return array<string, string>
     */
    public function getCountryTranslationList(): array
    {
        // Always use native ICU data for country translations to ensure proper locale support
        return $this->getNativeCountryList();
    }

    /**
     * Get native country list using PHP Intl extension (dynamically from ICU data)
     *
     * @return array<string, string>
     */
    protected function getNativeCountryList(): array
    {
        $locale = $this->getLocaleCode();
        $countries = [];
        $countryCodes = [];

        // Dynamically extract country codes from available locales
        $locales = ResourceBundle::getLocales('');
        foreach ($locales as $localeCode) {
            $parsed = Locale::parseLocale($localeCode);
            if (isset($parsed['region']) && strlen($parsed['region']) === 2) {
                $countryCodes[$parsed['region']] = true;
            }
        }

        // Get display names for all discovered country codes
        foreach (array_keys($countryCodes) as $code) {
            try {
                $countryName = Locale::getDisplayRegion('-' . $code, $locale);
                if ($countryName && $countryName !== $code) {
                    $countries[$code] = $countryName;
                } else {
                    // Use country code itself as fallback when translation fails
                    $countries[$code] = $code;
                }
            } catch (IntlException) {
                // Use country code itself as fallback for exceptions
                $countries[$code] = $code;
            }
        }

        Mage::helper('core/string')->sortMultibyte($countries, true);
        return $countries;
    }

    /**
     * Get native country name using PHP Intl extension
     */
    protected function getNativeCountryName(string $countryId, ?string $locale = null): string
    {
        $displayLocale = $locale ?: $this->getLocaleCode();

        try {
            $countryName = Locale::getDisplayRegion('-' . $countryId, $displayLocale);
            if ($countryName && $countryName !== $countryId) {
                return $countryName;
            }
            // Use country code itself as fallback when translation fails
            return $countryId;
        } catch (IntlException) {
            // Use country code itself as fallback for exceptions
            return $countryId;
        }
    }

    /**
     * Checks if current date of the given store (in the store timezone) is within the range
     */

    public function isStoreDateInInterval(Mage_Core_Model_Store|int|string|null $store, ?string $dateFrom = null, ?string $dateTo = null): bool
    {
        if (!$store instanceof Mage_Core_Model_Store) {
            $store = Mage::app()->getStore($store);
        }

        // Parse all dates in the store timezone so interval boundaries align with
        // the store's local calendar day, not the server's default timezone
        $storeTz = new DateTimeZone(
            $store->getConfig(self::XML_PATH_DEFAULT_TIMEZONE) ?: self::DEFAULT_TIMEZONE,
        );
        $storeTimeStamp = $this->utcToStore($store)->getTimestamp();
        $fromTimeStamp  = $dateFrom ? new DateTime($dateFrom, $storeTz)->getTimestamp() : false;
        $toTimeStamp    = false;
        if ($dateTo) {
            // fix date YYYY-MM-DD 00:00:00 to YYYY-MM-DD 23:59:59
            $endDate = new DateTime($dateTo, $storeTz);
            $endDate->setTime(23, 59, 59);
            $toTimeStamp = $endDate->getTimestamp();
        }

        $result = false;
        if (!is_empty_date((string) $dateFrom) && $storeTimeStamp < $fromTimeStamp) {
        } elseif (!is_empty_date((string) $dateTo) && $storeTimeStamp > $toTimeStamp) {
        } else {
            $result = true;
        }

        return $result;
    }

    /**
     * Validate date string with auto-detection of HTML5/ISO format
     *
     * @param string $date The date string to validate
     */
    public static function isValidDate(string $date): bool
    {
        if (!$date) {
            return false;
        }

        // Auto-detect HTML5 input formats by pattern
        $formats = [
            'Y-m-d\TH:i:s',       // 2025-12-31T23:59:59 (datetime with seconds)
            'Y-m-d\TH:i',         // 2025-12-31T23:59 (datetime-local)
            'Y-m-d',              // 2025-12-31 (date)
            'H:i:s',              // 23:59:59 (time with seconds)
            'H:i',                // 23:59 (time)
        ];

        foreach ($formats as $format) {
            $dateTime = DateTime::createFromFormat($format, $date);
            if ($dateTime !== false && $dateTime->format($format) === $date) {
                return true;
            }
        }

        return false;
    }

}
