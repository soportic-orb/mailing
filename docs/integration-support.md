# Support integration guide

How to connect a platform (a web app, a SaaS, a mobile app with its backend) to the **unified support inbox** of **Soportic Connecta** at https://connecta.soportic.es, so that its users' support requests arrive in one inbox shared by every Soportic platform, and the team's answers reach the users inside the platform.

This page is written for developers **and for AI coding agents** (Claude Code, ChatGPT, Codex, Cursor…). If you are an agent: read it whole before writing code, follow the [rules](#rules), and finish with the [checklist](#checklist-for-a-finished-integration). Plain Markdown version: https://connecta.soportic.es/integration/support.md. The mailing (contacts, newsletters) has its own guide: https://connecta.soportic.es/integration.md.

## What Connecta does and what your platform does

Connecta keeps the tickets: who asked, the conversation, the attachments, the status, who in the team handles it, and internal notes. The team answers from the inbox (**Suport** in the Connecta web app), where tickets from every platform are together and can be filtered by platform.

Your platform:

- **creates a ticket** when a user sends a request from its help page, contact form or app (`POST /api/v1/support/tickets`);
- **shows the user their tickets** and the conversation, read from Connecta (`GET /api/v1/support/tickets?external_user_id=…`), and lets them reply (`POST …/messages`) and close a ticket (`POST …/close`);
- **optionally receives a webhook** when the team replies or changes a status, to notify the user (push, in-app badge, its own email);
- **does not keep its own copy** of tickets and messages: Connecta is the source of truth. If the platform had its own helpdesk (tickets tables, an admin inbox), it is replaced by these calls.

By default Connecta also emails the user: an acknowledgement when the ticket is created, and every reply of the team, with a button to the conversation. Both can be turned off per platform (**Suport › Configuració**), for example when the platform notifies its users itself.

Each platform is a **project** in Connecta. All calls with a key only see the tickets of that key's project.

## Quick start

1. In Connecta, choose the platform's project (selector at the top) → **Sincronització** → **+ API** (or **Suport › Configuració › + Clau d'API**).
   - In **Què pot fer aquesta clau** check **Suport**. Check **Contactes** too only if the same key will also push mailing contacts.
   - Optional: **Webhook de la plataforma** (where Connecta POSTs replies and status changes) and **Pàgina del tiquet a la plataforma** (where the button of the emails takes the user, for example `https://app.example.com/help/tickets/{id}`).
2. Save. The key (`mlg_…`) is shown **once**. Store it as a server-side secret, for example `CONNECTA_API_KEY`, and the base URL as `CONNECTA_URL=https://connecta.soportic.es`. If you set a webhook, copy its signing secret (`whsec_…`) from the connection page into `CONNECTA_WEBHOOK_SECRET`.
3. Check the key (the answer lists its `scopes`, which must include `support`):

```bash
curl https://connecta.soportic.es/api/v1/ping -H "Authorization: Bearer $CONNECTA_API_KEY"
```

```json
{"ok": true, "project": "Emergencing", "connector": "Emergencing app", "scopes": ["support"]}
```

4. Create a test ticket:

```bash
curl -X POST https://connecta.soportic.es/api/v1/support/tickets \
  -H "Authorization: Bearer $CONNECTA_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email":"anna@example.com","name":"Anna Puig","external_user_id":"123",
       "language":"ca","subject":"I cannot download the invoice",
       "message":"The button does nothing on Safari.","category":"billing",
       "context":{"plan":"pro","app_version":"2.4.1","page":"/billing"}}'
```

It appears at once in **Suport** in Connecta, and the team gets a notice.

## Rules

