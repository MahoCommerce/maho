<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Storage
 */

declare(strict_types=1);

use Maho\Storage\MountDefinition;
use Maho\Storage\StorageException;

/** Stands in for Mage::getBaseDir(...): the real map lives in Mage_Core_Model_Config_Options. */
function storageBaseDir(string $type = 'base'): string
{
    return match ($type) {
        'base' => '/srv/maho',
        'var' => '/mnt/state/var',
        'export' => '/mnt/state/var/export',
        'media' => '/srv/maho/public/media',
        default => throw new Mage_Core_Exception('Invalid dir type requested: ' . $type),
    };
}

function storageDefinition(string $xml, string $name = 'media'): MountDefinition
{
    return MountDefinition::fromElement($name, new Mage_Core_Model_Config_Element($xml), storageBaseDir(...));
}

describe('Maho\Storage\MountDefinition::fromElement', function (): void {
    it('defaults to the local adapter with no url', function (): void {
        $definition = storageDefinition('<media><path>public/media</path></media>');

        expect($definition->name)->toBe('media')
            ->and($definition->adapterType)->toBe('local')
            ->and($definition->adapterOptions)->toBe([])
            ->and($definition->urlType)->toBeNull()
            ->and($definition->publicUrl)->toBeNull()
            ->and($definition->visibility)->toBeNull()
            ->and($definition->retainVisibility)->toBeNull();
    });

    it('resolves a relative path against the base dir and keeps an absolute one', function (): void {
        expect(storageDefinition('<m><path>public/media</path></m>', 'm')->path)->toBe('/srv/maho/public/media')
            ->and(storageDefinition('<m><path>/mnt/shared</path></m>', 'm')->path)->toBe('/mnt/shared');
    });

    it('resolves a path against the directory that Maho owns, not the root', function (): void {
        expect(storageDefinition('<m><dir>var</dir><path>import</path></m>', 'm')->path)->toBe('/mnt/state/var/import')
            ->and(storageDefinition('<m><dir>export</dir></m>', 'm')->path)->toBe('/mnt/state/var/export')
            ->and(storageDefinition('<m><dir>var</dir><path>/mnt/shared</path></m>', 'm')->path)->toBe('/mnt/shared');
    });

    it('rejects a dir that Maho does not know', function (): void {
        expect(fn(): MountDefinition => storageDefinition('<m><dir>nosuchdir</dir></m>', 'm'))
            ->toThrow(Mage_Core_Exception::class, 'Invalid dir type requested: nosuchdir');
    });

    it('reads url_type, public_url and visibility', function (): void {
        $definition = storageDefinition('<m><path>p</path><url_type>web</url_type><public_url>https://cdn.example.com/</public_url><visibility>private</visibility></m>', 'm');

        expect($definition->urlType)->toBe('web')
            ->and($definition->publicUrl)->toBe('https://cdn.example.com/')
            ->and($definition->visibility)->toBe('private');
    });

    it('reads retain_visibility like a flag, and an empty element as absent', function (string $xml, ?bool $expected): void {
        expect(storageDefinition("<m><path>p</path>$xml</m>", 'm')->retainVisibility)->toBe($expected);
    })->with([
        ['<retain_visibility>0</retain_visibility>', false],
        ['<retain_visibility>off</retain_visibility>', false],
        ['<retain_visibility>1</retain_visibility>', true],
        ['<retain_visibility>true</retain_visibility>', true],
        ['<retain_visibility/>', null],
        ['', null],
    ]);

    it('reads the adapter type and options', function (): void {
        $definition = storageDefinition(
            '<m><path>p</path><adapter><type>s3</type><bucket>b</bucket><endpoint/><use_path_style_endpoint>1</use_path_style_endpoint></adapter></m>',
            'm',
        );

        expect($definition->adapterType)->toBe('s3')
            ->and($definition->option('bucket'))->toBe('b')
            ->and($definition->option('endpoint'))->toBeNull()
            ->and($definition->option('missing'))->toBeNull()
            ->and($definition->boolOption('use_path_style_endpoint'))->toBeTrue()
            ->and($definition->boolOption('missing'))->toBeFalse();
    });

    it('reads flags like the rest of the config', function (string $value, bool $expected): void {
        $definition = storageDefinition("<m><path>p</path><adapter><type>x</type><f>$value</f></adapter></m>", 'm');

        expect($definition->boolOption('f'))->toBe($expected);
    })->with([
        ['1', true],
        ['true', true],
        ['yes', true],
        ['0', false],
        ['false', false],
        ['off', false],
        ['', false],
    ]);

    it('reads an octal mode', function (): void {
        $definition = storageDefinition('<m><path>p</path><adapter><type>local</type><file_mode>0666</file_mode><dir_mode>750</dir_mode></adapter></m>', 'm');

        expect($definition->modeOption('file_mode', 0644))->toBe(0666)
            ->and($definition->modeOption('dir_mode', 0755))->toBe(0750)
            ->and($definition->modeOption('missing', 0700))->toBe(0700);
    });

    it('rejects a mode that is not three octal digits, because 04777 would set the setuid bit', function (string $value): void {
        expect(fn(): int => storageDefinition("<m><path>p</path><adapter><type>local</type><file_mode>$value</file_mode></adapter></m>", 'm')->modeOption('file_mode', 0644))
            ->toThrow(StorageException::class, 'use an octal mode');
    })->with(['0888', 'rwx', '04777', '0', '0777777']);

    it('rejects a plain adapter value', function (): void {
        expect(fn(): MountDefinition => storageDefinition('<m><path>p</path><adapter>s3</adapter></m>', 'm'))
            ->toThrow(StorageException::class, 'must be a block');
    });

    it('rejects an adapter block without a type', function (): void {
        expect(fn(): MountDefinition => storageDefinition('<m><path>p</path><adapter><bucket>b</bucket></adapter></m>', 'm'))
            ->toThrow(StorageException::class, 'no <type>');
    });

    it('rejects an invalid name', function (): void {
        expect(fn(): MountDefinition => storageDefinition('<x><path>p</path></x>', 'Bad-Name'))
            ->toThrow(StorageException::class, 'Invalid storage mount name');
    });

    it('requires a path for the local adapter', function (): void {
        expect(fn(): MountDefinition => storageDefinition('<m><url_type>media</url_type></m>', 'm'))
            ->toThrow(StorageException::class, 'needs a <path>');
    });

    it('does not require a path for a remote adapter', function (): void {
        expect(storageDefinition('<m><adapter><type>s3</type><bucket>b</bucket></adapter></m>', 'm')->path)->toBeNull();
    });

    it('rejects an unknown url_type or visibility', function (): void {
        expect(fn(): MountDefinition => storageDefinition('<m><path>p</path><url_type>skin</url_type></m>', 'm'))
            ->toThrow(StorageException::class, 'invalid <url_type>')
            ->and(fn(): MountDefinition => storageDefinition('<m><path>p</path><visibility>hidden</visibility></m>', 'm'))
            ->toThrow(StorageException::class, 'invalid <visibility>');
    });
});
