<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

afterEach(function (): void {
    Mage::unregister('_singleton/admin/session');
});

it('shows Insert Widget and Insert Variable in the catalog editor only to a role that can use them', function (array $allowed, bool $widgets, bool $variables): void {
    $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
    $session->method('isAllowed')->willReturnCallback(static fn(string $resource): bool => in_array($resource, $allowed, true));
    Mage::unregister('_singleton/admin/session');
    Mage::register('_singleton/admin/session', $session);

    $block = Mage::app()->getLayout()->createBlock('adminhtml/catalog_helper_form_wysiwyg_content', '', [
        'editor_element_id' => 'description_editor',
    ]);
    new ReflectionMethod($block, '_prepareForm')->invoke($block);
    $config = $block->getForm()->getElement('description_editor')->getData('config');

    expect($config->getData('add_widgets'))->toBe($widgets)
        ->and($config->getData('add_variables'))->toBe($variables);
})->with([
    'catalog only' => [[], false, false],
    'with widgets' => [['cms/widget_instance'], true, false],
    'with variables' => [['system/variable'], false, true],
]);
