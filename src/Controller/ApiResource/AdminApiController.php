<?php

namespace App\Controller\ApiResource;

use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\FraisScolaire;
use App\Entity\InscriptionEleve;
use App\Entity\Option;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\User;
use App\Repository\AutorisationPaieRepository;
use App\Repository\PersonnelRepository;
use App\Service\AutorisationPaieService;
use App\Service\ChangeService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API d'administration (Admin / Promoteur) : statistiques, finance, personnel et autorisations de paie.
 * La consultation globale et les décisions exigent un JWT administrateur/promoteur.
 * Le personnel peut créer des demandes et consulter les siennes dans son école.
 */
#[Route('/api/rest/v1/admin', name: 'api_admin_')]
final class AdminApiController extends AbstractApiController
{
    private const DEVISES = ['USD', 'CDF'];

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function dashboard(Request $request): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $finance = $this->financeParEcole();
        $global = $this->cumuler($finance);

        return $this->success([
            'ecoles' => (int) $this->em->getRepository(Ecole::class)->count(['deleted' => false]),
            'eleves' => (int) $this->em->createQuery('SELECT COUNT(e.id) FROM '.Eleve::class.' e')->getSingleScalarResult(),
            'enseignants' => (int) $this->em->createQuery('SELECT COUNT(p.id) FROM '.Professeur::class.' p WHERE p.deleted = false OR p.deleted IS NULL')->getSingleScalarResult(),
            'personnel' => (int) $this->em->createQuery('SELECT COUNT(f.id) FROM '.Personnel::class.' f WHERE f.deleted = false OR f.deleted IS NULL')->getSingleScalarResult(),
            'finance' => $global,
            'autorisationsEnAttente' => (int) $this->em->createQuery('SELECT COUNT(a.id) FROM '.AutorisationPaie::class.' a WHERE a.statut = :s')->setParameter('s', AutorisationPaie::STATUT_ATTENTE)->getSingleScalarResult(),
        ], 'Tableau de bord admin');
    }

    #[Route('/ecoles', name: 'ecoles', methods: ['GET'])]
    public function ecoles(Request $request): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $finance = $this->financeParEcole();
        $eleves = $this->compter(Eleve::class, 'ecole');
        $profs = $this->compter(Professeur::class, 'ecole', true);
        $fiches = $this->compter(Personnel::class, 'ecole', true);

        $items = [];
        foreach ($this->em->getRepository(Ecole::class)->findBy(['deleted' => false], ['nom' => 'ASC']) as $ecole) {
            $id = (int) $ecole->getId();
            $items[] = [
                'id' => $id,
                'nom' => $ecole->getNom(),
                'eleves' => $eleves[$id] ?? 0,
                'enseignants' => $profs[$id] ?? 0,
                'personnel' => $fiches[$id] ?? 0,
                'finance' => $this->formaterFinance($finance[$id] ?? []),
            ];
        }

        return $this->success($items, 'Liste des écoles');
    }

    #[Route('/ecoles/{id}/classes', name: 'classes', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function classes(int $id, Request $request): JsonResponse
    {
        return $this->repartition($id, $request, 'classe');
    }

    #[Route('/ecoles/{id}/classes/{classeId}/eleves', name: 'classe_eleves', requirements: ['id' => '\d+', 'classeId' => '\d+'], methods: ['GET'])]
    public function classeEleves(int $id, int $classeId, Request $request): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $ecole = $this->em->getRepository(Ecole::class)->find($id);
        $classe = $this->em->getRepository(Classe::class)->find($classeId);
        if (!$ecole || $ecole->isDeleted() || !$classe || $classe->isDeleted() || $classe->getEcole()?->getId() !== $ecole->getId()) {
            return $this->error('Classe introuvable dans cette école.', [], 'Élèves', Response::HTTP_NOT_FOUND);
        }

        $eleves = $this->em->getRepository(Eleve::class)->createQueryBuilder('e')
            ->where('e.ecole = :ecole AND e.classe = :classe')
            ->andWhere('e.deleted = false OR e.deleted IS NULL')
            ->setParameter('ecole', $ecole)->setParameter('classe', $classe)
            ->orderBy('e.nom', 'ASC')->addOrderBy('e.postnom', 'ASC')->addOrderBy('e.prenom', 'ASC')
            ->getQuery()->getResult();
        $frais = $this->em->getRepository(FraisScolaire::class)->findBy(
            ['ecole' => $ecole, 'deleted' => false, 'enabled' => true, 'categorie' => ['inscription', 'scolaire']],
            ['id' => 'ASC']
        );
        $inscriptions = $this->em->getRepository(InscriptionEleve::class)->createQueryBuilder('i')
            ->where('i.etablissement = :ecole AND i.reference IS NOT NULL')
            ->andWhere('i.deleted = false OR i.deleted IS NULL')
            ->setParameter('ecole', $ecole)->getQuery()->getResult();
        $parReference = [];
        foreach ($inscriptions as $inscription) {
            $reference = trim((string) $inscription->getReference());
            if ($reference !== '') {
                $parReference[$reference][] = $inscription;
            }
        }

        $paiements = $this->em->getRepository(Paiement::class)->createQueryBuilder('p')
            ->join('p.frais', 'f')->addSelect('f')
            ->leftJoin('p.eleve', 'e')->addSelect('e')
            ->leftJoin('p.inscription', 'i')->addSelect('i')
            ->where('p.ecole = :ecole AND p.statut = :statut')
            ->andWhere('f.categorie IN (:categories)')
            ->setParameter('ecole', $ecole)->setParameter('statut', 'valide')
            ->setParameter('categories', ['inscription', 'scolaire'])
            ->getQuery()->getResult();
        $parEleve = [];
        $parInscription = [];
        foreach ($paiements as $paiement) {
            if ($paiement->getEleve()) {
                $parEleve[$paiement->getEleve()->getId()][$paiement->getId()] = $paiement;
            }
            if ($paiement->getInscription()) {
                $parInscription[$paiement->getInscription()->getId()][$paiement->getId()] = $paiement;
            }
        }

        $items = [];
        try {
            foreach ($eleves as $eleve) {
                $inscriptionsEleve = $parReference[trim((string) $eleve->getMatricule())] ?? [];
                $paiementsEleve = $parEleve[$eleve->getId()] ?? [];
                foreach ($inscriptionsEleve as $inscription) {
                    $paiementsEleve += $parInscription[$inscription->getId()] ?? [];
                }
                $totaux = [];
                foreach ($paiementsEleve as $paiement) {
                    $fee = $paiement->getFrais();
                    $fid = $fee->getId();
                    $totaux[$fid] = ($totaux[$fid] ?? 0) + ChangeService::convertir((float) $paiement->getMontant(), $paiement->getDevise(), $fee->getDevise(), $paiement->getTauxChange(), false);
                }
                $detail = ['inscription' => [], 'scolaire' => []];
                foreach ($frais as $fee) {
                    $paye = $totaux[$fee->getId()] ?? 0.0;
                    $montant = (float) $fee->getMontant();
                    $complet = $montant > 0 && $paye >= $montant;
                    $detail[$fee->getCategorie()][] = [
                        'libelle' => $fee->getLibelle(),
                        'anneeScolaire' => $fee->getAnneeScolaire()?->getLibelle(),
                        'devise' => $fee->getDevise(),
                        'montant' => $montant,
                        'paye' => round($paye, 2),
                        'reste' => $inscriptionsEleve !== [] || $complet ? round(max(0, $montant - $paye), 2) : null,
                        'complet' => $complet,
                    ];
                }
                $items[] = [
                    'id' => $eleve->getId(),
                    'nomComplet' => trim(implode(' ', array_filter([$eleve->getNom(), $eleve->getPostnom(), $eleve->getPrenom()]))),
                    'sexe' => $eleve->getSexe(),
                    'inscriptionLiee' => $inscriptionsEleve !== [],
                    'frais' => $detail,
                ];
            }
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), [], 'Élèves', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->success(['classe' => ['id' => $classe->getId(), 'nom' => $classe->getNom()], 'items' => $items], 'Élèves par classe');
    }

    #[Route('/ecoles/{id}/options', name: 'options', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function options(int $id, Request $request): JsonResponse
    {
        return $this->repartition($id, $request, 'option');
    }

    #[Route('/finance/mouvements', name: 'mouvements', methods: ['GET'])]
    public function mouvements(Request $request): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $ecole = $request->query->getInt('ecole') ?: null;
        $devise = strtoupper($request->query->getString('devise'));
        $sens = $request->query->getString('sens');
        $debut = $this->date($request->query->getString('du'), false);
        $fin = $this->date($request->query->getString('au'), true);
        $page = max(1, $request->query->getInt('page', 1));
        $limite = min(100, max(1, $request->query->getInt('limite', 30)));
        $plafond = $page * $limite;

        $lignes = [];
        $borne = function (string $alias, string $champ) use ($ecole, $devise, $debut, $fin, $plafond) {
            return function ($qb) use ($alias, $champ, $ecole, $devise, $debut, $fin, $plafond) {
                if ($ecole) {
                    $qb->andWhere("$alias.ecole = :ecole")->setParameter('ecole', $ecole);
                }
                if (in_array($devise, self::DEVISES, true)) {
                    $qb->andWhere("$alias.devise = :devise")->setParameter('devise', $devise);
                }
                if ($debut) {
                    $qb->andWhere("$alias.$champ >= :du")->setParameter('du', $debut);
                }
                if ($fin) {
                    $qb->andWhere("$alias.$champ <= :au")->setParameter('au', $fin);
                }

                return $qb->orderBy("$alias.$champ", 'DESC')->setMaxResults($plafond);
            };
        };

        if ($sens !== 'sortie') {
            $qb = $this->em->getRepository(Paiement::class)->createQueryBuilder('p')->andWhere("p.statut = 'valide'");
            foreach ($borne('p', 'payeLe')($qb)->getQuery()->getResult() as $p) {
                $lignes[] = $this->ligne($p->getPayeLe(), 'entree', 'Encaissement élève', (string) $p->getFrais()?->getLibelle(), $p->getEcole(), $p->getMontant(), $p->getDevise(), $p->getReference());
            }
        }
        if ($sens !== 'entree') {
            $qb = $this->em->getRepository(Depense::class)->createQueryBuilder('d')->andWhere('d.deleted = false');
            foreach ($borne('d', 'depenseLe')($qb)->getQuery()->getResult() as $d) {
                $lignes[] = $this->ligne($d->getDepenseLe(), 'sortie', $d->isAvance() ? 'Avance sur salaire' : 'Dépense', $d->getLibelle(), $d->getEcole(), $d->getMontant(), $d->getDevise(), (string) $d->getBeneficiaire());
            }
            $qb = $this->em->getRepository(PaiementPersonnel::class)->createQueryBuilder('s')->andWhere('s.deleted = false');
            foreach ($borne('s', 'payeLe')($qb)->getQuery()->getResult() as $s) {
                $lignes[] = $this->ligne($s->getPayeLe(), 'sortie', 'Salaire', $s->getLibelle(), $s->getEcole(), $s->getMontant(), $s->getDevise(), $s->getBeneficiaireLabel());
            }
        }

        usort($lignes, static fn (array $a, array $b) => strcmp($b['date'], $a['date']));

        return $this->success([
            'page' => $page,
            'limite' => $limite,
            'items' => array_slice($lignes, ($page - 1) * $limite, $limite),
        ], 'Mouvements de caisse');
    }

    #[Route('/personnel', name: 'personnel', methods: ['GET'])]
    public function personnel(Request $request, PersonnelRepository $repo): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $ecole = ($id = $request->query->getInt('ecole')) ? $this->em->getRepository(Ecole::class)->find($id) : null;
        $fonction = $request->query->getInt('fonction') ?: null;
        $statut = $request->query->get('statut');
        $statut = in_array($statut, ['0', '1'], true) ? (string) $statut : null;
        $fiches = $repo->rechercher(null, $ecole, $fonction, $statut, mb_substr($request->query->getString('q'), 0, 60) ?: null);

        $parFonction = [];
        $parEcole = [];
        $items = [];
        foreach ($fiches as $f) {
            $parFonction[$f->getFonction()->getNom()] = ($parFonction[$f->getFonction()->getNom()] ?? 0) + 1;
            $nomEcole = $f->getEcole()?->getNom() ?? 'Toutes les écoles';
            $parEcole[$nomEcole] = ($parEcole[$nomEcole] ?? 0) + 1;
            $items[] = [
                'id' => $f->getId(),
                'matricule' => $f->getMatricule(),
                'nomComplet' => $f->getNomComplet(),
                'fonction' => $f->getFonction()->getNom(),
                'ecole' => $f->getEcole() ? ['id' => $f->getEcole()->getId(), 'nom' => $f->getEcole()->getNom()] : null,
                'telephone' => $f->getTelephone(),
                'actif' => (bool) $f->isEnabled(),
                'compte' => $f->getUser() !== null,
            ];
        }

        return $this->success([
            'total' => count($items),
            'parFonction' => $parFonction,
            'parEcole' => $parEcole,
            'items' => $items,
        ], 'Personnel');
    }

    #[Route('/autorisations', name: 'autorisations', methods: ['GET'])]
    public function autorisations(Request $request, AutorisationPaieRepository $repo): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Autorisation', $auth['code']);
        }
        $user = $auth['user'];
        if (!$user instanceof User) {
            return $this->error('Utilisateur non autorisé.', [], 'Autorisation', Response::HTTP_UNAUTHORIZED);
        }

        $validateur = AutorisationPaieService::estValidateur($user);
        $ecole = null;
        $demandeur = null;
        if ($validateur) {
            if ($request->query->has('ecole')) {
                $ecole = $this->em->getRepository(Ecole::class)->find($request->query->getInt('ecole'));
                if (!$ecole || $ecole->isDeleted()) {
                    return $this->error('École introuvable.', [], 'Autorisation', Response::HTTP_NOT_FOUND);
                }
            }
        } else {
            $ecole = $this->ecoleDemandeur($user);
            if (!$this->peutDemanderAutorisation($user) || !$ecole || $ecole->isDeleted()) {
                return $this->error('Accès réservé au personnel de l’école.', [], 'Autorisation', Response::HTTP_FORBIDDEN);
            }
            if ($request->query->has('ecole') && $request->query->getInt('ecole') !== $ecole->getId()) {
                return $this->error('Accès interdit à cette école.', [], 'Autorisation', Response::HTTP_FORBIDDEN);
            }
            $demandeur = $user;
        }
        $portee = !$validateur && $ecole ? [$ecole] : null;
        $liste = $repo->rechercher(
            $portee,
            $request->query->getString('statut') ?: null,
            $request->query->getString('type') ?: null,
            $ecole,
            100,
            $demandeur,
        );

        return $this->success(array_map(static fn (AutorisationPaie $a) => $a->toArray(), $liste), 'Autorisations');
    }

    /** Un membre du personnel soumet une demande ; seul un administrateur/promoteur peut la valider. */
    #[Route('/autorisations', name: 'autorisation_creer', methods: ['POST'])]
    public function creerAutorisation(Request $request, AutorisationPaieService $service): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Autorisation', $auth['code']);
        }
        $demandeur = $auth['user'];

        $data = $this->getJsonData($request);
        if (!$demandeur instanceof User) {
            return $this->error('Utilisateur non autorisé.', [], 'Autorisation', Response::HTTP_UNAUTHORIZED);
        }
        $validateur = AutorisationPaieService::estValidateur($demandeur);
        if ($validateur) {
            $ecole = $this->em->getRepository(Ecole::class)->find((int) ($data['ecole'] ?? 0));
            if (!$ecole || $ecole->isDeleted()) {
                return $this->error('École introuvable.', [], 'Autorisation', Response::HTTP_NOT_FOUND);
            }
        } else {
            $ecole = $this->ecoleDemandeur($demandeur);
            if (!$this->peutDemanderAutorisation($demandeur) || !$ecole || $ecole->isDeleted()) {
                return $this->error('Seul le personnel de cette école peut soumettre une demande.', [], 'Autorisation', Response::HTTP_FORBIDDEN);
            }
            if (isset($data['ecole']) && (int) $data['ecole'] !== $ecole->getId()) {
                return $this->error('Vous ne pouvez soumettre une demande que pour votre école.', [], 'Autorisation', Response::HTTP_FORBIDDEN);
            }
        }

        try {
            $type = (string) ($data['type'] ?? '');
            $autorisation = $type === AutorisationPaie::TYPE_SALAIRE
                ? $service->demanderSalaire($ecole, (string) ($data['mois'] ?? ''), $demandeur)
                : $service->demanderDecaissement($type, $ecole, $data, $demandeur);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), [], 'Autorisation', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->success($autorisation->toArray(), 'Autorisation créée', Response::HTTP_CREATED);
    }

    private function peutDemanderAutorisation(User $user): bool
    {
        if ($user->getFiche()) {
            return !$user->getFiche()->isDeleted() && $user->getFiche()->isEnabled() !== false;
        }

        return array_intersect(['ROLE_AGENT', 'ROLE_CAISSIER', 'ROLE_PREFET', 'ROLE_DIRECTEUR'], $user->getRoles()) !== [];
    }

    private function ecoleDemandeur(User $user): ?Ecole
    {
        return $user->getFiche()?->getEcole() ?? $user->getEcole();
    }

    #[Route('/autorisations/{id}/decision', name: 'autorisation_decider', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deciderAutorisation(int $id, Request $request, AutorisationPaieService $service): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $autorisation = $this->em->getRepository(AutorisationPaie::class)->find($id);
        if (!$autorisation) {
            return $this->error('Demande introuvable.', [], 'Autorisation', Response::HTTP_NOT_FOUND);
        }

        $data = $this->getJsonData($request);
        $decision = (string) ($data['decision'] ?? '');
        if (!in_array($decision, ['valider', 'refuser'], true)) {
            return $this->error('Décision invalide (valider ou refuser).', [], 'Autorisation', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $service->decider($autorisation, $admin, $decision === 'valider', isset($data['motif']) ? (string) $data['motif'] : null);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), [], 'Autorisation', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->success($autorisation->toArray(), 'Décision enregistrée');
    }

    private function admin(Request $request): User|JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Admin', $auth['code']);
        }
        $user = $auth['user'];
        if (!$user instanceof User || !AutorisationPaieService::estValidateur($user)) {
            return $this->error('Accès réservé à l’administrateur ou au promoteur.', [], 'Admin', Response::HTTP_FORBIDDEN);
        }

        return $user;
    }

    private function repartition(int $id, Request $request, string $par): JsonResponse
    {
        $admin = $this->admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }
        $ecole = $this->em->getRepository(Ecole::class)->find($id);
        if (!$ecole || $ecole->isDeleted()) {
            return $this->error('École introuvable.', [], 'Répartition', Response::HTTP_NOT_FOUND);
        }

        $groupes = [];
        if ($par === 'classe') {
            foreach ($this->em->getRepository(Classe::class)->findBy(['ecole' => $ecole], ['nom' => 'ASC']) as $c) {
                $groupes[$c->getId()] = $c->getNom();
            }
        } else {
            $options = $this->em->createQuery('SELECT o FROM '.Option::class.' o JOIN o.classe c WHERE c.ecole = :e ORDER BY o.nom')->setParameter('e', $ecole)->getResult();
            foreach ($options as $o) {
                $groupes[$o->getId()] = $o->getNom().($o->getClasse() ? ' ('.$o->getClasse()->getNom().')' : '');
            }
        }

        $effectifs = $this->em->createQuery('SELECT IDENTITY(e.'.$par.') g, COUNT(e.id) n FROM '.Eleve::class.' e WHERE e.ecole = :e GROUP BY g')->setParameter('e', $ecole)->getArrayResult();
        $effectif = array_column($effectifs, 'n', 'g');

        $payeurs = [];
        $montants = [];
        $paiements = $this->em->createQuery('SELECT p, e, i FROM '.Paiement::class.' p LEFT JOIN p.eleve e LEFT JOIN p.inscription i WHERE p.ecole = :e AND p.statut = :s')
            ->setParameter('e', $ecole)->setParameter('s', 'valide')->getResult();
        foreach ($paiements as $p) {
            $eleve = $p->getEleve();
            $inscription = $p->getInscription();
            $groupe = $par === 'classe'
                ? ($eleve?->getClasse() ?? $inscription?->getClasse())
                : ($eleve?->getOption() ?? $inscription?->getOptions());
            if (!$groupe) {
                continue;
            }
            $gid = $groupe->getId();
            $payeurs[$gid][$eleve ? 'e'.$eleve->getId() : 'i'.$inscription?->getId()] = true;
            $montants[$gid][$p->getDevise()] = ($montants[$gid][$p->getDevise()] ?? 0) + (float) $p->getMontant();
        }

        $items = [];
        foreach ($groupes as $gid => $nom) {
            $total = (int) ($effectif[$gid] ?? 0);
            $payes = count($payeurs[$gid] ?? []);
            $items[] = [
                'id' => $gid,
                'nom' => $nom,
                'eleves' => $total,
                'elevesPayes' => $payes,
                'tauxPaiement' => $total > 0 ? round(min(100, $payes / $total * 100), 1) : 0,
                'encaisse' => $montants[$gid] ?? new \stdClass(),
            ];
        }

        return $this->success(['ecole' => ['id' => $ecole->getId(), 'nom' => $ecole->getNom()], 'items' => $items], 'Répartition par '.$par);
    }

    /** @return array<int, array<string, array{entrees: float, sorties: float}>> */
    private function financeParEcole(): array
    {
        $res = [];
        $sources = [
            [Paiement::class, 'p', "p.statut = 'valide'", 'entrees'],
            [Depense::class, 'p', 'p.deleted = false', 'sorties'],
            [PaiementPersonnel::class, 'p', 'p.deleted = false', 'sorties'],
        ];
        foreach ($sources as [$classe, $alias, $condition, $sens]) {
            $lignes = $this->em->createQuery("SELECT IDENTITY($alias.ecole) e, $alias.devise d, SUM($alias.montant) s FROM $classe $alias WHERE $condition GROUP BY e, d")->getArrayResult();
            foreach ($lignes as $l) {
                $res[(int) $l['e']][$l['d']][$sens] = ($res[(int) $l['e']][$l['d']][$sens] ?? 0) + (float) $l['s'];
            }
        }

        return $res;
    }

    /** @param array<int, array<string, array<string, float>>> $parEcole */
    private function cumuler(array $parEcole): array
    {
        $global = [];
        foreach ($parEcole as $devises) {
            foreach ($devises as $devise => $v) {
                $global[$devise]['entrees'] = ($global[$devise]['entrees'] ?? 0) + ($v['entrees'] ?? 0);
                $global[$devise]['sorties'] = ($global[$devise]['sorties'] ?? 0) + ($v['sorties'] ?? 0);
            }
        }

        return $this->formaterFinance($global);
    }

    /** @param array<string, array<string, float>> $devises */
    private function formaterFinance(array $devises): array
    {
        $out = [];
        foreach (self::DEVISES as $devise) {
            $entrees = $devises[$devise]['entrees'] ?? 0.0;
            $sorties = $devises[$devise]['sorties'] ?? 0.0;
            $out[$devise] = ['entrees' => round($entrees, 2), 'sorties' => round($sorties, 2), 'solde' => round($entrees - $sorties, 2)];
        }

        return $out;
    }

    /** @return array<int, int> */
    private function compter(string $classe, string $champ, bool $filtrerSupprimes = false): array
    {
        $where = $filtrerSupprimes ? ' WHERE x.deleted = false OR x.deleted IS NULL' : '';
        $lignes = $this->em->createQuery("SELECT IDENTITY(x.$champ) g, COUNT(x.id) n FROM $classe x$where GROUP BY g")->getArrayResult();
        $out = [];
        foreach ($lignes as $l) {
            $out[(int) $l['g']] = (int) $l['n'];
        }

        return $out;
    }

    private function date(string $valeur, bool $finDeJour): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) !== 1) {
            return null;
        }
        try {
            return new \DateTimeImmutable($valeur.($finDeJour ? ' 23:59:59' : ' 00:00:00'));
        } catch (\Exception) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function ligne(?\DateTimeInterface $date, string $sens, string $nature, string $libelle, ?Ecole $ecole, string $montant, string $devise, string $reference): array
    {
        return [
            'date' => $date?->format(DATE_ATOM) ?? '',
            'sens' => $sens,
            'nature' => $nature,
            'libelle' => $libelle,
            'ecole' => $ecole ? ['id' => $ecole->getId(), 'nom' => $ecole->getNom()] : null,
            'montant' => $montant,
            'devise' => $devise,
            'reference' => $reference,
        ];
    }
}
