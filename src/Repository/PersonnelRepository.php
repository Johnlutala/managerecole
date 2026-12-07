<?php

namespace App\Repository;

use App\Entity\Ecole;
use App\Entity\Personnel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Personnel>
 */
class PersonnelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Personnel::class);
    }

    /**
     * @param Ecole[]|null $portee  null = aucune restriction (accès global) ; sinon écoles autorisées
     * @return Personnel[]
     */
    public function rechercher(?array $portee, ?Ecole $ecole, ?int $fonctionId, ?string $statut, ?string $terme): array
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('f', 'e')
            ->innerJoin('p.fonction', 'f')
            ->leftJoin('p.ecole', 'e')
            ->andWhere('p.deleted = false OR p.deleted IS NULL')
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC');

        if ($portee !== null) {
            if ($portee === []) {
                return [];
            }
            $qb->andWhere('p.ecole IN (:portee)')->andWhere('f.global = false')->setParameter('portee', $portee);
        }
        if ($ecole) {
            $qb->andWhere('p.ecole = :ecole')->setParameter('ecole', $ecole);
        }
        if ($fonctionId) {
            $qb->andWhere('f.id = :fonction')->setParameter('fonction', $fonctionId);
        }
        if ($statut === '1' || $statut === '0') {
            $qb->andWhere('p.enabled = :statut')->setParameter('statut', $statut === '1');
        }
        $terme = $terme !== null ? trim($terme) : '';
        if ($terme !== '') {
            $qb->andWhere('p.matricule LIKE :q OR p.nom LIKE :q OR p.postnom LIKE :q OR p.prenom LIKE :q OR p.telephone LIKE :q OR p.email LIKE :q')
                ->setParameter('q', '%'.addcslashes($terme, '%_\\').'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function genererMatricule(): string
    {
        do {
            $matricule = 'PERS'.date('Y').str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        } while ($this->findOneBy(['matricule' => $matricule]) !== null);

        return $matricule;
    }
}
