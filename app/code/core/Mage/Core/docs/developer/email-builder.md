---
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
  `setBuilderFooter()` of the template selects the footer part: the newsletter template, the newsletter queue
  and the newsletter preview call it.

`Mage_Core_Model_Email_Template_Abstract::getBuilderFrameText()` gets the content of a part for the current
store, in this order:

1. The active CMS block whose identifier is in the config path `design/email/builder_<part>_block`. The backend
   model `adminhtml/system_config_backend_cms_block` refuses an identifier that no block has. The fields are under
   **System → Configuration → Design → Transactional Emails**, with a store view scope.
2. The file `template/email/builder/<part>.html` of the locale of the store, for example
   `app/locale/en_US/template/email/builder/footer.html`. A locale package translates these files, and a module
   or a theme package can replace them like any other email template file.

An empty block gives an empty row, and the renderer leaves an empty row out. The footer renders in 13px text, in
the `footerText` color and on the `footerBackground` of the theme. A template that another template includes
with `{{template config_path=...}}` renders without the frame.

The save sanitizer of a CMS block keeps a directive inside an attribute only when the CMS filter has that
directive, and `{{var}}` is not one of them. So the default header prints the logo with `{{var logo_html}}`,
which `getLogoHtml()` builds from `logo_url`, `logo_alt`, `logo_width` and `logo_height`, and the links of the
default footers use `{{config path="..."}}` and `{{store url="..."}}`. A block that starts from a copy of a
default file keeps its links.

The config paths `design/email/header` and `design/email/footer` apply only to HTML templates, which include
them with `{{template config_path="..."}}`, because their templates open and close the whole document. The
admin no longer shows these two fields: every default template that included them is now a builder template.
A store that selected its own templates there keeps them, and its HTML templates still show them.

## The theme of an email

`Maho\Email\Theme` holds the values of one email: hex colors, sizes in px and font stacks with single quotes,
because email clients accept no CSS variables, no `oklch()`, no `calc()` and no `rem`.
`Mage_Core_Model_Design_Tokens::emailTheme()` builds it for a store:

1. `variablesOf()` reads the variables in `Theme::VARIABLES` from the `theme.css` of the skin theme of the
   store, then from its compiled `styles.css`, then from the compiled `styles.css` of the default theme. It
   takes the first value of each variable, which is the light value.
2. The design tokens that the store configures replace those values.
3. `Theme::fromVariables()` resolves `var()` references and converts each value. It reads hex, `rgb()`,
   `oklch()` and a `color-mix()` of two such colors. A value that it cannot convert takes the value of the
   default theme. A theme color without its `-content` color gets a text color that reads on it.

`emailFontStylesheets()` gives the font stylesheet of the skin theme (`fonts/stylesheet` in its `theme.xml`)
and the one that the store configures. The renderer links them for clients that load web fonts, and hides them
from Outlook.

## The HTML that the renderer reads

The renderer reads the HTML of the page builder: paragraphs, headings, lists, quotes, tables, dividers, images,
buttons (`a.btn` with the `btn-*` classes of color, style and size), columns (`div[data-type="maho-columns"]`
with its `data-preset` or its `grid-template-columns`) and the `data-background` of a column row or of a
column. It flattens a bento grid into stacked cells, and drops scripts, forms, media and other elements that
email clients do not show. It ignores Tailwind classes.

A directive keeps its place:

- A directive in text or in an attribute stays there, such as `<a href="{{store url="customer/account/"}}">`.
- A paragraph that holds only directives that print blocks or that open or close a condition (`{{layout}}`,
  `{{block}}`, `{{widget}}`, `{{template}}`, `{{depend}}`, `{{if}}`, `{{else}}` and their closing tags) renders
  without its paragraph. So `<p>{{depend order.getIsNotVirtual()}}</p>` ... `<p>{{/depend}}</p>` wraps the
  blocks between them.
- Any directive that stands outside a paragraph renders without a paragraph. The page builder saves a directive
  that it shows as a block this way. Use it for a variable that prints block HTML, such as
  `{{var payment_html}}`.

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
`newsletter_type`. The queue sends each email through `core/email_template` with the builder type, so the
renderer, the header and the footer are the same as for a transactional email.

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

`getSampleVariables()` gives the variables of both previews. It takes the latest order of the store view, and
the latest invoice, shipment or credit memo when the template names one, such as `invoice=$invoice`. It puts a
sample customer in place of the real one, on the order and on its addresses, and it gives only the title of
the payment method as `payment_html`. The preview page has no login, so it must never show a real customer.
To add the variables of your own template, rewrite the class and extend `getSampleVariables()`.
