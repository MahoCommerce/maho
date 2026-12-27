---
description: Edit transactional emails and newsletters in the page builder, with the colors and fonts of the storefront theme, columns, buttons and images that every email client shows.
admin_pages: [system_email_template, newsletter_template, newsletter_queue]
---

# Email Builder

The email builder lets you edit a transactional email in the same page builder that edits CMS pages. You
write the content: headings, text, buttons, images and columns. Maho adds the rest when it sends the email:

- the layout that email clients need, such as Gmail, Apple Mail and Outlook,
- the colors, the fonts, the button style and the corner radius of the storefront theme of the store,
- a header above the content and a footer below it. By default, the header shows the email logo. The footer of a transactional email shows the store name, email address, phone number and
  hours, and the footer of a newsletter shows the link to unsubscribe.

So you do not write HTML or CSS, and each email matches the storefront of its store.

## Formats of a template

A template under **System → Transactional Emails** has one of these formats. The **Template Type** column of
the grid shows it.

- **Email Builder**: the page builder edits the content, and Maho lays it out with the storefront theme.
- **HTML**: the template holds the whole email as HTML, with its own layout and styles. The content opens in
  the source view. Templates that you made before the email builder keep this format.
- **Text**: a plain text email. **Convert to Plain Text** on an HTML template makes one.

A new template starts in the **Email Builder** format. The default templates for new accounts, orders,
invoices, shipments and credit memos use it too. When you load a default template, the template takes the
format of the default template.

## Make a template

1. Go to **System → Transactional Emails**, and click **Add**.
2. Under **Load default template**, select the template to start from, such as **New Order**, and click
   **Load Template**.
3. Enter a **Template Name**.
4. Edit the content in the page builder. Open the fullscreen view for the **Blocks** pane and the **Preview**
   pane.
5. Click **Insert Variable...** to add a value of the email, such as the order number or the name of the
   customer. You can also use **Insert Variable** in the editor toolbar or in the **Blocks** pane, and
   double-click a variable in the content to change it. Some variables print a whole block, such as
   **Order Items Grid**: put such a variable in its own paragraph.
6. Click **Preview Template** to see the email in a new window, with the theme of the default store view.
7. Click **Save**.
8. Select the template in the configuration of the email, for example under **System → Configuration → Sales
   Emails → Order → New Order Confirmation Template**.

![The default New Order template, loaded in the page builder](images/email-builder-edit.webp)

## Preview an email

In the fullscreen view, the **Preview** pane shows the email as the customer gets it, and it changes as you
edit. Above the email, it shows the subject.

- Select a store view at the top of the pane to see the email with the theme of that store view.
- Click the phone, tablet or desktop button to see the email at that width. On a phone, the columns go one
  under the other.

The preview fills the variables with sample data:

- a sample order with two sample products, totals, a shipping method and a payment method,
- a sample invoice, shipment and credit memo of that order, and a sample tracking number,
- a sample customer, Alex Sample, with a sample address.

The preview never shows a real order or a real customer of the store. The
**Preview Template** window uses the same sample data.

![The fullscreen view of the New Order template: the Blocks pane, the page builder and the Preview pane with a sample order](images/email-builder-preview.webp)

## What the page builder offers in an email

| Block | In the email |
|---|---|
| Heading, paragraph, list, quote, link | The fonts and the text color of the theme |
| Button | A button in the theme color that you select: primary, secondary, accent or neutral |
| Columns | Two or three columns, one under the other on a phone |
| Background of columns or of a cell | The muted, primary, secondary, accent or neutral color of the theme |
| Image | Never wider than the email. Set a width to make it smaller |
| Table | Cells with borders. The first row is a header when you make it one |
| Divider | A thin line |

The page builder does not offer blocks that email clients cannot show, such as bento grids, accordions and
slideshows.

## Newsletters

A newsletter template under **Newsletter → Newsletter Templates** has the same formats. A new newsletter
template starts in the **Email Builder** format, with a sample newsletter: a title, a button to the store and
two columns. Replace the sample text with your own. The link to unsubscribe is in the newsletter footer.

![A new newsletter template that starts with the sample newsletter in the page builder](images/email-builder-newsletter.webp)

**Convert to Email Builder** works as for a transactional email. When you queue a newsletter, the queue keeps
the format of its template, and the **Preview** pane of the queue form shows the newsletter with sample data.

![The fullscreen view of a newsletter, with the Preview pane that shows the header and the newsletter footer](images/email-builder-newsletter-preview.webp)

An HTML newsletter opens in the rich text editor, as before. If the editor cannot keep a part of its HTML, the
content stays in the source view, and a message names that part.

## Change the header and the footer

Every email builder email shows a header above the content. Below the content, a transactional email shows
the footer, and a newsletter shows the newsletter footer. Maho has a default for each one, in the language of
the store view:

- The default header shows the email logo as a link to the store. The logo, its alt text, its width and its
  height come from **System → Configuration → Design → Transactional Emails**.
- The default footer shows the store name, the email address, the phone number and the hours of the store.
- The default newsletter footer tells the subscriber why they get the email, and shows the link to unsubscribe.

To use your own header or footer, do these steps:

1. Go to **System → Transactional Emails**, and click **Add**.
2. In **Template**, select **Email Builder - Header**, **Email Builder - Footer** or **Email Builder - Newsletter
   Footer**, and click **Load Template**. The page builder shows the default content.
3. Type a **Template Name**, change the content, and click **Save**. The Preview pane shows your header or footer
   in its place, around a sample content.
4. Go to **System → Configuration → Design → Transactional Emails**.
5. Select your template in **Email Header**, **Email Footer** or **Newsletter Footer**.
6. Click **Save Config**.

![A footer template in the page builder](images/email-builder-footer.webp)

![The Email Header, Email Footer and Newsletter Footer fields of the configuration](images/email-builder-config.webp)

- To give a store view its own header or footer, change the scope to that store view, and select another template.
- To remove the header or the footer, use a template that has only an empty paragraph.
- If you delete the template, the email shows the default.
- Each of the three fields lists only the templates that start from its default. A header or footer template does
  not show in the template field of another email, such as **New Order Confirmation Template**.
- Maho does not send a header or footer template as an email of its own.
- The footer shows its text smaller, in the footer colors of the theme.
- A newsletter footer of your own needs a link to unsubscribe. Set the URL of the link to
  `{{store url="newsletter/subscriber/unsubscribe" id=$subscriber.id code=$subscriber.code}}`.

A template in the **HTML** format does not show this header and footer, because its HTML holds its own. To give
it the same header and footer, convert it to the email builder.

## Where the colors and fonts come from

Maho reads the colors and fonts from the storefront theme of each store view, in this order:

1. The theme settings under **System → Configuration → Design → Theme Settings** for the store view.
2. The `theme.css` file of the skin theme of the store view.
3. The default theme.

A change to the theme settings shows in the next email. Apple Mail and iOS Mail show the web fonts of the
theme. Gmail and Outlook show the next font of the font list of the theme, or Arial.

![The New Order email in the fashion and food themes, and in the food theme on a phone](images/email-builder-themes.webp)

## Change an email that you made before

A template that you made before the email builder keeps the **HTML** format, so it looks as it did. To move it
to the email builder, do one of these steps:

- Load the default template again in a new template.
- Open the template and click **Convert to Email Builder**. The page builder keeps only the content that it can
  edit, and you lose the layout of the HTML. To go back, click **Reset** before you save.

![A Share Wishlist template that a store saved in the HTML format, in the source view, with the Convert to Email Builder button](images/email-builder-convert.webp)

An email builder template does not change back to HTML.
