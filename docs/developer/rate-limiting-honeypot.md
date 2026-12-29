---
description: Throttle public endpoints and trap spam bots in Maho with the shared rate limiter and honeypot toolkit on the core helper, using cache-backed sliding windows.
---

# Rate Limiting & Honeypot <span class="version-badge">v26.7+</span>

Maho ships a single, shared toolkit for throttling public endpoints and trapping spam bots. Both live on the core helper (`Mage_Core_Helper_Data`), so do not write a per-feature limiter or hand-build a honeypot field. Use these factories and you get consistent behaviour, install-specific trap fields, and cache-backed counters for free.

The rate limiter is a value object: `\Maho\Security\RateLimiter`, a sliding window of `$maxAttempts` hits per `$windowSeconds`.

## Rate limiting

Core owns request identity. Callers **never** read the client IP or session id themselves; they name a scope and core resolves it. A non-positive `$maxAttempts` disables a limiter (it never blocks and records nothing), so there is no need for a call-site `if ($limit <= 0)` guard.

### Scope by request client

The most common case: throttle a feature per visitor. `rateLimiter()` returns a limiter keyed by the request identity that core resolves from the scope.

```php
use Maho\Security\RateLimitScope;

// namespace, max attempts, window in seconds
$limiter = Mage::helper('core')->rateLimiter('myfeature', 5, 3600);
if (!$limiter->attempt()) {        // check-and-record; false = blocked
    // blocked: surface your own message (keep AJAX/API responses silent)
}
```

The `$namespace` separates one feature's budget from another's, so two features never share a counter.

The scope is an enum (`\Maho\Security\RateLimitScope`):

| Scope     | Identity resolved by core |
|-----------|---------------------------|
| `Client`  | Client IP, falling back to the session id when the IP is unknown. **Default.** |
| `Ip`      | Client IP only |
| `Session` | Session id only |

