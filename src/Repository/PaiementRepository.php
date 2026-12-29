<?php
namespace App\Repository;
use App\Entity\InscriptionEleve; use App\Entity\Paiement; use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository; use Doctrine\Persistence\ManagerRegistry;
use App\Service\ChangeService;
use App\Entity\Ecole;
use App\Entity\Eleve;
class PaiementRepository extends ServiceEntityRepository { public function __construct(ManagerRegistry $r){parent::__construct($r,Paiement::class);}

    /**
     * @param Eleve[] $eleves
     * @param InscriptionEleve[] $inscriptions
     * @return Paiement[]
     */
    public function validesPourEleves(Ecole $ecole, array $eleves, array $inscriptions): array
    {
        if ($eleves === [] && $inscriptions === []) {
            return [];
        }

        $queryBuilder = $this->createQueryBuilder('p')
            ->addSelect('frais', 'eleve', 'inscription')
            ->join('p.frais', 'frais')
            ->leftJoin('p.eleve', 'eleve')
            ->leftJoin('p.inscription', 'inscription')
            ->andWhere('p.ecole = :ecole')
            ->andWhere('p.statut = :statut')
            ->setParameter('ecole', $ecole)
            ->setParameter('statut', 'valide')
            ->orderBy('p.payeLe', 'ASC')
            ->addOrderBy('p.id', 'ASC');

        $targets = [];
        if ($eleves !== []) {
            $targets[] = 'p.eleve IN (:eleves)';
            $queryBuilder->setParameter('eleves', $eleves);
        }
        if ($inscriptions !== []) {
            $targets[] = 'p.inscription IN (:inscriptions)';
            $queryBuilder->setParameter('inscriptions', $inscriptions);
        }
        $queryBuilder->andWhere('('.implode(' OR ', $targets).')');

        return $queryBuilder->getQuery()->getResult();
    }

    public function totalInscription(InscriptionEleve $inscription, \App\Entity\FraisScolaire $frais): string
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.montant, p.devise, p.tauxChange')
            ->join('p.frais', 'f')
            ->andWhere('p.inscription = :inscription')
            ->andWhere('p.statut = :statut')
            ->andWhere('f.categorie = :categorie')
            ->setParameter('inscription', $inscription)
            ->setParameter('statut', 'valide')
            ->setParameter('categorie', 'inscription')
            ->getQuery()
            ->getArrayResult();

        return $this->totalConverti($rows, $frais->getDevise());
    }

    public function totalPourCible(\App\Entity\FraisScolaire $frais, ?InscriptionEleve $inscription, ?\App\Entity\Eleve $eleve): string
    {
        if (!$inscription && !$eleve) {
            return '0';
        }

        $qb = $this->createQueryBuilder('p')
            ->select('p.montant, p.devise, p.tauxChange')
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

        return $this->totalConverti($qb->getQuery()->getArrayResult(), $frais->getDevise());
    }

    public function totalPour(InscriptionEleve $inscription, \App\Entity\FraisScolaire $frais): string
    {
        return $this->totalPourCible($frais, $inscription, null);
    }

    /**
     * @return array<int, array<int, float>>
     */
    public function totauxParInscriptionEtFrais(\App\Entity\Ecole $ecole): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.inscription) AS inscription, IDENTITY(p.frais) AS frais, p.montant, p.devise, p.tauxChange, f.devise AS deviseFrais')
            ->join('p.frais', 'f')
            ->andWhere('p.ecole = :ecole')
            ->andWhere('p.statut = :statut')
            ->andWhere('p.inscription IS NOT NULL')
            ->setParameter('ecole', $ecole)
            ->setParameter('statut', 'valide')
            ->getQuery()
            ->getArrayResult();

        $totaux = [];
        foreach ($rows as $row) {
            $inscription = (int) $row['inscription'];
            $frais = (int) $row['frais'];
            $totaux[$inscription][$frais] = ($totaux[$inscription][$frais] ?? 0)
                + ChangeService::convertir((float) $row['montant'], $row['devise'], $row['deviseFrais'], $row['tauxChange'], false);
        }

        return $totaux;
    }

    private function totalConverti(array $rows, string $devise): string
    {
        $total = 0.0;
        foreach ($rows as $row) {
            $total += ChangeService::convertir((float) $row['montant'], $row['devise'], $devise, $row['tauxChange'], false);
        }

        return number_format($total, 14, '.', '');
    }
}
