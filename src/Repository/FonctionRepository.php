<?php

namespace App\Repository;

use App\Entity\Fonction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Fonction>
 */
class FonctionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fonction::class);
    }

    /** Fonctions actives ; les gestionnaires d'école n'ont pas droit aux fonctions à accès global. */
    public function queryAssignables(bool $inclureGlobales): QueryBuilder
    {
        $qb = $this->createQueryBuilder('f')
            ->andWhere('f.deleted = false OR f.deleted IS NULL')
            ->andWhere('f.enabled = true OR f.enabled IS NULL')
            ->orderBy('f.nom', 'ASC');
        if (!$inclureGlobales) {
            $qb->andWhere('f.global = false');
        }

        return $qb;
    }

    /** @return Fonction[] */
    public function toutes(): array
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.deleted = false OR f.deleted IS NULL')
            ->orderBy('f.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
