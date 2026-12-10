---
description: Let customers and guests download or delete their personal data (GDPR), and keep the proof of each terms and conditions text that a customer accepted.
admin_pages: [customer_privacy, checkout_agreement/edit, customer/edit]
---

# Privacy Center <span class="version-badge">v27.1+</span>

The Privacy Center answers the requests of the GDPR from the storefront. A customer or a guest asks for a copy of the personal data, or for its erasure. The store keeps the proof of each terms and conditions text that a customer accepted.

!!! warning "Not legal advice"
    The Privacy Center is a tool. It does not make a store compliant by itself. Confirm the periods, the texts and the process with your own counsel.

## Settings

The Privacy Center is on in a new store. Its settings are in **System > Configuration > Customers > Privacy Center**. To turn it off, set **General > Enabled** to **No**.

The Privacy Center needs two background processes:

- The cron of the store. It expires the old links, runs the erasures and deletes the old export files.
- The message queue. It writes the export files.

The customer account has a **Privacy Center** link, and the footer has a **Privacy Request** link to the form for guests at `/privacy/request`.

## What a customer can do

The **Privacy Center** of the customer account has three pages:

- **My Personal Data**: the customer asks for a copy of the data, and confirms the request with the link of an email. The link proves the email, so the export also holds the guest orders of that email. The customer then gets an email with a download link.
- **Terms and Conditions**: the terms that the customer accepted, with the version and the date. A customer accepts here the registration terms that wait for an acceptance.
- **Delete My Account**: the customer asks for the erasure of the account. An erasure always waits for the link of its confirmation email. The customer can cancel it until it runs.

![The Privacy Center of the customer account, with the My Personal Data, Terms and Conditions and Delete My Account cards](images/privacy-center-account.webp)

![The Terms and Conditions page of the Privacy Center, with each accepted text, its version and its date](images/privacy-center-terms.webp)

A guest uses the form at `/privacy/request`. The guest gives an email and the type of request, then confirms the request with the link of an email. A request for the email of a customer account is a request of that customer. The form gives the same answer for any email, so it does not tell who has an account.

![The Privacy Request form for guests, with the email and the type of request](images/privacy-request-form.webp)

## The export

The export is a ZIP file with two files:

- `data.html`, for a person to read.
- `data.json`, for another service to read.

![The My Personal Data page, with the sections of the export and the Request My Data button](images/privacy-center-data.webp)

It holds these sections:

- **Account**: the fields of the account, and a new email that waits for its confirmation link.
- **Address Book**.
- **Orders**: each order with its addresses, products, gift messages and coupon code. Each order also holds its invoices, its shipments with the tracking numbers, and its credit memos. An order holds only the comments that the customer saw on the storefront or got by email. A comment that only the staff saw stays out.
- **Downloadable Products**: the links of the orders, with the number of downloads.
- **Billing Agreements**.
- **Shopping Cart**: the open carts, with their products and addresses.
- **Product Reviews**: each review with its rating votes.
- **Product Tags**, **Wishlist** and **Product Alerts**.
- **Newsletter**: each subscription, and the newsletters that the store sent to it.
- **Browsing History**: the products that the customer viewed and compared, and the events that the reports read.
- **Sign-ins and Password Resets**: the time, the IP address and the browser of each visit log, and the password reset requests of the email.
- **Emails Sent**: the date, the subject and the recipients of each email in the email log. The text of the emails stays out.
- **Authorized Applications**: the OAuth applications that the customer let use the account.
- **Accepted Terms and Conditions** and **Privacy Requests**.
- The sections of other modules: the revocation requests, the social login links, the gift cards that the customer sent or received, the payment methods saved with PayPal, and the customer segments with their automated emails and coupons.

The orders, the carts, the newsletter subscriptions, the password reset requests, the emails and the revocation requests include the ones of the email without an account. The export never holds a password, a security token, a saved card number or the code of a gift card. A gift card that the customer sent shows no balance, because the balance belongs to the recipient. For a guest, the export holds the sections that the email finds: the orders, the carts, the newsletter subscription, the emails, the accepted terms, the revocation requests and the gift cards.

The download link works for the time in **Download Link Lifetime (Hours)**. Then the cron deletes the file.

## The erasure

An erasure runs when each of these conditions is true:

1. The owner of the email confirmed the request.
2. The cooling-off period of **Erasure Cooling-Off Period (Days)** ended.
3. A user approved the erasure, when **Erasures Need Approval** is **Yes**.
4. The customer has no open order. An order is open until it is complete, closed or canceled.

![The Delete My Account page, with what the erasure deletes, what the law keeps and a scheduled erasure](images/privacy-center-delete.webp)

The erasure deletes the customer account with its addresses, wishlist, carts, product alerts, newsletter subscription, saved PayPal payment methods and social login links. It deletes the gift messages of the carts, the visits of the customer with their IP address and browser, and the other logs that name the customer. It removes the name of the customer from the reviews, or deletes the reviews, as **Reviews of an Erased Customer** says.

