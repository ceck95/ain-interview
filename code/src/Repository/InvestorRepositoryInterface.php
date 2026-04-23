<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Investor;
use App\Entity\Pitch;

interface InvestorRepositoryInterface
{
    /** @return iterable<Investor> */
    public function all(): iterable;

    /**
     * Returns investors whose preferences match the pitch.
     * In-memory impl uses PHP logic; Doctrine impl uses an indexed SQL JOIN.
     *
     * @return list<Investor>
     */
    public function findMatchingPitch(Pitch $pitch): array;
}
