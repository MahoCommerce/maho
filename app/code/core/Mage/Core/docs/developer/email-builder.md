---
title: Email builder for developers
description: How Maho turns the page builder HTML of a transactional email into an email that email clients show - the builder template type, the renderer, the theme values, the directives and the default template files.
---

# Email Builder

A transactional email template of the type **builder** (`Mage_Core_Model_Template::TYPE_BUILDER`, the value
`3`, `"builder"` in the REST API) holds the HTML that the page builder writes. It holds no layout and no CSS.
At send time, Maho turns it into an email in four steps:

1. `Maho\Email\Renderer::render()` converts the HTML into table HTML with inline styles, and puts it in a frame
   with the header and the footer of the store. The template directives stay as they are.
2. The template filter resolves the directives, as for any other template.
3. Emogrifier inlines `Renderer::getInlineCss()` into the HTML that the directives printed, such as the table of
   the order items. The inline styles of the renderer win over this CSS.
4. The mailer sends the result.

`Mage_Core_Model_Email_Template_Abstract::getEmailRenderer()` builds the renderer for the current store.

## The header and the footer

The frame has two parts:

- The document: the `<head>`, the font links, the conditional comments for Outlook and the centered table.
  `Renderer::render()` writes it, because the page builder cannot write a `<head>` or a comment.
- The header row and the footer row. Each one is a part of the frame:
  `Mage_Core_Model_Email_Template_Abstract::BUILDER_HEADER`, `BUILDER_FOOTER` and
  `BUILDER_NEWSLETTER_FOOTER`. A newsletter shows the newsletter footer in place of the footer.
  `getBuilderFooterPart()` of the template gives the footer part. `Mage_Newsletter_Model_Template` and
  `Mage_Newsletter_Model_Email` override it. To send a newsletter from your own code, use the model
  `newsletter/email`: it has the newsletter footer and the template filter of the newsletter.

`Mage_Core_Model_Email_Template_Abstract::getBuilderFrameText()` gets the content of a part for the current
store, in this order:

1. The email template whose ID is in the config path `design/email/builder_<part>`. The fields are under
   **System → Configuration → Design → Transactional Emails**, with a store view scope.
2. The default template `design_email_builder_<part>`, when the config has no ID or the template no longer
   exists. Its file is `template/email/builder/<part>.html` of the locale of the store, for example
   `app/locale/en_US/template/email/builder/footer.html`. A locale package translates these files, and a module
   or a theme package can replace them like any other email template file.

The three default templates are in `global/template/email` of the config, so **Load default template** of the
template page lists them. A template that starts from one of them keeps its code in `orig_template_code`.
`getOwnBuilderPart()` reads that code: the preview of such a template shows the part in its place in the frame,
around a sample content. The source model `adminhtml/system_config_source_email_template` lists such a template
only in the config field of its part, and leaves it out of every other email template field. `isValidForSend()`
is false for such a template, so `send()` does not send it as an email.

An empty block gives an empty row, and the renderer leaves an empty row out. The footer renders in 13px text, in
the `footerText` color and on the `footerBackground` of the theme. A template that another template includes
with `{{template config_path=...}}` or `{{include template=...}}` renders without the frame:
`getProcessedInclude()` of the email template and of the newsletter template gives its content only.

The default header prints the logo with `{{var logo_html}}`, which `getLogoHtml()` builds from `logo_url`,
`logo_alt`, `logo_width` and `logo_height`.

The config paths `design/email/header` and `design/email/footer` apply only to HTML templates, which include
them with `{{template config_path="..."}}`, because their templates open and close the whole document. The
admin no longer shows these two fields: every default template that included them is now a builder template.
A store that selected its own templates there keeps them, and its HTML templates still show them.

## The theme of an email

`Maho\Email\Theme` holds the values of one email: hex colors, sizes in px and font stacks with single quotes,
because email clients accept no CSS variables, no `oklch()`, no `calc()` and no `rem`.
`Mage_Core_Model_Design_Tokens::emailTheme()` builds it for a store:

1. `variablesOf()` reads the variables in `Theme::VARIABLES`. The `theme.css` of the skin theme of the store
   wins over the file `css/email-theme.json` of that theme, which wins over the `email-theme.json` of the
   default theme. `Maho\Email\CssVariables::ofRoot()` reads `theme.css`: it takes the variables that the file
   sets on the root element with no condition, so the values of the dark scheme are left out.
2. The design tokens that the store configures replace those values.
3. `Theme::fromVariables()` resolves `var()` references and converts each value. It reads hex, `rgb()`,
   `oklch()` and a `color-mix()` of two such colors. A value that it cannot convert takes the value of the
   default theme. A theme color without its `-content` color gets a text color that reads on it.

`./maho dev:frontend:theme:build` writes `email-theme.json` next to each `styles.css` that it compiles, with the
same reader. Commit the file with the bundle. No code searches a compiled bundle when the store sends an
email. A theme with a `src` folder that has no `email-theme.json` yet takes the values of the default theme
until its next build.

`emailFontStylesheets()` gives the font stylesheet of the skin theme (`fonts/stylesheet` in its `theme.xml`)
and the one that the store configures. The renderer links them for clients that load web fonts, and hides them
from Outlook.

## The HTML that the renderer reads

The renderer reads the HTML of the page builder: paragraphs, headings, lists, quotes, tables, dividers, images,
buttons (`a.btn` with the `btn-*` classes of color, style and size) and the `data-background` of a block. It
drops scripts, forms, media and other elements that email clients do not show. It ignores Tailwind classes.

## The blocks of the page builder

A block of the page builder is an element with a `data-type`, such as `div[data-type="maho-columns"]`. The
config lists the blocks of the email builder under `global/email_builder/blocks`. The renderer and the editor
both read this list through `Mage_Core_Model_Email_Builder`:

