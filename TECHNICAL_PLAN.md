# AIN — Pitch Matching & Notification Feature

## Overview

When an entrepreneur publishes a new pitch, we identify investors whose preferences fit it, email each matched investor a summary, and record the notification so we don't re-send and can track engagement.

The design separates the three concerns — matching, notifying, recording — so each can be tested, scaled, and replaced on its own.

## Components

1. `PitchPublishedEvent` — dispatched from the existing pitch-publishing flow, carries only the pitch ID. The publishing transaction is not aware of matching.
2. `NotifyInvestorsOfPitchHandler` — Messenger async handler. Consumes the event from a queue. Loads the pitch, asks the matcher for investors, enqueues one `SendPitchNotification` message per matched investor.
3. `PitchInvestorMatcher` — pure service. Given a pitch and a set of investors (or a criteria query), returns the matched investors. No I/O; framework-free; easy to unit test. (This is what Part 2 implements.)
4. `SendPitchNotificationHandler` — per-investor handler. Re-checks the investor still wants the email (preferences may have changed), records an `investor_notification` row with an "attempted" state, sends via the mailer, then marks it "sent". Failures are retried with backoff and end up in a dead-letter queue after N attempts.
5. `InvestorNotificationRepository` — writes and reads the audit trail. The unique constraint on `(pitch_id, investor_id)` is what guarantees we don't duplicate.

The pitch-publish HTTP request returns as soon as the event is dispatched; the user isn't blocked by matching or mailing.

## Architecture diagram

```
┌─────────────────────────────────────────────────────────────────────┐
│                        HTTP Request Layer                           │
│                                                                     │
│  Entrepreneur  ──►  POST /pitch/publish  ──►  PitchController       │
│                                                  │                  │
│                                    dispatch PitchPublishedEvent     │
│                                                  │                  │
│                                          returns 200 immediately    │
└──────────────────────────────────────────────────┼──────────────────┘
                                                   │
                                           Symfony Messenger
                                            (async queue)
                                                   │
┌──────────────────────────────────────────────────▼──────────────────┐
│                   NotifyInvestorsOfPitchHandler                     │
│                                                                     │
│  load Pitch ──► PitchInvestorMatcher ──► matched []Investor         │
│                       │                        │                    │
│               industry ∧ amount ∧ location     │                    │
│               (all three must be true)         │                    │
│                                                │                    │
│                         for each matched investor                   │
│                                                │                    │
│                    enqueue SendPitchNotification($pitchId,$invId)   │
└─────────────────────────────────────────────────────────────────────┘
                                    │
                    one queue message per investor
                    (fan-out, isolated failures)
                                    │
┌───────────────────────────────────▼─────────────────────────────────┐
│                   SendPitchNotificationHandler                      │
│                                                                     │
│  re-check consent ──► write notification row (state=attempted)      │
│       │                           │                                 │
│  unsubscribed?              unique (pitch_id, investor_id)          │
│       │                     → dedup guarantee                       │
│    skip ──✗                       │                                 │
│                            call Mailer                              │
│                                   │                                 │
│                          ┌────────┴────────┐                        │
│                       success            failure                    │
│                          │                  │                       │
│                   mark "sent"        retry w/ backoff               │
│                          │                  │                       │
│              update sent_at        after N attempts                 │
│                                             │                       │
│                                      dead-letter queue ──► alert    │
└─────────────────────────────────────────────────────────────────────┘
                                    │
                    InvestorNotificationRepository
                    investor_notification table
┌─────────────────────────────────────────────────────────────────────┐
│  pitch_id │ investor_id │ state │ attempted_at │ sent_at │ ...      │
│    1      │     7       │ sent  │  2026-04-21  │  ...    │          │
│    1      │    12       │ sent  │  2026-04-21  │  ...    │          │
│    1      │    31       │ skip  │  2026-04-21  │  null   │          │
└─────────────────────────────────────────────────────────────────────┘
```

## Matching logic

The rules in the brief reduce to three independent predicates AND-ed together:

- industry is in the investor's preferred industries (case-insensitive)
- pitch funding amount is within `[min_investment, max_investment]` inclusive
- pitch location is in the investor's preferred locations, OR the investor has none

Edge cases I'd code for explicitly:

- Empty preferred industries → no match (safer default than "matches everything").
- Empty preferred locations → match (per the brief).
- Inclusive funding bounds.
- Case-insensitive industry and location comparison.
- Malformed `min > max` preference rows → skip with a log, don't crash the batch.

```
                    Pitch arrives
                          │
           ┌──────────────┼──────────────┐
           ▼              ▼              ▼
      industry?        amount?       location?
  pitch.industry    min ≤ amount   pitch.location
    in prefs[]         ≤ max         in prefs[]
  (case-insensitive)  (inclusive)  OR prefs=empty
           │              │              │
        true?          true?          true?
           └──────── AND ──────── AND ──┘
                          │
                    ┌─────┴─────┐
                  match       no match
                    │
             notify investor
```

