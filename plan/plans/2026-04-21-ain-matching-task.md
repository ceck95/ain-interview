# AIN Matching Task Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Produce the two deliverables for AIN's Senior PHP Developer technical task: a ~1-2 page technical plan (`TECHNICAL_PLAN.md`) and a runnable Symfony 7 console command (`app:match-pitch <pitchId>`) with PHPUnit tests, covering the matching rules in the interview PDF.

**Architecture:** A thin Symfony command delegates all logic to a framework-free `PitchInvestorMatcher` service. The service operates on plain entities (Pitch, Investor, InvestorPreferences) fed by in-memory repository implementations behind thin interfaces; no real DB is wired. Tests are plain PHPUnit against the service — no mocks, no kernel boot.

**Tech Stack:** PHP 8.2+, Symfony 7.x (Framework + Console), Doctrine ORM attributes (structure-only, no DB), PHPUnit 11.

---

## Context the engineer needs

The source PDF `ain-technical-task-2026 (2).pdf` lives at the working-directory root. Relevant extract:

- Pitch has: `id`, `title`, `industry`, `funding_amount`, `location`.
- Investor has preferences: `preferred_industries[]`, `min_investment`, `max_investment`, `preferred_locations[]`.
- All three rules must hold for a match:
  1. Industry: pitch's industry is in investor's preferred industries.
  2. Amount: pitch's funding amount is within investor's min/max range.
  3. Location: pitch's location is in investor's preferred locations, OR investor has no location preference.
- Example pitch: `id=1`, industry="technology", funding=150000, location="London".
  - Investor A matches, Investors B/C/D each fail for a different reason.

The design spec we agreed on is at `../design.md` (relative to this file).

**Repo layout target:**

```text
ain-technical-task/
├── TECHNICAL_PLAN.md            ← Part 1 submission
├── plan/                        ← this directory (design + this plan)
│   ├── design.md
│   └── plans/2026-04-21-ain-matching-task.md
└── code/                        ← Part 2 submission
    ├── bin/console
    ├── composer.json
    ├── phpunit.xml.dist
    ├── src/
    │   ├── Command/MatchPitchCommand.php
    │   ├── Entity/{Pitch,Investor,InvestorPreferences}.php
    │   ├── Matching/PitchInvestorMatcher.php
    │   └── Repository/
    │       ├── PitchRepositoryInterface.php
    │       ├── InvestorRepositoryInterface.php
    │       └── InMemory/{InMemoryPitchRepository,InMemoryInvestorRepository}.php
    ├── config/{services.yaml,bundles.php,packages/*.yaml}
    ├── public/index.php  (not really used but Symfony expects it)
    └── tests/Matching/PitchInvestorMatcherTest.php
```

**Running environment note:** PHP/Composer are not installed in the submission directory. The plan assumes the reviewer will run `composer install && vendor/bin/phpunit && php bin/console app:match-pitch 1`. If the author wants to run it locally before submitting, they need PHP 8.2+ and Composer.

---

### Task 1: Create the Composer project skeleton

**Files:**
- Create: `ain-technical-task/code/composer.json`
- Create: `ain-technical-task/code/.gitignore`

- [ ] **Step 1: Write `composer.json`**

Write `ain-technical-task/code/composer.json`:

```json
{
    "name": "ain/matching-task",
    "description": "AIN technical task: pitch-investor matching",
    "type": "project",
    "license": "proprietary",
    "require": {
        "php": ">=8.2",
        "symfony/console": "^7.1",
        "symfony/framework-bundle": "^7.1",
        "symfony/dotenv": "^7.1",
        "symfony/runtime": "^7.1",
        "symfony/yaml": "^7.1",
        "doctrine/orm": "^3.2"
    },
    "require-dev": {
        "phpunit/phpunit": "^11.3"
    },
    "autoload": {
        "psr-4": {
            "App\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "App\\Tests\\": "tests/"
        }
    },
    "config": {
        "allow-plugins": {
            "symfony/runtime": true,
            "symfony/flex": false
        },
        "sort-packages": true
    },
    "scripts": {
        "test": "phpunit"
    },
    "extra": {
        "symfony": {
            "allow-contrib": false,
            "require": "7.1.*"
        }
    }
}
```

- [ ] **Step 2: Write `.gitignore`**

Write `ain-technical-task/code/.gitignore`:

```text
/vendor/
/var/
/.phpunit.result.cache
composer.lock
.phpunit.cache/
```

