---
description: Request conventions for the Maho v2 API - headers, pagination, store context, idempotency keys, ETag caching, and JSON versus JSON-LD content types.
---

# Conventions <span class="version-badge">v26.7+</span>

## Request Headers

| Header | Required | Description |
|--------|----------|-------------|
| `Authorization` | For auth endpoints | `Bearer <jwt_token>` |
| `Content-Type` | For POST/PUT/PATCH | `application/json` or `application/ld+json`. A PATCH takes `application/merge-patch+json` |
| `Accept` | Optional | `application/json` (default) or `application/ld+json` |
| `X-Store-Code` | Optional | Switch store context (e.g. `default`, `au`), as the `?store=` parameter does. An unknown store gives a 400. A store view that is not active gives the same 400 to a guest or a customer token: only an admin or an API user token can use it. A token restricted to some store views gets a 403 for another store view. When the customer accounts are per website, a customer token has the store views of the website of the customer, see [Authentication](authentication.md) |
| `X-Idempotency-Key` | Optional | Replay protection for mutations (see below) |
| `X-Order-Token` | For guest order lookup | Per-order one-time token for `GET /orders/{incrementId}/details` |
| `If-None-Match` | Optional | ETag for conditional GETs (304 support) |

---

## Updates <span class="version-badge">v27.1+</span>

Use `PATCH` with the content type `application/merge-patch+json` to change a record (JSON merge patch, RFC 7396):

- Only the fields in the body change.
- `null` removes the value of a field, as if a `POST` left the field out. The table below gives the result.
- A list, such as `stores`, replaces the stored list.
- An object, such as `customAttributes`, changes only the keys that it holds.

A record has no `PUT`, because a `PUT` replaces the record and erases each field that the client leaves out. A `PUT` answers `405`. Some paths take a `PUT` whose body is always complete: a list, such as the tier prices of a product, or a single value, such as a configuration setting.

Every record follows the same rules, in `customAttributes` too:

| In the body | Result |
|---|---|
| The field is not there | No change |
| `null`, and the field has a default value | The default value |
| `null`, the field has no default value and can be empty | Empty |
| `null`, the field has no default value and is required | An error: `400` or `422` |
| `""` for a text | Empty, or an error when the field is required |

- To make a custom attribute empty when it has a default value, send `""`.
- With `?store=`, the default value of a product or category field is the value of all store views.
- A `null` in the position of a category, an attribute option or an attribute group puts the record last.
- In a `POST`, a `null` is the same as a field that is not there.
- A GraphQL mutation ignores a `null`, except for the fields whose description says that a `null` clears them.

The fields of a gift card, a review or a revocation request that never change answer `400` in a `PATCH`.

---

## Status codes of a write <span class="version-badge">v27.1+</span>

| Status | When |
|--------|------|
| `201` | A `POST` created a record, such as an order, a comment or an option of an attribute |
| `200` | A `PATCH`, a `PUT`, or a `POST` that runs an action on a record that exists, such as `/orders/{id}/hold` or `/invoices/{id}/capture` |
| `202` | The store accepted the request, and somebody must confirm it (`POST /privacy-requests`) |
| `204` | A `DELETE`, or an action with no body in the answer |

Two `POST` paths that add something answer `200`, because the thing can be there already. A second add of a product to a cart can raise the quantity of its item. An attribute that is in an attribute set moves to the group in the body. The delete of a cart item also answers `200`, with the whole cart.

---

## Dates

A date with a time is in UTC, in the format `YYYY-MM-DD HH:MM:SS`, such as `2026-12-29 13:24:31`. It has no time zone in the text, so read it as UTC. The reports and the dashboard return ISO 8601 with the time zone, such as `2026-12-29T13:24:31+00:00`.

A field with a day only, such as `specialFromDate`, holds a day of the store. The filters `createdFrom`, `createdTo` and `updatedSince` take a UTC day or a UTC date with a time.

---

## Pagination

Most lists have pages. The API document lists `page` and `itemsPerPage` for each list with pages. A list without them, such as `/countries` or `/stores`, returns every item.

| Parameter | Default | Max | Description |
|-----------|---------|-----|-------------|
| `page` | 1 | - | Page number |
| `itemsPerPage` (alias: `pageSize`) | 20 | 100 | Items per page |

Some lists have another size:

| List | Default | Max |
|------|---------|-----|
| `/reviews`, `/products/{id}/reviews`, `/customers/me/orders` | 10 | 100 |
| `/customers` | 15 | 100 |
| `/categories`, `/themes`, `/widget-types`, `/email-templates/defaults`, `/products/{id}/price-history`, `/price-history/noncompliant-products` | 100 | 500 |

