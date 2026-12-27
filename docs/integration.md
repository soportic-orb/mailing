# Mailing integration guide

How to connect a platform (a web app, a SaaS, a mobile backend) to **Soportic Connecta** (the mailing and support hub of Soportic's platforms, formerly Mailing) at https://connecta.soportic.es.

This page is written for developers **and for AI coding agents** (Claude Code, ChatGPT, Codex, Cursor…). If you are an agent: read it whole before writing code, follow the rules in [Consent and subscription rules](#consent-and-subscription-rules), and finish with the [checklist](#checklist-for-a-finished-integration). Plain Markdown version: https://connecta.soportic.es/integration.md

## What Mailing does and what your platform does

Mailing keeps the contacts of each project (one project per product or organisation), its lists, signup forms, newsletters (campaigns) and automations (email sequences started by a list, a form, a date or an event). It sends through Mailjet, adds the legal footer and the one-click unsubscribe link to every email, and records opens, clicks, bounces and unsubscribes.

Your platform:

- **pushes contacts** to Mailing when they sign up, change, opt in or leave (`POST /api/v1/contacts`);
- **sends events** ("signup", "payment", "trial_started"…) that start automations (`POST /api/v1/events`);
- **embeds** a Mailing signup form where visitors subscribe to the newsletter (an iframe);
- **does not** send newsletters or marketing emails itself, and does not keep its own copy of who unsubscribed: Mailing is the source of truth for subscriptions.

Transactional emails (password reset, invoices, notifications of the product itself) stay in your platform. Do not route them through Mailing.

There is no API to send an email, create a campaign or read statistics. Campaigns, templates and automations are built by people in the Mailing web app.

## Quick start

1. In Mailing, open the project → **Sincronització** → **Connexió nova** → type **API**. Give it a name (for example the platform's name).
   - **Llista on van els contactes**: leave it empty ("Cap") if the platform will choose lists per contact with `lists`. If you pick a list, **every** contact sent with this key is added to it.
2. Save. The key (`mlg_…`) is shown **once**. Store it as a server-side secret, for example `MAILING_API_KEY`, and the base URL as `MAILING_URL=https://connecta.soportic.es`.
3. Check the key:

```bash
curl https://connecta.soportic.es/api/v1/ping -H "Authorization: Bearer $MAILING_API_KEY"
```

```json
{"ok": true, "project": "SysRevAI", "connector": "SysRevAI platform"}
```

4. Push a contact:

```bash
curl -X POST https://connecta.soportic.es/api/v1/contacts \
  -H "Authorization: Bearer $MAILING_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email": "anna@example.com", "first_name": "Anna", "language": "ca", "external_id": "42", "lists": ["Trial accounts"]}'
```

A key belongs to one project. A platform that feeds several projects needs one key per project.

## Authentication and conventions

- Send the key as `Authorization: Bearer mlg_…` (or, if your HTTP client cannot set it, as `X-Api-Key: mlg_…`).
- **Server to server only.** The API sends no CORS headers, and the key gives write access to the project's contacts. Never put it in a browser, a mobile app or a public repository. For visitors subscribing from a web page, embed a [signup form](#signup-forms-embedded-in-your-website).
- Requests: `POST` with a JSON body (`Content-Type: application/json`, UTF-8).
- Responses: JSON, always with `"ok": true|false`; errors carry a human-readable `message` (in Catalan).

| HTTP status | Meaning | What to do |
|---|---|---|
| 200 | Done | — |
| 401 | Missing, wrong or revoked key, or the connection is inactive | Do not retry. Log it and alert someone. |
| 404 | Contact not found (unsubscribe/remove) | Nothing to do. |
| 422 | Invalid body (no valid email, more than 1,000 contacts, bad event name) | Fix the request. Do not retry. |
| 503 | Mailing is being updated (comes with `Retry-After`) | Retry later. |
| 5xx, timeout, network error | Temporary | Retry with backoff. |

## The contact

A contact is identified by its **email** within the project. Sending the same email again updates it (upsert), so every call is safe to repeat.

| Key | Type | Notes |
|---|---|---|
| `email` | string, **required** | Trimmed and lowercased. An invalid email is counted as `invalid` and skipped. |
| `first_name` | string | Up to 120 characters. Used in emails as `{{nom}}`. |
| `last_name` | string | Up to 190 characters. `{{cognoms}}`. |
| `language` | string | `ca`, `es`, `gl`, `eu`, `en` or `fr`. Locales (`es_ES`, `eu-ES`) and names ("Català", "Castellano", "Galego", "Euskara", "English", "Français") are understood. Anything else is ignored and the project's default language is used. Decides the language of the emails the contact gets. |
| `external_id` | string | Your user id, up to 120 characters. **Always send it.** If a contact with this id exists and the email is new, the contact's email is changed instead of creating a second contact. |
| `fields` | object | Custom fields, `{"plan": "pro", "trial_ends": "2027-01-31"}`. See below. |
| `status` | `"subscribed"` or `"unsubscribed"` | **Usually omit it.** See [Consent and subscription rules](#consent-and-subscription-rules). |
| `lists` | array of strings | List names (or numeric ids) to add the contact to. Up to 20. A name that does not exist is created. |
| `remove_lists` | array of strings | Lists to take the contact out of. |
| `consent` | string | What the person accepted, where and when, up to 400 characters. Stored as proof of consent (GDPR) when `status` is `"subscribed"`. |

Also accepted as aliases: `nom`/`nombre` → `first_name`, `cognoms`/`apellidos` → `last_name`, `idioma` → `language`, `correu`/`correo` → `email`, `id` → `external_id`. **Any other top-level key becomes a custom field**, so do not send whole user objects: pick the keys you mean to send.

How updates work:

- A value you send replaces the stored one. **Empty strings and `null` are ignored**: they never clear a value. To clear a field, send a meaningful value such as `"none"`.
- Keys you do not send are left as they are.
- The response says `created`, `updated` or `unchanged` for each contact.

### Custom fields

- A field is created the first time it is sent. Its key is the name lowercased, without accents, with `_` for anything other than letters and digits, up to 40 characters (`"Tipus d'entitat"` → `tipus_d_entitat`). Use simple `snake_case` English or Catalan keys from the start and keep them stable.
- Values are stored as text, up to 1,000 characters. Send numbers and booleans as strings you would show in an email (`"3"`, `"yes"`).
- **Dates:** send `YYYY-MM-DD` (date only). A field whose first value is a date is created as a **date field**, so an automation can start "3 days before `trial_ends`" or "every year on `birthday`".
- In emails, a field is written `{{camp:key}}`, for example `{{camp:plan}}`. Base fields: `{{nom}}`, `{{cognoms}}`, `{{nom_complet}}`, `{{email}}`; with a fallback: `{{nom|there}}`.
- Do not send sensitive data (health, passwords, tokens, payment details, national ids). Mailing is a marketing tool: send only what an email or a segment needs.

## Endpoints

Base URL: `https://connecta.soportic.es`. All endpoints need the key.

### GET /api/v1/ping

Checks the key. Answers `{"ok": true, "project": "…", "connector": "…"}`.

### POST /api/v1/contacts

Creates or updates one contact, or up to **1,000** in one request.

One contact: the contact object as the body.

```json
{"email": "anna@example.com", "first_name": "Anna", "language": "ca", "external_id": "42"}
```

Several:

```json
{
  "contacts": [
    {"email": "anna@example.com", "first_name": "Anna", "external_id": "42", "lists": ["Paying accounts"], "remove_lists": ["Trial accounts"], "fields": {"plan": "pro"}},
    {"email": "joan@example.com", "first_name": "Joan", "language": "es", "external_id": "43", "lists": ["Trial accounts"], "fields": {"trial_ends": "2027-01-31"}}
  ]
}
```

Response:

```json
{
  "ok": true, "created": 1, "updated": 1, "unchanged": 0, "invalid": 0,
  "results": [
    {"email": "anna@example.com", "result": "updated", "lists": ["Paying accounts"], "removed": ["Trial accounts"]},
    {"email": "joan@example.com", "result": "created", "lists": ["Trial accounts"]}
  ]
}
```

Lists:

- `lists` adds the contact to each list (created if the name does not exist; an id that does not exist is ignored).
- Someone who unsubscribed from a list is **not** added back, unless the contact carries `"status": "subscribed"` (an explicit opt-in).
- `remove_lists` takes the contact out of a list, but keeps the record of someone who had unsubscribed from it, so they are never re-added by mistake.
- Use lists for groups a person belongs to because of your platform (account type, plan, role, product). Moving someone between lists when their account changes is one call with `lists` and `remove_lists`.

### POST /api/v1/events

Tells Mailing that something happened to a person. The contact is created or updated exactly as in `/api/v1/contacts` (same keys, including `lists`), and then it enters every **active** automation of the project whose trigger is "Esdeveniment per API" with this event name.

```json
{"event": "signup", "email": "anna@example.com", "first_name": "Anna", "language": "ca", "external_id": "42", "lists": ["Trial accounts"], "fields": {"trial_ends": "2027-01-31"}}
```

The contact data can also go inside `"contact": {…}`.

Response: `{"ok": true, "event": "signup", "contact": "created", "enrolled": 1}`.

- `event`: letters, digits and `_ . : -`, up to 60 characters, compared in lower case. Agree the names with whoever builds the automations in Mailing, and write them down in your code as constants. Suggested names: `signup`, `trial_started`, `trial_ending`, `subscription_started`, `subscription_cancelled`, `payment_failed`, `onboarding_completed`, `inactive_30_days`.
- `enrolled` is how many automations the contact entered. It is `0` when no automation waits for this event (which is fine: events can be sent before the automation exists), when the contact had already gone through it, or when the contact is unsubscribed.
- One event per request. Send events for things that happen, not on a schedule; for "N days before a date" use a date field and a date-triggered automation instead.

### POST /api/v1/contacts/unsubscribe

The person must not get any more emails from this project (newsletter, automations, everything).

```json
{"email": "anna@example.com"}
```

Answers `{"ok": true}`, or 404 if Mailing does not know that email (nothing to do).

### POST /api/v1/contacts/remove

Takes the contact out of the **connection's list** (the one chosen in Mailing when the key was made) without unsubscribing it. Answers 404 if the connection has no list. To leave any other list, use `remove_lists` in `/api/v1/contacts`.

```json
{"email": "anna@example.com"}
```

## Consent and subscription rules

These rules protect the people on the lists and the sender's reputation. Follow them exactly.

1. **Who you may push.** A new contact without `status` is created as subscribed. Push only people with a legal basis to receive the project's emails: users with an account on your platform (customers, trials, members) or people who explicitly subscribed. Never push leads you bought, scraped or imported from elsewhere.
2. **`"status": "subscribed"` only on an explicit opt-in, at the moment it happens**: the person just ticked "Subscribe me to the newsletter" (unticked by default) or pressed a subscribe button. It re-subscribes someone who had unsubscribed, so never send it in syncs, backfills or profile updates. Send `consent` with it: what they accepted, where and when, for example `"Contact form at https://example.com/contact, 2026-12-23"`.
3. **Unsubscribes win.** People unsubscribe in Mailing (link in every email, one-click unsubscribe). Mailing does not call your platform back. Do not keep a separate "newsletter" flag that you push back as `subscribed`: if your platform shows a newsletter switch, turning it off calls `/api/v1/contacts/unsubscribe`, and turning it on is an explicit opt-in (rule 2).
4. **Account closed or deleted:** call `/api/v1/contacts/unsubscribe` (and `remove_lists` if you use lists). Mailing keeps the unsubscribed contact so it is never emailed again by mistake. There is no delete endpoint; a person's request to erase all their data is handled by the Mailing administrator.
5. **Signup forms on public pages** go through Mailing's own form (below), which asks for consent, can ask to confirm by email (double opt-in) and protects against bots. Do not build a public form that posts to the API.

## Signup forms embedded in your website

Create the form in Mailing (**Formularis d'alta**): lists, fields, languages offered, consent text, double opt-in. Its public address is `https://connecta.soportic.es/f/<slug>`, and `?embed=1` gives the compact version for an iframe. The form editor shows the snippet.

```html
<iframe id="mailing-form" src="https://connecta.soportic.es/f/your-form-slug?embed=1"
        title="Newsletter" loading="lazy"
        style="width:100%;max-width:560px;height:640px;border:0"></iframe>
<script>
  // The form reports its height so the iframe never shows a scrollbar.
  window.addEventListener('message', function (e) {
    if (e.origin !== 'https://connecta.soportic.es' || !e.data || !e.data.mailingForm) return;
    document.getElementById('mailing-form').style.height = e.data.height + 'px';
  });
</script>
```

- The form may be embedded on any site.
- It works inside a modal: create the iframe when the modal opens (or set its `src` then), so the anti-bot timer starts when the visitor sees it.
- The page language comes from the form; visitors choose their language in the form if the "Idioma" field is on.
- Do not copy the form's HTML or post to `/f/<slug>` from your own code: it needs a token and a minimum time to fill in, and will reject you.
- A form on your own page that already collects an email (contact form, signup) can offer an optional, unticked "Subscribe me to the newsletter" box. When it is ticked, your server sends the contact with `"status": "subscribed"` and `consent` (rule 2).

## Reliability

- **Never block the user** on Mailing. Call it after your own action succeeds (after the commit, in a background job, a queue, `register_shutdown_function`, `BackgroundTasks`…), with a timeout of about 5 seconds, and catch every error. If Mailing is down, signup must still work.
- **Retry** 5xx, 503 and network errors with exponential backoff (for example 1 min, 5 min, 30 min, 2 h), then give up and log. Do not retry 401 or 422. Calls are idempotent, so a duplicate retry is harmless.
- **Make it switchable:** read the base URL and key from configuration, and do nothing (log once) when the key is empty. Local, test and staging environments should run without a key, or with the key of a separate test project, never against the production project.
- **Backfill** existing users once, with a script, in batches of up to 1,000 contacts per request, without `status`. Run it again safely at any time.
- **Log** what you sent and the response's counts, without the key.
- There is no fixed rate limit; keep to a few requests per second and use batches for bulk work.

## Typical integrations

| When this happens in your platform | Call |
|---|---|
| A user signs up | `POST /api/v1/events` `{"event": "signup", …contact, "lists": ["<account type list>"]}` |
| The account changes type or plan | `POST /api/v1/contacts` with `lists` (new) and `remove_lists` (old), and the new `fields` |
| Name, language or email changes | `POST /api/v1/contacts` with the same `external_id` |
| A trial will end | Send `fields.trial_ends` as `YYYY-MM-DD` when it starts; the automation in Mailing does the rest |
| A payment, a milestone, an inactivity check | `POST /api/v1/events` with a clear event name |
| A contact form with a ticked "Subscribe me" box | `POST /api/v1/contacts` with `"status": "subscribed"`, `consent` and `lists` |
| The user turns the newsletter off in their profile | `POST /api/v1/contacts/unsubscribe` |
| The account is closed or deleted | `POST /api/v1/contacts/unsubscribe` |
| First go-live | Backfill all current users with `POST /api/v1/contacts`, 1,000 at a time |

Keep the mapping (which account type goes to which list, which event names exist) in one place in your code, ideally editable by an administrator, because the people who run Mailing will rename lists and add automations.

## Code

### PHP (no dependencies)

```php
<?php
/** Minimal Mailing client. Configure MAILING_URL and MAILING_API_KEY; with no key it does nothing. */
final class Mailing
{
    public static function contact(array $contact): ?array
    {
        return self::post('/api/v1/contacts', $contact);
    }

    /** @param array[] $contacts up to 1,000 */
    public static function contacts(array $contacts): ?array
    {
        return self::post('/api/v1/contacts', ['contacts' => array_values($contacts)]);
    }

    public static function event(string $event, array $contact): ?array
    {
        return self::post('/api/v1/events', ['event' => $event] + $contact);
    }

    public static function unsubscribe(string $email): ?array
    {
        return self::post('/api/v1/contacts/unsubscribe', ['email' => $email]);
    }

    private static function post(string $path, array $body): ?array
    {
        $key = (string) getenv('MAILING_API_KEY');
        if ($key === '') {
            return null; // not configured: the platform keeps working
        }
        $url = rtrim((string) (getenv('MAILING_URL') ?: 'https://connecta.soportic.es'), '/') . $path;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($raw === false || $code >= 500) {
            error_log("Mailing $path failed (HTTP $code): retry later");
            return null; // queue a retry here if the call matters
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 400) {
            error_log("Mailing $path rejected (HTTP $code): " . ($json['message'] ?? ''));
        }
        return is_array($json) ? $json : null;
    }
}

// After the user is saved:
Mailing::event('signup', [
    'email' => $user->email,
    'first_name' => $user->firstName,
    'last_name' => $user->lastName,
    'language' => $user->locale,
    'external_id' => (string) $user->id,
    'lists' => ['Trial accounts'],
    'fields' => ['trial_ends' => $trial->endsAt->format('Y-m-d')],
]);
```

### Python (httpx, async)

```python
import os
import httpx

MAILING_URL = os.getenv("MAILING_URL", "https://connecta.soportic.es").rstrip("/")
MAILING_API_KEY = os.getenv("MAILING_API_KEY", "")


async def _post(path: str, body: dict) -> dict | None:
    if not MAILING_API_KEY:
        return None  # not configured
    try:
        async with httpx.AsyncClient(timeout=5) as client:
            r = await client.post(
                MAILING_URL + path,
                json=body,
                headers={"Authorization": f"Bearer {MAILING_API_KEY}"},
            )
        if r.status_code >= 500:
            return None  # retry later
        return r.json()
    except httpx.HTTPError:
        return None  # never break the user's request


async def mailing_contact(contact: dict) -> dict | None:
    return await _post("/api/v1/contacts", contact)


async def mailing_event(event: str, contact: dict) -> dict | None:
    return await _post("/api/v1/events", {"event": event, **contact})


async def mailing_unsubscribe(email: str) -> dict | None:
    return await _post("/api/v1/contacts/unsubscribe", {"email": email})

# FastAPI: background_tasks.add_task(mailing_event, "signup", {"email": user.email, "external_id": str(user.id), "language": user.locale})
```

### JavaScript / TypeScript (Node 18+, server side)

```ts
const MAILING_URL = (process.env.MAILING_URL ?? "https://connecta.soportic.es").replace(/\/$/, "");
const MAILING_API_KEY = process.env.MAILING_API_KEY ?? "";

async function post(path: string, body: unknown): Promise<any | null> {
  if (!MAILING_API_KEY) return null; // not configured
  try {
    const r = await fetch(MAILING_URL + path, {
      method: "POST",
      headers: { Authorization: `Bearer ${MAILING_API_KEY}`, "Content-Type": "application/json" },
      body: JSON.stringify(body),
      signal: AbortSignal.timeout(5000),
    });
    if (r.status >= 500) return null; // retry later
    return await r.json();
  } catch {
    return null; // never break the user's request
  }
}

export const mailingContact = (contact: Record<string, unknown>) => post("/api/v1/contacts", contact);
export const mailingEvent = (event: string, contact: Record<string, unknown>) => post("/api/v1/events", { event, ...contact });
export const mailingUnsubscribe = (email: string) => post("/api/v1/contacts/unsubscribe", { email });
```

## What to agree with the Mailing administrator

Before writing code, write down (in the integration's documentation in your repository):

- the **project** in Mailing and who holds the key;
- the **lists** and which users go to each (by account type, plan, role…);
- the **event names** your platform sends and when;
- the **custom fields** and their meaning (dates as `YYYY-MM-DD`);
- the **signup form** slug(s) to embed, if any.

The automations, templates and campaigns that use them are built in Mailing, not in your code.

## Checklist for a finished integration

- [ ] The key is a server-side secret (`MAILING_API_KEY`), never in client code or in the repository; the base URL is configurable.
- [ ] With no key configured, the platform works and sends nothing.
- [ ] Calls run after the user's action succeeds, with a ~5 s timeout, errors caught, and 5xx/network errors retried with backoff.
- [ ] Every contact carries `external_id`; email changes are pushed with it.
- [ ] `language` is sent from the user's preference.
- [ ] `status: "subscribed"` is sent only on an explicit, unticked-by-default opt-in, together with `consent`.
- [ ] Newsletter "off" and account deletion call `/api/v1/contacts/unsubscribe`.
- [ ] Account-type changes move the contact with `lists` and `remove_lists`.
- [ ] Only the fields that emails or segments need are sent, with stable `snake_case` keys; no sensitive data.
- [ ] Event names, lists and fields are documented in the platform's repository.
- [ ] A one-off backfill script pushes existing users in batches of up to 1,000.
- [ ] Public subscription goes through an embedded Mailing form (iframe), not a home-made form.
- [ ] Tests mock the HTTP calls; nothing in CI or development calls the production project.
