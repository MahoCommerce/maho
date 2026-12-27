<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

/**
 * The editor of a builder email inserts a variable of the template, and changes one with a double-click.
 */

const EMAIL_VARIABLES_ADMIN_USER = 'email-variables-admin';
const EMAIL_VARIABLES_ADMIN_PASSWORD = 'Password123!';
const EMAIL_VARIABLES_NAME = '{{config path="trans_email/ident_general/name"}}';
const EMAIL_VARIABLES_EMAIL = '{{config path="trans_email/ident_general/email"}}';
// No list of variables holds these two
const EMAIL_VARIABLES_UNLISTED = '{{customVar code=not_in_the_list}}';
const EMAIL_VARIABLES_BLOCK = '{{block type="core/template"}}';

beforeEach(function (): void {
    createBrowserAdmin(EMAIL_VARIABLES_ADMIN_USER, EMAIL_VARIABLES_ADMIN_PASSWORD);

    $this->template = Mage::getModel('core/email_template')
        ->setTemplateCode('Email variables ' . uniqid())
        ->setTemplateSubject('Variables')
        ->setTemplateType(Mage_Core_Model_Template::TYPE_BUILDER)
        ->setTemplateText('<p>Hi ' . EMAIL_VARIABLES_NAME . ' ' . EMAIL_VARIABLES_UNLISTED . ' ' . EMAIL_VARIABLES_BLOCK . '</p>')
        ->save();
});

afterEach(function (): void {
    deleteBrowserAdmin(EMAIL_VARIABLES_ADMIN_USER);
    $this->template->delete();
});

function visitEmailVariablesPage(string $path): object
{
    $page = adminLoginAndVisit(EMAIL_VARIABLES_ADMIN_USER, EMAIL_VARIABLES_ADMIN_PASSWORD, $path, '#template_code');
    waitForScript($page, '!!window.tiptapEditors?.get("template_text")?.editor', 15);
    return $page;
}

/** The directives of the editor content, joined with a space. */
function emailVariablesDirectives(object $page): string
{
    return $page->script(<<<'JS'
        (() => {
            const directives = [];
            window.tiptapEditors.get("template_text").editor.state.doc.descendants((node) => {
                if (node.attrs.directiveObj) directives.push(node.attrs.directiveObj.source);
            });
            return directives.join(" ");
        })()
        JS);
}

function doubleClickEmailVariable(object $page, string $directive): void
{
    $source = json_encode($directive, JSON_THROW_ON_ERROR);
    $page->script(<<<JS
        (() => {
            const editor = window.tiptapEditors.get("template_text").editor;
            editor.state.doc.descendants((node, pos) => {
                if (node.attrs.directiveObj?.source !== {$source}) return;
                editor.commands.setNodeSelection(pos);
                editor.view.nodeDOM(pos).dispatchEvent(new MouseEvent("dblclick", { bubbles: true }));
            });
        })()
        JS);
    waitForScript($page, '!!document.getElementById("variables-chooser-ok")');
}

function confirmEmailVariable(object $page, ?string $directive = null): void
{
    if ($directive !== null) {
        $value = json_encode($directive, JSON_THROW_ON_ERROR);
        $page->script("[...document.querySelectorAll('#variables-chooser input[name=variable]')].find((input) => input.value === {$value}).checked = true");
    }
    $page->script('document.getElementById("variables-chooser-ok").click()');
    waitForScript($page, '!document.getElementById("variables-chooser")');
}

it('changes a variable with a double-click, and keeps it when no variable is selected', function (): void {
    $page = visitEmailVariablesPage('/admin/system_email_template/edit/id/' . $this->template->getId());

    doubleClickEmailVariable($page, EMAIL_VARIABLES_UNLISTED);
    confirmEmailVariable($page);
    expect(emailVariablesDirectives($page))->toBe(implode(' ', [EMAIL_VARIABLES_NAME, EMAIL_VARIABLES_UNLISTED, EMAIL_VARIABLES_BLOCK]));

    doubleClickEmailVariable($page, EMAIL_VARIABLES_NAME);
    expect($page->script('document.querySelector("#variables-chooser input[name=variable]:checked")?.value'))
        ->toBe(EMAIL_VARIABLES_NAME);
    confirmEmailVariable($page, EMAIL_VARIABLES_EMAIL);
    expect(emailVariablesDirectives($page))->toBe(implode(' ', [EMAIL_VARIABLES_EMAIL, EMAIL_VARIABLES_UNLISTED, EMAIL_VARIABLES_BLOCK]));

    doubleClickEmailVariable($page, EMAIL_VARIABLES_BLOCK);
});

it('inserts a variable of a loaded default template from the editor toolbar', function (): void {
    $page = visitEmailVariablesPage('/admin/system_email_template/new');

    $page->script('document.getElementById("template_select").value = "customer_create_account_email_template"');
    $page->script('templateControl.load()');
    waitForScript($page, 'document.getElementById("template_variables").value !== ""', 15);
    $page->script('window.tiptapEditors.get("template_text").editor.commands.setContent("<p></p>")');
    $page->script('document.querySelector(\'button[data-command="insertMahoVariable"]\').click()');
    waitForScript($page, '!!document.getElementById("variables-chooser-ok")');

    confirmEmailVariable($page, '{{htmlescape var=$customer.name}}');
    expect(emailVariablesDirectives($page))->toBe('{{htmlescape var=$customer.name}}');

    doubleClickEmailVariable($page, '{{htmlescape var=$customer.name}}');
    expect($page->script('document.querySelector("#variables-chooser input[name=variable]:checked")?.value'))
        ->toBe('{{htmlescape var=$customer.name}}');
});

it('shows no alert when the editor has no variables', function (): void {
    $page = visitEmailVariablesPage('/admin/system_email_template/edit/id/' . $this->template->getId());

    // The email template editor has no variable URL, so empty fields leave it with no variables
    $page->script(<<<'JS'
        (() => {
            document.getElementById("variables").value = "[]";
            document.getElementById("template_variables").value = "[]";
            window.variableAlerts = 0;
            window.alert = () => window.variableAlerts++;
            window.tiptapEditors.get("template_text").editor.commands.insertMahoVariable();
        })()
        JS);

    expect($page->script('window.variableAlerts'))->toBe(0);
});