The erasure also removes the data that no law requires from the records that it keeps:

- On the orders, it removes the IP address, the birth date and the gender.
- On the gift cards that the customer sent or received, it removes the name, the email and the message of the customer. The code and the balance stay, so the card keeps its value. A card whose email is not sent yet keeps its data until the email is sent.
- On the PayPal payment notifications that the store keeps, it removes the content of each notification that names the email.

The erasure keeps these records, because the law requires them:

- The orders, the invoices, the shipments and the credit memos, with the names, the email, the addresses, the phone and the VAT number. The orders also keep the values of the custom customer attributes, because a store can use one for invoice data, such as a fiscal code.
- The proof of each accepted terms and conditions text.
- The revocation requests, as the receipt of each withdrawal.
- The privacy request itself, as the proof of the erasure.

The customer gets an email when the erasure is complete.

## The other rights of the GDPR

The Privacy Center handles the right of access, the right to data portability (the `data.json` file of the export) and the right to erasure. The store answers the other rights with the pages that it already has:

- **Rectification**: the customer corrects the name, the email and the addresses in the customer account. A user corrects the other data, such as the address of an order, in the admin.
- **Objection to direct marketing**: the customer unsubscribes from the newsletter in the customer account, or with the link in each newsletter.
- **Withdrawal of a consent**: a terms and conditions text is the contract of an order or of an account, not a consent. The customer ends the contract of the account with an erasure. Do not use a terms and conditions text to ask for a consent that the customer can withdraw, such as for marketing. Use the newsletter subscription for marketing.

A customer who has another request, such as an objection to other processing, writes to the store. Answer it within one month, as for the other requests.

## Customers > Privacy Requests

This grid lists every request. The GDPR gives the store one month to answer a request. The **Reply By** column shows this date for each confirmed request that is still open. The date is orange in the last 7 days and red when it is late. Filter the column by **Due in 7 Days or Less** or by **Late**. Filter the **Status** column by **Awaiting Approval** to find the erasures that wait for your approval.

![Customers > Privacy Requests, with the Reply By column](images/privacy-requests-grid.webp)

The top of each admin page shows a notice when an erasure waits for your approval, or when a request needs an answer in 7 days or less. **View the requests** opens the grid with that filter. Only a user with access to **Customers > Privacy Requests** sees the notices.

![The notices about the privacy requests at the top of the dashboard](images/privacy-requests-notices.webp)

Open a request to act on it:

- **Approve**: the erasure runs at the end of its cooling-off period.
- **Export Now** or **Erase Now**: run the request now. **Erase Now** skips the cooling-off period and the open order check. You cannot undo an erasure.
- **Resend**: send a new confirmation link, or a new download link.
- **Download**: get the export file, to give it to the customer by another channel.
- **Reject**: refuse the request. Add the reason in a note, and tell the customer.

The **History** box shows each step of the request, with the result of each part of an erasure.

![A privacy request with the Approve Erasure, Erase Now and Reject buttons, the data of the request and its history](images/privacy-request-view.webp)

A customer who asks by letter or by phone gets a request from the **Privacy** tab of the customer page. Check the identity of the customer first: the request starts confirmed.

![The Privacy tab of the customer page, with the requests, the form for a new request and the accepted terms](images/privacy-customer-tab.webp)

## Versions of the terms and conditions

Each save of **Sales > Terms and Conditions** that changes the name, the checkbox text or the content makes a new version. The store keeps the text of each version, also after you delete the terms. The edit page lists the versions with the number of acceptances of each.

An HTML text can hold the directives of CMS pages. For example, `<a href="{{store url="privacy-policy"}}">privacy policy</a>` links the page of the store view that shows the text. A directive that loads a static block or a widget shows the current content of that block. A change to that content does not make a new version.

The version keeps the directive, not the content of the block or the widget. After a change to that content, the store cannot show the text that the customer accepted. Put the text that must stay as proof in the terms and conditions, not in a block.

The **Placement and Consent** box of the edit page has three settings:

- **Show in the Checkout**: the customer accepts the terms to place an order.
- **Show in the Registration Form**: the customer accepts the terms in the registration form. An account from the checkout, from Social Login or from a guest order does not use this form. A customer with no acceptance of the terms sees a notice in the customer account and accepts them there. An acceptance of the same terms in the checkout also counts.
- **Ask Again When the Text Changes**: with **Yes**, a customer who accepted an older version must accept the new version.

![The Placement and Consent box of a terms and conditions text, with its versions and the acceptances of each](images/terms-and-conditions-versions.webp)

The store saves an acceptance in the checkout, in the registration form, in the customer account and through the API. Each acceptance keeps the version, the date, the order, the IP address and the browser of the customer. The **Privacy** tab of the customer page lists them.
