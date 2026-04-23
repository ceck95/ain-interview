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
