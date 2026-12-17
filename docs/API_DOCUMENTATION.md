# REST API v1 – CRM

Base URL: `https://<domeniu>/api/v1` · format: JSON · owner: CRM module (`routes/api.php`, section "CRM").

## Authentication

Every request needs a personal token: `Authorization: Bearer pg_…`.

- Tokens are created in the back office: **Sistem → Tokenuri API** (`/admin/crm/api-tokens`). The plain token is shown
  **once**; only its SHA-256 hash is stored (table `api_tokens`).
- A token acts on behalf of the user who created it and can never do more than that user: each endpoint checks the
  same permission as the admin panel (`leads.view`, …) **and** that the token was granted that ability.
- Optional expiry date. Revoking a token (same page) takes effect immediately. Inactive users' tokens stop working.
- Rate limit: 120 requests / minute per user (`429 Too Many Requests` beyond it).

| Status | Meaning |
|---|---|
| 401 | missing / unknown / expired token, or inactive user |
| 403 | the user or the token lacks the permission (`required_permission` in the body) |
| 404 | record not found |
| 409 | appointment conflict (see below) |
| 422 | validation error (`errors` object, messages in Romanian) |

## Pagination

List endpoints return Laravel's paginator: `data` (array), `current_page`, `per_page`, `total`, `last_page`,
`next_page_url`, … Query: `page`, `per_page` (1–100, default 25).

## Endpoints

| Method & path | Permission | Notes |
|---|---|---|
| `GET /leads` | `leads.view` | filters: `stage` (stage key), `type`, `assigned_to`, `q`, `created_from`, `created_until` |
| `GET /leads/{id}` | `leads.view` | |
| `POST /leads` | `leads.create` | creates a lead with `source = "api"`, fires the internal "new lead" notification |
| `PATCH /leads/{id}/stage` | `leads.update` | body `stage` (stage key); a "lost" stage requires `lost_reason` |
| `GET /customers`, `GET /customers/{id}` | `customers.view` | filter `q`; anonymised (GDPR) customers are not listed |
| `GET /vehicles`, `GET /vehicles/{id}` | `vehicles.view` | filters `q` (plate / VIN / make / model), `customer_id` |
| `GET /quotes`, `GET /quotes/{id}` | `quotes.view` | filters `status`, `customer_id`; the detail includes `items` |
| `GET /appointments` | `appointments.view` | filters `from`, `until` (dates), `assigned_to`, `status` |
| `POST /appointments` | `appointments.create` | see below |
| `GET /claims`, `GET /claims/{id}` | `claims.view` | filters `status`, `customer_id`; the detail includes `missing_required_documents` |

Pipeline stage keys (default seed): `new`, `contacted`, `needs_assessment`, `quote_preparing`, `quote_sent`,
`negotiation`, `quote_accepted`, `scheduled`, `in_progress`, `won`, `lost` (administrators can add stages).

### POST /leads

| Field | Rules |
|---|---|
| `contact_name` | required, max 255 |
| `contact_email` / `contact_phone` | at least one is required |
| `type` | optional: `quote`, `contact`, `appointment`, `claim`, `b2b`, `fleet`, `other` (default `contact`) |
| `title`, `description`, `source_detail` | optional (a title is generated when missing) |
| `customer_id`, `vehicle_id`, `service_id` | optional, must exist |
| `priority` | optional: `low`, `normal`, `high`, `urgent` |
| `estimated_value`, `via_insurance` | optional |

```sh
curl -X POST https://<domeniu>/api/v1/leads \
  -H "Authorization: Bearer pg_…" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"contact_name":"Ion Popescu","contact_phone":"0722000111","type":"quote","description":"Parbriz fisurat"}'
```

Response `201`: `{"data": {"id": 12, "reference": "PG-L-2026-000012", "stage": {"key": "new", …}, …}}`

### POST /appointments

Fields: `title` (required), `starts_at` (required, date-time), `ends_at` (optional – default duration from
`crm.appointment_default_minutes`), `all_day`, `status` (`requested` default, or `confirmed`), `customer_id`,
`vehicle_id`, `lead_id`, `service_id`, `assigned_to`, `department_id`, `resource_id`, `description`.

If the same assignee or workshop resource already has an overlapping appointment the request is refused with
**409** and the list of `conflicts`. Conflicts can only be overridden by a person in the back office, never through the API.

## Data exposure

Responses are built from explicit whitelists (`App\Http\Controllers\Crm\Api\Transform`): token hashes, internal notes,
documents and files are never returned. There are no endpoints for attachments, quote acceptance tokens or
work orders in v1, and nothing can be deleted through the API.
