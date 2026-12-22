# Testigo

[Leer en español](README.es.md)

Testigo receives webhooks, works out why one failed, and explains it three ways: for the customer, for support, and for the developer. Then a person can correct the notice and send it again.

A shop gets paid but the order never shows up. The log says `422`. Testigo says: "One value arrived in a format we can't use: the amount paid", marks the line, and lets support fix it.

![A failed notice explained for support](docs/notice.jpg)

## What it does

- Checks the HMAC signature and the fields each source must send.
- Keeps every notice, including broken ones. The original is never edited.
- Delivers each event once. If the sender retries, the copy is recorded and ignored.
- Explains seven kinds of failure in Spanish and English.
- Lets a person correct one value in a plain field, or edit the whole JSON, then resends it and logs every attempt.
- Shows where notices are failing: on arrival or at the store. The list has filters and search.
- Drafts a reply to the customer. A person approves it; Testigo doesn't send it.
- Optional: Claude rewrites the explanation. It gets the payload's shape and the diagnosis, not the customer's data.

## Try it

You need PHP 8.4.1 or later with SQLite, and Composer.

```bash
composer setup
php artisan serve
```

Open http://localhost:8000. The test bench sends made-up payments to a simulated store, so you don't need any accounts.

## Send a webhook

```
POST /api/webhooks/{source}
X-Testigo-Signature: sha256=<HMAC-SHA256 of the raw body, in hex>
```

| Response | Meaning |
|---|---|
| 202 | Saved. `status` says whether it was delivered |
| 200 | Already delivered before, so ignored |
| 400 | Not valid JSON |
| 401 | Wrong or absent signature |
| 422 | A field is missing or has the wrong type |

Read notices with `GET /api/notices` and `GET /api/notices/{id}`, using `Authorization: Bearer <TESTIGO_API_TOKEN>`. Filter with `?status=failed`.

## Turn on AI

Set `TESTIGO_AI=true` in `.env`, then give the app credentials:

```bash
ant auth login   # or set ANTHROPIC_API_KEY, ant CLI: https://platform.claude.com/docs/en/cli-sdks-libraries/cli/quickstart
```

It uses Claude Opus 5.6, which keeps requests for 30 days. If a safety filter declines a request, the API retries it with another model.

## Limits

- Sources are added in code or with `php artisan tinker`. There is no screen for it yet.
- Delivery happens during the request, with a 5-second limit. There are no automatic retries.
- If the store processes a notice but its answer is lost, a resend can repeat it. The store should check the `id` too.
- The panel has one shared password, not user accounts.

## Tests

```bash
php artisan test
```

## How the project is organized

Start with [CONTEXT.md](CONTEXT.md). Each working folder has its own, following [ICM](https://github.com/RinDig/Interpretable-Context-Methodology). Those notes are in Spanish.

Built by Lisandro Velásquez ([ExoDoxa](https://exodoxa.xyz)) with Claude Code. Fonts: Barlow and DM Mono, under the SIL Open Font License. The code is [MIT](LICENSE).
