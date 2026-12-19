<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

/**
 * The Media Library sends the store parameter as a string in the query string or the body.
 */
it('returns the image markup when the store parameter is a string', function (): void {
    $helper = Mage::helper('cms/wysiwyg_images');
    $params = ['store' => '0', 'filename' => $helper->idEncode('abby.png'), 'alt' => 'ABBY'];
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/index.php/admin/cms_wysiwyg_images/onInsert', 'POST', $params),
    );
    $response = new Mage_Core_Controller_Response_Http();

    new Mage_Adminhtml_Cms_Wysiwyg_ImagesController($request, $response)->onInsertAction();

    expect((string) $response->getBody())->toContain('<img src=')->toContain('abby.png')->toContain('alt="ABBY"');
});