- [ ] **Step 3: Commit**

```bash
cd ain-technical-task/code
git add composer.json .gitignore
git commit -m "chore: composer skeleton for AIN matching task"
```

---

### Task 2: Add Symfony runtime scaffolding

**Files:**
- Create: `ain-technical-task/code/.env`
- Create: `ain-technical-task/code/bin/console`
- Create: `ain-technical-task/code/public/index.php`
- Create: `ain-technical-task/code/src/Kernel.php`
- Create: `ain-technical-task/code/config/bundles.php`
- Create: `ain-technical-task/code/config/preload.php`
- Create: `ain-technical-task/code/config/packages/framework.yaml`

- [ ] **Step 1: Write `.env`**

```dotenv
APP_ENV=dev
APP_SECRET=not-a-secret-this-is-a-demo
```

- [ ] **Step 2: Write `src/Kernel.php`**

```php
<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
```

- [ ] **Step 3: Write `config/bundles.php`**

```php
<?php

return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
];
```

- [ ] **Step 4: Write `config/preload.php`**

```php
<?php

if (file_exists(dirname(__DIR__).'/var/cache/prod/App_KernelProdContainer.preload.php')) {
    require dirname(__DIR__).'/var/cache/prod/App_KernelProdContainer.preload.php';
}
```

- [ ] **Step 5: Write `config/packages/framework.yaml`**

```yaml
framework:
    secret: '%env(APP_SECRET)%'
    http_method_override: false
    handle_all_throwables: true
    php_errors:
        log: true
    test: false

when@test:
    framework:
        test: true
```

- [ ] **Step 6: Write `bin/console`**

```php
#!/usr/bin/env php
<?php

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

$input  = new ArgvInput();
$env    = $input->getParameterOption(['--env', '-e'], $_SERVER['APP_ENV'] ?? 'dev');
$debug  = ($_SERVER['APP_DEBUG'] ?? ($env !== 'prod')) && !$input->hasParameterOption('--no-debug', true);

$kernel = new Kernel($env, (bool) $debug);
$app    = new Application($kernel);
exit($app->run($input));
```

- [ ] **Step 7: Write `public/index.php`** (Symfony expects it to exist)

```php
<?php

use App\Kernel;

require_once dirname(__DIR__).'/vendor/autoload.php';

return static fn (array $context) => new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
```

- [ ] **Step 8: Commit**

```bash
git add .env bin/ public/ src/Kernel.php config/
git commit -m "chore: Symfony 7 kernel + console scaffolding"
```

---

### Task 3: Implement the `InvestorPreferences` entity

**Files:**
- Create: `ain-technical-task/code/src/Entity/InvestorPreferences.php`

