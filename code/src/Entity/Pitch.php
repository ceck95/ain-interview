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
