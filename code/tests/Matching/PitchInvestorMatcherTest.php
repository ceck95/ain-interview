<?php

declare(strict_types=1);

namespace App\Tests\Matching;

use App\Entity\Investor;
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

    public function testFindMatchingInvestorsAcceptsGenerator(): void
    {
        $matcher = new PitchInvestorMatcher();

        $generator = (function () {
            yield self::investor(1, 'Alice', ['technology'], 1, 1_000_000, []);
        })();

        $matched = $matcher->findMatchingInvestors(self::examplePitch(), $generator);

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

        yield 'edge: malformed preferences (min > max) rejects' => [
            self::investor(10, 'Jo', ['technology'], 500_000, 100_000, ['London']),
            false,
            'Malformed min>max preference must not match.',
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
            $min,
            $max,
            $industries,
            $locations,
        );
    }
}
