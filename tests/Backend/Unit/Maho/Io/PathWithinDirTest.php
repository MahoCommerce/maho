<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

describe('\Maho\Io::getPathWithinDir()', function (): void {
    beforeEach(function (): void {
        $this->base = sys_get_temp_dir() . '/maho_contained_' . uniqid();
        mkdir($this->base . '/sub', 0755, true);
        file_put_contents($this->base . '/sub/file.txt', 'x');
        $this->outside = sys_get_temp_dir() . '/maho_outside_' . uniqid();
        mkdir($this->outside, 0755, true);
        file_put_contents($this->outside . '/secret.txt', 'y');
    });

    afterEach(function (): void {
        if (is_link($this->base . '/link')) {
            unlink($this->base . '/link');
        }
        unlink($this->base . '/sub/file.txt');
        rmdir($this->base . '/sub');
        rmdir($this->base);
        unlink($this->outside . '/secret.txt');
        rmdir($this->outside);
    });

    it('resolves a relative path inside the base directory', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, 'sub/file.txt'))
            ->toBe($this->base . '/sub/file.txt');
    });

    it('accepts an absolute path inside the base directory', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, $this->base . '/sub/file.txt'))
            ->toBe($this->base . '/sub/file.txt');
    });

    it('accepts a path that does not exist yet', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, 'new/dir/file.txt'))
            ->toBe($this->base . '/new/dir/file.txt');
    });

    it('collapses dot segments that stay inside the base directory', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, 'sub/../sub/./file.txt'))
            ->toBe($this->base . '/sub/file.txt');
    });

    it('rejects ../ traversal', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, '../' . basename($this->outside) . '/secret.txt'))->toBeNull();
        expect(\Maho\Io::getPathWithinDir($this->base, 'sub/../../etc/passwd'))->toBeNull();
    });

    it('rejects backslash traversal', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, '..\\..\\etc\\passwd'))->toBeNull();
    });

    it('rejects an absolute path outside the base directory', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, '/etc/passwd'))->toBeNull();
        expect(\Maho\Io::getPathWithinDir($this->base, $this->outside . '/secret.txt'))->toBeNull();
    });

    it('rejects a sibling directory sharing the base prefix', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, $this->base . '_other/file.txt'))->toBeNull();
    });

    it('rejects stream wrappers and null bytes', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, 'phar://evil.phar/x'))->toBeNull();
        expect(\Maho\Io::getPathWithinDir('phar://evil.phar', 'x'))->toBeNull();
        expect(\Maho\Io::getPathWithinDir($this->base, "sub/file.txt\0.jpg"))->toBeNull();
    });

    it('accepts the base directory itself and a child that does not exist yet', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, $this->base))->toBe($this->base);
        expect(\Maho\Io::getPathWithinDir($this->base, 'future/sitemap/'))->toBe($this->base . '/future/sitemap');
    });

    it('rejects a base directory that does not exist when the path lies elsewhere', function (): void {
        expect(\Maho\Io::getPathWithinDir('/nonexistent/directory', $this->base . '/sub/file.txt'))->toBeNull();
    });

    it('rejects an empty path', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, ''))->toBeNull();
    });

    it('does not expand a home directory shortcut', function (): void {
        expect(\Maho\Io::getPathWithinDir($this->base, '~/file.txt'))
            ->toBe($this->base . '/~/file.txt');
    });

    it('rejects a symlink that points outside the base directory', function (): void {
        symlink($this->outside, $this->base . '/link');
        expect(\Maho\Io::getPathWithinDir($this->base, 'link/secret.txt'))->toBeNull();
    });

    it('accepts an absolute path spelled through a symlink to the base directory', function (): void {
        symlink($this->base, $this->outside . '/alias');
        $viaAlias = $this->outside . '/alias/sub/file.txt';
        expect(\Maho\Io::getPathWithinDir(realpath($this->base), $viaAlias))->toBe($viaAlias);
        unlink($this->outside . '/alias');
    });

    it('accepts a symlink that stays inside the base directory', function (): void {
        symlink($this->base . '/sub', $this->base . '/link');
        expect(\Maho\Io::getPathWithinDir($this->base, 'link/file.txt'))
            ->toBe($this->base . '/link/file.txt');
    });
});
