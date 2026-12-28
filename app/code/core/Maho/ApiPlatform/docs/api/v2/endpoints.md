---
description: Full REST endpoint catalogue for the Maho v2 API - auth, store config, products, customers, orders, and more, all under the /api/rest/v2 prefix.
---

# REST Endpoints <span class="version-badge">v26.7+</span>

This page is the **REST v2** reference. The same resources are available over GraphQL - for the query and mutation field names, arguments, and examples, see the [GraphQL reference](graphql.md).

All paths below are relative to the **`/api/rest/v2`** prefix: `GET /products` means `GET https://your-domain.com/api/rest/v2/products`.

### Auth

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/auth/token` | None | Get JWT token (`grant_type`: `customer`/`magic_link`/`client_credentials`/`api_user`) |
| POST | `/auth/refresh` | Bearer JWT | Refresh JWT token (current token sent via `Authorization` header) |
| POST | `/auth/logout` | Bearer JWT | Revoke the current token |

"Current customer" and password reset are part of the Customer resource, see [Customers](#customers).

---

### Store Configuration

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/store-config` | None | Get store configuration for the current store |
| GET | `/{storeCode}/config` | None | Get store configuration for a specific store code |
| GET | `/stores` | None | List all active stores and websites |
| GET | `/stores/{id}` | None | Get a single store by ID |
| GET | `/stores/currencies` | None | List allowed currencies |
| POST | `/stores/switch/{storeCode}` | None | Switch store context |