```xml
<global>
    <email_builder>
        <blocks>
            <columns>
                <data_type>maho-columns</data_type>
                <renderer>Maho\Email\Block\Columns</renderer>
                <editor_section>columns</editor_section>
                <editor_presets>2-equal,3-equal,sidebar-left,sidebar-right,wide-center</editor_presets>
            </columns>
        </blocks>
    </email_builder>
</global>
```

- `data_type` and `renderer` name the class that renders the element. The class implements
  `Maho\Email\BlockRenderer`. Its `render()` gets the element, the colors and the width of the place where the
  block renders, and the renderer of the email. `Renderer::renderBlocks()` renders the content of the block,
  `renderPanel()` renders it in a colored box, `layoutTable()` makes a table, and `$renderer->theme` gives the
  colors and the fonts. One instance renders every block of its type, so the class keeps no state.
- `editor_section` is the section of the Blocks pane that the editor shows for an email. `editor_presets` lists
  the items of the section that an email can use, by the first argument of their command. Without it, the editor
  shows every item of the section.
- A block with no `renderer`, such as `text`, is one that the renderer reads by its HTML tag.

Maho ships the columns (`Maho\Email\Block\Columns`, with the `data-preset` or the `grid-template-columns` of
the row) and the bento grid (`Maho\Email\Block\BentoGrid`, which puts the cells one under the other and is not
in the editor of an email). An element whose `data-type` has no renderer renders its content only.

To add a block from a module, declare it in the `config.xml` of the module with its own code, and add the
TipTap extension that writes the element.

A directive keeps its place:

- A directive in text or in an attribute stays there, such as `<a href="{{store url="customer/account/"}}">`.
- A paragraph that holds only directives that print blocks or that open or close a condition (`{{layout}}`,
  `{{block}}`, `{{widget}}`, `{{template}}`, `{{depend}}`, `{{if}}`, `{{else}}` and their closing tags) renders
  without its paragraph. So `<p>{{depend order.getIsNotVirtual()}}</p>` ... `<p>{{/depend}}</p>` wraps the
  blocks between them.
- Any directive that stands outside a paragraph renders without a paragraph. The page builder saves a directive
  that it shows as a block this way. Use it for a variable that prints block HTML, such as
  `{{var payment_html}}`.

## The variables of a template

The editor toolbar and the **Blocks** pane offer **Insert Variable**, and a double-click on a variable in the
content opens the same dialog, with that variable selected when the list holds it. The email template form points the editor at the
hidden fields `variables` and `template_variables` with `variable_groups_fields` in the editor config. The
dialog reads those fields on every open, so the variables of the template loaded in **Load default template**
(`orig_template_variables`) are available without restarting the editor, and the generic
`variable_window_url` stays off. When `variable_groups_fields` is absent, the editor reads the variables from
`variable_window_url` as the CMS content editor does.

## Default templates

A default template file declares the builder type in a header:

```html
<!--@subject {{var store.getFrontendName()}}: New Order # {{var order.increment_id}} @-->
<!--@vars
...
@-->
<!--@type builder @-->

<h1>Thank you for your order</h1>
<p>{{layout handle="sales_email_order_items" order=$order}}</p>
```

The header of the file decides the type, not the `<type>` of the template in `config.xml`. A language pack
that ships an HTML copy of the file keeps the HTML type, so its emails do not change. To move a translated
template to the email builder, translate the `en_US` file with its `@type` header.

The `<type>builder</type>` of a template in `config.xml` also works, for a module that ships its template only
in the builder format.

## Newsletters

A newsletter template (`Mage_Newsletter_Model_Template`) and a newsletter queue (`Mage_Newsletter_Model_Queue`)
take the builder type too. A queue copies the type of its template when the admin creates it, in
`newsletter_type`. The queue sends each email through `newsletter/email` with the builder type, so the
renderer, the header and the footer are the same as for a transactional email.

`{{include template="code"}}` in a newsletter gets the newsletter template with that code, in the preview and
in the email that the queue sends. When no newsletter template has that code, it gets the email template with
that code.

A new newsletter template starts with the file `newsletter_default.html` of the locale
(`Mage_Newsletter_Model_Template::DEFAULT_TEMPLATE_FILE`), which `loadDefault()` reads. Its `<!--@type builder @-->`
and `<!--@subject ... @-->` headers set the type and the subject. A language pack can ship its own copy.

The Preview pane of both newsletter forms uses the provider `newsletter`
(`Mage_Adminhtml_Model_Newsletter_Template_Preview`). It reads the `subject` and `text` fields of the form, and
renders with the template filter of the newsletter.

## The preview

The Preview pane of the page builder shows an email through the preview of the CMS editor. The provider
`email_template` (`Mage_Adminhtml_Model_Email_Template_Preview`) keeps the subject and the text of the posted
form. The storefront route `cms/preview/view` renders the draft in its store view as a builder template, and
sends the whole email as the page:

- The renderer makes the head of the document. The sanitizer of `core/input_filter_maliciousCode` cleans the
  body, as in the **Preview Template** window.
- The content goes between `Mage_Cms_Model_Preview::MARKER_START` and `MARKER_END`, and the page loads
  `mage/cms/preview-frame.js`, so the scroll position of the editor and of the preview stay together.

`getSampleVariables()` gives the variables of both previews. It builds a sample order in memory, with a sample
customer, two sample items, one address of each type, and an invoice, a shipment and a credit memo of that
order. No value comes from a record of the store: the preview page has no login, so it must never show real
data. `payment_html` is a sample title.
To add the variables of your own template, rewrite the class and extend `getSampleVariables()`.
