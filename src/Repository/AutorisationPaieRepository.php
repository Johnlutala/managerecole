<?php

namespace App\Repository;

use App\Entity\AutorisationPaie;
use App\Entity\Ecole;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AutorisationPaie> */
class AutorisationPaieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AutorisationPaie::class);
    }

    public function salaire(Ecole $ecole, string $mois, array $statuts): ?AutorisationPaie
    {
        return $this->findOneBy(['ecole' => $ecole, 'type' => AutorisationPaie::TYPE_SALAIRE, 'mois' => $mois, 'statut' => $statuts], ['id' => 'DESC']);
    }

    /**
     * @param Ecole[]|null $portee null = toutes les écoles
     * @return AutorisationPaie[]
     */
    public function rechercher(?array $portee, ?string $statut, ?string $type, ?Ecole $ecole = null, int $limite = 100, ?User $demandeur = null): array
    {
        $qb = $this->createQueryBuilder('a')->innerJoin('a.ecole', 'e')->addSelect('e')->orderBy('a.id', 'DESC')->setMaxResults($limite);
        if ($portee !== null) {
            if ($portee === []) {
                return [];
            }
            $qb->andWhere('a.ecole IN (:portee)')->setParameter('portee', $portee);
        }
        if ($ecole) {
            $qb->andWhere('a.ecole = :ecole')->setParameter('ecole', $ecole);
        }
        if ($demandeur) {
            $qb->andWhere('a.demandeur = :demandeur')->setParameter('demandeur', $demandeur);
        }
        if ($statut !== null && in_array($statut, AutorisationPaie::STATUTS, true)) {
            $qb->andWhere('a.statut = :statut')->setParameter('statut', $statut);
        }
        if ($type !== null && in_array($type, AutorisationPaie::TYPES, true)) {
            $qb->andWhere('a.type = :type')->setParameter('type', $type);
        }

        return $qb->getQuery()->getResult();
    }
}
