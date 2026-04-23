<?php

declare(strict_types=1);

namespace App\Repository\InMemory;

use App\Entity\Investor;
use App\Entity\Pitch;
use App\Matching\PitchInvestorMatcher;
use App\Repository\InvestorRepositoryInterface;

final class InMemoryInvestorRepository implements InvestorRepositoryInterface
{
    /** @var list<Investor> */
    private array $investors;

    public function __construct()
    {
        $this->investors = [
            new Investor(1, 'Investor A', 'a@example.com', 50_000, 500_000, ['technology', 'fintech'], ['London', 'Manchester']),
            new Investor(2, 'Investor B', 'b@example.com', 50_000, 500_000, ['healthcare'], ['London']),
            new Investor(3, 'Investor C', 'c@example.com', 500_000, 2_000_000, ['technology'], []),
            new Investor(4, 'Investor D', 'd@example.com', 50_000, 500_000, ['technology'], ['Edinburgh', 'Glasgow']),
        ];
    }

    public function all(): iterable
    {
        return $this->investors;
    }

    public function findMatchingPitch(Pitch $pitch): array
    {
        return (new PitchInvestorMatcher())->findMatchingInvestors($pitch, $this->investors);
    }
}
