<?php

/**
 * Creates a resized image that a page links to but that does not exist.
 *
 * The save of an entity, the import and storage:image:resize create the files before a page
 * links to them. A file can still go missing: a resize failed, or an extension wrote an image with
 * SQL.
 * The web server serves a file that exists and sends a miss to this route: the rewrite rule in
 * public/.htaccess, or a try_files in nginx. On a bucket, the CDN can send a miss here at the same
 * path, and the file goes to the bucket. When the file cannot be created, for example because its
 * source is gone, the request goes to the placeholder of the entity, or gets a 404.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_ImageController extends Mage_Core_Controller_Front_Action
{
    #[\Override]
    public function preDispatch(): static
    {
        $this->setFlag('', self::FLAG_NO_START_SESSION, true);
        $this->setFlag('', self::FLAG_NO_PRE_DISPATCH, true);
        $this->setFlag('', self::FLAG_NO_POST_DISPATCH, true);

        return parent::preDispatch();
    }

    #[Maho\Config\Route(
        '/media/{path}',
        name: 'core.image.create',
        methods: ['GET', 'HEAD'],
        requirements: ['path' => '.+/cache/[0-9a-f]{12}/\d+/.+'],
    )]
    public function createAction(): void
    {
        $response = $this->getResponse();
        $path = (string) $this->getRequest()->getParam('path', '');
        $resizer = Mage::getSingleton('core/image_resizer');
        $binary = $resizer->createFileAtPath($path);
        if ($binary === null) {
            $response->setHeader('Cache-Control', 'no-store', true);
            $placeholder = $resizer->getPlaceholderUrl($path);
            if ($placeholder === null) {
                $response->setHttpResponseCode(404);
            } else {
                $response->setRedirect($placeholder);
            }
            return;
        }

        $response
            ->setHeader('Content-Type', new finfo(FILEINFO_MIME_TYPE)->buffer($binary) ?: 'application/octet-stream', true)
            ->setHeader('Content-Length', (string) strlen($binary), true)
            ->setHeader('Cache-Control', 'public, max-age=31536000', true)
            ->setBody($binary);
    }
}
