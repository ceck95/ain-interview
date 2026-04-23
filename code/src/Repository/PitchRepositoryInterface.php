<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Pitch;

interface PitchRepositoryInterface
{
    public function find(int $id): ?Pitch;
}