**Unknown parameters:** since v27.1, a list answers `400` to a query parameter that it does not know, and the message names the ones that it accepts. Before, a filter with a wrong name had no effect, so the list returned every record. On a list with a `search` filter, `q` is another name of `search`.

**Headers:** since v27.1, each list has the total in `X-Total-Count`. A list with pages has the links to the other pages in `Link`, with the relations `first`, `prev`, `next` and `last`. The last page has no `next`.

```
X-Total-Count: 150
Link: <https://example.com/api/rest/v2/products?page=3>; rel="next", <https://example.com/api/rest/v2/products?page=8>; rel="last"
```

**Response format depends on the negotiated content type:**

`application/json` (default): a JSON array of items. The total and the links are in the headers.

`application/ld+json`: API Platform's Hydra format:

```json
{
  "@context": "/api/contexts/Product",
  "@id": "/api/rest/v2/products",
  "@type": "Collection",
  "totalItems": 150,
  "member": [...],
  "view": {
    "@id": "/api/rest/v2/products?page=1",
    "@type": "PartialCollectionView",
    "first": "/api/rest/v2/products?page=1",
    "last": "/api/rest/v2/products?page=8",
    "next": "/api/rest/v2/products?page=2"
  }
}
```

---

## HTTP Caching

The API sets the cache headers of each `GET`. They depend on the client:

| Client | `Cache-Control` | Meaning |
|--------|-----------------|---------|
| No token, on `/store-config`, `/countries` and `/categories` | `public, max-age=3600` | A browser or a CDN can keep the answer for one hour. With `?store=`, it is `private`: name the store with the `X-Store-Code` header to use a CDN |
| No token, on any other path | `no-store` | Nobody keeps the answer |
| A customer or an API token | `private, no-cache` | The client can keep the answer, but must ask the API again before each use |
| An admin token | `no-store` | An administrator always gets fresh data, so there is no `304` |

Each answer, but not the answer to an admin, has an `ETag` (MD5 of the body). `Vary` names `Authorization`, `Accept` and the headers of the store and the currency.

**Conditional requests:**
```bash
# First request, note the ETag
curl -v /api/rest/v2/products/123
# < ETag: "abc123"

# Subsequent request, get 304 if unchanged
curl /api/rest/v2/products/123 -H 'If-None-Match: "abc123"'
# Returns 304 Not Modified (no body)
```

---

## Idempotency Keys

Protect against duplicate mutations by including `X-Idempotency-Key` on POST/PUT/PATCH requests. If the same key+user+path+method is seen again within 24 hours, the stored response is replayed.

```bash
# First request, processed normally
curl -X POST /api/rest/v2/orders/123/credit-memos \
  -H 'Authorization: Bearer eyJ...' \
  -H 'X-Idempotency-Key: refund-order-123-v1' \
  -H 'Content-Type: application/json' \
  -d '{"items": [{"orderItemId": 456, "qty": 1}]}'

# Duplicate request, returns stored response
curl -X POST /api/rest/v2/orders/123/credit-memos \
  -H 'Authorization: Bearer eyJ...' \
  -H 'X-Idempotency-Key: refund-order-123-v1' \
  -H 'Content-Type: application/json' \
  -d '{"items": [{"orderItemId": 456, "qty": 1}]}'
# Response includes: X-Idempotency-Replayed: true
```

**Key format:** 1-255 characters, alphanumeric + dashes + underscores (`[a-zA-Z0-9_-]`).

**Concurrency:** while the first request with a given key is still executing, a duplicate request receives `409 Conflict` instead of running the operation twice. If a request dies without ever producing a response (worker crash, timeout), its reservation is released after 10 minutes and the key becomes retryable. Only successful (2xx) responses are stored for replay; after a 4xx/5xx the key is immediately retryable.

---

## Webhooks and change notifications

The v2 API does not currently provide outbound webhooks or server-push notifications. There is no mechanism to register a callback URL and be notified when a resource changes.

Integrations that need to react to changes (for example, syncing new or updated orders into an ERP) should **poll** the relevant collection endpoints on a schedule and compare against what they have already processed.

To keep polling cheap, use the conditional-request support documented in [HTTP Caching](#http-caching). Store the `ETag` returned on a collection response and send it back as `If-None-Match` on the next poll: when nothing has changed the API replies with `304 Not Modified` and no body, so you only pay for a full response when there is actually new data. Combine this with [Pagination](#pagination) to walk through results in manageable pages.
