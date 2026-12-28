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

| Method | What it changes |
|--------|-----------------|
| `PATCH` | Only the fields in the body (JSON merge patch, RFC 7396). `null` resets a field to the value that a new record has |
| `PUT` | The whole record. A field that the body leaves out gets the value that a new record has, as with a `POST` |

A list in the body, such as `stores`, replaces the stored list. `customAttributes` is an object: a `PATCH` changes only the attributes in it, and a `PUT` resets the others.

Use `PATCH` to change some fields. The API returns the `content` of a CMS or blog record with its directives resolved, so a client that sends back the whole record with a `PUT` stores the resolved text.

Gift cards, reviews and revocation requests have no `PUT`, because most of their fields never change. Stock has no `PUT`, because a left-out quantity must not become 0. Their `PATCH` answers `400` to a field that cannot change.

These resources do not follow the table yet, and their `PUT` changes only the sent fields: products and categories.

---

## Pagination

Collection endpoints support pagination via query parameters (REST) or arguments (GraphQL):

| Parameter | Default | Max | Description |
|-----------|---------|-----|-------------|
| `page` | 1 | - | Page number |
| `itemsPerPage` (alias: `pageSize`) | 20 | 100 | Items per page |

**Response format depends on the negotiated content type:**

`application/json` (default): a JSON array of items. Total count and next-page links are returned via the `Link` header (`Link: <...?page=2>; rel="next"`).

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

The API automatically sets cache headers on GET responses:

| Endpoint Type | Cache-Control | Max-Age |
|---------------|---------------|---------|
| Public (unauthenticated) | `public` | 3600 (1 hour) |
| Auth collection | `private, must-revalidate` | 60 (1 min) |
| Auth single resource | `private, must-revalidate` | 300 (5 min) |

All responses include:
- `ETag` header (MD5 of response body)
- `Vary: Authorization, Accept`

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
