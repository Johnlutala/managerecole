<?php
namespace App\Repository;
use App\Entity\InscriptionEleve; use App\Entity\Paiement; use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository; use Doctrine\Persistence\ManagerRegistry;
class PaiementRepository extends ServiceEntityRepository { public function __construct(ManagerRegistry $r){parent::__construct($r,Paiement::class);} public function totalInscription(InscriptionEleve $i):string{return (string)$this->createQueryBuilder('p')->select('COALESCE(SUM(p.montant),0)')->andWhere('p.inscription=:i')->andWhere('p.statut=:s')->setParameter('i',$i)->setParameter('s','valide')->getQuery()->getSingleScalarResult();}

    public function totalPourCible(\App\Entity\FraisScolaire $frais, ?InscriptionEleve $inscription, ?\App\Entity\Eleve $eleve): string
    {
        if (!$inscription && !$eleve) {
            return '0';
        }

        $qb = $this->createQueryBuilder('p')
            ->select('COALESCE(SUM(p.montant),0)')
            ->andWhere('p.frais = :frais')
            ->andWhere('p.statut = :statut')
            ->setParameter('frais', $frais)
            ->setParameter('statut', 'valide');

        if ($inscription && $eleve) {
            $qb->andWhere('p.inscription = :inscription OR p.eleve = :eleve')
                ->setParameter('inscription', $inscription)
                ->setParameter('eleve', $eleve);
        } elseif ($inscription) {
            $qb->andWhere('p.inscription = :inscription')->setParameter('inscription', $inscription);
        } else {
            $qb->andWhere('p.eleve = :eleve')->setParameter('eleve', $eleve);
        }

        return (string) $qb->getQuery()->getSingleScalarResult();
    }

    public function totalPour(InscriptionEleve $inscription, \App\Entity\FraisScolaire $frais): string
    {
        return (string) $this->createQueryBuilder('p')
            ->select('COALESCE(SUM(p.montant),0)')
            ->andWhere('p.inscription = :inscription')
            ->andWhere('p.frais = :frais')
            ->andWhere('p.statut = :statut')
            ->setParameter('inscription', $inscription)
            ->setParameter('frais', $frais)
            ->setParameter('statut', 'valide')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<int, array<int, float>>
     */
    public function totauxParInscriptionEtFrais(\App\Entity\Ecole $ecole): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.inscription) AS inscription, IDENTITY(p.frais) AS frais, SUM(p.montant) AS total')
            ->andWhere('p.ecole = :ecole')
            ->andWhere('p.statut = :statut')
            ->andWhere('p.inscription IS NOT NULL')
            ->groupBy('p.inscription')
            ->addGroupBy('p.frais')
            ->setParameter('ecole', $ecole)
            ->setParameter('statut', 'valide')
            ->getQuery()
            ->getArrayResult();

        $totaux = [];
        foreach ($rows as $row) {
            $totaux[(int) $row['inscription']][(int) $row['frais']] = (float) $row['total'];
        }

        return $totaux;
    }
}
