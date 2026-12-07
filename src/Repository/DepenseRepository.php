<?php
namespace App\Repository;
use App\Entity\Depense; use App\Entity\Personnel; use App\Entity\Professeur; use App\Entity\User; use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository; use Doctrine\Persistence\ManagerRegistry;
class DepenseRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $r){parent::__construct($r,Depense::class);}

    /** @return Depense[] Avances d'un agent pas encore retenues sur un salaire. */
    public function avancesNonRetenues(?Professeur $professeur, ?User $personnel, ?Personnel $fiche = null): array
    {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.type = :type')->setParameter('type', Depense::TYPE_AVANCE)
            ->andWhere('d.retenue = false')
            ->andWhere('d.deleted = false OR d.deleted IS NULL')
            ->orderBy('d.moisConcerne', 'ASC');
        if ($fiche) {
            $qb->andWhere('d.fiche = :f')->setParameter('f', $fiche);
        } elseif ($professeur) {
            $qb->andWhere('d.professeur = :p')->setParameter('p', $professeur);
        } elseif ($personnel) {
            $qb->andWhere('d.personnel = :u')->setParameter('u', $personnel);
        } else {
            return [];
        }

        return $qb->getQuery()->getResult();
    }
}