- [ ] **Step 1: Write the entity**

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class InvestorPreferences
{
    /**
     * @param list<string> $preferredIndustries
     * @param list<string> $preferredLocations  Empty list means "no location preference".
     */
    public function __construct(
        #[ORM\Column(type: 'json')]
        private array $preferredIndustries,
        #[ORM\Column(type: 'integer')]
        private int $minInvestment,
        #[ORM\Column(type: 'integer')]
        private int $maxInvestment,
        #[ORM\Column(type: 'json')]
        private array $preferredLocations = [],
    ) {
    }

    /** @return list<string> */
    public function preferredIndustries(): array
    {
        return $this->preferredIndustries;
    }

    public function minInvestment(): int
    {
        return $this->minInvestment;
    }

    public function maxInvestment(): int
    {
        return $this->maxInvestment;
    }

    /** @return list<string> */
    public function preferredLocations(): array
    {
        return $this->preferredLocations;
    }

    public function hasLocationPreference(): bool
    {
        return $this->preferredLocations !== [];
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add src/Entity/InvestorPreferences.php
git commit -m "feat: add InvestorPreferences value object"
```

---

### Task 4: Implement the `Investor` entity

**Files:**
- Create: `ain-technical-task/code/src/Entity/Investor.php`

- [ ] **Step 1: Write the entity**

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'investor')]
final class Investor
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'integer')]
        private int $id,
        #[ORM\Column(type: 'string', length: 255)]
        private string $name,
        #[ORM\Column(type: 'string', length: 255)]
        private string $email,
        #[ORM\Embedded(class: InvestorPreferences::class)]
        private InvestorPreferences $preferences,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function preferences(): InvestorPreferences
    {
        return $this->preferences;
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add src/Entity/Investor.php
git commit -m "feat: add Investor entity"
```

---

### Task 5: Implement the `Pitch` entity

**Files:**
- Create: `ain-technical-task/code/src/Entity/Pitch.php`

- [ ] **Step 1: Write the entity**

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'pitch')]
final class Pitch
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'integer')]
        private int $id,
        #[ORM\Column(type: 'string', length: 255)]
        private string $title,
        #[ORM\Column(type: 'string', length: 64)]
        private string $industry,
        #[ORM\Column(type: 'integer')]
        private int $fundingAmount,
        #[ORM\Column(type: 'string', length: 128)]
        private string $location,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function industry(): string
    {
        return $this->industry;
    }

    public function fundingAmount(): int
    {
        return $this->fundingAmount;
    }

    public function location(): string
    {
        return $this->location;
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add src/Entity/Pitch.php
git commit -m "feat: add Pitch entity"
```

---

### Task 6: Write the failing matcher test (TDD red)

**Files:**
- Create: `ain-technical-task/code/phpunit.xml.dist`
- Create: `ain-technical-task/code/tests/Matching/PitchInvestorMatcherTest.php`

- [ ] **Step 1: Write `phpunit.xml.dist`**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
         cacheDirectory=".phpunit.cache"
         displayDetailsOnTestsThatTriggerWarnings="true">
    <php>
        <ini name="error_reporting" value="-1"/>
        <server name="APP_ENV" value="test" force="true"/>
        <server name="SHELL_VERBOSITY" value="-1"/>
    </php>
    <testsuites>
        <testsuite name="AIN Matching">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>src</directory>
        </include>
    </source>
</phpunit>
```

- [ ] **Step 2: Write the test file**

Write `tests/Matching/PitchInvestorMatcherTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Matching;

use App\Entity\Investor;
use App\Entity\InvestorPreferences;
use App\Entity\Pitch;
use App\Matching\PitchInvestorMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PitchInvestorMatcherTest extends TestCase
{
    #[DataProvider('matchingScenarios')]
    public function testMatchesReturnsExpectedOutcomeForScenario(
        Investor $investor,
        bool $expected,
        string $why,
    ): void {
        $matcher = new PitchInvestorMatcher();

        self::assertSame(
            $expected,
            $matcher->matches(self::examplePitch(), $investor),
            $why,
        );
    }

    public function testFindMatchingInvestorsReturnsOnlyMatchingOnes(): void
    {
        $matcher = new PitchInvestorMatcher();

        $a = self::investor(1, 'Alice',   ['technology', 'fintech'], 50_000, 500_000, ['London', 'Manchester']);
        $b = self::investor(2, 'Bob',     ['healthcare'],            50_000, 500_000, ['London']);
        $c = self::investor(3, 'Carol',   ['technology'],            500_000, 2_000_000, []);
        $d = self::investor(4, 'Dan',     ['technology'],            50_000, 500_000, ['Edinburgh', 'Glasgow']);

        $matched = $matcher->findMatchingInvestors(self::examplePitch(), [$a, $b, $c, $d]);

        self::assertCount(1, $matched);
        self::assertSame(1, $matched[0]->id());
    }

    public static function matchingScenarios(): iterable
    {
        yield 'A matches: industry + amount + location all good' => [
            self::investor(1, 'Alice', ['technology', 'fintech'], 50_000, 500_000, ['London', 'Manchester']),
            true,
            'Investor A should match (PDF example).',
        ];

        yield 'B rejects: wrong industry' => [
            self::investor(2, 'Bob', ['healthcare'], 50_000, 500_000, ['London']),
            false,
            'Industry mismatch must reject even when everything else fits.',
        ];

        yield 'C rejects: pitch amount below investor min' => [
            self::investor(3, 'Carol', ['technology'], 500_000, 2_000_000, []),
            false,
            'Amount below min must reject even with no location preference.',
        ];

        yield 'D rejects: wrong location' => [
            self::investor(4, 'Dan', ['technology'], 50_000, 500_000, ['Edinburgh', 'Glasgow']),
            false,
            'Location outside preferred list must reject.',
        ];

        yield 'edge: amount exactly equal to min matches (inclusive)' => [
            self::investor(5, 'Eve', ['technology'], 150_000, 500_000, ['London']),
            true,
            'Min bound is inclusive.',
        ];

        yield 'edge: amount exactly equal to max matches (inclusive)' => [
            self::investor(6, 'Finn', ['technology'], 10_000, 150_000, ['London']),
            true,
            'Max bound is inclusive.',
        ];

        yield 'edge: empty preferred_locations means no preference, still matches' => [
            self::investor(7, 'Gina', ['technology'], 50_000, 500_000, []),
            true,
            'Empty location list means no location filter (per the PDF).',
        ];

        yield 'edge: industry comparison is case-insensitive' => [
            self::investor(8, 'Hank', ['Technology'], 50_000, 500_000, ['London']),
            true,
            'Case differences must not cause false rejections.',
        ];

        yield 'edge: empty preferred_industries rejects (safe default)' => [
            self::investor(9, 'Iris', [], 50_000, 500_000, ['London']),
            false,
            'No industry set should not match everything — avoid accidental spam.',
        ];
    }

    private static function examplePitch(): Pitch
    {
        return new Pitch(1, 'AI-Powered Recruitment Platform', 'technology', 150_000, 'London');
    }

    /**
     * @param list<string> $industries
     * @param list<string> $locations
     */
    private static function investor(
        int $id,
        string $name,
        array $industries,
        int $min,
        int $max,
        array $locations,
    ): Investor {
        return new Investor(
            $id,
            $name,
            sprintf('%s@example.com', strtolower($name)),
            new InvestorPreferences($industries, $min, $max, $locations),
        );
    }
}
```

- [ ] **Step 3: Run the test (will fail — red)**

Run:

```bash
cd ain-technical-task/code
composer install
vendor/bin/phpunit
```

Expected: FAIL with a "Class App\Matching\PitchInvestorMatcher not found" / autoloader-style error. If composer install already failed because Symfony/Doctrine can't be downloaded offline, note the failure and continue writing tasks — the reviewer will run this themselves.

- [ ] **Step 4: Commit the red test**

```bash
git add phpunit.xml.dist tests/
git commit -m "test: add matcher scenarios (red)"
```

---

### Task 7: Implement the matcher (TDD green)

**Files:**
- Create: `ain-technical-task/code/src/Matching/PitchInvestorMatcher.php`

- [ ] **Step 1: Write the service**

```php
<?php

declare(strict_types=1);

namespace App\Matching;

use App\Entity\Investor;
use App\Entity\InvestorPreferences;
use App\Entity\Pitch;

final class PitchInvestorMatcher
{
    /**
     * @param iterable<Investor> $investors
     * @return list<Investor>
     */
    public function findMatchingInvestors(Pitch $pitch, iterable $investors): array
    {
        $matched = [];
        foreach ($investors as $investor) {
            if ($this->matches($pitch, $investor)) {
                $matched[] = $investor;
            }
        }

        return $matched;
    }

    public function matches(Pitch $pitch, Investor $investor): bool
    {
        $prefs = $investor->preferences();

        return $this->industryMatches($pitch, $prefs)
            && $this->amountInRange($pitch, $prefs)
            && $this->locationMatches($pitch, $prefs);
    }

    private function industryMatches(Pitch $pitch, InvestorPreferences $prefs): bool
    {
        $industries = array_map('strtolower', $prefs->preferredIndustries());

        return in_array(strtolower($pitch->industry()), $industries, true);
    }

    private function amountInRange(Pitch $pitch, InvestorPreferences $prefs): bool
    {
        if ($prefs->minInvestment() > $prefs->maxInvestment()) {
            return false; // malformed preferences, treat as no-match
        }

        return $pitch->fundingAmount() >= $prefs->minInvestment()
            && $pitch->fundingAmount() <= $prefs->maxInvestment();
    }

    private function locationMatches(Pitch $pitch, InvestorPreferences $prefs): bool
    {
        if (!$prefs->hasLocationPreference()) {
            return true;
        }

        $locations = array_map('strtolower', $prefs->preferredLocations());

        return in_array(strtolower($pitch->location()), $locations, true);
    }
}
```

- [ ] **Step 2: Run the tests (green)**

```bash
vendor/bin/phpunit
```

Expected: all 10 test cases pass (9 dataprovider + 1 bulk test).

- [ ] **Step 3: Commit**

```bash
git add src/Matching/PitchInvestorMatcher.php
git commit -m "feat: implement pitch-investor matcher (green)"
```

---

### Task 8: Repository interfaces

**Files:**
- Create: `ain-technical-task/code/src/Repository/PitchRepositoryInterface.php`
- Create: `ain-technical-task/code/src/Repository/InvestorRepositoryInterface.php`

- [ ] **Step 1: Write `PitchRepositoryInterface.php`**

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Pitch;

interface PitchRepositoryInterface
{
    public function find(int $id): ?Pitch;
}
```

- [ ] **Step 2: Write `InvestorRepositoryInterface.php`**

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Investor;

interface InvestorRepositoryInterface
{
    /** @return iterable<Investor> */
    public function all(): iterable;
}
```

- [ ] **Step 3: Commit**

```bash
git add src/Repository/
git commit -m "feat: repository interfaces for pitch and investor"
```

---

### Task 9: In-memory repository implementations (fixtures)

**Files:**
- Create: `ain-technical-task/code/src/Repository/InMemory/InMemoryPitchRepository.php`
- Create: `ain-technical-task/code/src/Repository/InMemory/InMemoryInvestorRepository.php`

- [ ] **Step 1: Write `InMemoryPitchRepository.php`**

```php
<?php

declare(strict_types=1);

namespace App\Repository\InMemory;

use App\Entity\Pitch;
use App\Repository\PitchRepositoryInterface;

final class InMemoryPitchRepository implements PitchRepositoryInterface
{
    /** @var array<int, Pitch> */
    private array $pitches;

    public function __construct()
    {
        $this->pitches = [
            1 => new Pitch(1, 'AI-Powered Recruitment Platform', 'technology', 150_000, 'London'),
        ];
    }

    public function find(int $id): ?Pitch
    {
        return $this->pitches[$id] ?? null;
    }
}
```

- [ ] **Step 2: Write `InMemoryInvestorRepository.php`**

```php
<?php

declare(strict_types=1);

namespace App\Repository\InMemory;

use App\Entity\Investor;
use App\Entity\InvestorPreferences;
use App\Repository\InvestorRepositoryInterface;

final class InMemoryInvestorRepository implements InvestorRepositoryInterface
{
    /** @var list<Investor> */
    private array $investors;

    public function __construct()
    {
        $this->investors = [
            new Investor(
                1,
                'Investor A',
                'a@example.com',
                new InvestorPreferences(['technology', 'fintech'], 50_000, 500_000, ['London', 'Manchester']),
            ),
            new Investor(
                2,
                'Investor B',
                'b@example.com',
                new InvestorPreferences(['healthcare'], 50_000, 500_000, ['London']),
            ),
            new Investor(
                3,
                'Investor C',
                'c@example.com',
                new InvestorPreferences(['technology'], 500_000, 2_000_000, []),
            ),
            new Investor(
                4,
                'Investor D',
                'd@example.com',
                new InvestorPreferences(['technology'], 50_000, 500_000, ['Edinburgh', 'Glasgow']),
            ),
        ];
    }

    public function all(): iterable
    {
        return $this->investors;
    }
}
```

- [ ] **Step 3: Commit**

```bash
git add src/Repository/InMemory/
git commit -m "feat: in-memory repositories with PDF fixture data"
```

---

### Task 10: Wire services.yaml

**Files:**
- Create: `ain-technical-task/code/config/services.yaml`

- [ ] **Step 1: Write `services.yaml`**

```yaml
parameters:

services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'
        exclude:
            - '../src/Entity/'
            - '../src/Kernel.php'

    App\Repository\PitchRepositoryInterface:
        alias: App\Repository\InMemory\InMemoryPitchRepository

    App\Repository\InvestorRepositoryInterface:
        alias: App\Repository\InMemory\InMemoryInvestorRepository
```

- [ ] **Step 2: Commit**

```bash
git add config/services.yaml
git commit -m "chore: wire services and bind repository interfaces to in-memory impls"
```

---

### Task 11: MatchPitchCommand

**Files:**
- Create: `ain-technical-task/code/src/Command/MatchPitchCommand.php`

- [ ] **Step 1: Write the command**

```php
<?php

declare(strict_types=1);

namespace App\Command;

use App\Matching\PitchInvestorMatcher;
use App\Repository\InvestorRepositoryInterface;
use App\Repository\PitchRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:match-pitch',
    description: 'Find investors whose preferences match a pitch.',
)]
final class MatchPitchCommand extends Command
{
    public function __construct(
        private readonly PitchRepositoryInterface $pitches,
        private readonly InvestorRepositoryInterface $investors,
        private readonly PitchInvestorMatcher $matcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('pitchId', InputArgument::REQUIRED, 'ID of the pitch to match against.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io      = new SymfonyStyle($input, $output);
        $pitchId = (int) $input->getArgument('pitchId');

        $pitch = $this->pitches->find($pitchId);
        if ($pitch === null) {
            $io->error(sprintf('Pitch #%d not found.', $pitchId));

            return Command::FAILURE;
        }

        $matched = $this->matcher->findMatchingInvestors($pitch, $this->investors->all());

        $io->section(sprintf('Pitch #%d — %s', $pitch->id(), $pitch->title()));
        $io->writeln(sprintf(
            'industry=%s, funding=%d, location=%s',
            $pitch->industry(),
            $pitch->fundingAmount(),
            $pitch->location(),
        ));

        if ($matched === []) {
            $io->warning('No matching investors.');

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($matched as $investor) {
            $rows[] = [$investor->id(), $investor->name(), $investor->email()];
        }

        $io->table(['ID', 'Name', 'Email'], $rows);
        $io->success(sprintf('%d matched investor(s).', count($matched)));

        return Command::SUCCESS;
    }
}
```

- [ ] **Step 2: Run the command end-to-end**

```bash
php bin/console app:match-pitch 1
```

Expected output (table rendering may differ slightly):

```text
Pitch #1 — AI-Powered Recruitment Platform
industry=technology, funding=150000, location=London

 ---- ------------ ----------------
  ID   Name         Email
 ---- ------------ ----------------
  1    Investor A   a@example.com
 ---- ------------ ----------------

 [OK] 1 matched investor(s).
```

Also run against a missing pitch:

```bash
php bin/console app:match-pitch 999
```

Expected: `[ERROR] Pitch #999 not found.` and a non-zero exit.

- [ ] **Step 3: Commit**

```bash
git add src/Command/MatchPitchCommand.php
git commit -m "feat: app:match-pitch console command"
```

---

### Task 12: Write the Part 1 technical plan

**Files:**
- Create: `ain-technical-task/TECHNICAL_PLAN.md`

- [ ] **Step 1: Write the plan**

Write `ain-technical-task/TECHNICAL_PLAN.md` with exactly the content below (tight, ~1.5 pages, plain text as the PDF encourages):

```markdown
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

Implementation-wise, at small scale (thousands of investors) an in-PHP loop is fine and easy to read. Past that I'd push the filters into SQL: indexed columns on `industry` and `funding_amount`, a join or subquery for the industries / locations arrays (Postgres GIN index if using `jsonb`), then hydrate only survivors. I'd also paginate: match 500 investors at a time, enqueue their notifications, move on.

## Notifications without blocking publish

Symfony Messenger with a real transport (Redis or AMQP in prod, `doctrine://` with a cron worker is fine for smaller deploys). Two message types:

- `NotifyInvestorsOfPitch($pitchId)` — fan-out.
- `SendPitchNotification($pitchId, $investorId)` — per-recipient.

Splitting into two messages means a slow mailer or one bad address doesn't block the rest. Each per-recipient message is idempotent (see "what could go wrong" below). Retries are handled by Messenger's retry strategy; repeated failures go to a dead-letter transport we alert on.

## Database changes

One new table:

- `investor_notification (pitch_id, investor_id, state, attempted_at, sent_at, opened_at, clicked_at, failure_reason)`
  - PK / unique: `(pitch_id, investor_id)` — this is the dedup guarantee
  - Indexes on `pitch_id` and `investor_id` for lookups and engagement queries

No schema changes to `pitch` or `investor`. If `investor_preferences` isn't already split out as its own embedded value object, I'd do that now — it's cleaner and makes the matcher easier to test.

## What could go wrong

- **Duplicate emails.** Unique constraint on `(pitch_id, investor_id)` + the send handler writes the row _before_ dispatching to the mailer. If a retry fires and the row already exists in state "sent", we skip.
- **Slow matching queries when investor count grows.** Covered by the SQL indexing and pagination above. At very large scale the matcher becomes a background job that writes match _candidates_ to a table, and the notifier consumes from that table.
- **External mailer failures (rate limits, outage).** Messenger retry with exponential backoff; dead-letter queue after N attempts; ops alerting on DLQ depth. The handler is idempotent so retries are safe.
- **Investor unsubscribes after matching but before send.** The send handler re-reads preferences / consent at send time, not just at match time. One extra query per message; worth it.
- **Pitch deleted between publish and send.** Handler looks up the pitch; if gone, marks the row "skipped" and exits.
- **PII in logs.** Never log email bodies or full investor records — log IDs only.

## Testing

- **Unit tests** for the matcher — the four PDF scenarios plus edges (inclusive bounds, case-insensitivity, no location preference, empty preferred-industries). Fast, no DB, no framework. This is what Part 2 delivers.
- **Integration tests** for `NotifyInvestorsOfPitchHandler` and `SendPitchNotificationHandler` — boot the kernel, use a sync transport so messages run inline, use Symfony's test mailer to assert emails are queued (never actually sent). Assert the `investor_notification` rows are written with the right states.
- **End-to-end smoke test** (nightly or pre-release): publish a pitch in a staging environment, assert a matching investor sees a notification row appear within N seconds.
- **Replay test** for idempotency: fire the same `SendPitchNotification` message twice; assert only one row, only one mail.

## Scale / constraint notes

- Small scale (hundreds-to-low-thousands of investors): the design above runs fine on a single worker.
- Medium scale: add SQL-side filtering, batch pagination, multiple worker instances (Messenger is already horizontally scalable).
- Very large scale (hundreds of thousands of investors, frequent pitches): move matching to its own scheduled job that writes candidates to a table; decouple fan-out from publish entirely.
```

- [ ] **Step 2: Commit**

```bash
git add TECHNICAL_PLAN.md
git commit -m "docs: Part 1 technical plan"
```

---

### Task 13: Final verification & README

**Files:**
- Create: `ain-technical-task/README.md`

- [ ] **Step 1: Run all tests and the command**

```bash
cd ain-technical-task/code
composer install
vendor/bin/phpunit
php bin/console app:match-pitch 1
php bin/console app:match-pitch 999
```

Expected:
- phpunit: all tests pass, no warnings.
- match-pitch 1: shows Investor A only.
- match-pitch 999: error message, non-zero exit.

If PHP/Composer isn't available on the author's machine, note that explicitly in the submission email rather than skipping — the reviewer needs to know whether it was verified.

- [ ] **Step 2: Write the top-level README**

Write `ain-technical-task/README.md`:

```markdown
# AIN Technical Task Submission

Two deliverables:

- `TECHNICAL_PLAN.md` — Part 1: the written design for the matching + notification feature.
- `code/` — Part 2: a runnable Symfony 7 project implementing the matching rules.

## Running the code

Requires PHP 8.2+ and Composer.

```bash
cd code
composer install
vendor/bin/phpunit               # runs all tests
php bin/console app:match-pitch 1
```

The in-memory fixtures mirror the example data from the task PDF:
- Pitch #1 = "AI-Powered Recruitment Platform" (technology, 150,000, London).
- Investors A/B/C/D match the PDF scenarios — only A should be returned.

## What's where

- `code/src/Matching/PitchInvestorMatcher.php` — the matching service (pure logic).
- `code/src/Command/MatchPitchCommand.php` — `app:match-pitch <pitchId>`.
- `code/src/Entity/` — Pitch, Investor, InvestorPreferences (Doctrine attributes for shape only; no DB is wired).
- `code/src/Repository/InMemory/` — fixture repositories used via interfaces.
- `code/tests/Matching/PitchInvestorMatcherTest.php` — PHPUnit tests: four PDF scenarios + edge cases.
```

- [ ] **Step 3: Commit**

```bash
cd ..
git add README.md
git commit -m "docs: submission README"
```

---

## Definition of Done

- `composer install` succeeds on a clean machine with PHP 8.2+ and Composer.
- `vendor/bin/phpunit` shows all tests passing.
- `php bin/console app:match-pitch 1` prints only Investor A.
- `php bin/console app:match-pitch 999` shows a graceful error and exits non-zero.
- `TECHNICAL_PLAN.md` covers: architecture, matching logic, async notification strategy, DB changes, failure modes, testing, and a short scale note — all within ~1-2 pages.
- `README.md` at the submission root tells the reviewer how to run things.

## Submission checklist

- [ ] Zip `ain-technical-task/` (excluding `code/vendor/` and `code/var/`), OR push to a private GitHub repo and share the link.
- [ ] Attach `TECHNICAL_PLAN.md` separately if the company prefers an inline PDF — export it with any markdown→PDF tool.
