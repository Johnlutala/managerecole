<?php

namespace App\Repository;

use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RemunerationPersonnel>
 */
class RemunerationPersonnelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RemunerationPersonnel::class);
    }

    public function activePour(?Professeur $professeur, ?User $personnel, ?Personnel $fiche = null): ?RemunerationPersonnel
    {
        $qb = $this->createQueryBuilder('r')
            ->andWhere('r.deleted = false OR r.deleted IS NULL')
            ->andWhere('r.enabled = true OR r.enabled IS NULL')
            ->orderBy('r.id', 'DESC')
            ->setMaxResults(1);

        if ($fiche) {
            $qb->andWhere('r.fiche = :fiche')->setParameter('fiche', $fiche);
        } elseif ($professeur) {
            $qb->andWhere('r.professeur = :professeur')->setParameter('professeur', $professeur);
        } elseif ($personnel) {
            $qb->andWhere('r.personnel = :personnel')->setParameter('personnel', $personnel);
        } else {
            return null;
        }

        return $qb->getQuery()->getOneOrNullResult();
    }
}
