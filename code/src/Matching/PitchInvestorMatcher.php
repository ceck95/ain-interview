<?php

declare(strict_types=1);

namespace App\Matching;

use App\Entity\Investor;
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
        return $this->industryMatches($pitch, $investor)
            && $this->amountInRange($pitch, $investor)
            && $this->locationMatches($pitch, $investor);
    }

    private function industryMatches(Pitch $pitch, Investor $investor): bool
    {
        $industries = array_map('strtolower', $investor->preferredIndustryNames());

        return in_array(strtolower($pitch->industry()), $industries, true);
    }

    private function amountInRange(Pitch $pitch, Investor $investor): bool
    {
        if ($investor->minInvestment() > $investor->maxInvestment()) {
            return false; // malformed preferences, treat as no-match
        }

        return $pitch->fundingAmount() >= $investor->minInvestment()
            && $pitch->fundingAmount() <= $investor->maxInvestment();
    }

    private function locationMatches(Pitch $pitch, Investor $investor): bool
    {
        if (!$investor->hasLocationPreference()) {
            return true;
        }

        $locations = array_map('strtolower', $investor->preferredLocationNames());

        return in_array(strtolower($pitch->location()), $locations, true);
    }
}
