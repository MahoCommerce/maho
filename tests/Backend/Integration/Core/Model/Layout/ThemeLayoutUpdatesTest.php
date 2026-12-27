<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Run $callback with the themes of the package $package of the area $area in the design directory. Each theme is the XML inside its
 * <theme> node, and the layout files that it holds, by file name.
 *
 * @param array<string, array{theme: string, files?: array<string, string>}> $themes
 */
function withLayoutThemes(string $package, array $themes, callable $callback, string $area = 'frontend'): void
{
    $root = Mage::getBaseDir('design') . "/{$area}/{$package}";
    $written = [];
    foreach ($themes as $name => $theme) {
        mkdir("{$root}/{$name}/etc", 0777, true);
        mkdir("{$root}/{$name}/layout", 0777, true);
        file_put_contents($written[] = "{$root}/{$name}/etc/theme.xml", "<?xml version=\"1.0\"?><theme>{$theme['theme']}</theme>");
        foreach ($theme['files'] ?? [] as $file => $xml) {
            file_put_contents($written[] = "{$root}/{$name}/layout/{$file}", "<?xml version=\"1.0\"?><layout>{$xml}</layout>");
        }
    }

    $singletons = ['design_config', 'design_fallback', 'design_package'];
    $original = array_map(fn(string $name) => Mage::registry("_singleton/core/{$name}"), $singletons);
    foreach ($singletons as $name) {
        Mage::unregister("_singleton/core/{$name}");
    }
    Mage::register('_singleton/core/design_config', new class extends Mage_Core_Model_Design_Config {
        #[\Override]
        protected function _canUseCache(): bool
        {
            return false;
        }
    });

    try {
        $callback();
    } finally {
        foreach ($singletons as $i => $name) {
            Mage::unregister("_singleton/core/{$name}");
            if ($original[$i]) {
                Mage::register("_singleton/core/{$name}", $original[$i]);
            }
        }
        foreach ($written as $file) {
            unlink($file);
        }
        foreach (array_keys($themes) as $name) {
            rmdir("{$root}/{$name}/etc");
            rmdir("{$root}/{$name}/layout");
            rmdir("{$root}/{$name}");
        }
        rmdir($root);
    }
}

function themeLayoutHandles(string $package, string $theme, string $area = 'frontend'): string
{
    $layout = Mage::getModel('core/layout_update')->getFileLayoutUpdatesXml($area, $package, $theme);
    $names = array_map(fn(SimpleXMLElement $handle): string => $handle->getName(), iterator_to_array($layout->children(), false));
    return implode(',', array_filter($names, fn(string $name): bool => str_ends_with($name, '_handle')));
}

function themeLayoutUpdate(string $name, string $file): string
{
    return "<{$name}><file>{$file}</file></{$name}>";
}

describe('the layout updates that a theme declares in theme.xml', function (): void {
    it('add the ones of the parent theme to the ones of the child theme, the parent first', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<parent_handle/>'],
            ],
            'child' => [
                'theme' => '<parent>' . $package . '/parent</parent><layout><updates>' . themeLayoutUpdate('own', 'own.xml') . '</updates></layout>',
                'files' => ['own.xml' => '<child_handle/>'],
            ],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'child'))->toBe('parent_handle,child_handle')
                ->and(themeLayoutHandles($package, 'parent'))->toBe('parent_handle');
        });
    });

    it('reach a child theme that declares none, through a chain of parents', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'base' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<base_handle/>'],
            ],
            'middle' => ['theme' => '<parent>' . $package . '/base</parent>'],
            'leaf' => ['theme' => '<parent>' . $package . '/middle</parent>'],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'leaf'))->toBe('base_handle');
        });
    });

    it('load a file once when the child theme declares it again', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('first', 'first.xml') . themeLayoutUpdate('shared', 'shared.xml') . '</updates></layout>',
                'files' => ['first.xml' => '<first_handle/>', 'shared.xml' => '<parent_shared_handle/>'],
            ],
            'child' => [
                'theme' => '<parent>' . $package . '/parent</parent><layout><updates>' . themeLayoutUpdate('again', 'shared.xml') . themeLayoutUpdate('last', 'last.xml') . '</updates></layout>',
                'files' => ['shared.xml' => '<child_shared_handle/>', 'last.xml' => '<last_handle/>'],
            ],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'child'))->toBe('first_handle,child_shared_handle,last_handle');
        });
    });

    it('keep the order of a child theme that declares the files of its parent again', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('a', 'a.xml') . themeLayoutUpdate('b', 'b.xml') . '</updates></layout>',
                'files' => ['a.xml' => '<a_handle/>', 'b.xml' => '<b_handle/>'],
            ],
            'child' => [
                'theme' => '<parent>' . $package . '/parent</parent><layout><updates>' . themeLayoutUpdate('a', 'a.xml') . themeLayoutUpdate('x', 'x.xml') . themeLayoutUpdate('b', 'b.xml') . '</updates></layout>',
                'files' => ['x.xml' => '<x_handle/>'],
            ],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'child'))->toBe('a_handle,x_handle,b_handle');
        });
    });

    it('load local.xml once and last when a parent theme declares it', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('local', 'local.xml') . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<extra_handle/>'],
            ],
            'child' => [
                'theme' => '<parent>' . $package . '/parent</parent>',
                'files' => ['local.xml' => '<local_handle/>'],
            ],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'child'))->toBe('extra_handle,local_handle');
        });
    });

    it('reach a theme that declares no parent, from the default theme of its package', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'default' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<default_handle/>'],
            ],
            'plain' => ['theme' => ''],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'plain'))->toBe('default_handle');
        });
    });

    it('come from the themes of the area of the layout', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<admin_parent_handle/>'],
            ],
            'child' => ['theme' => '<parent>' . $package . '/parent</parent>'],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'child', 'adminhtml'))->toBe('admin_parent_handle');
        }, 'adminhtml');
    });

    it('show in the layout files of dev:frontend:layout:debug', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<parent_handle/>'],
            ],
            'child' => ['theme' => '<parent>' . $package . '/parent</parent>'],
        ], function () use ($package): void {
            Mage::getSingleton('core/design_package')->setArea('frontend')->setPackageName($package)->setTheme('child');
            $files = new ReflectionMethod(MahoCLI\Commands\FrontendLayoutDebug::class, 'collectLayoutXmlFiles')
                ->invoke(new MahoCLI\Commands\FrontendLayoutDebug());
            $handles = array_combine(array_map(basename(...), array_keys($files)), $files);
            expect($handles['extra.xml'] ?? null)->toBe(['parent_handle']);
        });
    });

    it('stay out of a theme that does not inherit from the theme that declares them', function (): void {
        $package = 'layout_test_' . bin2hex(random_bytes(4));
        withLayoutThemes($package, [
            'parent' => [
                'theme' => '<parent/><layout><updates>' . themeLayoutUpdate('extra', 'extra.xml') . '</updates></layout>',
                'files' => ['extra.xml' => '<parent_handle/>'],
            ],
            'other' => ['theme' => '<parent/>'],
        ], function () use ($package): void {
            expect(themeLayoutHandles($package, 'other'))->toBe('');
        });
    });
});
