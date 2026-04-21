# AIN Technical Task — Design Spec

This is the internal design spec agreed before building. The deliverable for submission is `../TECHNICAL_PLAN.md` (Part 1) plus the `../code/` project (Part 2). This doc is the source of truth for what we're building and why.

## Goal

Two deliverables for the AIN interview task:

1. **Part 1 — `TECHNICAL_PLAN.md`**: ~1-2 page written plan for the full matching-and-notification feature (matching, async notification, dedup, failure modes, testing).
2. **Part 2 — `code/`**: a runnable Symfony 7 console command that loads a pitch by ID, matches it against a fixed set of investors, prints the matches, and is covered by PHPUnit tests.

## Non-goals

- No real database, no migrations, no fixtures command.
- No email sending. No async queue wiring. No notification dedup table.
- No full notification pipeline — Part 2 is matching only.
- No auth, no HTTP endpoints, no UI.

## Architecture (Part 2 code)

```text
ain-technical-task/code/
├── bin/console
├── composer.json
├── phpunit.xml.dist
├── src/
│   ├── Command/MatchPitchCommand.php          # app:match-pitch <pitchId>
│   ├── Entity/
│   │   ├── Pitch.php                          # id, title, industry, fundingAmount, location
│   │   ├── Investor.php                       # id, name, email, preferences
│   │   └── InvestorPreferences.php            # industries[], minInv, maxInv, locations[]
│   ├── Matching/PitchInvestorMatcher.php      # pure matching logic (service)
│   └── Repository/
│       ├── PitchRepositoryInterface.php
│       ├── InvestorRepositoryInterface.php
│       └── InMemory/
│           ├── InMemoryPitchRepository.php    # fixture pitch for demo
│           └── InMemoryInvestorRepository.php # fixtures A/B/C/D from the PDF
├── config/services.yaml                        # autowire + bind interfaces → in-memory impls
└── tests/Matching/PitchInvestorMatcherTest.php
```

### Structural rationale

- **Repository interfaces, not Doctrine directly.** The command and service depend on interfaces; in-memory classes satisfy them for the demo. Swapping to Doctrine later is a new class, not a refactor. This is also what makes the test fast and DB-free — which is the task's stated preference.
- **`PitchInvestorMatcher` is pure logic** — no DB, no I/O, no framework coupling. It's the unit under test.
- **Command is a thin shell**: parse ID → load pitch → load investors → call matcher → render table. No business logic in the command itself.
- **Doctrine `#[ORM\Entity]` attributes are present** on entities for structure, but no DB is wired up. Task explicitly allows stubs.

## Matching logic

```php
public function matches(Pitch $pitch, Investor $investor): bool
{
    $prefs = $investor->getPreferences();

    return $this->industryMatches($pitch, $prefs)
        && $this->amountInRange($pitch, $prefs)
        && $this->locationMatches($pitch, $prefs);
}
```

Each rule is a small private method for readability and per-rule testability.

### Edge-case decisions

| Concern | Decision | Why |
| --- | --- | --- |
| Industry string comparison | Case-insensitive on both sides | "Technology" vs "technology" shouldn't miss |
| Funding bounds | Inclusive both ends (`min <= amount <= max`) | Matches intuitive "£50k–£500k" expectation |
| Empty `preferred_locations` | Treat as "no preference" → match | Explicitly called out in the PDF |
| Empty `preferred_industries` | No match (don't silently match everything) | Safer default; missing prefs shouldn't mean spam |
| `min > max` on investor (bad data) | No match, log warning | Defensive — real prod data is messy |

### Service API

```php
final class PitchInvestorMatcher
{
    /** @return Investor[] */
    public function findMatchingInvestors(Pitch $pitch, iterable $investors): array;

    public function matches(Pitch $pitch, Investor $investor): bool;
}
```

Bulk method for the command, single-pair method for tests. Both share the same per-investor logic.

### Scale note (for the written plan)

Small N (thousands of investors): in-PHP loop is fine. Past that: push filters into indexed SQL (`industry`, `funding_amount` range, GIN/array index on locations) and only hydrate candidates that pass cheap filters. Mentioned in the written plan's scale section.

## Tests

One `PitchInvestorMatcherTest` using `#[DataProvider]` to drive one parameterised test across:

- **The four PDF scenarios** (A matches; B/C/D don't, each for a different reason).
- **Edge cases**: no location preference matches, inclusive bounds at exactly min/max, case-insensitive industry comparison, empty industry list rejects.

Plus one separate test for the bulk `findMatchingInvestors` method (given `[A, B, C, D]`, expect `[A]`).

No mocking — the matcher is pure logic, so mocks would be noise. Plain object construction.

Run with `vendor/bin/phpunit` from the `code/` directory.

## Written plan (Part 1) scope

A ~1-2 page plain-text document covering what the PDF asks:

1. **High-level design**: PitchPublished event → async message handler → matcher service → notifier → dedup log. Component diagram in text form.
2. **Matching**: same three rules, same edge cases as Part 2, plus the scale note above.
3. **Async notifications**: Symfony Messenger. Publish puts a `NotifyInvestorsOfPitch` message on the queue; a worker consumes it, fans out to per-investor jobs so failures are isolated. Pitch publish returns immediately.
4. **Database changes**: one new `investor_notification` table keyed on `(pitch_id, investor_id)` with unique constraint, plus sent/opened/clicked timestamps.
5. **Failure modes**:
   - Duplicate emails → unique constraint on `(pitch_id, investor_id)`; idempotent handler.
   - Slow matching queries → indexed columns; batch pagination; move heavy filtering to SQL.
   - External email service failure → retry with backoff via Messenger retry strategy; dead-letter after N attempts; alerting on DLQ depth.
   - Investor unsubscribes mid-send → re-check preferences at send time, not just at match time.
6. **Testing**: unit tests for matcher (what we have in Part 2); integration tests for the handler with a fake mailer; end-to-end smoke test that publishes a pitch and asserts a notification row appears.

Scale/constraints commentary: inline where relevant, not a separate section.

## Symfony/PHP versions

Symfony 7.x, PHP 8.2+. Uses attributes (not annotations), readonly promoted properties, typed everything.

## Acceptance criteria

- `cd code && composer install` succeeds on a clean machine with PHP 8.2+.
- `php bin/console app:match-pitch 1` prints a table showing only Investor A.
- `vendor/bin/phpunit` passes all tests.
- `TECHNICAL_PLAN.md` is ~1-2 pages and covers every bullet the PDF asks for.