If the store is behind a proxy, first set up [the client IP address behind a proxy](../hosting/web-server.md#the-client-ip-address-behind-a-proxy). Without it, `Client` and `Ip` use the IP of the proxy, so all clients share one limit.

```php
// Throttle strictly by IP
Mage::helper('core')->rateLimiter('contacts_ip', $ipLimit, 3600, RateLimitScope::Ip);
```

### Scope by a value you already hold

When you want to throttle by a domain value rather than request identity (email address, store id, order reference), use `rateLimiterBy()`. The caller passes a value it already holds; nothing is read from the request.

```php
// Cap auto-reply emails per recipient address, not per visitor
if (!Mage::helper('core')
        ->rateLimiterBy('contacts_recipient', strtolower(trim($email)), 1, 86400)
        ->attempt()) {
    // blocked
}
```

This is how the contact form prevents an attacker from email-bombing a third party: the recipient address is attacker-controllable, so the throttle is keyed on the address, not the sender's IP.

### Check up front, record on failure

`attempt()` does check-and-record in one call. When the check and the record need to happen at different points (for example, only count an attempt when validation fails), drive the object directly.

```php
$limit = (int) Mage::getStoreConfig('system/rate_limit/myfeature');
$limiter = Mage::helper('core')->rateLimiter('myfeature', $limit, 3600);
if ($limiter->tooManyAttempts()) {
    // blocked: present a "Too Soon" message
}

// ...later, on a failed attempt only:
$limiter->hit();
```

`Mage_Sales_Helper_Guest` uses this pattern. A limit of `0` or less disables the limiter, so the code needs no `null` check.

Do not use `ipRateLimiter()`. It is deprecated since 26.9. It allows one request per 30 seconds, and no store configuration changes that.

### Budget in store configuration

A public endpoint reads its budget from `system/rate_limit/<key>`. Add a positive default in `config.xml`, and add a field under "Per-endpoint Limits" in `system.xml`. Without a default, the limit is off.

### The keys of the core modules

Each key is a field under **System > Configuration > Advanced > System > Rate limit > Per-endpoint
Limits**. The module that owns the feature adds the field, so a disabled module has no field.
A value of `0` turns the limit off.

| Key (`system/rate_limit/...`) | Module | Default | What it counts |
|---|---|---|---|
| `admin_login` | Mage_Admin | 10 per 15 minutes | Per client. Counts each rejected admin password, on the admin login page and on the login page of `/api/oauth/authorize`. |
| `admin_reset_password` | Mage_Admin | 10 per hour | Per client. Counts only a rejected admin password reset link. |
| `auth_token_ip` | Mage_Api | 20 per minute | Per IP address. Counts each request to `/api/rest/v2/auth/token` and each social sign-in attempt on the storefront. |
| `customer_login` | Mage_Api | 5 per minute | Per email or credential. Covers the storefront login, the GraphQL `customerLogin` mutation and each grant of `/auth/token`. |
| `contact` | Mage_Contacts | 3 per hour | Per client and per email address. Covers the contact form and `POST /contact`. |
| `contact_auto_reply` | Mage_Contacts | 3 per hour | Per recipient address. Counts the auto-reply emails. The store still gets each message. |
| `customer_register` | Mage_Customer | 10 per hour | Per IP address. |
| `forgot_password` | Mage_Customer | 3 per hour | Per email address. |
| `confirmation_link` | Mage_Customer | 3 per hour | Per IP address and per email address. Counts each request to send the confirmation link again. |
| `magic_link_email` | Mage_Customer | 3 per hour | Per email address. |
| `magic_link_ip` | Mage_Customer | 10 per hour | Per IP address. Higher than the email limit, for customers on a shared network. |
| `reset_password` | Mage_Customer | 10 per hour | Per client. Counts only a rejected password reset link, account confirmation key or magic login link. |
| `change_password` | Mage_Customer | 10 per hour | Per IP address and per customer. |
| `downloadable_link` | Mage_Downloadable | 300 per hour | Per IP address. Counts only a hash that matches nothing. |
| `newsletter_subscribe` | Mage_Newsletter | 3 per hour | Per email address. |
| `newsletter_unsubscribe` | Mage_Newsletter | 30 per hour | Per IP address. |
| `reports_refresh` | Mage_Reports | 10 per minute | Per admin user or API caller. |
| `review_submit` | Mage_Review | 5 per hour | Per IP address. |
| `guest_order_lookup` | Mage_Sales | 30 per hour | Per IP address. Counts only a failed lookup, on the guest order form and the API. |
| `coupon_validate` | Mage_SalesRule | 60 per minute | Per IP address and per customer. |
| `shipping_tracking` | Mage_Shipping | 60 per hour | Per IP address. Counts only a lookup that finds nothing. |
| `wishlist_share` | Mage_Wishlist | 10 per hour | Per customer. Each share sends up to 5 emails. |
| `giftcard_balance` | Maho_Giftcard | 10 per minute | Per IP address. |
| `revocation_submit` | Maho_Revocation | 5 per hour | Per IP address. |
| `revocation_receipt` | Maho_Revocation | 1 per day | Per recipient address. A request over the limit is still recorded, but the customer gets no receipt email. |
| `revocation_merchant_notification` | Maho_Revocation | 100 per hour | Per store view. |

### The RateLimiter API

| Method               | Behaviour |
|----------------------|-----------|
| `attempt(): bool`    | Check-and-record. Records a hit unless already over budget. Returns `true` when allowed, `false` when blocked. |
| `tooManyAttempts(): bool` | Pure read. `true` when the key is at or over its budget. Records nothing. |
| `hit(): void`        | Record a single hit explicitly. |
| `attempts(): int`    | Number of hits still inside the window. |
| `remaining(): int`   | Hits left before the next one blocks. |
| `clear(): void`      | Forget every hit for this key. |

### Storage and caveats

Counters are **cache-backed** (cache tag `\Maho\Security\RateLimiter::CACHE_TAG`), so a full cache flush resets every window. The read-modify-write is not atomic, so highly concurrent hits can race and slightly under-count. This is acceptable for abuse mitigation: the limiter is a soft throttle, not a hard guarantee.

!!! warning "Don't use it for must-persist counters"
    For security counters that must survive a cache flush (for example, forgot-password attempts), use durable storage instead. The rate limiter is for blunting automated floods, not enforcing hard limits.

## Honeypot

A honeypot is an invisible form field that humans never see and never fill, but naive spambots do. When the field comes back non-empty, the submission is bot traffic and you drop it silently.

### Rendering the trap field

Echo the ready-made markup inside your `<form>`:

```php
<?= Mage::helper('core')->getHoneypotFieldHtml() ?>
```

This emits a visually-hidden, `aria-hidden`, non-tab-focusable field so it stays invisible and inaccessible to real users while remaining present in the DOM for bots.

### Checking it server-side

```php
if (Mage::helper('core')->isHoneypotTriggered($request->getPost())) {
    // silently drop: show the normal success page so the bot can't detect the trap
}
```

`isHoneypotTriggered()` accepts any array of form data, so it works for web controllers (`$request->getPost()`) and API processors (a decoded JSON body) alike.

### Install-specific field name

The trap field name is derived deterministically from the install's encryption key (`getHoneypotFieldName()`). This means:

- The **same** install always renders the same field name (the frontend can cache it).
- **Different** installs get different names, so a bot that scrapes one Maho store can't blanket-target every Maho store with one hardcoded payload.

!!! note "What honeypots do and don't stop"
    Honeypots defeat random spambot armies cheaply. A targeted attacker who scrapes your rendered form can see and avoid the trap, so for those pair the honeypot with a captcha.

### The on/off toggle is yours

Core deliberately does **not** own the honeypot enable/disable flag. Gate both the render and the check behind your own module's default-on setting so merchants can turn it off per feature:

```php
// In the template
<?php if (Mage::getStoreConfigFlag('mymodule/abuse/honeypot_enabled')): ?>
    <?= Mage::helper('core')->getHoneypotFieldHtml() ?>
<?php endif ?>

// In the controller
if (Mage::getStoreConfigFlag('mymodule/abuse/honeypot_enabled')
    && Mage::helper('core')->isHoneypotTriggered($request->getPost())) {
    // drop
}
```

## Worked example: the contact form

The contact form (`Mage_Contacts_Service_Message`, which the storefront form and `POST /contact` call) combines all three tools and is the canonical reference implementation:

1. **Honeypot** - a hidden field. Bots that fill it get the normal success page (so they can't detect the trap) and no email is sent.
2. **Per-client and per-email throttle** (`rateLimiter("contact:{$storeId}", ..., RateLimitScope::Ip)` and `rateLimiterBy('contact', $email, ...)`) - blunts automated submission floods. Both transports count together.
3. **Per-recipient throttle** (`rateLimiterBy('contacts_recipient', $email, ...)`) - caps how many auto-reply emails a single address can receive, defeating email-bombing of third parties. The merchant notification is still sent; only the attacker-controllable auto-reply is capped, and only when auto-reply is enabled.

The honeypot switch is a field of the module, under **System > Configuration > General > Contacts > Abuse Protection**. The limits are under **System > Configuration > Advanced > System > Rate limit**, as for every public endpoint:

| Field | Path | Purpose |
|-------|------|---------|
| Honeypot Field | `contacts/abuse/honeypot_enabled` | Adds the invisible trap field. Submissions that fill it are silently dropped. |
| Contact form per IP (web + API) | `system/rate_limit/contact_ip` | Per IP address, for the form and the API together. Default 10 per hour. `0` disables the limit. |
| Contact form per email (web + API) | `system/rate_limit/contact` | Per email address. `0` disables the limit. |
| Contact form auto-reply | `system/rate_limit/contact_auto_reply` | Caps auto-reply emails per address. `0` disables the limit. |

Follow this pattern when adding abuse protection to your own public endpoints: keep the measures invisible to real customers, and don't set limits so low that legitimate visitors get blocked.
