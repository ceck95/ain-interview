<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Investor;
use App\Entity\Pitch;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Production repository. Uses an indexed SQL JOIN to filter investors at the
 * database level — no PHP loop over all investors, scales to millions of rows.
 *
 * Swap in via services.yaml:
 *   App\Repository\InvestorRepositoryInterface:
 *       alias: App\Repository\DoctrineInvestorRepository
 */
final class DoctrineInvestorRepository implements InvestorRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function all(): iterable
    {
        return $this->em->getRepository(Investor::class)->findAll();
    }

    /**
     * Filters investors in SQL then eager-loads preference collections.
     *
     * Three performance choices:
     * 1. EXISTS subqueries instead of JOINs — no duplicates, no DISTINCT sort.
     * 2. Parameters pre-lowercased — column index used as-is (no LOWER() on column).
     * 3. Eager-load preferredIndustries + preferredLocations via addSelect —
     *    avoids N+1 when the caller accesses those collections.
     *
     * Schema should have:
     *   - INDEX on investor_preferred_industry(industry)
     *   - INDEX on investor_preferred_location(location)
     *   - COMPOSITE INDEX on investor(min_investment, max_investment)
     *
     * @return list<Investor>
     */
    public function findMatchingPitch(Pitch $pitch): array
    {
        $industry = mb_strtolower($pitch->industry(), 'UTF-8');
        $location = mb_strtolower($pitch->location(), 'UTF-8');
        $amount   = $pitch->fundingAmount();

        return $this->em->createQueryBuilder()
            ->select('i', 'ip', 'il')
            ->from(Investor::class, 'i')
            ->leftJoin('i.preferredIndustries', 'ip')
            ->leftJoin('i.preferredLocations', 'il')
            ->where('i.minInvestment <= :amount')
            ->andWhere('i.maxInvestment >= :amount')
            ->andWhere(
                'EXISTS (
                    SELECT 1 FROM App\Entity\InvestorPreferredIndustry ipi
                    WHERE ipi.investor = i AND ipi.industry = :industry
                )'
            )
            ->andWhere(
                'NOT EXISTS (
                    SELECT 1 FROM App\Entity\InvestorPreferredLocation ipl
                    WHERE ipl.investor = i
                ) OR EXISTS (
                    SELECT 1 FROM App\Entity\InvestorPreferredLocation ipl2
                    WHERE ipl2.investor = i AND ipl2.location = :location
                )'
            )
            ->setParameter('amount', $amount)
            ->setParameter('industry', $industry)
            ->setParameter('location', $location)
            ->getQuery()
            ->getResult();
    }
}
