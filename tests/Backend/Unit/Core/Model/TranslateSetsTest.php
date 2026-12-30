<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The translator loads one set of translations for each context (area, locale, store, package, theme).
 * A load from the files and a load from the cache give the same set.
 */
function translatorWithFixtureFiles(): Mage_Core_Model_Translate
{
    return new class extends Mage_Core_Model_Translate {
        /** @var array<string, array<string, array<string, string>>> */
        private array $files = [
            Mage_Core_Model_App_Area::AREA_FRONTEND => [
                'first.csv' => ['Hello' => 'Hello from the first module'],
                'second.csv' => ['Hello' => 'Hello from the second module'],
            ],
            Mage_Core_Model_App_Area::AREA_ADMINHTML => [
                'first.csv' => ['Hello' => 'Hello from the admin'],
            ],
        ];

        #[\Override]
        public function getModulesConfig(): array
        {
            return [
                'Mage_First' => new \Maho\Simplexml\Element('<Mage_First><files><default>first.csv</default></files></Mage_First>'),
                'Mage_Second' => new \Maho\Simplexml\Element('<Mage_Second><files><default>second.csv</default></files></Mage_Second>'),
            ];
        }

        #[\Override]
        protected function _getModuleFilePath($module, $fileName): string|false
        {
            return $fileName;
        }

        #[\Override]
        protected function _getFileData(string|false $file): array
        {
            return $this->files[$this->getConfig(self::CONFIG_KEY_AREA)][$file] ?? [];
        }

        #[\Override]
        protected function _loadThemeTranslation(): static
        {
            return $this;
        }

        #[\Override]
        protected function _canUseCache(): bool
        {
            return false;
        }
    };
}

describe('Translator sets', function (): void {
    it('gives the same translations with and without a forced reload', function (): void {
        $forced = translatorWithFixtureFiles()->setLocale('en_US')->init(Mage_Core_Model_App_Area::AREA_FRONTEND, true)->getData();
        $loaded = translatorWithFixtureFiles()->setLocale('en_US')->init(Mage_Core_Model_App_Area::AREA_FRONTEND)->getData();

        expect($forced)->toBe($loaded)
            ->and($forced)->toHaveKey('Mage_Second' . Mage_Core_Model_Translate::SCOPE_SEPARATOR . 'Hello', 'Hello from the second module');
    });

    it('uses the cache key of the current context after a change of area', function (): void {
        $translator = translatorWithFixtureFiles()->setLocale('en_US');
        $translator->init(Mage_Core_Model_App_Area::AREA_FRONTEND);
        $translator->init(Mage_Core_Model_App_Area::AREA_ADMINHTML);

        expect($translator->getCacheId())->toContain('_' . Mage_Core_Model_App_Area::AREA_ADMINHTML . '_')
            ->and($translator->translate(['Hello']))->toBe('Hello from the admin');
    });

    it('uses the cache key of the current context after a change of locale', function (): void {
        $translator = translatorWithFixtureFiles()->setLocale('en_US');
        $translator->init(Mage_Core_Model_App_Area::AREA_FRONTEND);

        $translator->setLocale('de_DE')->init(Mage_Core_Model_App_Area::AREA_FRONTEND);

        expect($translator->getCacheId())->toContain('_de_DE_');
    });

    it('reads an empty set from the cache, and does not read the files again', function (): void {
        $translator = new class extends Mage_Core_Model_Translate {
            public int $fileReads = 0;

            #[\Override]
            public function getModulesConfig(): array
            {
                return ['Mage_First' => new \Maho\Simplexml\Element('<Mage_First><files><default>first.csv</default></files></Mage_First>')];
            }

            #[\Override]
            protected function _getFileData(string|false $file): array
            {
                $this->fileReads++;
                return [];
            }

            #[\Override]
            protected function _loadThemeTranslation(): static
            {
                return $this;
            }

            #[\Override]
            protected function _canUseCache(): bool
            {
                return true;
            }
        };
        $translator->setLocale('xx_XX');

        try {
            $translator->init(Mage_Core_Model_App_Area::AREA_FRONTEND);
            $translator->init(Mage_Core_Model_App_Area::AREA_FRONTEND);

            expect($translator->fileReads)->toBe(1)
                ->and($translator->getData())->toBe([]);
        } finally {
            Mage::app()->removeCache($translator->getCacheId());
        }
    });
});

