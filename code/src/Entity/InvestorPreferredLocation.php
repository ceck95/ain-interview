<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'investor_preferred_location')]
#[ORM\Index(columns: ['location'], name: 'idx_preferred_location')]
final class InvestorPreferredLocation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\ManyToOne(targetEntity: Investor::class, inversedBy: 'preferredLocations')]
    #[ORM\JoinColumn(nullable: false)]
    private Investor $investor;

    #[ORM\Column(type: 'string', length: 128)]
    private string $location;

    public function __construct(Investor $investor, string $location)
    {
        $this->investor = $investor;
        $this->location = mb_strtolower($location, 'UTF-8');
    }

    public function location(): string
    {
        return $this->location;
    }
}
