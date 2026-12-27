<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Maho::buildImageResizeCachePath', function (): void {
    beforeEach(function (): void {
        $this->baseMediaPath = Mage::getBaseDir('media') . '/catalog/product';
        $this->params = [
            '_width' => 800,
            '_height' => null,
            '_quality' => 80,
            '_keepAspectRatio' => true,
            '_keepFrame' => false,
            '_keepTransparency' => true,
            '_constrainOnly' => true,
            '_backgroundColorStr' => 'ffffff',
            '_destinationSubdir' => 'image',
            '_angle' => 0,
        ];
        // The subject is the deprecated method itself. Developer mode turns its notice into an exception.
        $this->errorLevel = error_reporting(error_reporting() & ~E_USER_DEPRECATED);
    });

    afterEach(function (): void {
        error_reporting($this->errorLevel);
    });

    it('gives a different cache path to two source files that differ only by extension', function (): void {
        $fromJpg = Maho::buildImageResizeCachePath($this->params, $this->baseMediaPath, '/i/m/image_76.jpg');
        $fromPng = Maho::buildImageResizeCachePath($this->params, $this->baseMediaPath, '/i/m/image_76.png');

        expect($fromJpg)->not->toBe($fromPng);
    });

    it('keeps the source file name and appends the configured extension', function (): void {
        $path = Maho::buildImageResizeCachePath($this->params, $this->baseMediaPath, '/i/m/image_76.jpg');

        expect($path)->toEndWith('/i/m/image_76.jpg' . Maho::getConfiguredImageExtension());
    });

    it('appends the configured extension to a source file that has no extension', function (): void {
        $path = Maho::buildImageResizeCachePath($this->params, $this->baseMediaPath, '/i/m/image_76');

        expect($path)->toEndWith('/i/m/image_76' . Maho::getConfiguredImageExtension());
    });
});