it('uses a theme text without a module prefix for each module that translates the text', function (): void {
    $translator = new class extends Mage_Core_Model_Translate {
        #[\Override]
        public function getModulesConfig(): array
        {
            return array_map(
                fn(string $file): \Maho\Simplexml\Element => new \Maho\Simplexml\Element("<module><files><default>{$file}</default></files></module>"),
                ['Mage_First' => 'first.csv', 'Mage_Second' => 'second.csv', 'Mage_Third' => 'third.csv'],
            );
        }

        #[\Override]
        protected function _getModuleFilePath(string $module, string $fileName): string|false
        {
            return $fileName;
        }

        #[\Override]
        protected function _getFileData(string|false $file): array
        {
            return match ($file) {
                'first.csv', 'second.csv', 'third.csv' => ['Price' => "Price of {$file}", 'Qty' => "Qty of {$file}"],
                default => ['Mage_Second::Price' => 'Theme price of the second module', 'Price' => 'Theme price'],
            };
        }
    };
    $translator->setLocale('en_US')->init(Mage_Core_Model_App_Area::AREA_FRONTEND, true);
    $translate = fn(string $text, string $module): string => $translator->translate([new Mage_Core_Model_Translate_Expr($text, $module)]);

    expect($translate('Price', 'Mage_First'))->toBe('Theme price')
        ->and($translate('Price', 'Mage_Second'))->toBe('Theme price of the second module')
        ->and($translate('Price', 'Mage_Third'))->toBe('Theme price')
        ->and($translate('Qty', 'Mage_Second'))->toBe('Qty of second.csv');
});

describe('Fallback locale', function (): void {
    beforeEach(function (): void {
        $this->folders = [];
        foreach (['de_XA' => 'Regional', 'de_XB' => 'Main'] as $locale => $name) {
            $this->folders[] = $folder = Mage::getBaseDir() . "/app/locale/{$locale}";
            mkdir("{$folder}/template/email", 0777, true);
            file_put_contents("{$folder}/template/email/both.html", $name);
        }
        file_put_contents("{$this->folders[0]}/Mage_Customer.csv", "\"Text one\",\"Regional one\"\n\"Text two\",\"Text two\"\n");
        file_put_contents("{$this->folders[1]}/Mage_Customer.csv", "\"Text one\",\"Main one\"\n\"Text two\",\"Main two\"\n\"Text three\",\"Main three\"\n");
        file_put_contents("{$this->folders[1]}/Mage_Sales.csv", "\"Text one\",\"Main one of sales\"\n");
        file_put_contents("{$this->folders[1]}/template/email/account_new.html", 'Main');

        Mage::getConfig()->setNode(Mage_Core_Model_Locale::XML_PATH_FALLBACK . '/de_XA', 'de_XB');
        $this->translator = new Mage_Core_Model_Translate()->setLocale('de_XA');
    });

    afterEach(function (): void {
        foreach ($this->folders as $folder) {
            \Maho\Io\File::rmdirRecursive($folder);
        }
    });

    it('translates each text that the regional locale does not translate, for each module', function (): void {
        $translate = fn(string $text, string $module = 'Mage_Customer'): string => $this->translator->translate([new Mage_Core_Model_Translate_Expr($text, $module)]);
        $this->translator->init(Mage_Core_Model_App_Area::AREA_FRONTEND, true);

        expect($translate('Text one'))->toBe('Regional one')
            ->and($translate('Text one', 'Mage_Sales'))->toBe('Main one of sales')
            ->and($translate('Text two'))->toBe('Main two')
            ->and($translate('Text three'))->toBe('Main three')
            ->and($translate('Text four'))->toBe('Text four');
    });

    it('uses the email template of the fallback locale before the one of the default locale', function (): void {
        expect($this->translator->getTemplateFile('both.html', 'email'))->toBe('Regional')
            ->and($this->translator->getTemplateFile('account_new.html', 'email'))->toBe('Main');
    });

    it('comes from the composer.json of an installed package', function (): void {
        $config = new class extends Mage_Core_Model_Config {
            public string $installedPackagesFile = '';

            #[\Override]
            protected function _getInstalledPackagesFile(): string
            {
                return $this->installedPackagesFile;
            }
        };
        $config->installedPackagesFile = "{$this->folders[0]}/installed.json";
        file_put_contents($config->installedPackagesFile, json_encode(['packages' => [
            ['name' => 'vendor/no-extra'],
            ['name' => 'vendor/language-de_ch', 'extra' => ['maho' => ['locale-fallback' => ['de_CH' => 'de_DE']]]],
        ]]));

        $config->loadBase()->loadModules();

        expect((string) $config->getNode(Mage_Core_Model_Locale::XML_PATH_FALLBACK . '/de_CH'))->toBe('de_DE');
    });
});
