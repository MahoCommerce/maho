<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Storage
 */

declare(strict_types=1);

use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\StorageAttributes;
use Maho\Storage\AdapterFactory;
use Maho\Storage\AdapterNotInstalledException;
use Maho\Storage\Mount;
use Maho\Storage\MountDefinition;
use Maho\Storage\StorageException;

function storageFactoryDefinition(string $type, array $options = [], ?string $path = null): MountDefinition
{
    return new MountDefinition(name: 'media', path: $path, adapterType: $type, adapterOptions: $options);
}

describe(\Maho\Storage\AdapterFactory::class, function (): void {
    it('builds the local adapter', function (): void {
        $adapter = new AdapterFactory()->create(storageFactoryDefinition('local', path: sys_get_temp_dir()));

        expect($adapter)->toBeInstanceOf(LocalFilesystemAdapter::class);
    });

    it('creates the mount directory on the first write, not before', function (): void {
        $dir = sys_get_temp_dir() . '/maho_lazy_' . uniqid();
        $mount = new Mount('media', new AdapterFactory()->create(storageFactoryDefinition('local', path: $dir)), $dir);

        expect(is_dir($dir))->toBeFalse();

        $mount->write('a.txt', 'x');

        expect(is_dir($dir))->toBeTrue();

        unlink($dir . '/a.txt');
        rmdir($dir);
    });

    // The umask reduces a directory mode, because Flysystem calls mkdir and never chmod.
    it('writes the default modes and the configured ones', function (array $options, int $dirMode, int $fileMode): void {
        $dir = sys_get_temp_dir() . '/maho_mode_' . uniqid();
        $mount = new Mount('media', new AdapterFactory()->create(storageFactoryDefinition('local', $options, $dir)), $dir);

        $mount->write('sub/a.txt', 'x', ['visibility' => 'public']);

        expect(fileperms($dir . '/sub') & 0777)->toBe($dirMode & ~umask())
            ->and(fileperms($dir . '/sub/a.txt') & 0777)->toBe($fileMode);

        unlink($dir . '/sub/a.txt');
        rmdir($dir . '/sub');
        rmdir($dir);
    })->with([
        [[], 0777, 0644],
        [['file_mode' => '0666', 'dir_mode' => '0777'], 0777, 0666],
    ]);

    it('keeps group write on a new directory under umask 0002, as mkdir with 0777 does', function (): void {
        $dir = sys_get_temp_dir() . '/maho_umask_' . uniqid();
        $mount = new Mount('media', new AdapterFactory()->create(storageFactoryDefinition('local', path: $dir)), $dir);
        $umask = umask(0002);
        try {
            $mount->write('sub/a.txt', 'x');
        } finally {
            umask($umask);
        }

        expect(fileperms($dir . '/sub') & 0777)->toBe(0775);

        unlink($dir . '/sub/a.txt');
        rmdir($dir . '/sub');
        rmdir($dir);
    });

    it('leaves a symbolic link out of a local listing instead of failing', function (): void {
        $dir = sys_get_temp_dir() . '/maho_link_' . uniqid();
        $mount = new Mount('media', new AdapterFactory()->create(storageFactoryDefinition('local', path: $dir)), $dir);
        $mount->write('a.txt', 'x');
        symlink($dir . '/a.txt', $dir . '/link.txt');

        $paths = array_map(fn(StorageAttributes $item) => $item->path(), $mount->listContents('', true)->toArray());

        expect($paths)->toBe(['a.txt']);

        unlink($dir . '/link.txt');
        unlink($dir . '/a.txt');
        rmdir($dir);
    });

    it('gives a new directory one mode, whatever the write asks for', function (string $visibility): void {
        $dir = sys_get_temp_dir() . '/maho_dir_' . uniqid();
        $mount = new Mount('media', new AdapterFactory()->create(storageFactoryDefinition('local', ['dir_mode' => '0750'], $dir)), $dir);

        $mount->write('sub/a.txt', 'x', ['directory_visibility' => $visibility]);

        expect(fileperms($dir . '/sub') & 0777)->toBe(0750 & ~umask());

        unlink($dir . '/sub/a.txt');
        rmdir($dir . '/sub');
        rmdir($dir);
    })->with(['public', 'private']);

    it('rejects a mode that is not octal', function (): void {
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('local', ['file_mode' => 'rwx'], sys_get_temp_dir())))
            ->toThrow(StorageException::class, 'use an octal mode');
    });

    it('builds the s3 adapter when the package is installed', function (): void {
        $adapter = new AdapterFactory()->create(storageFactoryDefinition('s3', ['bucket' => 'b', 'region' => 'eu-west-1']));

        expect($adapter)->toBeInstanceOf(AwsS3V3Adapter::class);
    })->skip(fn(): bool => !class_exists(AwsS3V3Adapter::class), 'league/flysystem-aws-s3-v3 is not installed');

    // Each row checks its own package: installing one must not silence the others.
    it('names the composer package of every adapter Maho does not install', function (string $type, array $options, string $package, string $class): void {
        if (class_exists($class)) {
            $this->markTestSkipped($package . ' is installed');
        }

        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition($type, $options)))
            ->toThrow(AdapterNotInstalledException::class, 'composer require ' . $package);
    })->with([
        ['s3', ['bucket' => 'b'], 'league/flysystem-aws-s3-v3', AwsS3V3Adapter::class],
        ['gcs', ['bucket' => 'b'], 'league/flysystem-google-cloud-storage', \League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter::class],
        ['azure', ['container' => 'c', 'connection_string' => 'x'], 'azure-oss/storage-blob-flysystem', \AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter::class],
    ]);

    it('requires a bucket for gcs', function (): void {
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('gcs')))
            ->toThrow(StorageException::class, 'needs a <bucket>');
    });

    it('requires a container and a connection string for azure', function (): void {
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('azure')))
            ->toThrow(StorageException::class, 'needs a <container>');
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('azure', ['container' => 'c'])))
            ->toThrow(StorageException::class, 'needs a <connection_string>');
    });

    it('requires a bucket for s3', function (): void {
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('s3')))
            ->toThrow(StorageException::class, 'needs a <bucket>');
    });

    it('requires key and secret together for s3', function (): void {
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('s3', ['bucket' => 'b', 'key' => 'k'])))
            ->toThrow(StorageException::class, 'both <key> and <secret>');
    });

    it('rejects an unknown type', function (): void {
        expect(fn(): FilesystemAdapter => new AdapterFactory()->create(storageFactoryDefinition('floppy')))
            ->toThrow(StorageException::class, 'unknown adapter type "floppy"');
    });
});
