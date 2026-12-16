---
description: "Authenticate to the Maho v2 API with JWT bearer tokens: customer login, OAuth2 client_credentials, and legacy api_user grant types, plus token refresh."
---

# Authentication <span class="version-badge">v26.7+</span>

### JWT Token Authentication

All authenticated endpoints require a Bearer token in the `Authorization` header.

**Get a token:**

The endpoint dispatches by `grant_type`. Supported grants: `customer` (default), `client_credentials`, `api_user`.

!!! note "Which grant should I use?"
    Use `client_credentials` for new integrations. The `api_user` grant is a **transitional bridge**: it authenticates the API user accounts defined in the admin under **System > Web Services** (the accounts used by the SOAP-era APIs, part of the now-deprecated `Mage_Api` module) and issues a JWT carrying that user's ACL role permissions. It lets existing integrations move to the v2 API without re-provisioning credentials, but it will be retired together with the legacy API modules - plan to migrate those accounts to `client_credentials` service accounts.

=== "curl"

    ```bash
    # Customer login (grant_type defaults to "customer")
    curl -X POST /api/rest/v2/auth/token \
      -H 'Content-Type: application/json' \
      -d '{"email": "customer@example.com", "password": "password123"}'

    # OAuth2 client_credentials (recommended for integrations)
    curl -X POST /api/rest/v2/auth/token \
      -H 'Content-Type: application/json' \
      -d '{"grant_type": "client_credentials", "client_id": "...", "client_secret": "..."}'

    # Legacy API user (username + api_key)
    curl -X POST /api/rest/v2/auth/token \
      -H 'Content-Type: application/json' \
      -d '{"grant_type": "api_user", "username": "admin", "api_key": "..."}'
    ```

=== "JavaScript"

    ```javascript
    // Customer login (grant_type defaults to "customer")
    let res = await fetch('/api/rest/v2/auth/token', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: 'customer@example.com', password: 'password123' })
    });
    let data = await res.json();

    // OAuth2 client_credentials (recommended for integrations)
    res = await fetch('/api/rest/v2/auth/token', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ grant_type: 'client_credentials', client_id: '...', client_secret: '...' })
    });
    data = await res.json();

    // Legacy API user (username + api_key)
    res = await fetch('/api/rest/v2/auth/token', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ grant_type: 'api_user', username: 'admin', api_key: '...' })
    });
    data = await res.json();
    ```

=== "Python"

    ```python
    import requests

    # Customer login (grant_type defaults to "customer")
    res = requests.post('/api/rest/v2/auth/token',
        json={'email': 'customer@example.com', 'password': 'password123'})
    data = res.json()

    # OAuth2 client_credentials (recommended for integrations)
    res = requests.post('/api/rest/v2/auth/token',
        json={'grant_type': 'client_credentials', 'client_id': '...', 'client_secret': '...'})
    data = res.json()

    # Legacy API user (username + api_key)
    res = requests.post('/api/rest/v2/auth/token',
        json={'grant_type': 'api_user', 'username': 'admin', 'api_key': '...'})
    data = res.json()
    ```

**Response:**
```json
{
  "token": "eyJ...",
  "token_type": "Bearer",
  "expires_in": 3600,
  "customer": {"id": 1, "email": "...", "firstName": "...", "lastName": "..."}
}
```

`token_type` and `expires_in` follow the OAuth 2.0 (RFC 6749) snake_case convention; the other fields use the API's usual camelCase. `customer` is populated for the `customer` grant; `apiUser` and `permissions` are populated for `client_credentials` / `api_user` grants. There is no separate `refresh_token` field, call `/auth/refresh` with the existing JWT in the `Authorization` header to get a new token.