Implementation-wise, at small scale (thousands of investors) an in-PHP loop is fine and easy to read. Past that the filters move into SQL using `EXISTS` subqueries against indexed join tables (see Database changes below) — the DB returns only matching investors, no PHP loop needed. I'd also paginate: match 500 investors at a time, enqueue their notifications, move on.

## Notifications without blocking publish

Symfony Messenger with a real transport (Redis or AMQP in prod, `doctrine://` with a cron worker is fine for smaller deploys). Two message types:

- `NotifyInvestorsOfPitch($pitchId)` — fan-out.
- `SendPitchNotification($pitchId, $investorId)` — per-recipient.

Splitting into two messages means a slow mailer or one bad address doesn't block the rest. Each per-recipient message is idempotent (see "what could go wrong" below). Retries are handled by Messenger's retry strategy; repeated failures go to a dead-letter transport we alert on.

## Database changes

**New notification table:**

- `investor_notification (pitch_id, investor_id, state, attempted_at, sent_at, opened_at, clicked_at, failure_reason)`
  - PK / unique: `(pitch_id, investor_id)` — this is the dedup guarantee
  - Indexes on `pitch_id` and `investor_id` for lookups and engagement queries

**Normalized investor preference tables (replaces JSON columns):**

Rather than storing preferences as JSON arrays (unindexable), preferences are normalized into dedicated join tables:

- `investor_preferred_industry (id, investor_id FK, industry)`
  - INDEX on `industry` — enables index-backed lookup
  - Values stored lowercase at write time — no `LOWER()` in query, index is used as-is

- `investor_preferred_location (id, investor_id FK, location)`
  - INDEX on `location` — same rationale
  - No rows for an investor = no location preference (matches any location)

- `investor` gains flat columns: `min_investment`, `max_investment`
  - COMPOSITE INDEX on `(min_investment, max_investment)` — covers the range query on both bounds

**Why normalized over JSON:**
`LOWER(json_col)` or `JSON_CONTAINS()` defeat indexes — the DB scans every row. Normalized columns with standard B-tree indexes let the query planner use index seeks instead.

**Matching query strategy:**
`EXISTS` subqueries instead of `JOIN + DISTINCT` — a `JOIN` on a multi-row collection produces duplicate rows that need `DISTINCT` to de-dupe (expensive sort). `EXISTS` short-circuits on first match and produces exactly one row per investor. Collections are eager-loaded in the same query to avoid N+1 when the caller reads them.

## What could go wrong

- **Duplicate emails.** Unique constraint on `(pitch_id, investor_id)` + the send handler writes the row _before_ dispatching to the mailer. If a retry fires and the row already exists in state "sent", we skip.
- **Slow matching queries when investor count grows.** Covered by the SQL indexing and pagination above. At very large scale the matcher becomes a background job that writes match _candidates_ to a table, and the notifier consumes from that table.
- **External mailer failures (rate limits, outage).** Messenger retry with exponential backoff; dead-letter queue after N attempts; ops alerting on DLQ depth. The handler is idempotent so retries are safe.
- **Investor unsubscribes after matching but before send.** The send handler re-checks consent (unsubscribe / hard-bounce state) at send time, not just at match time. One extra query per message; worth it.
- **Pitch deleted between publish and send.** Handler looks up the pitch; if gone, marks the row "skipped" and exits.
- **PII in logs.** Never log email bodies or full investor records — log IDs only.

## Testing

- **Unit tests** for the matcher — the four PDF scenarios plus edges (inclusive bounds, case-insensitivity, no location preference, empty preferred-industries). Fast, no DB, no framework. This is what Part 2 delivers.
- **Integration tests** for `NotifyInvestorsOfPitchHandler` and `SendPitchNotificationHandler` — boot the kernel, use a sync transport so messages run inline, use Symfony's test mailer to assert emails are queued (never actually sent). Assert the `investor_notification` rows are written with the right states.
- **End-to-end smoke test** (nightly or pre-release): publish a pitch in a staging environment, assert a matching investor sees a notification row appear within N seconds.
- **Replay test** for idempotency: fire the same `SendPitchNotification` message twice; assert only one row, only one mail.

## Scale / constraint notes

- Small scale (hundreds-to-low-thousands of investors): in-memory PHP matching on a single worker is fine.
- Medium scale: `DoctrineInvestorRepository.findMatchingPitch()` uses indexed `EXISTS` subqueries — DB filters investors before any PHP runs. Add batch pagination (500/page) and multiple Messenger workers.
- Very large scale (hundreds of thousands of investors, frequent pitches): move matching to its own scheduled job that writes candidates to a table; decouple fan-out from publish entirely. Cache investor preferences in Redis (TTL invalidated on preference update) to avoid repeated DB reads per pitch.
