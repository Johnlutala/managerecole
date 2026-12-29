<?php

namespace App\Repository;

use App\Entity\PaiementPersonnel;
use App\Entity\Ecole;
use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PaiementPersonnel>
 */
class PaiementPersonnelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PaiementPersonnel::class);
    }

    public function dejaPaye(Ecole $ecole, string $mois, ?Professeur $professeur, ?User $personnel, ?Personnel $fiche): bool
    {
        if ($professeur === null && $personnel === null && $fiche === null) {
            throw new \InvalidArgumentException('Le bénéficiaire du paiement est obligatoire.');
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) !== 1) {
            throw new \InvalidArgumentException('Le mois de paie doit respecter le format AAAA-MM.');
        }

        $debut = new \DateTimeImmutable($mois.'-01');
        $fin = $debut->modify('+1 month');

        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.ecole = :ecole')
            ->andWhere('(p.moisPaie = :mois OR (p.moisPaie IS NULL AND p.payeLe >= :debut AND p.payeLe < :fin))')
            ->andWhere('(p.deleted = false OR p.deleted IS NULL)')
            ->setParameter('ecole', $ecole)
            ->setParameter('mois', $mois)
            ->setParameter('debut', $debut)
            ->setParameter('fin', $fin);

        if ($professeur) {
            $qb->andWhere('p.professeur = :beneficiaire')->setParameter('beneficiaire', $professeur);
        } elseif ($personnel) {
            $qb->andWhere('p.personnel = :beneficiaire')->setParameter('beneficiaire', $personnel);
        } else {
            $qb->andWhere('p.fiche = :beneficiaire')->setParameter('beneficiaire', $fiche);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