Country listings live under [Directory](#directory) (`/countries`).

---

### Products & Catalog

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/products` | None | List products (paginated) |
| GET | `/products/{id}` | None | Get product by ID |
| POST | `/products` | Admin/API | Create product |
| PATCH | `/products/{id}` <span class="version-badge">v27.1+</span> | Admin/API | Change some fields of a product |
| PUT | `/products/{id}` | Admin/API | Replace a product |
| DELETE | `/products/{id}` | Admin/API | Delete product |

**Replace a product** <span class="version-badge">v27.1+</span>**:** a `PUT` gives the same product as a `POST` of the same body. For example, a product without `categoryIds` is in no category, and one without `attributeSetId` gets the default attribute set. These parts stay:

- The stock, when the body has no `stockQty` and no `stockData`. The stock is a record of its own: change it with `PATCH /inventory/{sku}`.
- The records below the product: images, custom options, bundle options, downloadable links, tier prices, group prices and linked products.
- The type. A `type` that is not the type of the product gives a 422.

**Store views** <span class="version-badge">v27.1+</span>**:** with `?store=`, `null` in a `PATCH` of a product or a category removes the value of the store view, as `useDefault` does. A `PUT` removes the store view value of each field that the body leaves out. The fields with one value for all store views, such as the SKU, stay.

**Fast update:** the `X-Fast-Update: true` header or `?fast=true` works with `PATCH` only. A `PUT` always saves the product.

**Sub-resources** (parent path parameter is `{productId}` throughout):

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET / POST | `/products/{productId}/media` | GET=None, POST=Admin/API | Product images |
| PATCH / PUT / DELETE | `/products/{productId}/media/{id}` <span class="version-badge">v27.1+</span> | Admin/API | Change / replace / remove an image: `label`, `position`, `disabled`, `types`. The file cannot change. `types` is the list of all the roles of the image, so an empty list removes its role |
| GET / POST / DELETE | `/products/{productId}/tier-prices` | Admin/API | Tier pricing (POST replaces, DELETE clears all) |
| GET / POST | `/products/{productId}/custom-options` | GET=None, POST=Admin/API | Custom options, with the titles of the store view of the request. A POST with `?store=` or `X-Store-Code` <span class="version-badge">v27.1+</span> saves the title as the default title and as the title of that store view. The entries of `values` in a POST have no `id` |
| PATCH / PUT / DELETE | `/products/{productId}/custom-options/{id}` | Admin/API | Change / replace / remove a custom option. A PATCH or a PUT with `?store=` or `X-Store-Code` <span class="version-badge">v27.1+</span> writes only the titles of that store view: `title`, and the `title` of each entry of `values`, which names its value by `id`. A change of another field gives a 422. `"useDefault": ["title"]`, on the option or on an entry of `values` with its `id`, removes the title of that store view, so the store view shows the default title; it wins over a `title` in the same object, and another code, or `useDefault` without a store view, gives a 422. A PUT in a store view removes each title that it leaves out. Without a store view, `values` <span class="version-badge">v27.1+</span> is the list of values after the write: an entry with the `id` of a value changes that value, which keeps its `id` and its store view titles (a PATCH keeps the fields that the entry leaves out, a PUT resets them); an entry without `id` adds a value; a value that the list leaves out is deleted. An `id` that is not a value of this option, or that the list repeats, gives a 422 |
| GET | `/custom-option-file/{optionId}/{key}` | None | Download the file that a shopper uploaded for a file option. A wrong key gives a 403, an option that is not a file option a 404 |
| GET / POST | `/products/{productId}/bundle-options` | GET=None, POST=Admin/API | Bundle product options |
| PATCH / PUT / DELETE | `/products/{productId}/bundle-options/{id}` | Admin/API | Change / replace / remove a bundle option. `selections` <span class="version-badge">v27.1+</span> is the list of selections after the write: an entry with the `selectionId` of a selection changes that selection (a PATCH keeps the fields that the entry leaves out, a PUT resets them), an entry without it adds a selection and needs a `productId`, and a selection that the list leaves out is deleted |
| GET / PUT | `/products/{productId}/configurable` | GET=None, PUT=Admin/API | Read super-attributes + child IDs / set them all |
| POST | `/products/{productId}/configurable/children` | Admin/API | Add a child product (body: `{childId: int}`) |
| DELETE | `/products/{productId}/configurable/children/{childId}` | Admin/API | Remove a child product |
| GET / POST | `/products/{productId}/downloadable-links` | GET=None, POST=Admin/API | Downloadable links. `linkUrl` is null without an admin or API token that can read products |
| PATCH / PUT / DELETE | `/products/{productId}/downloadable-links/{id}` <span class="version-badge">v27.1+</span> | Admin/API | Change / replace / remove a downloadable link |
| GET / POST / PUT | `/products/{productId}/grouped` | GET=None, writes=Admin/API | Grouped product links (PUT replaces all) |
| DELETE | `/products/{productId}/grouped/{childProductId}` | Admin/API | Remove a grouped child |
| GET / POST / PUT | `/products/{productId}/links/related` | GET=None, writes=Admin/API | Related products (POST adds one, PUT replaces all) |
| DELETE | `/products/{productId}/links/related/{linkedProductId}` | Admin/API | Remove a related link |
| GET / POST / PUT | `/products/{productId}/links/cross-sell` | GET=None, writes=Admin/API | Cross-sell links (POST adds one, PUT replaces all) |
| DELETE | `/products/{productId}/links/cross-sell/{linkedProductId}` | Admin/API | Remove a cross-sell link |
| GET / POST / PUT | `/products/{productId}/links/up-sell` | GET=None, writes=Admin/API | Up-sell links (POST adds one, PUT replaces all) |
| DELETE | `/products/{productId}/links/up-sell/{linkedProductId}` | Admin/API | Remove an up-sell link |
| GET / POST | `/products/{productId}/reviews` | GET=None, POST=Customer | Reviews for a product |

The product sub-resources and the admin product page use the same rules. A tier price or a group price needs a price of 0 or more, a website and a customer group that exist, and one row for each website, group and quantity. A tier price needs a quantity above 0. An uploaded image goes through the checks of the admin upload: a known image type, the maximum size of `catalog/product_image/max_dimension`, and a new copy of the pixels. A grouped child, a configurable child and a bundle selection need a product of an allowed type. A super attribute needs the global scope, a list of options and "Use To Create Configurable Product", and it must be in the attribute set of the product. A problem in the body gives a 422 with `details.errors`. A DELETE of a link, a grouped child or a configurable child that does not exist gives a 404. A token restricted to some stores keeps the prices of the other websites when it replaces or deletes tier prices or group prices.

A guest and a customer read what the storefront of the store shows. A product by `urlKey` must be enabled, visible in the catalog or the search, and in the website of the store. A `categoryId` filter of `/products` and of `/layered-filters` needs a category that is active and in the tree of the root category of the store; for another category the list is empty. The links of a product and its embedded `relatedProducts`, `crosssellProducts` and `upsellProducts` list only the linked products that are enabled, visible in the catalog and in the website of the store, and in stock when the store hides products that are out of stock. The reviews of a product, and one review, give a 404 when the storefront does not show the product, except to the author of the review. An admin token or a token with the products grant reads all the links of a product. A product search with `search` counts the term in the Search Terms report, as the search of the storefront does.

**Layered navigation:**

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/layered-filters` | None | Get layered navigation filters |

**Attributes and attribute sets** of every entity type <span class="version-badge">v27.1+</span>:

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/attributes?entityType=…` | Admin/API | List the attributes of an entity type with their settings, their options and the attribute sets that hold them. Filters: `search` and `code` |
| POST | `/attributes` | Admin/API | Create an attribute. Body: `entityType`, `attributeCode`, `frontendLabel`, `frontendInput` and the settings of the entity type |
| GET / PATCH / DELETE | `/attributes/{id}` | Admin/API | Read, change or delete one attribute |
| POST | `/attributes/{id}/options` | Admin/API | Add an option to a dropdown or a multiselect. Body: `label`, `sortOrder`, `isDefault`, `storeLabels` |
| PATCH / DELETE | `/attributes/{id}/options/{optionId}` | Admin/API | Change or delete an option |
| GET | `/attribute-sets?entityType=…` | Admin/API | List the attribute sets of an entity type, with their groups and attributes |
| POST | `/attribute-sets` | Admin/API | Create a set. Body: `entityType`, `name`, `skeletonId` (the set to copy, default: the default set) |
| GET / PATCH / DELETE | `/attribute-sets/{id}` | Admin/API | Read, rename or delete a set |
| POST | `/attribute-sets/{id}/groups` | Admin/API | Add a group. Body: `name`, `sortOrder`, `labels` |
| PATCH / DELETE | `/attribute-sets/{id}/groups/{groupId}` | Admin/API | Change or delete a group |
| POST | `/attribute-sets/{id}/attributes` | Admin/API | Put an attribute into a group, or move it. Body: `attributeId` or `attributeCode`, `groupId` or `groupName`, `sortOrder` |
| DELETE | `/attribute-sets/{id}/attributes/{attributeId}` | Admin/API | Take an attribute out of a set |

- `entityType` is `catalog_product`, `catalog_category`, `customer`, `customer_address`, `cms_page`, `blog_post` or `blog_category`. A list and a create need it. The other paths take it from the record.
- Products list every attribute. The other entity types list only the attributes that an admin added, as **System > Attributes** does. The ID of a system attribute of these types is a 404.
- Each entity type has the settings of its admin page. A field of another entity type is a 422 that names the field, and a read leaves it out.
- `id`, `backendType`, `isUserDefined`, `options` and `attributeSets` of an attribute are read-only. A PATCH can send back the value that a read returned, and another value is a 400 that names the field. The labels in `options` are the labels of the store view of the request, so use the same `?store=` for the read and the PATCH.
- `labels` of a group, and `storeLabels` of an attribute or an option, are objects of store view ID to label: `{"2": "Farbe"}`. A PATCH changes only the store views in the object, and `null` removes a label.
- A CMS page has one set, so a create or a delete of a CMS page set is a 409. The default set of an entity type cannot be deleted. A delete of a product set deletes its products. The categories, blog posts and blog categories of a deleted set move to the default set. The customer groups of a deleted customer or address set use the default set, and the customers keep their values.
- A group that holds a system attribute cannot be deleted, and a system attribute cannot leave a set: 409.
- An admin token needs the ACL resource of the admin page of the entity type. A service token needs the permission of the entity type, such as `attributes/customer.write` or `attribute-sets/catalog_product.read`. `attributes/all` and `attribute-sets/all` cover every entity type, also the types of other modules. A service token with a store restriction can read, but it gets a 403 for each write, because an attribute and a set belong to all stores.

The product write endpoints additionally accept `attributeSetId`, `taxClassId`, and a `customAttributes` map (`{attribute_code: value}`) of the user-defined attributes without a dedicated field, in the attribute set of the product. A system attribute or an unknown code is a 422. A read returns the same map.

**Fields of the storefront customer forms** <span class="version-badge">v27.1+</span>:

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/customer-forms/{form}` | Public | List the custom fields that a storefront form (`customer_account_create`, `customer_account_edit`, `checkout_register`, `customer_address_edit` or `customer_register_address`) shows to the customer group of the caller: label in the store view, input type, options, required flag and group title |

The `customAttributes` field of products, categories, customers, addresses, CMS pages, blog posts and blog categories holds the user-defined attributes only, and a read returns the same shape that a write takes: a dropdown is an option ID, a multiselect a list of option IDs, a Yes/No a boolean, a number an integer or a float, and a date `Y-m-d`. An error of a value names the field `customAttributes.<code>`. The OpenAPI document and the MCP tools list each attribute of the entity type as a typed property of `customAttributes`, with the option IDs of a dropdown as an enum. An order address also has the read-only `customAttributeLabels`: the option labels that the customer saw. On customers, addresses and carts, a customer token or a guest reads and writes only the attributes of the storefront forms: registration, account edit, and address book and checkout. The cart address setters and the addresses in the place-order body take `customAttributes` too, and must send each required attribute of the Address Book and Checkout form.

---

### Categories

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/categories` | None | List categories (tree) |
| GET | `/categories/{id}` | None | Get category by ID |
| POST | `/categories` | Admin/API | Create category |
| PATCH | `/categories/{id}` <span class="version-badge">v27.1+</span> | Admin/API | Change some fields of a category |
| PUT | `/categories/{id}` | Admin/API | Replace a category |
| DELETE | `/categories/{id}` | Admin/API | Delete category |

**Replace a category** <span class="version-badge">v27.1+</span>**:** a `PUT` needs `parentId`, because a category without one must not move to the root of the store. The `position` and the `productPositions` stay when the body leaves them out.

---

### Cart (Authenticated)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/carts/{id}` | Customer/Admin/API | Get a cart by numeric ID (ownership enforced via `verifyCartAccess()`) |
| POST | `/carts` | Customer/Admin/API | Create a new cart for the authenticated customer |
| POST | `/carts/{id}/items` | Customer/Admin/API | Add item to cart |
| PUT | `/carts/{id}/items/{itemId}` | Customer/Admin/API | Update cart item quantity |
| DELETE | `/carts/{id}/items/{itemId}` | Customer/Admin/API | Remove cart item |
| GET | `/carts/{id}/totals` | Customer/Admin/API | Get cart totals |
| POST | `/carts/{id}/coupon` | Customer/Admin/API | Apply coupon code |
| DELETE | `/carts/{id}/coupon` | Customer/Admin/API | Remove coupon |
| POST | `/carts/{id}/giftcards` | Customer/Admin/API | Apply gift card |
| DELETE | `/carts/{id}/giftcards/{code}` | Customer/Admin/API | Remove gift card |
| POST | `/carts/{id}/shipping-methods` | Customer/Admin/API | Get available shipping methods |
| GET | `/carts/{id}/payment-methods` | Customer/Admin/API | Get available payment methods |
| POST | `/carts/{id}/place-order` | Customer/Admin/API | Place an order from the authenticated cart |
| PUT | `/carts/{id}/gift-message` | Customer/Admin/API | Set the cart-level gift message |
| DELETE | `/carts/{id}/gift-message` | Customer/Admin/API | Remove the cart-level gift message |
| PUT | `/carts/{id}/items/{itemId}/gift-message` | Customer/Admin/API | Set a per-item gift message |
| DELETE | `/carts/{id}/items/{itemId}/gift-message` | Customer/Admin/API | Remove a per-item gift message |

The checkout sub-resources mirror the guest-cart flow so a logged-in customer can complete checkout entirely over REST. Gift messages require the `sales/gift_options/*` store config to be enabled; the body is `{sender, recipient, message}`. There is no separate gift-message resource - it is a sub-resource of the cart (`/carts/{id}/gift-message`).

---

### Guest Cart

`{id}` is the masked cart ID returned by `POST /guest-carts`.

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/guest-carts` | None | Create a guest cart |
| GET | `/guest-carts/{id}` | None | Get a guest cart by masked ID |
| POST | `/guest-carts/{id}/items` | None | Add item to cart |
| PUT | `/guest-carts/{id}/items/{itemId}` | None | Update cart item quantity |
| DELETE | `/guest-carts/{id}/items/{itemId}` | None | Remove cart item |
| GET | `/guest-carts/{id}/totals` | None | Get cart totals |
| POST | `/guest-carts/{id}/coupon` | None | Apply coupon code |
| DELETE | `/guest-carts/{id}/coupon` | None | Remove coupon |
| POST | `/guest-carts/{id}/giftcards` | None | Apply gift card |
| DELETE | `/guest-carts/{id}/giftcards/{code}` | None | Remove gift card |
| POST | `/guest-carts/{id}/shipping-methods` | None | Get available shipping methods |
| GET | `/guest-carts/{id}/payment-methods` | None | Get available payment methods |
| PUT / DELETE | `/guest-carts/{id}/gift-message` | None | Set / remove the cart-level gift message |
| PUT / DELETE | `/guest-carts/{id}/items/{itemId}/gift-message` | None | Set / remove a per-item gift message |
| POST | `/guest-carts/{id}/place-order` | None | Place order from guest cart |

The cart page and the checkout of the storefront and the API use the same rules for an item, a shipping estimate, an address, a shipping method, a payment method, a coupon, a gift card, a gift message and a guest order:

- An item must be a product that is enabled and in the website of the cart. A guest or customer token can add only a product that the storefront shows. An admin token and an API token with the `carts/write` grant can also add a product that the storefront does not show, as the admin order create does. A product that is not available gives a 422.
- A simple product that the storefront does not show, a variant of a configurable product, goes to the cart as its configurable parent, on the storefront, in the admin order create and on the API.
- Without `qty`, the item gets the default qty of the product. A qty must be above 0 and at most the maximum sale qty of the product, else the API gives a 422. A new line below the minimum sale qty of its product gets the minimum.
- Only an admin token or an API token with the `carts/write` grant can send `customPrice`. A guest or customer token gets a 403.
- A `shipping-methods` request with an `address` keeps only the country, the region, the postcode and the city of the address on the cart, as the estimate of the cart page does. An unknown country gives a 422 with `countryId` in `details.errors`. Set the full address with `shipping-address`.
- A `shipping-address`, a `billing-address` and the addresses of a place-order body take `firstName`, `lastName`, `street`, `city`, `region` or `regionId`, `postcode`, `countryId`, `telephone`, `company`, `prefix`, `middleName`, `suffix`, `vatId` and `saveInAddressBook`. They get the checks of the address form of the checkout: each field that the store makes required, and the length and the format of each field. An address that is not valid gives a 422 with one entry in `details.errors` for each problem. The entry names the field as the body names it, such as `firstName`, or `shippingAddress.firstName` in a place-order body. A problem of the whole address names the field `address`. The cart keeps the text of an address without HTML tags.
- A `shipping-method` needs a rate of the address of the cart, and the carrier of the rate must not give an error, else the API gives a 422.
- A `payment-method` must be available for the cart and must accept the `additionalData`, as on the checkout of the storefront. The API refuses a card method, and drops each `cc_*` key, each PayPal ID and each value that is not a string or a number from `additionalData`.
- A coupon needs a cart with items: an empty cart gives a 409. An empty code gives a 422 with `couponCode` in `details.errors`. A code that does not exist or does not apply gives a 422, and the cart keeps the coupon that it had.
- Each client can try `system/rate_limit/coupon_validate` coupon codes and `system/rate_limit/giftcard_balance` gift card codes in one minute, on the cart page and on the API together. A client over a limit gets a 429 with a `Retry-After` header. An admin token and an API token with the `carts/write` grant have no limit.
- A gift message that the store does not allow gives a 422. The checkout of the storefront leaves such a message out and goes on.
- A guest order in a store that does not allow guest checkout gives a 403.

---

### Customers

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/customers` | Admin/API | List customers |
| GET | `/customers/{id}` | Customer/Admin/API | Get customer by ID |
| POST | `/customers` | None | Register a customer |
| PATCH | `/customers/me` | Customer/API | Change some fields of the current customer profile |
| PUT | `/customers/me` | Customer/API | Replace the current customer profile |
| POST | `/customers/me/password` | Customer/API | Change password |
| GET | `/customers/me` | Customer/API | Get current authenticated customer |
| GET | `/customers/me/orders` | Customer/API | List own orders |
| GET | `/customers/me/reviews` | Customer/API | List own reviews |
| POST | `/customers/forgot-password` | None | Request password reset email |
| POST | `/customers/reset-password` | None | Reset password with token |
| POST | `/customers/create-from-order` | None | Create a customer account from a placed guest order |
| POST | `/customers/magic-link` | None | Request an email with a login link (`email`) |
| POST | `/customers/confirm` | None | Confirm an account with the values of the confirmation email (`customerId`, `key`) |
| POST | `/customers/confirmation-link` | None | Send the confirmation email again (`email`, `captchaToken`) |
| POST | `/customers/email-change/confirm` | None | Change the email with the token of the link that confirms a new email (`token`). The answer is a 204 |
| POST | `/customers/me/two-factor/secret` | Customer | Get the secret for the authenticator app (`twofaSecret` in the answer) |
| POST | `/customers/me/two-factor` | Customer | Turn two-factor authentication on or off (`currentPassword`, `twofaEnabled`, `twofaCode`) |

**CAPTCHA:** `POST /customers` (registration), `POST /customers/forgot-password` and `POST /customers/confirmation-link`, and the `forgotPasswordCustomer` and `sendConfirmationLinkCustomer` mutations, use the same CAPTCHA as the forms of the storefront. When the CAPTCHA of the store is on, send the solved token in `captchaToken`. An admin token, or a service token with a `customers` permission, needs no token, because the admin asks no CAPTCHA. A missing or refused token gives a 422 with an entry for `captchaToken` in `details.errors`. `GET /contact/config` gives the provider and the challenge URL for the widget (see [Contact](#contact)). Each of these operations also has the rate limit of the storefront form, so a client over a limit gets a 429 with a `Retry-After` header.

**Customer accounts turned off:** when **System > Configuration > Customers > Customer Configuration > Enable Customer Accounts in Frontend** is **No**, the customer flows of the API give a 403: the registration, the `customer` and `magic_link` grants of `/auth/token`, the GraphQL login, the magic link request and the social sign-in. An admin token or a service token still creates and updates customers. An observer of the `customer_registration_is_allowed` event that refuses a registration gives a 403 on `POST /customers` too.

**Account that is not active:** a customer with `isActive` set to `false` cannot log in. The `customer` and `magic_link` grants, the GraphQL login and the social sign-in give a 403, and `/auth/refresh` gives a 401.

**Profile update:** `PATCH /customers/me`, `PUT /customers/me` and the `updateCustomer` mutation need `currentPassword` when the request changes the email. Without it, the answer is a 422 with an entry for `current_password` in `details.errors`. When the request sends `currentPassword` for another change, the API checks it too. A store that registers customers without a password does not ask for it.

**Password reset:** a website that takes a magic link only (the **No Password** mode of [Magic Link Authentication](../../user-guide/magic-link-authentication.md)) refuses `POST /customers/forgot-password` and `POST /customers/reset-password`, and the `forgotPasswordCustomer` and `resetPasswordCustomer` mutations, with a 403. A reset link that the store sent before does not work either.

**Email change:** a new email in `PATCH /customers/me`, in `PUT /customers/me` or in the `updateCustomer` mutation does not change the account at once. The account keeps the old email, `pendingEmail` holds the new one, and the store emails a link to the new email. The other changes of the request apply at once. Another customer of the website with the new email gives a 409. The link opens the storefront with a `token` parameter, and the link works once for 24 hours. A headless storefront sends that value to `POST /customers/email-change/confirm`, or to the `confirmEmailChangeCustomer` mutation. A token that is not valid, that a request already used or that expired gives a 422. When another customer took the email after the request, the answer is a 409. After the change, the storefront sessions of the customer end, the password reset link stops working, and the old email gets a notice. `GET /customers/me` returns `pendingEmail` until the customer opens the link or the link expires.

**Staff update:** `PATCH /customers/{id}` changes the fields in the body. `PUT /customers/{id}` replaces the customer: without `groupId`, the customer gets the default group of the store. The website and the password stay. Both apply the checks of the admin customer form: the first name, the last name and the email must not be empty, and a required date of birth, tax number or gender must have a value. A problem gives a 422 with the messages in `details.errors`.

**Confirmation:** the registration sends an email with a link that has the customer ID (`id`) and the key (`key`). `POST /customers/confirm` takes both values. It sends the welcome email of a confirmed account, and the answer has only the `id` of the customer. A wrong key gives a 422, and each wrong key counts in the **Reset password** rate limit. `POST /customers/confirmation-link` sends the email again. Its answer is the same whether an account waits for a confirmation or not.

**Magic link:** `POST /customers/magic-link` emails a login link when **Magic Link Login** is enabled, and gives a 404 when it is not. The answer is the same whether an active account has the email or not. The link in the email opens the storefront with a `token` parameter. A headless storefront reads that value and sends it to `/auth/token` with `grant_type` `magic_link` (see [Authentication](authentication.md)).

**Two-factor authentication:** the operations give a 404 when the store does not allow 2FA for customers. To turn 2FA on, call `POST /customers/me/two-factor/secret`, put `twofaSecret` into the authenticator app, then call `POST /customers/me/two-factor` with `currentPassword`, `twofaEnabled: true` and the current code in `twofaCode`. To turn it off, send `currentPassword` and `twofaEnabled: false`: a store that requires 2FA gives a 403. A wrong password or a wrong code gives a 422, and each request counts in the **Change password** rate limit. A customer who already uses 2FA gets a 409 from the secret operation.

An admin token or an API token with the `customers/create` grant creates an account that needs no confirmation. The customer gets the welcome email from the store of the request. Without a `password`, the account gets a random password, and the welcome email has the link to set a password, as **Email Link to Set Password** does in the admin. The createCustomer operation of the admin GraphQL endpoint always gives a random password and this email. When its input has address fields, they become the default address, which must be complete.

**Addresses** (`Address` resource, same DTO is exposed under three URL families):

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/customers/me/addresses` | Customer/API | List own addresses |
| POST | `/customers/me/addresses` | Customer/API | Create an address for the current customer |
| GET | `/customers/me/addresses/{id}` | Customer/API | Get one of the current customer's addresses |
| PATCH | `/customers/me/addresses/{id}` | Customer/API | Change some fields of an address |
| PUT | `/customers/me/addresses/{id}` | Customer/API | Replace an address |
| DELETE | `/customers/me/addresses/{id}` | Customer/API | Delete an address |
| GET | `/addresses` | Customer/API | List own addresses (alias of `/customers/me/addresses`) |
| POST | `/addresses` | Customer/API | Create an address |
| GET | `/addresses/{id}` | Customer/API | Get an address by ID |
| PATCH | `/addresses/{id}` | Customer/API | Change some fields of an address |
| PUT | `/addresses/{id}` | Customer/API | Replace an address |
| DELETE | `/addresses/{id}` | Customer/API | Delete an address |
| GET | `/customers/{customerId}/addresses` | Admin/API | List a customer's addresses |
| POST | `/customers/{customerId}/addresses` | Admin/API | Create an address for a customer |

A `PUT` <span class="version-badge">v27.1+</span> without `isDefaultBilling` or `isDefaultShipping` makes the address a normal address, as a new one is. A `PATCH` with `region` alone finds the new `regionId`, and a `PATCH` with `regionId` alone sets the name of the region.

An admin token or a service token with an `addresses` permission reads and writes the addresses of each customer of a website that the token can access. A token with a store restriction gets a 403 for a customer of another website, as `GET /customers/{id}` gives.

---

### Orders

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/orders` | Admin/API | List orders (paginated) |
| GET | `/orders/{id}` | Customer/Admin/API | Get order by ID (customers see only their own, see below) |
| GET | `/orders/{incrementId}/details` | Order token | Read a guest order via the per-order one-time `X-Order-Token` header |
| POST | `/orders` | None | Place an order from a customer or guest cart |
| POST | `/carts/{id}/place-order` | Customer/Admin/API | Place an order from the authenticated customer cart |
| POST | `/guest-carts/{id}/place-order` | None | Place an order from a guest cart |

**Orders of a customer token:** a customer reads the orders that the storefront shows under **My Orders**. An order in a state that the storefront hides (`pending_payment` in a new store) is not in `/customers/me/orders`, and `/orders/{id}`, its invoices, their PDFs and `POST /orders/{id}/cancel` (and the GraphQL `cancelOrder` mutation) answer `404`, as for an order of another customer. An admin or an API user token reads and cancels every order.

**Customer fields of a guest order** <span class="version-badge">v27.1+</span>: the place-order body of a guest takes `customerCustomAttributes`, the values of the custom attributes of the **Checkout Registration** form (`{attribute_code: value}`), and must send each required one. The order keeps them in `customerCustomAttributes`. A customer order takes the values of the customer account and refuses the field with a 422. The GraphQL `placeOrder` mutation takes the same argument.

A guest order needs a valid email, and each field that the **Checkout Registration** form makes required. The name comes from the billing address. The place-order body takes the other fields in `guestCustomer`: `prefix`, `firstname`, `middlename`, `lastname`, `suffix`, `dob`, `taxvat` and `gender`. A missing required field gives a 422 with the field in `details.errors`.

**Order placement** <span class="version-badge">v27.1+</span>: the place-order endpoints, the storefront checkout and the admin order create place an order with the same rules.

- A guest token or a customer token places the order as the customer. The subtotal must reach the minimum order amount of the store (**Sales > Minimum Order Amount**). When the store asks the customer to accept its terms and conditions, the body sends `agreementIds`, with the ID of each required one. `GET /checkout-agreements` lists them. The order keeps the proof of each accepted version <span class="version-badge">v27.1+</span>. A problem gives a 422 with `subtotal` or `agreementIds` in `details.errors`.
- An admin token or an API token with the `orders/create` grant places the order as staff, as the admin order create does: the minimum order amount and the terms and conditions do not apply.
- A line with an error, an address that is not valid, a shipping method without a rate of the address and a missing payment method give a 422, with `items`, `billingAddress`, `shippingAddress`, `shippingMethod` or `paymentMethod` in `details.errors`. A `guestEmail` that is not a valid email address gives a 422 with `guestEmail` in `details.errors`.
- An address of a customer order goes to the address book of the customer only when the checkout or the admin order form asks for it (**Save in Address Book**). On the API, an address asks for it with `"saveInAddressBook": true` <span class="version-badge">v27.1+</span>, on `shipping-address`, `billing-address` and the addresses of a place-order body, and on the `setShippingAddressOnCart` and `setBillingAddressOnCart` mutations. Without the field, or with `false`, the address does not go to the address book. Each address write sets the field again. A guest cart ignores it. When the customer has no default billing or shipping address, the new address becomes it. A `billing-address` with `sameAsShipping` adds the address once, when its own `saveInAddressBook` is true. A shipping address that the client sends is no longer marked as the same as the billing address.
- A second placement of a cart while the first one runs gives a 409. A gift card of the cart that is spent or no longer valid at the time of the placement gives a 422.
- The customer gets the new order email, as on the storefront, unless the payment method sends the customer to a third party. Staff sends `"sendConfirmation": false` to place an order without the email.
- A guest order gets a one-time access token for `GET /orders/{incrementId}/details`, also when the storefront places it.

**Checkout addresses:** the `shippingAddress` / `billingAddress` objects in the place-order body accept either a numeric `regionId` **or** a region `region` name - for countries with a fixed region list (US, CA, ...) the API resolves the `region_id` from the code (or name) against `countryId` when `regionId` is omitted, so a client can send `"region": "California"` without looking the ID up first. On a match the returned address carries the canonical region name.

**Guest order lookup** (`GET /orders/{incrementId}/details`): a public, unauthenticated endpoint for rendering order-confirmation views in headless/guest checkouts. The per-order token is passed in the `X-Order-Token` header (never the query string, which would leak into access logs). The token is **single-use**: it's cleared on the first successful read, so refreshing the page won't replay the lookup. The endpoint is IP rate-limited to prevent brute-forcing a token against a known increment ID. A missing/invalid token or unknown increment ID returns `404`. If no customer account exists for the order's email, the response includes an `accountToken` the frontend can use with `POST /customers/create-from-order`. That call registers the account and gives it the order, with the customer group of the account.

```bash
curl /api/rest/v2/orders/100000123/details \
  -H 'X-Order-Token: <one-time-token>'
```

**Order sub-resources:**

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/orders/{orderId}/shipments` | Admin/API | List shipments for order |
| POST | `/orders/{orderId}/shipments` | Admin/API | Create shipment |
| GET | `/orders/{orderId}/credit-memos` | Admin/API | List credit memos for order |
| POST | `/orders/{orderId}/credit-memos` | Admin/API | Create credit memo/refund |
| GET | `/orders/{orderId}/invoices` | Customer/Admin/API | List invoices for order |
| GET | `/orders/{orderId}/invoices/{id}/pdf` | Customer/Admin/API | Download invoice PDF |

**Customer invoice access:**

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/customers/me/orders/{orderId}/invoices` | Customer/API | List own invoices |
| GET | `/customers/me/orders/{orderId}/invoices/{id}/pdf` | Customer/API | Download own invoice PDF |

**Lifecycle actions:** each returns the updated order (the `statusHistory` field reflects the change).

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/orders/{id}/hold` | Admin/API | Put an order on hold |
| POST | `/orders/{id}/unhold` | Admin/API | Release an order from hold |
| POST | `/orders/{id}/cancel` | Customer/Admin/API | Cancel an order (a customer may cancel their own) |
| POST | `/orders/{id}/comments` | Admin/API | Add a status-history comment (`{comment, notifyCustomer?, visibleOnFront?}`) |

---

### Shipments

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/shipments/{id}` | Admin/API | Get shipment by ID |
| POST | `/shipments/{id}/tracks` | Admin/API | Add a tracking number (`{carrierCode?, title?, trackNumber}`) |
| DELETE | `/shipments/{id}/tracks/{trackId}` | Admin/API | Remove a tracking number by its track row ID |

`{trackId}` is the internal track row ID (an integer), **not** the carrier tracking number.

**Create shipment:**
```bash
curl -X POST /api/rest/v2/orders/123/shipments \
  -H 'Authorization: Bearer eyJ...' \
  -H 'Content-Type: application/json' \
  -d '{
    "items": [{"orderItemId": 456, "qty": 2}],
    "tracks": [{"carrierCode": "auspost", "title": "Australia Post", "trackNumber": "AP123456"}],
    "comment": "Shipped via express",
    "notifyCustomer": true
  }'
```

Omit `items` to ship every remaining item on the order. Each track entry needs at least `trackNumber`; `carrierCode` defaults to `custom` and `title` defaults to the carrier code.

---

### Credit Memos / Refunds

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/credit-memos/{id}` | Admin/API | Get credit memo by ID |
| GET | `/orders/{orderId}/credit-memos` | Admin/API | List credit memos for order |
| POST | `/orders/{orderId}/credit-memos` | Admin/API | Create credit memo |

**Create a credit memo:**

=== "curl"

    ```bash
    curl -X POST /api/rest/v2/orders/123/credit-memos \
      -H 'Authorization: Bearer eyJ...' \
      -H 'Content-Type: application/json' \
      -d '{
        "items": [
          {"orderItemId": 456, "qty": 1, "backToStock": true}
        ],
        "comment": "Customer returned item",
        "adjustmentPositive": 5.00,
        "adjustmentNegative": 0,
        "offlineRefund": true
      }'
    ```

=== "JavaScript"

    ```javascript
    const res = await fetch('/api/rest/v2/orders/123/credit-memos', {
      method: 'POST',
      headers: {
        'Authorization': 'Bearer eyJ...',
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        items: [
          { orderItemId: 456, qty: 1, backToStock: true }
        ],
        comment: 'Customer returned item',
        adjustmentPositive: 5.00,
        adjustmentNegative: 0,
        offlineRefund: true
      })
    });
    const data = await res.json();
    ```

=== "Python"

    ```python
    import requests

    res = requests.post('/api/rest/v2/orders/123/credit-memos',
        headers={'Authorization': 'Bearer eyJ...'},
        json={
            'items': [
                {'orderItemId': 456, 'qty': 1, 'backToStock': True}
            ],
            'comment': 'Customer returned item',
            'adjustmentPositive': 5.00,
            'adjustmentNegative': 0,
            'offlineRefund': True
        })
    data = res.json()
    ```

**Response:**
```json
{
  "id": 789,
  "incrementId": "100000001",
  "orderId": 123,
  "orderIncrementId": "100000456",
  "state": "refunded",
  "grandTotal": 29.95,
  "baseGrandTotal": 29.95,
  "subtotal": 24.95,
  "taxAmount": 0,
  "shippingAmount": 0,
  "discountAmount": 0,
  "adjustmentPositive": 5.00,
  "adjustmentNegative": 0,
  "items": [
    {
      "id": 101,
      "orderItemId": 456,
      "sku": "TENNIS-BALL-3PK",
      "name": "Tennis Balls (3 pack)",
      "qty": 1,
      "price": 24.95,
      "rowTotal": 24.95,
      "taxAmount": 0,
      "discountAmount": 0,
      "backToStock": true
    }
  ],
  "comment": "Customer returned item"
}
```

**Parameters:**
- `items[]`, Array of items to refund. Each requires `orderItemId` and `qty`. Optional: `backToStock` (boolean, returns qty to inventory). Without `items`, the credit memo refunds every item that the order can refund. With `items`, it refunds only the items with a `qty` above 0. An empty list, or a list of zeros, refunds no item and no shipping, so it refunds the adjustments only.
- `shippingAmount`, Optional shipping amount to refund. Without it, a credit memo that refunds items refunds the shipping that the order did not refund yet, as the admin form does.
- `comment`, Optional refund note.
- `adjustmentPositive`, Additional positive adjustment (add to refund).
- `adjustmentNegative`, Negative adjustment (reduce refund).
- `offlineRefund`, `true` (default) for offline refund. With `false`, the payment method refunds the money online. An online refund needs `invoiceId`, the invoice of the capture: without it, `false` is refused with a 422 asking for an offline refund.
- `invoiceId`, Optional ID of an invoice of the order. The credit memo then refunds that invoice. An ID that is not an invoice of the order is refused with a 422.

---

### Invoices

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/orders/{orderId}/invoices` | Customer/Admin/API | List invoices for order |
| GET | `/orders/{orderId}/invoices/{id}/pdf` | Customer/Admin/API | Download invoice PDF |
| GET | `/customers/me/orders/{orderId}/invoices` | Customer/API | List own invoices |
| GET | `/customers/me/orders/{orderId}/invoices/{id}/pdf` | Customer/API | Download own invoice PDF |

There is no standalone collection endpoint or write endpoint for invoices, they are produced as part of the order workflow.

---

### Inventory / Stock Updates

Stock updates by SKU. They save the stock item as the admin product page does, so the store applies
the same stock rules (see the Stock Status page of the user guide).

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| PATCH | `/inventory/{sku}` <span class="version-badge">v27.1+</span> | Admin/API | Change some stock fields of one SKU |
| POST | `/inventory/bulk` <span class="version-badge">v27.1+</span> | Admin/API | Change some stock fields of several SKUs (max 100 items) |

**Single update:**
```bash
curl -X PATCH /api/rest/v2/inventory/TENNIS-BALL-3PK \
  -H 'Authorization: Bearer eyJ...' \
  -H 'Content-Type: application/merge-patch+json' \
  -d '{
    "qty": 150,
    "isInStock": true,
    "manageStock": true
  }'
```

**Response:**
```json
{
  "sku": "TENNIS-BALL-3PK",
  "qty": 150,
  "isInStock": true,
  "manageStock": true,
  "previousQty": 42,
  "success": true
}
```

**Bulk update:**
```bash
curl -X POST /api/rest/v2/inventory/bulk \
  -H 'Authorization: Bearer eyJ...' \
  -H 'Content-Type: application/json' \
  -d '{
    "items": [
      {"sku": "TENNIS-BALL-3PK", "qty": 150},
      {"sku": "RACQUET-PRO-V2", "qty": 25, "isInStock": true},
      {"sku": "GRIP-TAPE-WHT", "qty": 0}
    ]
  }'
```

**Notes:**
- `isInStock` auto-sets to `qty > 0` if not provided. The store then applies its own rules: a product at or
  below its out-of-stock threshold goes out of stock, and **Sync Stock Availability with Qty** puts a
  product above the threshold back in stock.
- A field such as `manageStock` or `minQty` sent without its `useConfig...` flag stops the product from
  taking the store-wide value. In a `PATCH`, `null` makes the product take the store-wide value again.
- Stock has no `PUT`: a request without `qty` must not set the quantity to 0.
- Qty must be 0-99,999,999.9999.
- Bulk limit: 100 items per request (validated upfront, executed in a DB transaction).
- A stock change updates the Stock Status index when the index runs on save.

---

### Coupons / Price Rules

Full CRUD for coupon/discount rule management + validation.

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/coupons` | Admin/API | List coupons (paginated, filterable) |
| GET | `/coupons/{id}` | Admin/API | Get coupon by ID |
| POST | `/coupons` | Admin/API | Create coupon + rule |
| PATCH | `/coupons/{id}` | Admin/API | Change some fields of a coupon and its rule |
| PUT | `/coupons/{id}` | Admin/API | Replace a coupon and the values of its rule |
| DELETE | `/coupons/{id}` | Admin/API | Delete coupon + rule |
| POST | `/coupons/validate` | None | Validate a coupon code (public, used by storefront checkouts) |

**Create a coupon:**
```bash
curl -X POST /api/rest/v2/coupons \
  -H 'Authorization: Bearer eyJ...' \
  -H 'Content-Type: application/json' \
  -d '{
    "code": "SUMMER25",
    "discountType": "percent",
    "discountAmount": 25,
    "description": "Summer sale 25% off",
    "isActive": true,
    "usageLimit": 500,
    "usagePerCustomer": 1,
    "fromDate": "2026-01-01",
    "toDate": "2026-03-31",
    "minimumSubtotal": 50
  }'
