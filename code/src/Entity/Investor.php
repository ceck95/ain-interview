<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'investor')]
#[ORM\Index(columns: ['min_investment', 'max_investment'], name: 'idx_investment_range')]
final class Investor
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    #[ORM\Column(type: 'string', length: 255)]
    private string $email;

    #[ORM\Column(type: 'integer')]
    private int $minInvestment;

    #[ORM\Column(type: 'integer')]
    private int $maxInvestment;

    /** @var Collection<int, InvestorPreferredIndustry> */
    #[ORM\OneToMany(targetEntity: InvestorPreferredIndustry::class, mappedBy: 'investor', cascade: ['persist'])]
    private Collection $preferredIndustries;

    /** @var Collection<int, InvestorPreferredLocation> */
    #[ORM\OneToMany(targetEntity: InvestorPreferredLocation::class, mappedBy: 'investor', cascade: ['persist'])]
    private Collection $preferredLocations;

    /**
     * @param list<string> $industries
     * @param list<string> $locations  Empty means no location preference.
     */
    public function __construct(
        int $id,
        string $name,
        string $email,
        int $minInvestment,
        int $maxInvestment,
        array $industries = [],
        array $locations = [],
    ) {
        $this->id            = $id;
        $this->name          = $name;
        $this->email         = $email;
        $this->minInvestment = $minInvestment;
        $this->maxInvestment = $maxInvestment;

        $this->preferredIndustries = new ArrayCollection(
            array_map(fn (string $i) => new InvestorPreferredIndustry($this, $i), $industries),
        );

        $this->preferredLocations = new ArrayCollection(
            array_map(fn (string $l) => new InvestorPreferredLocation($this, $l), $locations),
        );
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

    public function minInvestment(): int
    {
        return $this->minInvestment;
    }

    public function maxInvestment(): int
    {
        return $this->maxInvestment;
    }

    /** @return list<string> */
    public function preferredIndustryNames(): array
    {
        return array_values(
            $this->preferredIndustries->map(fn (InvestorPreferredIndustry $i) => $i->industry())->toArray(),
        );
    }

    /** @return list<string> */
    public function preferredLocationNames(): array
    {
        return array_values(
            $this->preferredLocations->map(fn (InvestorPreferredLocation $l) => $l->location())->toArray(),
        );
    }

    public function hasLocationPreference(): bool
    {
        return !$this->preferredLocations->isEmpty();
    }
}