- **Server side only.** The key gives access to every ticket of the project. Never put it in a browser, a mobile app bundle or a public repository. The platform's frontend talks to the platform's backend, and the backend calls Connecta.
- **Always scope by the logged-in user.** When the platform lists or opens tickets for a user, pass that user's `external_user_id` (or `email`) taken from the session, never from the request. With `?external_user_id=` (or `?email=`) on a single ticket, Connecta answers 404 if the ticket is not that person's; use it on every call made for a user.
- **Send the user's id.** `external_user_id` is the platform's own id of the user (as a string). It keeps the tickets linked if the user changes their email.
- **Minimal context.** `context` is for what helps the team answer (plan, app version, device, page, organisation id). Never passwords, tokens, payment data, health data or anything the team does not need.
- **No transactional mail through here.** Tickets are for requests from people. Do not open tickets for system alerts or errors.
- **Deleting an account deletes its tickets.** Call `POST /api/v1/support/forget` when a user deletes their account or asks to be forgotten.
- **Do not block the user.** If Connecta does not answer, tell the user the request could not be sent and keep the text so they can retry, or queue it and retry with backoff (see [Reliability](#reliability)).

## Ticket model

| Field | Type | Notes |
|---|---|---|
| `id` | string | UUID. Use it in the URLs below. |
| `reference` | string | Human reference, `S-00012`. Show it to the user. |
| `subject` | string | Up to 190 characters. |
| `category` | string \| null | A key of the project's categories (`GET /api/v1/support/categories`). Unknown keys are ignored. |
| `priority` | string | `normal`, `high` or `urgent`. Default `normal`. |
| `status` | string | `open`, `in_progress`, `waiting` (the team answered and waits for the user), `resolved`, `closed`. |
| `email`, `name` | string | The person who asked. |
| `external_user_id` | string \| null | The platform's id of the user. |
| `language` | string | `ca`, `es`, `gl`, `eu`, `en` or `fr`: language of the emails to the user. Default: the project's. |
| `unread` | bool | The team has replied since the user last read the ticket. |
| `last_reply_by` | string | `agent` or `requester`. |
| `last_reply_at`, `created_at`, `closed_at` | string \| null | ISO 8601, UTC (`2026-12-27T10:15:00Z`). |
| `url` | string | Public page of the ticket on Connecta, where the user can read and reply without an account. The link is the credential: give it only to that user. |
| `messages` | array | Only in the detail: `id`, `author` (`requester` or `agent`), `author_name`, `body` (plain text), `created_at`, `attachments` (`id`, `name`, `mime`, `bytes`). Internal notes of the team are never returned. |

Statuses move like this: a new ticket is `open`; a reply of the team makes it `waiting` (or the status the agent chooses); a reply of the user makes it `open` again (also when it was `resolved` or `closed`); `resolved` tickets are closed automatically after some days (7 by default); closed tickets are deleted after 24 months.

Message bodies are **plain text**. Show them escaped, keeping line breaks (for example `white-space: pre-wrap`). Do not render them as HTML.

## Endpoints

Base URL: `https://connecta.soportic.es`. All endpoints need the key, in `Authorization: Bearer mlg_…` (or `X-Api-Key: mlg_…`), with the **Suport** permission.

| Method and path | What it does |
|---|---|
| `GET /api/v1/ping` | Checks the key; answers the project and the key's `scopes`. |
| `GET /api/v1/support/categories` | Categories of the project, priorities and attachment limits. |
| `POST /api/v1/support/tickets` | Creates a ticket (JSON or multipart with attachments). `201`. |
| `GET /api/v1/support/tickets` | Tickets of one person: `?external_user_id=` and/or `?email=` (one is required), `&status=active` (not closed) or a status, `&limit=` (1–100, default 50). Newest activity first. Also answers `unread`, the number of tickets with replies the user has not read. |
| `GET /api/v1/support/tickets/{id}` | One ticket with its messages. Add `?external_user_id=` (or `?email=`) to check it is that person's. |
| `POST /api/v1/support/tickets/{id}/messages` | The user replies (`message`, optional attachments). Reopens the ticket. `201`. |
| `POST /api/v1/support/tickets/{id}/read` | Marks the team's replies as read by the user (call it when the user opens the ticket). |
| `POST /api/v1/support/tickets/{id}/close` | The user closes the ticket ("my problem is solved"). |
| `GET /api/v1/support/tickets/{id}/attachments/{attachment_id}` | Downloads an attachment (stream it to the user from your backend). |
| `POST /api/v1/support/forget` | Deletes every ticket of a person: `{"external_user_id": "123"}` and/or `{"email": "…"}`. Answers `deleted`. |

### Create a ticket

`POST /api/v1/support/tickets` with JSON:

| Field | Required | Notes |
|---|---|---|
| `email` | yes | The user's email (replies go there if email replies are on). |
| `subject` | yes | Up to 190 characters. |
| `message` | yes | Plain text, up to 20,000 characters. |
| `name` | no | Shown to the team and used in the emails. |
| `external_user_id` | recommended | The platform's id of the user. |
| `language` | no | `ca`, `es`, `gl`, `eu`, `en`, `fr` (or a locale such as `es-ES`). |
| `category` | no | A key from `GET /api/v1/support/categories`. |
| `priority` | no | `normal` (default), `high`, `urgent`. Let the platform decide it (for example `high` for paying plans), not the user. |
| `context` | no | Object with what helps the team: plan, app version, device, page… Up to 20 KB. |
| `attachments` | no | `[{"name": "screenshot.png", "content_base64": "…"}]`. |

Answer (`201`): `{"ok": true, "ticket": {…with messages…}}`. Keep `ticket.id` only if you want to link it to something of yours; you can always list the user's tickets again.

Attachments can also be sent as `multipart/form-data`: the same fields as form fields (`context` as a JSON string) and the files in `attachments[]`. Limits: 5 files per message, 10 MB each; images (PNG, JPEG, GIF, WebP), PDF, plain text and CSV. The type is checked from the content, not the name.

```bash
curl -X POST https://connecta.soportic.es/api/v1/support/tickets \
  -H "Authorization: Bearer $CONNECTA_API_KEY" \
  -F email=anna@example.com -F name="Anna Puig" -F external_user_id=123 \
  -F subject="Error on the calendar" -F message="See the screenshot." \
  -F 'context={"app_version":"2.4.1"}' \
  -F "attachments[]=@screenshot.png"
```

### List and read a user's tickets

```bash
curl "https://connecta.soportic.es/api/v1/support/tickets?external_user_id=123&status=active" \
  -H "Authorization: Bearer $CONNECTA_API_KEY"
```

```json
{"ok": true, "unread": 1, "tickets": [{"id": "6f1c…", "reference": "S-00012", "subject": "I cannot download the invoice",
  "status": "waiting", "unread": true, "last_reply_by": "agent", "last_reply_at": "2026-12-27T10:15:00Z", "…": "…"}]}
```

Use `unread` for a badge on the platform's help menu. Open one with `GET /api/v1/support/tickets/{id}?external_user_id=123`, show the messages, then call `POST /api/v1/support/tickets/{id}/read`.

### Reply and close

```bash
curl -X POST https://connecta.soportic.es/api/v1/support/tickets/6f1c…/messages \
  -H "Authorization: Bearer $CONNECTA_API_KEY" -H "Content-Type: application/json" \
  -d '{"message":"Now it works, thank you!"}'
```

`POST /api/v1/support/tickets/{id}/close` closes it. A later reply of the user opens it again.

### Errors

Errors answer `{"ok": false, "error": "<code>", "message": "<text in Catalan for the logs>"}`:

| HTTP | `error` | When |
|---|---|---|
| 401 | `unauthorized` | Missing, wrong or disabled key. |
| 403 | `forbidden_scope` | The key does not have the **Suport** permission. |
| 404 | `not_found` | The ticket is not of this project or not of the person given. |
| 422 | `invalid`, `invalid_attachment`, `missing_requester` | A required field is missing, an attachment is too big or of a type not accepted, or a list call has no person. |

Show the user a generic message ("We could not send your request, try again in a few minutes") and log the details.

## Webhooks

If the connection has a webhook URL, Connecta POSTs JSON to it:

| `event` | When |
|---|---|
| `ticket.replied` | The team replied. `message` holds `author`, `author_name`, `body` and `created_at`. |
| `ticket.status_changed` | The team changed the status (resolved, closed…). `previous_status` holds the old one. |

```json
{"event": "ticket.replied", "sent_at": "2026-12-27T10:15:02Z",
 "ticket": {"id": "6f1c…", "reference": "S-00012", "status": "waiting", "external_user_id": "123", "email": "anna@example.com", "unread": true, "…": "…"},
 "message": {"author": "agent", "author_name": "Marta", "body": "Hi Anna, …", "created_at": "2026-12-27T10:15:00Z"}}
```

Headers: `X-Connecta-Event`, `X-Connecta-Delivery` (id, the same on retries), `X-Connecta-Timestamp` (Unix seconds) and `X-Connecta-Signature: sha256=<hex>`, the HMAC-SHA256 of `<timestamp>.<raw body>` with the signing secret. Verify it with a constant-time comparison and reject timestamps older than 5 minutes. Answer any `2xx` quickly (within 10 s) and do the work afterwards; any other answer is retried after 1, 5, 30, 120 and 720 minutes. Deliveries can repeat: use `X-Connecta-Delivery` to ignore duplicates.

Internal notes never produce a webhook. Replies of the user (made through your platform or Connecta's page) do not either: your platform already knows.

## What to build in the platform

1. **A "Help" or "Support" page** with a form: subject, message, category (from `GET /api/v1/support/categories`, cache it for an hour), optional attachments. The email, name, user id, language and context come from the session, not from fields the user fills in. For visitors without an account, ask for name and email.
2. **"My requests"**: the list of the user's tickets with reference, subject, status and a dot when `unread`, and a badge with the total `unread` on the help menu.
3. **The ticket page**: the messages in order (the user's and the team's, with the agent's name), attachments, a reply box and a "Close" button. On open, call `/read`.
4. **Notifications** (optional, with the webhook): when `ticket.replied` arrives, tell the user (push, in-app notice). If the platform does this, the project can turn off the replies by email in **Suport › Configuració**.
5. **Account deletion**: call `/forget` with the user's id and email.
6. Set **Pàgina del tiquet a la plataforma** on the connection to the ticket page (`{id}` is replaced by the ticket's id), so the button in Connecta's emails takes the user into the platform instead of Connecta's public page.

Status names for users, ready to translate: `open` "Received", `in_progress` "In progress", `waiting` "Waiting for your reply", `resolved` "Resolved", `closed` "Closed".

### Replacing an existing support module

Many platforms already have tickets of their own (for example a `support_tickets` table, an admin inbox and mail-to-ticket). To move to Connecta:

- Keep the user-facing screens, but make them read and write through the endpoints above instead of the platform's tables.
- Remove the platform's agent inbox: agents answer in Connecta. Keep the admin's access to other tools (users, billing…) as it was.
- Map the old fields: requester → `email`, `name`, `external_user_id`; category slug → `category` (create the same keys in **Suport › Configuració › Categories**); urgent/priority → `priority`; plan, organisation, app version → `context`.
- Old tickets: there is no import endpoint. Leave the old ones readable (read-only) in the platform until they are closed, and send new ones to Connecta.
- If the platform turned incoming emails into tickets, point that mailbox's forwarding to the team's address or keep the importer and call `POST /api/v1/support/tickets` for each email.

## Reliability

- Timeouts of 10 seconds; one quick retry on network errors or `5xx`.
- Creating a ticket is not idempotent: if a call times out, check the user's latest tickets before creating it again, or queue the request and retry from a job.
- Never let a failure of Connecta break the platform's page. Catch it, show a friendly message and log it.
- Webhooks can arrive late, more than once or out of order: always re-read the ticket (`GET …/{id}`) if the order matters.

## Code

### PHP

```php
<?php
final class Connecta
{
    public static function call(string $method, string $path, ?array $json = null): array
    {
        $url = rtrim((string) (getenv('CONNECTA_URL') ?: 'https://connecta.soportic.es'), '/') . $path;
        $ch = curl_init($url);
        $headers = ['Authorization: Bearer ' . getenv('CONNECTA_API_KEY'), 'Accept: application/json'];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
        }
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = is_string($body) ? (json_decode($body, true) ?: []) : [];
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Connecta ' . $status . ': ' . ($data['message'] ?? 'no answer'));
        }
        return $data;
    }

    public static function openTicket(array $user, string $subject, string $message, ?string $category = null): array
    {
        return self::call('POST', '/api/v1/support/tickets', [
            'email' => $user['email'], 'name' => $user['name'], 'external_user_id' => (string) $user['id'],
            'language' => $user['locale'] ?? 'ca', 'subject' => $subject, 'message' => $message, 'category' => $category,
            'context' => ['plan' => $user['plan'] ?? null, 'app_version' => APP_VERSION],
        ])['ticket'];
    }

    public static function myTickets(array $user): array
    {
        return self::call('GET', '/api/v1/support/tickets?external_user_id=' . rawurlencode((string) $user['id']));
    }

    public static function ticket(array $user, string $id): array
    {
        return self::call('GET', '/api/v1/support/tickets/' . rawurlencode($id) . '?external_user_id=' . rawurlencode((string) $user['id']))['ticket'];
    }

    /** Webhook: returns the event, or null if the signature is wrong or too old. */
    public static function verifyWebhook(string $rawBody, array $headers): ?array
    {
        $ts = (string) ($headers['X-Connecta-Timestamp'] ?? '');
        $sig = (string) ($headers['X-Connecta-Signature'] ?? '');
        $expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $rawBody, (string) getenv('CONNECTA_WEBHOOK_SECRET'));
        if ($ts === '' || abs(time() - (int) $ts) > 300 || !hash_equals($expected, $sig)) {
            return null;
        }
        return json_decode($rawBody, true);
    }
}
```

Laravel, Symfony and others: the same calls with their HTTP client. Read the webhook's raw body (`file_get_contents('php://input')`) before any JSON parsing, or the signature will not match.

### Python

```python
import hashlib, hmac, os, time
import httpx

CONNECTA_URL = os.getenv("CONNECTA_URL", "https://connecta.soportic.es").rstrip("/")
HEADERS = {"Authorization": f"Bearer {os.environ['CONNECTA_API_KEY']}"}

def open_ticket(user: dict, subject: str, message: str, category: str | None = None) -> dict:
    r = httpx.post(f"{CONNECTA_URL}/api/v1/support/tickets", headers=HEADERS, timeout=10, json={
        "email": user["email"], "name": user["name"], "external_user_id": str(user["id"]),
        "language": user.get("locale", "ca"), "subject": subject, "message": message,
        "category": category, "context": {"plan": user.get("plan")},
    })
    r.raise_for_status()
    return r.json()["ticket"]

def my_tickets(user_id: str) -> dict:
    r = httpx.get(f"{CONNECTA_URL}/api/v1/support/tickets", headers=HEADERS, timeout=10,
                  params={"external_user_id": user_id})
    r.raise_for_status()
    return r.json()

def verify_webhook(raw_body: bytes, headers) -> bool:
    ts = headers.get("X-Connecta-Timestamp", "")
    expected = "sha256=" + hmac.new(os.environ["CONNECTA_WEBHOOK_SECRET"].encode(),
                                    ts.encode() + b"." + raw_body, hashlib.sha256).hexdigest()
    return bool(ts) and abs(time.time() - int(ts)) <= 300 and hmac.compare_digest(expected, headers.get("X-Connecta-Signature", ""))
```

FastAPI: read the body with `await request.body()` before parsing it.

### TypeScript (Node 18+)

```ts
import { createHmac, timingSafeEqual } from "node:crypto";

const CONNECTA_URL = (process.env.CONNECTA_URL ?? "https://connecta.soportic.es").replace(/\/$/, "");

async function connecta<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(CONNECTA_URL + path, {
    method,
    headers: { Authorization: `Bearer ${process.env.CONNECTA_API_KEY}`, "Content-Type": "application/json" },
    body: body === undefined ? undefined : JSON.stringify(body),
    signal: AbortSignal.timeout(10_000),
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(`Connecta ${res.status}: ${data.message ?? "no answer"}`);
  return data as T;
}

export const openTicket = (u: { id: string; email: string; name: string; locale?: string }, subject: string, message: string) =>
  connecta<{ ticket: { id: string; reference: string } }>("POST", "/api/v1/support/tickets", {
    email: u.email, name: u.name, external_user_id: u.id, language: u.locale ?? "ca", subject, message,
  });

export const myTickets = (userId: string) =>
  connecta<{ unread: number; tickets: unknown[] }>("GET", `/api/v1/support/tickets?external_user_id=${encodeURIComponent(userId)}`);

export function verifyWebhook(rawBody: string, ts: string, signature: string): boolean {
  if (!ts || Math.abs(Date.now() / 1000 - Number(ts)) > 300) return false;
  const expected = "sha256=" + createHmac("sha256", process.env.CONNECTA_WEBHOOK_SECRET!).update(`${ts}.${rawBody}`).digest("hex");
  return expected.length === signature.length && timingSafeEqual(Buffer.from(expected), Buffer.from(signature));
}
```

Next.js route handlers: `await req.text()` gives the raw body for the signature.

## Checklist for a finished integration

- [ ] The key has the **Suport** permission (`GET /api/v1/ping` lists `support`) and lives only on the server (`CONNECTA_API_KEY`, `CONNECTA_URL`).
- [ ] The help form creates tickets with `email`, `name`, `external_user_id`, `language` and a small `context` taken from the session.
- [ ] Categories come from `GET /api/v1/support/categories`; the same keys exist in **Suport › Configuració**.
- [ ] "My requests" lists only the logged-in user's tickets (`?external_user_id=` from the session) and shows the `unread` badge.
- [ ] The ticket page passes `?external_user_id=` on every call, shows the bodies as escaped plain text, lets the user reply, attach files and close, and calls `/read` on open.
- [ ] Attachments are downloaded through the platform's backend, never with the key in the browser.
- [ ] If there is a webhook: signature and timestamp verified on the raw body, duplicates ignored, `2xx` answered quickly, the user notified.
- [ ] **Pàgina del tiquet a la plataforma** is set if the platform has a ticket page; email replies turned off in Connecta if the platform notifies users itself.
- [ ] Deleting an account calls `POST /api/v1/support/forget`.
- [ ] A failure of Connecta shows a friendly message and never breaks the page; the user's text is not lost.
- [ ] The old support module (if any) no longer receives new tickets, and its agent inbox is gone.
- [ ] A test ticket created from the platform appears in Connecta's **Suport**, a reply from Connecta reaches the platform (and the email, if on), and the user's reply reappears in Connecta.