```

**Discount types:**
| API Value | Maho Action | Description |
|-----------|-------------|-------------|
| `percent` | `by_percent` | Percentage off each item |
| `fixed` | `by_fixed` | Fixed amount off each item |
| `cart_fixed` | `cart_fixed` | Fixed amount off cart total |
| `buy_x_get_y` | `buy_x_get_y` | Buy X get Y free |

**Validate a coupon:**
```bash
curl -X POST /api/rest/v2/coupons/validate \
  -H 'Authorization: Bearer eyJ...' \
  -H 'Content-Type: application/json' \
  -d '{"code": "SUMMER25"}'
```

**Response:**
```json
{
  "id": 0,
  "code": "SUMMER25",
  "isValid": true,
  "validationMessage": "Coupon is valid",
  "discountType": "percent",
  "discountAmount": 25,
  "ruleName": "Summer sale 25% off"
}
```

**Collection filters:**
```
GET /api/rest/v2/coupons?code=SUMMER          # Filter by code (LIKE search)
GET /api/rest/v2/coupons?isActive=true        # Filter by active status
GET /api/rest/v2/coupons?page=2&itemsPerPage=50
```

**Price rules**, with their conditions:

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET / POST | `/cart-price-rules` | Admin/API | List / create cart price rules |
| GET / PATCH / PUT / DELETE | `/cart-price-rules/{id}` | Admin/API | Read / change / replace / delete a cart price rule |
| GET / POST | `/catalog-price-rules` | Admin/API | List / create catalog price rules |
| GET / PATCH / PUT / DELETE | `/catalog-price-rules/{id}` | Admin/API | Read / change / replace / delete a catalog price rule |
| POST | `/catalog-price-rules/apply` | Admin/API | Apply all catalog price rules to the product prices |

`PATCH` <span class="version-badge">v27.1+</span> changes only the fields in the body, and `null` clears a field that can be empty. A tree in `conditions` or `actions` replaces the stored tree. `PUT` replaces the rule: from v27.1, a field that the body leaves out gets the value that a new rule has, and `name`, `websiteIds` and `customerGroupIds` are required.

---

### Gift Cards

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/giftcards/{id}` | Admin/API | Get a gift card by numeric ID |
| POST | `/giftcards` | Admin/API | Create a new gift card |
| PATCH | `/giftcards/{id}` | Admin/API | Change the `status` and adjust the `balance`, with an optional `comment`. The other fields cannot change |
| POST | `/giftcards/{id}/send-email` | Admin/API | Email the gift card to its recipient |

