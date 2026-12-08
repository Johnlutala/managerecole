<?php

namespace App\Service;

use App\Entity\AutorisationPaie;
use App\Entity\Ecole;
use App\Entity\User;
use App\Repository\AutorisationPaieRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Circuit d'autorisation : le caissier/préfet demande, l'admin/promoteur valide.
 * Aucune paie ni aucun décaissement n'est exécuté sans validation.
 */
class AutorisationPaieService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AutorisationPaieRepository $repo,
        private readonly DecaissementService $decaissements,
    ) {
    }

    public static function estValidateur(User $user): bool
    {
        return array_intersect(['ROLE_ADMIN', 'ROLE_PROMOTEUR'], $user->getRoles()) !== [];
    }

    public function salaireAutorise(Ecole $ecole, string $mois): bool
    {
        return $this->repo->salaire($ecole, $mois, [AutorisationPaie::STATUT_VALIDEE]) !== null;
    }

    public function demanderSalaire(Ecole $ecole, string $mois, User $demandeur): AutorisationPaie
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) !== 1) {
            throw new \DomainException('Mois invalide (format AAAA-MM).');
        }
        $existante = $this->repo->salaire($ecole, $mois, [AutorisationPaie::STATUT_ATTENTE, AutorisationPaie::STATUT_VALIDEE]);
        if ($existante) {
            return $existante;
        }

        $autorisation = (new AutorisationPaie())->setEcole($ecole)->setType(AutorisationPaie::TYPE_SALAIRE)->setMois($mois)->setDemandeur($demandeur);
        $this->em->persist($autorisation);
        $this->em->flush();

        if (self::estValidateur($demandeur)) {
            try {
                $this->decider($autorisation, $demandeur, true, null);
            } catch (\DomainException $e) {
                $this->em->remove($autorisation);
                $this->em->flush();

                throw $e;
            }
        }

        return $autorisation;
    }

    /** @param array<string, mixed> $donnees */
    public function demanderDecaissement(string $type, Ecole $ecole, array $donnees, User $demandeur): AutorisationPaie
    {
        $autorisation = (new AutorisationPaie())->setEcole($ecole)->setDemandeur($demandeur)->setType($type);
        $montant = round((float) ($donnees['montant'] ?? 0), 2);
        if ($montant <= 0) {
            throw new \DomainException('Indiquez un montant valide.');
        }

        if ($type === AutorisationPaie::TYPE_AVANCE) {
            $mois = (string) ($donnees['mois'] ?? '');
            $agent = $this->decaissements->descriptionAgent((string) ($donnees['personnel'] ?? ''), $ecole);
            if ($agent === null) {
                throw new \DomainException('Choisissez un agent trouvé dans la base de données.');
            }
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) !== 1) {
                throw new \DomainException('Indiquez le mois concerné.');
            }
            if (isset($donnees['devise']) && !in_array($donnees['devise'], ['USD', 'CDF'], true)) {
                throw new \DomainException('Choisissez USD ou CDF pour l’avance.');
            }
            $autorisation->setMois($mois)->setPayload([
                'personnel' => (string) $donnees['personnel'],
                'agent' => $agent['matricule'].' · '.$agent['nom'],
                'observation' => (string) ($donnees['observation'] ?? ''),
            ]);
        } elseif ($type === AutorisationPaie::TYPE_DEPENSE) {
            $libelle = trim((string) ($donnees['libelle'] ?? ''));
            if ($libelle === '' || !in_array($donnees['devise'] ?? 'USD', ['USD', 'CDF'], true)) {
                throw new \DomainException('Vérifiez le motif, le montant et la devise du décaissement.');
            }
            $autorisation->setPayload([
                'libelle' => mb_substr($libelle, 0, 150),
                'beneficiaire' => (string) ($donnees['beneficiaire'] ?? ''),
                'observation' => (string) ($donnees['observation'] ?? ''),
            ]);
        } else {
            throw new \DomainException('Type d’autorisation inconnu.');
        }

        $autorisation->setMontant(number_format($montant, 2, '.', ''))->setDevise($type === AutorisationPaie::TYPE_AVANCE ? ($donnees['devise'] ?? null) : (string) ($donnees['devise'] ?? 'USD'));
        $this->em->persist($autorisation);
        $this->em->flush();

        if (self::estValidateur($demandeur)) {
            try {
                $this->decider($autorisation, $demandeur, true, null);
            } catch (\DomainException $e) {
                $this->em->remove($autorisation);
                $this->em->flush();

                throw $e;
            }
        }

        return $autorisation;
    }

    /**
     * Valide (et exécute pour un décaissement) ou refuse une demande en attente.
     *
     * @throws \DomainException si la demande n'est plus en attente, si l'utilisateur n'est pas validateur
     *                          ou si une règle métier bloque l'exécution (la demande reste alors en attente)
     */
    public function decider(AutorisationPaie $autorisation, User $validateur, bool $valider, ?string $motif): AutorisationPaie
    {
        if (!self::estValidateur($validateur)) {
            throw new \DomainException('Seul un administrateur ou un promoteur peut valider.');
        }
        if (!$autorisation->isEnAttente()) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
        if (!$valider && trim((string) $motif) === '') {
            throw new \DomainException('Indiquez le motif du refus.');
        }

        $ecole = $autorisation->getEcole();
        if ($valider && $autorisation->getType() !== AutorisationPaie::TYPE_SALAIRE && $ecole) {
            $p = $autorisation->getPayload();
            $depense = $autorisation->getType() === AutorisationPaie::TYPE_AVANCE
                ? $this->decaissements->creerAvance($ecole, (string) $p['personnel'], (string) $autorisation->getMois(), (float) $autorisation->getMontant(), (string) ($p['observation'] ?? ''), $validateur, $autorisation->getDevise())
                : $this->decaissements->creerDepense($ecole, (string) $p['libelle'], (float) $autorisation->getMontant(), (string) $autorisation->getDevise(), (string) ($p['beneficiaire'] ?? ''), (string) ($p['observation'] ?? ''), $validateur);
            $autorisation->setDepense($depense)->setStatut(AutorisationPaie::STATUT_EXECUTEE);
        } else {
            $autorisation->setStatut($valider ? AutorisationPaie::STATUT_VALIDEE : AutorisationPaie::STATUT_REFUSEE);
        }

        $autorisation->setValidateur($validateur)->setDecideLe(new \DateTimeImmutable())->setMotif($motif ? mb_substr(trim($motif), 0, 500) : null);
        $this->em->flush();

        return $autorisation;
    }
}
