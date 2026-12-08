<?php

namespace App\Service;

use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\User;
use App\Repository\DepenseRepository;
use App\Repository\PaiementPersonnelRepository;
use App\Repository\PaiementRepository;
use App\Repository\PersonnelRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\RemunerationPersonnelRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Règles métier des décaissements, partagées entre le web et l'API.
 * Les erreurs de règle sont signalées par une \DomainException au message lisible.
 */
class DecaissementService
{
    public const PLAFOND_AVANCE = 0.6;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PaiementRepository $paiements,
        private readonly DepenseRepository $depenses,
        private readonly PaiementPersonnelRepository $paiementsPersonnel,
        private readonly ProfesseurRepository $professeurs,
        private readonly UserRepository $users,
        private readonly PersonnelRepository $fiches,
        private readonly RemunerationPersonnelRepository $remunerations,
        private readonly ChangeService $change,
    ) {
    }

    public function totaux(Ecole $ecole, string $devise): array
    {
        $entrees = 0.0;
        foreach ($this->paiements->findBy(['ecole' => $ecole, 'statut' => 'valide', 'devise' => $devise]) as $p) {
            $entrees += (float) $p->getMontant();
        }
        $sorties = 0.0;
        foreach ($this->depenses->findBy(['ecole' => $ecole, 'deleted' => false, 'devise' => $devise]) as $d) {
            $sorties += (float) $d->getMontant();
        }
        foreach ($this->paiementsPersonnel->findBy(['ecole' => $ecole, 'deleted' => false, 'devise' => $devise]) as $s) {
            $sorties += (float) $s->getMontant();
        }

        return ['entrees' => $entrees, 'sorties' => $sorties, 'solde' => $entrees - $sorties];
    }

    public function solde(Ecole $ecole, string $devise): float
    {
        return $this->totaux($ecole, $devise)['solde'];
    }

    public function creerDepense(Ecole $ecole, string $libelle, float $montant, string $devise, ?string $beneficiaire, ?string $observation, ?User $par): Depense
    {
        $libelle = trim($libelle);
        if ($libelle === '' || $montant <= 0 || !in_array($devise, ['USD', 'CDF'], true)) {
            throw new \DomainException('Vérifiez le motif, le montant et la devise du décaissement.');
        }

        $depense = (new Depense())
            ->setEcole($ecole)
            ->setLibelle(mb_substr($libelle, 0, 150))
            ->setMontant(number_format($montant, 2, '.', ''))
            ->setDevise($devise)
            ->setTauxChange($this->change->courant()?->getCdfParUsd())
            ->setBeneficiaire($beneficiaire ? mb_substr($beneficiaire, 0, 100) : null)
            ->setObservation($observation ?: null);
        if ($par) {
            $depense->setCreatedBy($par);
        }
        $this->em->persist($depense);
        $this->em->flush();

        return $depense;
    }

    public function creerAvance(Ecole $ecole, string $cle, string $mois, float $montant, ?string $observation, ?User $par, ?string $devise = null): Depense
    {
        $cible = $this->agent($cle, $ecole);
        if ($cible === null) {
            throw new \DomainException('Choisissez un agent trouvé dans la base de données.');
        }
        $montant = round($montant, 2);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) !== 1 || $montant <= 0) {
            throw new \DomainException('Indiquez le mois concerné et un montant valide.');
        }

        $config = $this->remunerations->activePour($cible['professeur'], $cible['personnel'], $cible['fiche']);
        if (!$config) {
            throw new \DomainException('Cet agent n’a pas de rémunération configurée : l’avance est impossible.');
        }

        $devise ??= $config->getDevise();
        $taux = $this->change->courant()?->getCdfParUsd();
        if ($taux === null) {
            throw new \DomainException('Configurez d’abord le taux USD/CDF avant d’exécuter une avance.');
        }
        $montantSalaire = ChangeService::convertir($montant, $devise, $config->getDevise(), $taux);
        $salaire = (float) $config->getMontant();
        $dejaAvance = 0.0;
        foreach ($this->depenses->avancesNonRetenues($cible['professeur'], $cible['personnel'], $cible['fiche']) as $avance) {
            if ($avance->getMoisConcerne() === $mois) {
                $dejaAvance += ChangeService::convertir((float) $avance->getMontant(), $avance->getDevise(), $config->getDevise(), $avance->getTauxChange());
            }
        }
        if ($dejaAvance + $montantSalaire > $salaire + 0.001) {
            throw new \DomainException('L’avance ne peut pas dépasser le salaire de l’agent ('.number_format($salaire, 2, ',', ' ').' '.$config->getDevise().'). Déjà avancé pour ce mois : '.number_format($dejaAvance, 2, ',', ' ').' '.$config->getDevise().'.');
        }

        $solde = $this->solde($ecole, $devise);
        $plafond = $solde * self::PLAFOND_AVANCE;
        if ($montant > $plafond + 0.001) {
            throw new \DomainException('L’avance ne peut pas dépasser 60 % de la caisse ('.number_format($solde, 2, ',', ' ').' '.$devise.'), soit '.number_format(max(0, $plafond), 2, ',', ' ').' '.$devise.'.');
        }

        [$matricule, $nom] = $this->identite($cible);
        $depense = (new Depense())
            ->setEcole($ecole)
            ->setType(Depense::TYPE_AVANCE)
            ->setProfesseur($cible['professeur'])
            ->setPersonnel($cible['personnel'])
            ->setFiche($cible['fiche'])
            ->setMoisConcerne($mois)
            ->setLibelle('Avance sur salaire '.$mois)
            ->setMontant(number_format($montant, 2, '.', ''))
            ->setDevise($devise)
            ->setTauxChange($taux)
            ->setBeneficiaire(mb_substr(trim($matricule.' · '.$nom, ' ·'), 0, 100))
            ->setObservation($observation ?: null);
        if ($par) {
            $depense->setCreatedBy($par);
        }
        $this->em->persist($depense);
        $this->em->flush();

        return $depense;
    }

    /** @return array{matricule: string, nom: string}|null */
    public function descriptionAgent(string $cle, Ecole $ecole): ?array
    {
        $cible = $this->agent($cle, $ecole);
        if ($cible === null) {
            return null;
        }
        [$matricule, $nom] = $this->identite($cible);

        return ['matricule' => $matricule, 'nom' => $nom];
    }

    /** @return array{professeur: ?Professeur, personnel: ?User, fiche: ?Personnel}|null */
    private function agent(string $cle, Ecole $ecole): ?array
    {
        if (preg_match('/^(prof|fiche|user)-(\d+)$/', $cle, $m) !== 1) {
            return null;
        }
        $id = (int) $m[2];

        if ($m[1] === 'prof') {
            $p = $this->professeurs->find($id);

            return $p instanceof Professeur && !$p->isDeleted() && $p->getEcole()?->getId() === $ecole->getId()
                ? ['professeur' => $p, 'personnel' => null, 'fiche' => null] : null;
        }
        if ($m[1] === 'fiche') {
            $f = $this->fiches->find($id);

            return $f instanceof Personnel && !$f->isDeleted() && $f->isEnabled() && $f->getEcole()?->getId() === $ecole->getId()
                ? ['professeur' => null, 'personnel' => null, 'fiche' => $f] : null;
        }
        $u = $this->users->find($id);

        return $u instanceof User && !$u->isDeleted() && !$u->getEleve() && !$u->getParent() && !$u->getFiche() && $u->getEcole()?->getId() === $ecole->getId()
            ? ['professeur' => null, 'personnel' => $u, 'fiche' => null] : null;
    }

    /** @param array{professeur: ?Professeur, personnel: ?User, fiche: ?Personnel} $cible */
    private function identite(array $cible): array
    {
        if ($cible['professeur']) {
            $p = $cible['professeur'];

            return [(string) $p->getMatricule(), trim($p->getNom().' '.$p->getPostnom().' '.$p->getPrenom())];
        }
        if ($cible['fiche']) {
            return [$cible['fiche']->getMatricule(), $cible['fiche']->getNomComplet()];
        }
        $u = $cible['personnel'];

        return [(string) $u?->getUsername(), trim($u?->getFirstname().' '.$u?->getLastname()) ?: (string) $u?->getUsername()];
    }
}
