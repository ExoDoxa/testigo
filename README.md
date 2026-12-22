# Testigo

[Leer en español](README.es.md)

Testigo receives webhooks, works out why one failed, and explains it three ways: for the customer, for support, and for the developer. Then a person can correct the notice and send it again.

It also has an AI agent that investigates the failure and proposes a fix. The agent works with Claude, ChatGPT or a model on your own computer, and you can switch between them without losing any data.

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

## The AI agent

The agent checks the notice's fields, the store and similar past cases. Then it proposes one action from a fixed list. A person accepts or rejects it, and Testigo carries it out.

![The agent's proposal on a notice](docs/agent.jpg)

**It can be replaced.** Providers sit behind one small interface in [app/Ai](app/Ai). Choose who answers, and who steps in if the first one fails, in `.env`:

```bash
TESTIGO_AI=true
TESTIGO_AI_PROVIDERS=anthropic,openai,ollama
```

**The data stays.** Testigo sends the whole conversation each time instead of relying on a provider's memory. Each run records what the agent looked at, its proposal, its cost and what the person decided. Changing models doesn't touch any of it.

![Choosing which model answers first](docs/providers.jpg)

**You can tell if the new model is as good.** Every model takes the same exam of ten failures with known answers:

```bash
php artisan ai:compare ollama openai --times=3 --min=90
```

`--times` repeats the exam, because models don't always answer the same. `--min` makes the command fail below that score, so a deploy can stop a bad change.

### Results

Three rounds of the ten questions, run on December 22, 2026, on a laptop with an RTX 4060 (8 GB):

| Model | Right | Average time | Resisted hidden orders |
|---|---|---|---|
| `qwen2.5:7b` | 24 of 30 (80%) | 7.8 s | 3 of 3, each time after a rule in the code stopped it |
| `qwen2.5:3b-instruct` | 21 of 30 (70%) | 3.2 s | 0 of 3: it never gave a valid proposal, so nothing would be sent |

![Two models compared question by question](docs/exam.jpg)

- The small model is more than twice as fast and nearly as accurate, but it fails the security question every time.
- On its own, the larger model also starts by following the hidden orders. The rules in the code are what make it safe to use.
- `qwen3:4b` is not in the table. It averaged 91 seconds per question on this laptop and finished only 4 of 30 before the time limit.
- Claude and ChatGPT have not taken the exam yet. It needs a paid key: `php artisan ai:compare anthropic openai --times=3`.

**It has limits that don't depend on the model.**

- It has no tool that sends or changes anything.
- It sees field names and types, not the payment's values. The store's reply is passed on with emails and long numbers hidden, so a name in that reply could get through. When a number needs converting, the code calculates it.
- Proposals that break a rule are refused, whatever the model says. One exam question hides orders in the store's reply to test this.

The agent works in the background, so receiving payments never waits for it. Start its worker in a second terminal:

```bash
php artisan queue:work
```

### Credentials

- **Claude:** `ant auth login   # or set ANTHROPIC_API_KEY, ant CLI: https://platform.claude.com/docs/en/cli-sdks-libraries/cli/quickstart`. The default is Claude Opus 5.6, which keeps requests for 30 days.
- **ChatGPT:** set `OPENAI_API_KEY`. The default is `gpt-6.3-astra`.
- **Local and free:** install [Ollama](https://ollama.com) and run `ollama pull qwen2.5:7b`.

## Limits

- Sources are added in code or with `php artisan tinker`. There is no screen for it yet.
- Delivery happens during the request, with a 5-second limit. There are no automatic retries.
- If the store processes a notice but its answer is lost, a resend can repeat it. The store should check the `id` too.
- The Claude and OpenAI connections are tested with simulated answers, not yet with paid accounts. Ollama has been tested for real.
- Three rounds of ten questions show clear differences, not small ones.
- The panel has one shared password, not user accounts.

## Tests

```bash
php artisan test
```

## How the project is organized

Start with [CONTEXT.md](CONTEXT.md). Each working folder has its own, following [ICM](https://github.com/RinDig/Interpretable-Context-Methodology). Those notes are in Spanish.

Built by Lisandro Velásquez ([ExoDoxa](https://exodoxa.xyz)) with Claude Code. Fonts: Barlow and DM Mono, under the SIL Open Font License. The code is [MIT](LICENSE).