<<<<<<< HEAD
The `customer` grant tries the website of the store of the request first, then the other websites that take a password. When the customer accounts are shared by all websites, it tries only the website of the request. A website that takes a magic link only (the **No Password** mode of [Magic Link Authentication](../../user-guide/magic-link-authentication.md)) refuses the password with a 403, and so does the GraphQL `loginCustomer` mutation. The API of this release has no magic link login, so the customers of that website log in on the storefront.
=======
The `customer` grant checks the login as the storefront login does. It checks the account in the website of the store of the request, as the storefront of that website does: the store of `?store=` or `X-Store-Code`, or the default store view when the request names no store. When each website has its own customer accounts, a client of a store with more than one website must send the store of the login. The GraphQL `loginCustomer` mutation follows the same rules. A wrong email or password gives a 401 with the error `invalid_credentials`. A customer account that is not confirmed or not active gives a 403, and so does a store that has the customer accounts turned off. A website that takes a magic link only (the **No Password** mode of [Magic Link Authentication](../../user-guide/magic-link-authentication.md)) refuses the password with a 403: use the `magic_link` grant. The grant counts in the login limits of the storefront, under **System > Configuration > Advanced > System > Rate limit**, so a client over a limit gets a 429 with a `Retry-After` header.

A customer token works in the store views where the storefront knows the account. When **System > Configuration > Customers > Customer Configuration > Account Sharing Options > Share Customer Accounts** is **Per Website**, these are the store views of the website of the customer. A request without `?store=` or `X-Store-Code` then uses the default store view of that website. A store view of another website gives a 403, in `?store=`, in `X-Store-Code`, in the `storeId` of a body such as a cart create or a newsletter subscription, and in `POST /stores/switch/{storeCode}`. The order of a customer cart in a store view of another website gives a 422, and so does a staff request that puts the customer on a cart of another website. Without a token, a guest cart in each website stays available. The API reads the setting and the website of the customer on each request, so a change applies at once to the tokens that exist. When the setting is **Global**, a customer token works in all store views.

The `magic_link` grant logs in a customer with the token of a login link, which `POST /customers/magic-link` sends by email: `{"grant_type": "magic_link", "token": "..."}`. The answer has the same fields as the `customer` grant, and `cartId` merges a guest cart in the same way. A token that is wrong or expired gives a 422, and each rejected token counts in the **Reset password** rate limit. A customer who uses two-factor authentication sends the code in `twofa_code`: without it the answer is a 401 with the error `twofa_required`, and the link stays valid for the next request with the code. A link logs in one time. A link also confirms an account that waits for its confirmation email, and the password of that account changes to a random one.
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))

**Use the token:**

=== "curl"

    ```bash
    curl /api/rest/v2/products \
      -H 'Authorization: Bearer eyJ...'
    ```

=== "JavaScript"

    ```javascript
    const res = await fetch('/api/rest/v2/products', {
      headers: { 'Authorization': 'Bearer eyJ...' }
    });
    const data = await res.json();
    ```

=== "Python"

    ```python
    import requests

    res = requests.get('/api/rest/v2/products',
        headers={'Authorization': 'Bearer eyJ...'})
    data = res.json()
    ```

**Refresh a token:** send the current (still-valid) JWT as a Bearer token; the body is ignored.

=== "curl"

    ```bash
    curl -X POST /api/rest/v2/auth/refresh \
      -H 'Authorization: Bearer eyJ...'
    ```

=== "JavaScript"

    ```javascript
    const res = await fetch('/api/rest/v2/auth/refresh', {
      method: 'POST',
      headers: { 'Authorization': 'Bearer eyJ...' }
    });
    const data = await res.json();
    ```

=== "Python"

    ```python
    import requests

    res = requests.post('/api/rest/v2/auth/refresh',
        headers={'Authorization': 'Bearer eyJ...'})
    data = res.json()
    ```

**Other auth endpoints:**
| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/rest/v2/auth/logout` | Revoke the current token |

Password reset and "current customer" live under the Customer resource, see [Customers](endpoints.md#customers).

### Permission Levels

| Level | Access |
|-------|--------|
| **Public** | Store config, countries, categories, products, CMS, blog |
| **Customer** | Own cart, orders, addresses, wishlist, reviews |
| **Admin / API** | All resources, CRUD on products, orders, inventory, coupons, credit memos, shipments |