REST `GET /giftcards/{id}` is **admin-only and keyed by numeric ID**. A public **balance check by code** (no recipient/sender PII) is exposed over GraphQL only - see the [GraphQL reference](graphql.md#inventory-promotions).

**Gift card email** <span class="version-badge">v27.1+</span>: `POST /giftcards` sends no email, as a card that the admin creates gets none. To send it, call `POST /giftcards/{id}/send-email` with an empty body, which does what the **Send Email** button of the admin does. It sends the email now, also when the card got it before, and the card in the response has the time in `emailSentAt`. A card without `recipientEmail` gives a 422 with `recipientEmail` in `details.errors`. The operation needs an admin token or the `giftcards/write` grant. A card that a customer buys still gets the email when the invoice is paid.

!!! warning "v26.9+ breaking change"
    A gift card is now associated with a set of websites instead of one. Responses
    carry `websiteIds` (a list of integers) and no longer include the scalar
    `websiteId`. On create, `POST /giftcards` still accepts `websiteId` as a
    legacy alias, honored only when `websiteIds` is omitted, so an older client is
    not silently scoped to the current website. Omitting both defaults to the
    current website.

    A token restricted to specific stores can read a card when any of its websites
    is in scope, but can only write one when **every** website is in scope. The
    same rule applies to the websites being written, so a restricted token cannot
    claim a card by re-scoping it.

---

### CMS Content

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/cms-pages` | None | List CMS pages |
| GET | `/cms-pages/{id}` | None | Get CMS page |
| POST | `/cms-pages` | Admin/API | Create CMS page |
| PATCH | `/cms-pages/{id}` | Admin/API | Change some fields of a CMS page |
| PUT | `/cms-pages/{id}` | Admin/API | Replace a CMS page |
| DELETE | `/cms-pages/{id}` | Admin/API | Delete CMS page |
| GET | `/cms-blocks` | None | List CMS blocks |
| GET | `/cms-blocks/{id}` | None | Get CMS block |
| POST | `/cms-blocks` | Admin/API | Create CMS block |
| PATCH | `/cms-blocks/{id}` | Admin/API | Change some fields of a CMS block |
| PUT | `/cms-blocks/{id}` | Admin/API | Replace a CMS block |
| DELETE | `/cms-blocks/{id}` | Admin/API | Delete CMS block |

`POST /cms-pages` requires a non-empty `identifier` (the page's URL key) and rejects a create without one with a `422`. On `PATCH`, `identifier` is optional (an omitted field is left unchanged). On `PUT`, a page without an `identifier` gets one from its title.

---

### Blog

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/blog-posts` | None | List blog posts |
| GET | `/blog-posts/{id}` | None | Get blog post |
| POST | `/blog-posts` | Admin/API | Create blog post |
| PATCH | `/blog-posts/{id}` | Admin/API | Change some fields of a blog post |
| PUT | `/blog-posts/{id}` | Admin/API | Replace a blog post |
| DELETE | `/blog-posts/{id}` | Admin/API | Delete blog post |
| GET | `/blog-categories` | None | List blog categories |
| GET | `/blog-categories/{id}` | None | Get blog category |

A read without a backend token follows the storefront. It gives 404 when the output of `Maho_Blog` is
disabled for the store view (System > Configuration > Advanced > Advanced). A category read also gives 404
when "Enable Categories" is off for the store view. An admin token, or a token with read or write access
to the resource, reads every post and category, so the admin can manage the blog while the storefront
blog is off. The same rule applies to the GraphQL queries `blogPost`, `blogPosts`, `blogCategory` and
`blogCategories`.

---

### Media

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/media` | Admin/API | List image files in a folder under `wysiwyg/` |
| POST | `/media` | Admin/API | Upload an image (multipart/form-data; auto-converted to the configured format) |
| DELETE | `/media/{path}` | Admin/API | Delete a media file (path must be inside `wysiwyg/`) |

---

### Reviews

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/reviews/{id}` | None | Get review by ID |
| PATCH | `/reviews/{id}` | Admin/API | Moderate a review: change its `status` and/or its `stores` |
| GET | `/products/{productId}/reviews` | None | List reviews for product |
| POST | `/products/{productId}/reviews` | Customer/API | Submit a review (requires authentication) |
| GET | `/customers/me/reviews` | Customer/API | List own reviews |

The body of `POST /products/{productId}/reviews` and the input of `submitReview` take `title`, `detail`, `nickname` and an optional `rating`: the stars from 1 to 5, which become the vote for the first rating of the store. A `rating` outside 1 to 5 gives a 422 with an entry for `rating` in `details.errors`. Without a `rating`, the review has no vote, as on the storefront form. On a read, `rating` is the average of the votes, rounded to whole stars, or `null` when the review has no vote.

`POST /products/{productId}/reviews` and the `submitReview` mutation use the same CAPTCHA as the review form of the storefront. When the CAPTCHA of the store is on, send the solved token in `captchaToken`. A missing or refused token gives a 422 with an entry for `captchaToken` in `details.errors`. `GET /contact/config` gives the provider and the challenge URL for the widget (see [Contact](#contact)).

---

### Privacy requests (GDPR) <span class="version-badge">v27.1+</span>

A customer or a guest asks for a copy of the personal data (`export`) or for its erasure (`erasure`). Each request waits for the link of a confirmation email, except a request that the staff creates. An erasure then waits for its cooling-off period, for the approval of the staff when the store asks for it, and for the end of the open orders of the customer. The endpoints answer 404 when the store has the Privacy Center turned off.

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/privacy-requests` | None | Send the request of a guest. Body: `email`, `type`, `captchaToken`. The answer is a 202 with no ID, for any email |
| POST | `/privacy-requests/confirm` | None | Confirm a request with the `token` of the link in its email. A token works once. A token that is not valid, that a request already used or that expired gives a 422 |
| POST | `/customers/me/privacy-requests` | Customer | Send a request of the customer. Body: `type`. The request waits for the link of its confirmation email. A second open request of the same type gives a 409 |
| GET | `/customers/me/privacy-requests` | Customer | List the requests of the customer |
| POST | `/customers/me/privacy-requests/{id}/cancel` | Customer | Cancel an erasure before it runs |
| GET | `/privacy-requests` | Admin/API | List the requests. Filters: `status`, `type`, `email`, `customerId` |
| GET | `/privacy-requests/{id}` | Admin/API | Get a request, with its `adminNote` |
| POST | `/privacy-requests/{id}/approve` | Admin/API | Approve a confirmed erasure |
| POST | `/privacy-requests/{id}/reject` | Admin/API | Reject an open request. Body: `reason` |
| POST | `/privacy-requests/{id}/process` | Admin/API | Write the export or run the erasure now. Body: `force`, to skip the cooling-off period, the approval and the open order check |

The export reaches the customer as a download link in an email. The API does not return the file.

### Terms and conditions <span class="version-badge">v27.1+</span>

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/checkout-agreements` | None | List the active terms of the store. Filter: `location`, `checkout` (default) or `registration` |
| GET | `/customers/me/checkout-agreements/pending` | Customer | List the registration terms that the customer did not accept, or must accept again after a change of the text |
| GET | `/customers/me/agreement-acceptances` | Customer | List the terms that the customer accepted, with the version and the date |
| POST | `/customers/me/agreement-acceptances` | Customer | Accept a pending registration term. Body: `agreementId` |

A registration (`POST /customers`) sends `agreementIds`, with the ID of each registration term. A missing one gives a 422 with `agreementIds` in `details.errors`.

---

### Revocation (EU)

Contract revocation declarations under EU Directive 2023/2673 (the "revocation button"). The API exposes the **authenticated** channel: a logged-in customer revokes one of their own orders, and admins list and process the declarations. The public, unauthenticated web form remains at `/revocation` and is not part of the API.

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/customers/me/revocation-requests` | Customer/API | Submit a revocation against your own order |
| GET | `/customers/me/revocation-requests` | Customer/API | List your own declarations |
| GET | `/revocation-requests` | Admin/API | List all declarations |
| GET | `/revocation-requests/{id}` | Customer/Admin/API | Get one declaration (own request for customers, any for admins) |
| PATCH | `/revocation-requests/{id}` | Admin/API | Set the processing status and internal note |

**Submit body:**
```bash
curl -X POST /api/rest/v2/customers/me/revocation-requests \
  -H 'Authorization: Bearer <customer_jwt>' \
  -H 'Content-Type: application/json' \
  -d '{"orderId": 1234, "reason": "I changed my mind"}'
```
- `orderId` (int) or `orderReference` (order increment ID) identifies the order; one is required.
- The API records every declaration, as the public form does: the merchant decides in the admin.
- An order of the authenticated customer gives a **verified** declaration (`verified: true`), the same trust level as the my-account web link, also after the cooling-off window. Any other order reference is recorded **unverified**, and it is not linked to an order. The declaration row is the legal receipt and is always written, even if the receipt/notification emails are suppressed.
- Disabled revocation (`revocation/general/enabled = 0`) returns `404`.
- When the CAPTCHA of the store is on, send the solved token in `captchaToken`, as the form of the storefront does. The CAPTCHA is invisible, so it adds no step for the consumer. A missing or refused token gives a 422.

**Response fields:** `id`, `orderId`, `orderReference`, `reason`, `customerName`, `email`, `verified`, `storeId`, `receivedAt`, `processedStatus`, `processedAt`, `suppressedAt`, `suppressedReason`. The internal-only fields `adminNote`, `ip`, and `userAgent` are returned **only** to admins.

**Admin processing:**
```bash
curl -X PATCH /api/rest/v2/revocation-requests/1234 \
  -H 'Authorization: Bearer <admin_jwt>' \
  -H 'Content-Type: application/merge-patch+json' \
  -d '{"processedStatus": "accepted", "adminNote": "Refund issued"}'
```
- `processedStatus` must be one of `accepted`, `rejected`, `info_requested`; anything else returns `422`. Setting it stamps `processedAt`.
- A change to `accepted` or `rejected` adds a note to the history of the matched order, as the **Accept** and **Reject** buttons of the admin do. The status and the state of the order do not change.

---

### Newsletter

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/newsletter/subscribe` | None | Subscribe to newsletter (gated by `newsletter/subscription/allow_guest_subscribe`) |
| POST | `/newsletter/unsubscribe` | Customer | Unsubscribe the address of the customer |
| GET | `/newsletter/status` | Customer/API | Get subscription status |

**Guest subscription control:** Guest (unauthenticated) subscribe is controlled by the Maho config flag `newsletter/subscription/allow_guest_subscribe` (**System > Config > Newsletter > Subscription Options > Allow Guest Subscription**). When disabled, only authenticated customers can subscribe, and a guest subscribe returns `403`. Recommended: set to **No** for API use to prevent abuse.

**Confirmation emails:** When `newsletter/subscription/confirm` is enabled, new subscriptions receive a confirmation email and remain inactive until confirmed (double opt-in). A customer token that sends no `email`, or the address of the account, subscribes the address of the account, which needs no confirmation.

**Another address with a customer token:** a customer has no proof that another address is theirs. So the API and the footer form handle it as a guest subscription: the guest switch applies (a `403` when it is off), and the address always gets the confirmation email, also when `newsletter/subscription/confirm` is off. The answer has no data of the subscriber, and it is the same for an address that is already subscribed.

The API, the footer form and the newsletter page of the customer account use the same rules. An empty or invalid `email` gives a 422 with an entry in `details.errors`. A guest gets the same answer for an address that is already subscribed as for a new one. The limit `system/rate_limit/newsletter_subscribe` counts the subscriptions of one client and of one address on the API and the footer form together, and `system/rate_limit/newsletter_unsubscribe` counts the unsubscriptions of the API and the account page. A client over a limit gets a 429 with a `Retry-After` header. A customer token for a customer that does not exist gives a 404.

`POST /newsletter/subscribe` and the `subscribeNewsletter` mutation use the same CAPTCHA as the footer form, for a guest and for a customer token. When the CAPTCHA of the store is on, send the solved token in `captchaToken`. An admin token, or a service token with a `newsletter` permission, needs no token, because the admin asks no CAPTCHA. A missing or refused token gives a 422 with an entry for `captchaToken` in `details.errors`. `GET /contact/config` gives the provider and the challenge URL for the widget (see [Contact](#contact)).

---

### Contact

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/contact` | None | Submit contact form |
| GET | `/contact/config` | None | Get contact form config |

`GET /contact/config` response example:

```json
{
  "id": "contact",
  "enabled": true,
  "captchaProvider": "altcha",
  "captchaSiteKey": null,
  "captchaChallengeUrl": "https://example.com/captcha/index/challenge",
  "honeypotField": "_h_a4b2c1d3"
}
```

The CAPTCHA fields come from the CAPTCHA module of the store, through the `api_captcha_config` event (see [CAPTCHA](captcha.md)). `captchaProvider` is `none` when no module is active, `altcha` for the built-in `Maho_Captcha`, or the name that a third-party module gives. `captchaSiteKey` and `captchaChallengeUrl` are `null` when the provider does not use them. When a provider is active, `POST /contact` needs the solved token in `captchaToken`. The storefront form and the API use the same CAPTCHA setup.

The `honeypotField` value is **deterministic per install** (derived from the encryption key) and **opaque** to the frontend, render it as a hidden input and don't expose its value, e.g. `<input type="text" name="{honeypotField}" style="display:none" tabindex="-1" autocomplete="off" />`. If a request body arrives with a non-empty value in that field, the API silently treats it as spam (returns success without sending the email). One switch controls the honeypot of the storefront form and of the API: System > Configuration > General > Contacts > Abuse Protection > Honeypot Field. When it is off, `honeypotField` is `null` and the frontend can skip it.

`POST /contact` and the storefront contact form use the same rules. A field that is not valid gives a 422, with one entry for each field in `details.errors` (`name`, `email`, `comment`, `captchaToken`). A client or an email address over its limit gets a 429 with a `Retry-After` header. The email limit (`system/rate_limit/contact`) counts the messages of the storefront form and of the API together. A disabled contact API gives a 404.

---

### Directory

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/countries` | None | List countries |
| GET | `/countries/{id}` | None | Get country (with regions) |

`/countries` lists the countries that the store allows (**General > Countries Options > Allow Countries**). `/countries/{id}` gives any country, so that a client can show an address in a country that the store no longer allows. The country and region names are in the locale of the store, as in the address forms of the storefront.

---

### Tax

Tax classes, rates, and rules are admin-only configuration data.

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET / POST | `/tax-classes` | Admin/API | List / create tax classes (`{className, classType: PRODUCT\|CUSTOMER}`) |
| GET / PATCH / PUT / DELETE | `/tax-classes/{id}` | Admin/API | Read / change / replace / delete a tax class |
| GET / POST | `/tax-rates` | Admin/API | List / create rates (`{code, taxCountryId, taxPostcode, rate, …}`) |
| GET / PATCH / PUT / DELETE | `/tax-rates/{id}` | Admin/API | Read / change / replace / delete a rate |
| GET / POST | `/tax-rules` | Admin/API | List / create rules (`{code, priority, customerTaxClassIds, productTaxClassIds, taxRateIds}`) |
| GET / PATCH / PUT / DELETE | `/tax-rules/{id}` | Admin/API | Read / change / replace / delete a rule |

A rule's `customerTaxClassIds`, `productTaxClassIds`, and `taxRateIds` round-trip on read.

---

### Customer Groups

Admin-only. Used for group-based pricing and tax-class assignment.

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET / POST | `/customer-groups` | Admin/API | List / create groups (`{code, taxClassId}`) |
| GET / PATCH / PUT / DELETE | `/customer-groups/{id}` | Admin/API | Read / change / replace / delete a group |

---

### Wishlist

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/customers/me/wishlist` | Customer/API | Get wishlist items |
| POST | `/customers/me/wishlist` | Customer/API | Add to wishlist |
| DELETE | `/customers/me/wishlist/{id}` | Customer/API | Remove from wishlist |
| POST | `/customers/me/wishlist/{id}/move-to-cart` | Customer/API | Move item to cart, with the options of the item |
| POST | `/customers/me/wishlist/sync` | Customer/API | Sync a guest (localStorage) wishlist into the customer's wishlist |
| POST | `/customers/me/wishlist/share` | Customer | Send the wishlist by email (`{emails: [...], message, captchaToken}`) |

`move-to-cart` takes an optional `qty`. Without `qty`, the cart gets the qty of the wishlist item, as on the wishlist page.

`share` sends the items and the link of the shared wishlist to 1 to 5 addresses, with the optional `message` of the customer, as the share form of the wishlist page does. When the CAPTCHA of the store is on, send the solved token in `captchaToken`, as the share form does. No address, more than 5 addresses or an address that is not valid gives a 422 with an entry for `emails` in `details.errors`. The limit `system/rate_limit/wishlist_share` counts the shares of one customer on the API and the page together, and a customer over the limit gets a 429 with a `Retry-After` header. The answer is an item with only `id`, which is the ID of the wishlist. The API cannot add the RSS link of the share form.

---

### Product Alerts

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/customers/me/product-alerts` | Customer | List the price alerts and the stock alerts of the customer |
| POST | `/customers/me/product-alerts` | Customer | Subscribe to an alert (`{type: price\|stock, productId}`) |
| DELETE | `/customers/me/product-alerts/{id}` | Customer | Unsubscribe from an alert |

The `id` of an alert is its type, a hyphen and the product ID, for example `price-42`. A price alert keeps the `price` of the product for the group of the customer at the time of the subscription, and the store sends the email when the price goes below it. A stock alert sends the email when the product is in stock again. A second subscription to the same alert keeps one alert.

The API and the product page use the same rules. `POST` gives a 404 when the store has the alert of this type off (**System > Configuration > Catalog > Product Alerts > Allow Alert When Product Price Changes** and **Allow Alert When Product Comes Back in Stock**), and a 422 for a product that the store does not show or for a `type` that is not `price` or `stock`. `DELETE` gives a 404 when the customer has no such alert. `GET` and `DELETE` work also when the alerts are off, so that a customer can remove an old alert.

---

### URL Resolver

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/url-resolver?path=/some-page` | None | Resolve URL to entity |

An empty path or `/` resolves to the CMS page that **Default Pages > CMS Home Page** names for the store, as the storefront does at its root URL.

A product or a category that the storefront does not show resolves to `not_found`: a disabled product, a product that is not visible or not in the website of the store, an inactive category and a category outside the tree of the store.
