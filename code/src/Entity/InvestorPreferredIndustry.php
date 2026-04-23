<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'investor_preferred_industry')]
#[ORM\Index(columns: ['industry'], name: 'idx_preferred_industry')]
final class InvestorPreferredIndustry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\ManyToOne(targetEntity: Investor::class, inversedBy: 'preferredIndustries')]
    #[ORM\JoinColumn(nullable: false)]
    private Investor $investor;

    #[ORM\Column(type: 'string', length: 64)]
    private string $industry;

    public function __construct(Investor $investor, string $industry)
    {
        $this->investor = $investor;
        $this->industry = mb_strtolower($industry, 'UTF-8');
    }

    public function industry(): string
    {
        return $this->industry;
    }
}
