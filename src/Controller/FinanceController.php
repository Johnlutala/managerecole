<?php

namespace App\Controller;

use App\Entity\Depense;
use App\Entity\AutorisationPaie;
use App\Service\AutorisationPaieService;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\FraisScolaire;
use App\Entity\HistoriqueConfigurationFinance;
use App\Entity\InscriptionEleve;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Entity\TauxChange;
use App\Entity\User;
use App\Service\ChangeService;
use App\Repository\DepenseRepository;
use App\Repository\EcoleRepository;
use App\Repository\EleveRepository;
use App\Repository\FraisScolaireRepository;
use App\Repository\InscriptionEleveRepository;
use App\Repository\PaiementPersonnelRepository;
use App\Repository\AutorisationPaieRepository;
use App\Repository\PaiementRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\RemunerationPersonnelRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/finance', name: 'app_finance_')]
final class FinanceController extends AbstractController
{
    private const VUES = ['historique', 'decaissement', 'configuration', 'agent', 'taux'];
    public function __construct(
        private readonly AutorisationPaieService $autorisations,
        private readonly ChangeService $change,
    )
    {
    }

    #[Route('', name: 'index', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EcoleRepository $ecoles,
        FraisScolaireRepository $frais,
        PaiementRepository $paiements,
        DepenseRepository $depenses,
        PaiementPersonnelRepository $paiementsPersonnel,
        InscriptionEleveRepository $inscriptions,
        ProfesseurRepository $professeurs,
        UserRepository $users,
        RemunerationPersonnelRepository $remunerations,
        EleveRepository $eleves,
        EntityManagerInterface $em,
    ): Response {
        $schools = $this->schools($ecoles);
        $school = $this->ecoleFiltre($request, $schools, $ecoles);
        $vue = $this->vue($request->query->getString('vue', $request->request->getString('vue', 'historique')));
        $section = $request->query->getString('section', $request->request->getString('section', 'frais')) === 'personnel' ? 'personnel' : 'frais';
        $listeConfiguration = $request->query->getString('liste') === 'historique' ? 'historique' : 'index';

        if ($request->isMethod('POST') && $schools !== []) {
            $action = $request->request->getString('action');
            if (!$this->isCsrfTokenValid('finance_'.$action, (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $vue = match ($action) {
                'frais', 'remuneration' => 'configuration',
                'taux' => 'taux',
                'depense', 'avance' => 'decaissement',
                'paiement_eleve' => 'historique',
                'paiement_agent' => 'agent',
                default => $vue,
            };
            $postedSchool = $ecoles->find($request->request->getInt('ecole'));
            if ($postedSchool && !$this->canAccess($postedSchool)) {
                throw $this->createAccessDeniedException();
            }

            $ok = match ($action) {
                'frais' => $postedSchool ? $this->configurerFrais($request, $postedSchool, $frais, $paiements, $em) : $this->ecoleManquante(),
                'depense' => $postedSchool ? $this->decaisser($request, $postedSchool, $em) : $this->ecoleManquante(),
                'avance' => $postedSchool ? $this->avancerSalaire($request, $postedSchool, $paiements, $depenses, $paiementsPersonnel, $professeurs, $users, $remunerations, $em) : $this->ecoleManquante(),
                'remuneration' => $this->configurerRemuneration($request, $school, $professeurs, $users, $remunerations, $em),
                'paiement_eleve' => $this->encaisserEleve($request, $school, $frais, $paiements, $inscriptions, $eleves, $em),
                'paiement_agent' => $this->payerAgents($request, $school, $professeurs, $users, $remunerations, $depenses, $em),
                'taux' => $this->configurerTaux($request, $em),
                default => false,
            };

            if (!in_array($action, ['frais', 'depense', 'avance', 'remuneration', 'paiement_eleve', 'paiement_agent', 'taux'], true)) {
                $this->addFlash('danger', 'Action inconnue.');
            } elseif ($ok) {
                $this->addFlash('success', match ($action) {
                    'frais' => 'Frais configuré.',
                    'remuneration' => 'Rémunération configurée.',
                    'depense' => 'Décaissement enregistré. Le solde de la caisse a été diminué.',
                    'avance' => 'Avance sur salaire enregistrée. Elle sera déduite du prochain salaire de l’agent.',
                    'paiement_eleve' => 'Encaissement enregistré. Le solde de la caisse a été augmenté.',
                    'taux' => 'Taux de change enregistré pour tout le système.',
                    default => 'Paiement du personnel enregistré. Le solde de la caisse a été diminué.',
                });
            }

            $params = [
                'ecole' => $this->filtreRetour($request, $school),
                'vue' => $vue,
            ];
            if ($vue === 'configuration') {
                $params['section'] = $action === 'remuneration' ? 'personnel' : 'frais';
                if (!$ok && $request->request->getInt('configuration_id') > 0) {
                    $params['modifier'] = $request->request->getInt('configuration_id');
                }
            }

            return $this->redirectToRoute('app_finance_index', $params);
        }

        $portees = $school ? [$school] : $schools;
        $encaissements = $portees !== [] ? $paiements->findBy(['ecole' => $portees, 'statut' => 'valide'], ['payeLe' => 'DESC']) : [];
        $decaissements = $portees !== [] ? $depenses->findBy(['ecole' => $portees, 'deleted' => false], ['depenseLe' => 'DESC']) : [];
        $salaires = $portees !== [] ? $paiementsPersonnel->findBy(['ecole' => $portees, 'deleted' => false], ['payeLe' => 'DESC']) : [];
        $fees = $portees !== [] ? $frais->findBy(['ecole' => $portees, 'deleted' => false], ['id' => 'DESC']) : [];
        $configs = $portees !== [] ? $remunerations->findBy(['ecole' => $portees, 'deleted' => false], ['id' => 'DESC']) : [];
        $modification = null;
        if ($vue === 'configuration' && $request->query->getInt('modifier') > 0) {
            $modification = $section === 'personnel'
                ? $remunerations->find($request->query->getInt('modifier'))
                : $frais->find($request->query->getInt('modifier'));
            if (!$modification || $modification->isDeleted() || !$modification->getEcole()
                || !$this->canAccess($modification->getEcole())
                || ($school && $school->getId() !== $modification->getEcole()->getId())
                || ($modification instanceof RemunerationPersonnel && $modification->isEnabled() === false)) {
                throw $this->createNotFoundException('Configuration introuvable.');
            }
        }
        $catalogue = [];
        foreach ($fees as $fee) {
            $catalogue[(string) $fee->getId()] = [
                'montant' => (float) $fee->getMontant(),
                'devise' => $fee->getDevise(),
                'libelle' => $fee->getLibelle(),
            ];
        }

        $totaux = [];
        foreach (['USD', 'CDF'] as $devise) {
            $entrees = $this->somme($encaissements, $devise, static fn (Paiement $p) => (float) $p->getMontant(), static fn (Paiement $p) => $p->getDevise());
            $sortiesDepenses = $this->somme($decaissements, $devise, static fn (Depense $d) => (float) $d->getMontant(), static fn (Depense $d) => $d->getDevise());
            $sortiesPersonnel = $this->somme($salaires, $devise, static fn (PaiementPersonnel $p) => (float) $p->getMontant(), static fn (PaiementPersonnel $p) => $p->getDevise());
            $sorties = $sortiesDepenses + $sortiesPersonnel;
            $totaux[$devise] = ['entrees' => $entrees, 'sorties' => $sorties, 'solde' => $entrees - $sorties];
        }

        return $this->render('finance/index.html.twig', [
            'ecoles' => $schools,
            'ecole' => $school,
            'filtre' => $school ? (string) $school->getId() : 'toutes',
            'vue' => $vue,
            'section' => $section,
            'liste_configuration' => $listeConfiguration,
            'modification' => $modification,
            'frais' => $fees,
            'remunerations' => $configs,
            'historique_configurations' => $vue === 'configuration' && $listeConfiguration === 'historique' && $portees !== []
                ? $em->getRepository(HistoriqueConfigurationFinance::class)->findBy(['ecole' => $portees, 'type' => $section], ['id' => 'DESC'])
                : [],
            'paiements' => $encaissements,
            'depenses' => $decaissements,
            'salaires' => $salaires,
            'totaux' => $totaux,
            'mouvements' => $this->mouvements($encaissements, $decaissements, $salaires),
            'catalogue_frais' => $catalogue,
            'taux_courant' => $this->change->courant(),
            'taux_historique' => $vue === 'taux' ? $em->getRepository(TauxChange::class)->findBy([], ['id' => 'DESC']) : [],
        ]);
    }

    private function configurerTaux(Request $request, EntityManagerInterface $em): bool
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $taux = trim($request->request->getString('taux'));
        if (!preg_match('/^\d{1,12}(?:\.\d{1,4})?$/D', $taux) || (float) $taux <= 0) {
            $this->addFlash('danger', 'Indiquez un taux positif en CDF pour 1 USD (quatre décimales au maximum).');

            return false;
        }
        $parties = explode('.', $taux, 2);
        $normalise = (ltrim($parties[0], '0') ?: '0').'.'.str_pad($parties[1] ?? '', 4, '0');
        $em->persist(new TauxChange($normalise, $user));
        $em->flush();

        return true;
    }

    #[Route('/recherche/eleves', name: 'recherche_eleves', methods: ['GET'])]
    public function rechercheEleves(
        Request $request,
        EcoleRepository $ecoles,
        EleveRepository $eleves,
        InscriptionEleveRepository $inscriptions,
        FraisScolaireRepository $frais,
        PaiementRepository $paiements,
    ): JsonResponse {
        $schools = $this->schools($ecoles);
        $school = $this->ecoleDemandee($request, $schools, $ecoles);
        $portees = $school ? [$school] : $schools;
        $cible = $request->query->getString('cible');
        if ($cible !== '') {
            $profil = $this->profilEleve($cible, $portees, $eleves, $inscriptions, $frais, $paiements);

            return $this->json($profil ?? ['found' => false]);
        }

        return $this->json($this->chercherEleves($request->query->getString('q'), $portees, $eleves, $inscriptions));
    }

    #[Route('/recherche/personnel', name: 'recherche_personnel', methods: ['GET'])]
    public function recherchePersonnel(
        Request $request,
        EcoleRepository $ecoles,
        ProfesseurRepository $professeurs,
        UserRepository $users,
        RemunerationPersonnelRepository $remunerations,
    ): JsonResponse {
        $schools = $this->schools($ecoles);
        $school = $this->ecoleDemandee($request, $schools, $ecoles);
        $portees = $school ? [$school] : $schools;

        return $this->json($this->chercherPersonnel($request->query->getString('q'), $portees, $professeurs, $users, $remunerations));
    }

    #[Route('/inscription/{id}/payer', name: 'payer_inscription', methods: ['GET', 'POST'])]
    public function payer(InscriptionEleve $inscription, Request $r, FraisScolaireRepository $frais, PaiementRepository $paiements, EntityManagerInterface $em): Response
    {
        $school = $inscription->getEtablissement();
        if (!$school || !$this->canAccess($school)) {
            throw $this->createAccessDeniedException();
        }
        $fee = $frais->inscriptionPour($school);
        if (!$fee) {
            $this->addFlash('warning', 'Configurez d’abord les frais d’inscription de cette école.');

            return $this->redirectToRoute('app_finance_index', ['ecole' => $school->getId(), 'vue' => 'configuration']);
        }
        try {
            $paid = (float) $paiements->totalInscription($inscription, $fee);
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_inscription_eleve_index');
        }
        if ($r->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('payer_inscription_'.$inscription->getId(), (string) $r->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $agent = $this->getUser();
            if (!$agent instanceof User) {
                throw $this->createAccessDeniedException();
            }
            $amount = trim($r->request->getString('montant'));
            $mode = $r->request->getString('mode', 'especes');
            $devise = $r->request->getString('devise');
            $taux = $this->change->courant()?->getCdfParUsd();
            if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount) || (float) $amount <= 0) {
                $this->addFlash('danger', 'Veuillez saisir un montant positif avec au maximum deux décimales.');
            } elseif (!in_array($mode, ['especes', 'mobile_money', 'banque'], true)) {
                $this->addFlash('danger', 'Veuillez choisir un mode de paiement valide.');
            } elseif (!in_array($devise, ['USD', 'CDF'], true)) {
                $this->addFlash('danger', 'Veuillez choisir la devise du paiement.');
            } elseif ($taux === null) {
                $this->addFlash('danger', 'Configurez d’abord le taux USD/CDF avant d’enregistrer un paiement.');
            } else {
                $p = (new Paiement())
                    ->setEcole($school)
                    ->setFrais($fee)
                    ->setInscription($inscription)
                    ->setAgent($agent)
                    ->setMontant(number_format((float) $amount, 2, '.', ''))
                    ->setDevise($devise)
                    ->setTauxChange($taux)
                    ->setModePaiement($mode)
                    ->setObservation($r->request->getString('observation'));
                $p->setCreatedBy($agent);
                $em->persist($p);
                $em->flush();
                $this->addFlash('success', 'Encaissement enregistré : '.$p->getReference());

                return $r->request->getString('retour') === 'inscription'
                    ? $this->redirectToRoute('app_inscription_eleve_index')
                    : $this->redirectToRoute('app_finance_index', ['ecole' => $school->getId(), 'vue' => 'eleve']);
            }

            if ($r->request->getString('retour') === 'inscription') {
                return $this->redirectToRoute('app_inscription_eleve_index');
            }
        }

        return $this->render('finance/payer_inscription.html.twig', [
            'inscription' => $inscription,
            'frais' => $fee,
            'deja_paye' => $paid,
            'reste' => max(0, (float) $fee->getMontant() - $paid),
            'taux_courant' => $this->change->courant(),
        ]);
    }

    private function configurerFrais(Request $request, Ecole $school, FraisScolaireRepository $frais, PaiementRepository $paiements, EntityManagerInterface $em): bool
    {
        $libelle = trim($request->request->getString('libelle'));
        $categorie = $request->request->getString('categorie');
        $devise = $request->request->getString('devise', 'USD');
        $montant = trim($request->request->getString('montant'));
        if ($libelle === '' || mb_strlen($libelle) > 150 || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $montant) || (float) $montant <= 0 || !in_array($categorie, ['inscription', 'scolaire', 'autre'], true) || !in_array($devise, ['USD', 'CDF'], true)) {
            $this->addFlash('danger', 'Vérifiez le libellé, la catégorie, le montant et la devise.');

            return false;
        }

        $id = $request->request->getInt('configuration_id');
        $fee = $id > 0 ? $frais->find($id) : new FraisScolaire();
        if (!$fee || ($id > 0 && ($fee->isDeleted() || !$fee->getEcole() || !$this->canAccess($fee->getEcole()) || $fee->getEcole()->getId() !== $school->getId()))) {
            throw $this->createNotFoundException('Frais introuvable.');
        }
        if ($id > 0 && ($fee->getDevise() !== $devise || $fee->getCategorie() !== $categorie) && $paiements->findOneBy(['frais' => $fee])) {
            $this->addFlash('danger', 'La catégorie et la devise ne peuvent pas être modifiées car des paiements sont liés à ce frais.');

            return false;
        }
        $avant = $id > 0 ? $this->valeursConfiguration($fee) : null;
        $fee->setEcole($school)
            ->setCategorie($categorie)
            ->setLibelle($libelle)
            ->setMontant(number_format((float) $montant, 2, '.', ''))
            ->setDevise($devise);
        if ($avant !== null && $avant !== $this->valeursConfiguration($fee)) {
            $auteur = $this->getUser();
            if (!$auteur instanceof User) {
                throw $this->createAccessDeniedException();
            }
            $em->persist(new HistoriqueConfigurationFinance($school, $auteur, 'frais', 'Frais #'.$fee->getId(), $avant, $this->valeursConfiguration($fee)));
        }
        if ($id === 0 && $this->getUser() instanceof User) {
            $fee->setCreatedBy($this->getUser());
        }
        $em->persist($fee);
        $em->flush();

        return true;
    }

    private function decaisser(Request $request, Ecole $school, EntityManagerInterface $em): bool
    {
        return $this->soumettreDecaissement(AutorisationPaie::TYPE_DEPENSE, $school, [
            'libelle' => $request->request->getString('libelle'),
            'devise' => $request->request->getString('devise', 'USD'),
            'montant' => $request->request->get('montant'),
            'beneficiaire' => $request->request->getString('beneficiaire'),
            'observation' => $request->request->getString('observation'),
        ]);
    }

    /**
     * Un validateur (admin/promoteur) exécute tout de suite ; les autres envoient une demande à valider.
     *
     * @param array<string, mixed> $donnees
     */
    private function soumettreDecaissement(string $type, Ecole $school, array $donnees): bool
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        try {
            $autorisation = $this->autorisations->demanderDecaissement($type, $school, $donnees, $user);
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());

            return false;
        }

        if ($autorisation->isEnAttente()) {
            $this->addFlash('warning', 'Demande envoyée : le décaissement sera effectué après validation par l’administrateur ou le promoteur.');

            return false;
        }

        return true;
    }

    private function avancerSalaire(
        Request $request,
        Ecole $school,
        PaiementRepository $paiements,
        DepenseRepository $depenses,
        PaiementPersonnelRepository $paiementsPersonnel,
        ProfesseurRepository $professeurs,
        UserRepository $users,
        RemunerationPersonnelRepository $remunerations,
        EntityManagerInterface $em,
    ): bool {
        $cible = $this->resolvePersonnel($school, $request->request->getString('personnel'), $professeurs, $users);
        if ($cible === []) {
            $this->addFlash('danger', 'Choisissez un agent trouvé dans la base de données.');

            return false;
        }

        return $this->soumettreDecaissement(AutorisationPaie::TYPE_AVANCE, $school, [
            'personnel' => $request->request->getString('personnel'),
            'mois' => $request->request->getString('mois'),
            'montant' => $request->request->get('montant'),
            'devise' => $request->request->getString('devise'),
            'observation' => $request->request->getString('observation'),
        ]);
    }

    #[Route('/autorisations', name: 'autorisations', methods: ['GET'])]
    public function autorisationsListe(Request $request, EcoleRepository $ecoles, AutorisationPaieRepository $repo): Response
    {
        $schools = $this->schools($ecoles);
        $statut = $request->query->getString('statut', AutorisationPaie::STATUT_ATTENTE);
        $statut = $statut === 'toutes' ? null : $statut;

        return $this->render('finance/autorisations.html.twig', [
            'autorisations' => $repo->rechercher($schools, $statut, null),
            'ecoles' => $schools,
            'statut' => $statut ?? 'toutes',
            'validateur' => $this->isGranted('ROLE_ADMIN'),
            'mois' => date('Y-m'),
        ]);
    }

    #[Route('/autorisations/salaire', name: 'autorisation_salaire', methods: ['POST'])]
    public function autorisationSalaire(Request $request, EcoleRepository $ecoles): Response
    {
        if (!$this->isCsrfTokenValid('autorisation_salaire', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $user = $this->getUser();
        $school = $ecoles->find($request->request->getInt('ecole'));
        if (!$user instanceof User || !$school || !$this->canAccess($school)) {
            throw $this->createAccessDeniedException();
        }

        try {
            $autorisation = $this->autorisations->demanderSalaire($school, $request->request->getString('mois'), $user);
            $this->addFlash($autorisation->isEnAttente() ? 'warning' : 'success', $autorisation->isEnAttente()
                ? 'Demande envoyée : la paie de '.$autorisation->getMois().' attend la validation de l’administrateur.'
                : 'Paie de '.$autorisation->getMois().' autorisée pour '.$school->getNom().'.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_finance_autorisations');
    }

    #[Route('/autorisations/{id}/decider', name: 'autorisation_decider', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function autorisationDecider(AutorisationPaie $autorisation, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$this->isCsrfTokenValid('autorisation_'.$autorisation->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $valider = $request->request->getString('decision') === 'valider';
        try {
            $this->autorisations->decider($autorisation, $user, $valider, $request->request->getString('motif') ?: null);
            $this->addFlash('success', $valider ? 'Demande validée.' : 'Demande refusée.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_finance_autorisations');
    }

    private function autoriserPaie(Ecole $school, string $mois, User $agent): bool
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            $this->autorisations->demanderSalaire($school, $mois, $agent);

            return true;
        }

        return $this->autorisations->salaireAutorise($school, $mois);
    }

    private function ecoleManquante(): bool
    {
        $this->addFlash('danger', 'Choisissez l’école concernée.');

        return false;
    }

    private function configurerRemuneration(
        Request $request,
        ?Ecole $filtre,
        ProfesseurRepository $professeurs,
        UserRepository $users,
        RemunerationPersonnelRepository $remunerations,
        EntityManagerInterface $em,
    ): bool {
        $id = $request->request->getInt('configuration_id');
        $originale = $id > 0 ? $remunerations->find($id) : null;
        if ($id > 0 && (!$originale || $originale->isDeleted() || $originale->isEnabled() === false || !$originale->getEcole()
            || !$this->canAccess($originale->getEcole()) || ($filtre && $filtre->getId() !== $originale->getEcole()->getId()))) {
            throw $this->createNotFoundException('Rémunération introuvable.');
        }
        $cible = $originale
            ? ['professeur' => $originale->getProfesseur(), 'personnel' => $originale->getPersonnel(), 'fiche' => $originale->getFiche()]
            : $this->resolvePersonnel($filtre, $request->request->getString('personnel'), $professeurs, $users);
        $libelle = trim($request->request->getString('libelle'));
        $devise = $request->request->getString('devise', 'USD');
        $montant = trim($request->request->getString('montant'));
        if ($cible === [] || !($cible['professeur'] || $cible['personnel'] || $cible['fiche']) || $libelle === '' || mb_strlen($libelle) > 150 || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $montant) || (float) $montant <= 0 || !in_array($devise, ['USD', 'CDF'], true)) {
            $this->addFlash('danger', 'Choisissez un agent, un libellé, un montant et une devise valides.');

            return false;
        }

        $school = $cible['professeur']?->getEcole() ?? $cible['personnel']?->getEcole() ?? $cible['fiche']?->getEcole();
        if (!$school) {
            $this->addFlash('danger', 'Cet agent n’est rattaché à aucune école.');

            return false;
        }
        if ($originale && $school->getId() !== $originale->getEcole()->getId()) {
            $this->addFlash('danger', 'L’agent ne fait plus partie de cette école.');

            return false;
        }

        $anciennes = $remunerations->findBy($cible['professeur']
            ? ['professeur' => $cible['professeur'], 'deleted' => false]
            : ($cible['fiche']
                ? ['fiche' => $cible['fiche'], 'deleted' => false]
                : ['personnel' => $cible['personnel'], 'deleted' => false]));
        $nouvellesValeurs = ['libelle' => $libelle, 'montant' => number_format((float) $montant, 2, '.', ''), 'devise' => $devise];
        foreach ($anciennes as $ancienne) {
            if ($ancienne->isEnabled() !== false && $ancienne->getEcole()?->getId() !== $school->getId()) {
                $this->addFlash('danger', 'Une rémunération active existe dans une autre école. Faites-la régulariser avant de continuer.');

                return false;
            }
        }
        foreach ($anciennes as $ancienne) {
            if ($ancienne->isEnabled() !== false && $this->valeursConfiguration($ancienne) !== $nouvellesValeurs) {
                $auteur = $this->getUser();
                if (!$auteur instanceof User) {
                    throw $this->createAccessDeniedException();
                }
                $em->persist(new HistoriqueConfigurationFinance($ancienne->getEcole(), $auteur, 'personnel', $ancienne->getBeneficiaireLabel(), $this->valeursConfiguration($ancienne), $nouvellesValeurs));
            }
            $ancienne->setEnabled(false);
        }

        $config = (new RemunerationPersonnel())
            ->setEcole($school)
            ->setProfesseur($cible['professeur'])
            ->setPersonnel($cible['personnel'])
            ->setFiche($cible['fiche'])
            ->setLibelle($libelle)
            ->setMontant(number_format((float) $montant, 2, '.', ''))
            ->setDevise($devise);
        if ($this->getUser() instanceof User) {
            $config->setCreatedBy($this->getUser());
        }
        $em->persist($config);
        $em->flush();

        return true;
    }

    private function valeursConfiguration(FraisScolaire|RemunerationPersonnel $configuration): array
    {
        $valeurs = [
            'libelle' => $configuration->getLibelle(),
            'montant' => number_format((float) $configuration->getMontant(), 2, '.', ''),
            'devise' => $configuration->getDevise(),
        ];
        if ($configuration instanceof FraisScolaire) {
            $valeurs['categorie'] = $configuration->getCategorie();
        }

        return $valeurs;
    }

    private function encaisserEleve(
        Request $request,
        ?Ecole $filtre,
        FraisScolaireRepository $fraisRepo,
        PaiementRepository $paiements,
        InscriptionEleveRepository $inscriptions,
        EleveRepository $eleves,
        EntityManagerInterface $em,
    ): bool {
        $agent = $this->getUser();
        if (!$agent instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $trouve = $this->resoudreEleve($request->request->getString('cible'), $filtre, $eleves, $inscriptions);
        $fee = $fraisRepo->find($request->request->getInt('frais'));
        $montantSaisi = trim($request->request->getString('montant'));
        $montant = (float) $montantSaisi;
        $devise = $request->request->getString('devise');
        $taux = $this->change->courant()?->getCdfParUsd();
        $mode = $request->request->getString('mode', 'especes');
        if ($trouve === null || !$fee || $fee->isDeleted() || $fee->getEcole()?->getId() !== $trouve['ecole']->getId()) {
            $this->addFlash('danger', 'Choisissez un élève trouvé dans la base et un frais configuré pour son école.');

            return false;
        }
        if (!in_array($mode, ['especes', 'mobile_money', 'banque'], true)) {
            $mode = 'especes';
        }

        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $montantSaisi) || $montant <= 0 || !in_array($devise, ['USD', 'CDF'], true)) {
            $this->addFlash('danger', 'Indiquez un montant positif valide et choisissez USD ou CDF.');

            return false;
        }
        if ($taux === null) {
            $this->addFlash('danger', 'Configurez d’abord le taux USD/CDF avant d’enregistrer un paiement.');

            return false;
        }
        try {
            $deja = (float) $paiements->totalPourCible($fee, $trouve['inscription'], $trouve['eleve']);
            $equivalent = ChangeService::convertir($montant, $devise, $fee->getDevise(), $taux, false);
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());

            return false;
        }
        if ($fee->getCategorie() !== 'inscription' && $deja + $equivalent > (float) $fee->getMontant() + 0.001) {
            $this->addFlash('danger', 'Le montant doit rester dans la limite du frais configuré. Reste à payer : '.number_format(max(0, (float) $fee->getMontant() - $deja), 2, ',', ' ').' '.$fee->getDevise().'.');

            return false;
        }

        $paiement = (new Paiement())
            ->setEcole($trouve['ecole'])
            ->setFrais($fee)
            ->setInscription($trouve['inscription'])
            ->setEleve($trouve['eleve'])
            ->setAgent($agent)
            ->setMontant(number_format($montant, 2, '.', ''))
            ->setDevise($devise)
            ->setTauxChange($taux)
            ->setModePaiement($mode)
            ->setObservation($request->request->getString('observation') ?: null);
        $paiement->setCreatedBy($agent);
        $em->persist($paiement);
        $em->flush();

        return true;
    }

    private function payerAgents(
        Request $request,
        ?Ecole $filtre,
        ProfesseurRepository $professeurs,
        UserRepository $users,
        RemunerationPersonnelRepository $remunerations,
        DepenseRepository $depenses,
        EntityManagerInterface $em,
    ): bool {
        $agent = $this->getUser();
        if (!$agent instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $cles = $request->request->all('personnel');
        if (!is_array($cles) || $cles === []) {
            $this->addFlash('danger', 'Cochez au moins un agent à payer.');

            return false;
        }

        $mode = $request->request->getString('mode', 'especes');
        if (!in_array($mode, ['especes', 'mobile_money', 'banque'], true)) {
            $mode = 'especes';
        }

        $devise = $request->request->getString('devise');
        if (!in_array($devise, ['USD', 'CDF'], true)) {
            $this->addFlash('danger', 'Choisissez USD ou CDF pour la paie.');

            return false;
        }
        $taux = $this->change->courant()?->getCdfParUsd();
        if ($taux === null) {
            $this->addFlash('danger', 'Configurez d’abord le taux USD/CDF avant de payer le personnel.');

            return false;
        }
        $payes = 0;
        $erreursChange = false;
        $ignores = [];
        $nonAutorises = [];
        $moisPaie = $request->request->getString('mois_paie');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $moisPaie) !== 1) {
            $moisPaie = date('Y-m');
        }
        foreach ($cles as $cle) {
            if (!is_string($cle)) {
                continue;
            }
            $cible = $this->resolvePersonnel($filtre, $cle, $professeurs, $users);
            $config = $cible === [] ? null : $remunerations->activePour($cible['professeur'], $cible['personnel'], $cible['fiche']);
            $school = $cible === [] ? null : ($cible['professeur']?->getEcole() ?? $cible['personnel']?->getEcole() ?? $cible['fiche']?->getEcole());
            if ($cible === [] || !$config || !$config->isEnabled() || !$school) {
                $ignores[] = $cle;
                continue;
            }
            $net = (float) $config->getMontant();
            $retenues = 0.0;
            $avancesRetenues = [];
            try {
                foreach ($depenses->avancesNonRetenues($cible['professeur'], $cible['personnel'], $cible['fiche']) as $avance) {
                    if ($avance->getMoisConcerne() > $moisPaie) {
                        continue;
                    }
                    $montantAvance = ChangeService::convertir((float) $avance->getMontant(), $avance->getDevise(), $config->getDevise(), $avance->getTauxChange());
                    if ($montantAvance > $net + 0.001) {
                        continue;
                    }
                    $net -= $montantAvance;
                    $retenues += $montantAvance;
                    $avancesRetenues[] = $avance;
                }
                $montantPaye = ChangeService::convertir(max(0, $net), $config->getDevise(), $devise, $taux);
                if ($montantPaye > 9999999999.99) {
                    throw new \DomainException('Le montant converti dépasse la limite autorisée.');
                }
            } catch (\DomainException $e) {
                $this->addFlash('danger', $cle.' : '.$e->getMessage());
                $erreursChange = true;
                continue;
            }
            if (!$this->autoriserPaie($school, $moisPaie, $agent)) {
                $nonAutorises[$school->getNom()] = true;
                continue;
            }
            foreach ($avancesRetenues as $avance) {
                $avance->setRetenue(true);
            }

            $paiement = (new PaiementPersonnel())
                ->setEcole($school)
                ->setProfesseur($cible['professeur'])
                ->setPersonnel($cible['personnel'])
                ->setFiche($cible['fiche'])
                ->setAgent($agent)
                ->setLibelle($retenues > 0 ? mb_substr($config->getLibelle(), 0, 100).' (avance déduite : '.number_format($retenues, 2, ',', ' ').')' : $config->getLibelle())
                ->setMontant(number_format($montantPaye, 2, '.', ''))
                ->setDevise($devise)
                ->setTauxChange($taux)
                ->setModePaiement($mode)
                ->setObservation($request->request->getString('observation') ?: null);
            $paiement->setCreatedBy($agent);
            $em->persist($paiement);
            ++$payes;
        }

        if ($payes === 0) {
            if ($erreursChange) {
                return false;
            }
            if ($nonAutorises !== []) {
                $this->addFlash('danger', 'Paie de '.$moisPaie.' non autorisée pour : '.implode(', ', array_keys($nonAutorises)).'. Demandez l’autorisation à l’administrateur ou au promoteur (Finance > Autorisations).');

                return false;
            }
            $this->addFlash('danger', 'Aucun agent sélectionné n’a de rémunération active. Configurez-la d’abord.');

            return false;
        }

        $em->flush();
        if ($nonAutorises !== []) {
            $this->addFlash('warning', 'Paie non autorisée pour : '.implode(', ', array_keys($nonAutorises)).'.');
        }
        if ($ignores !== []) {
            $this->addFlash('warning', 'Certains agents n’ont pas été payés : leur rémunération n’est pas configurée.');
        }

        return true;
    }

    /**
     * @param array<int, Paiement> $encaissements
     * @param array<int, Depense> $decaissements
     * @param array<int, PaiementPersonnel> $salaires
     * @return list<array{date: \DateTimeInterface, sens: string, nature: string, ecole: string, libelle: string, detail: string, agent: string, montant: string, devise: string}>
     */
    private function mouvements(array $encaissements, array $decaissements, array $salaires): array
    {
        $lignes = [];
        foreach ($encaissements as $paiement) {
            $inscription = $paiement->getInscription();
            $eleve = $inscription
                ? trim(($inscription->getNom() ?? '').' '.($inscription->getPostnom() ?? '').' '.($inscription->getPrenom() ?? ''))
                : trim(($paiement->getEleve()?->getNom() ?? '').' '.($paiement->getEleve()?->getPostnom() ?? '').' '.($paiement->getEleve()?->getPrenom() ?? ''));
            $lignes[] = [
                'date' => $paiement->getPayeLe() ?? new \DateTimeImmutable(),
                'sens' => 'entree',
                'nature' => 'Frais élève',
                'ecole' => (string) $paiement->getEcole()?->getNom(),
                'libelle' => (string) $paiement->getFrais()?->getLibelle(),
                'detail' => trim($paiement->getReference().($eleve !== '' ? ' · '.$eleve : '')),
                'agent' => $this->nomUser($paiement->getAgent()),
                'montant' => $paiement->getMontant(),
                'devise' => $paiement->getDevise(),
            ];
        }
        foreach ($decaissements as $depense) {
            $lignes[] = [
                'date' => $depense->getDepenseLe() ?? new \DateTimeImmutable(),
                'sens' => 'sortie',
                'nature' => $depense->isAvance() ? 'Avance sur salaire' : 'Décaissement',
                'ecole' => (string) $depense->getEcole()?->getNom(),
                'libelle' => $depense->getLibelle(),
                'detail' => (string) $depense->getBeneficiaire(),
                'agent' => $this->nomUser($depense->getCreatedBy()),
                'montant' => $depense->getMontant(),
                'devise' => $depense->getDevise(),
            ];
        }
        foreach ($salaires as $salaire) {
            $lignes[] = [
                'date' => $salaire->getPayeLe() ?? new \DateTimeImmutable(),
                'sens' => 'sortie',
                'nature' => 'Paiement personnel',
                'ecole' => (string) $salaire->getEcole()?->getNom(),
                'libelle' => $salaire->getLibelle(),
                'detail' => $salaire->getReference().' · '.$salaire->getBeneficiaireLabel(),
                'agent' => $this->nomUser($salaire->getAgent()),
                'montant' => $salaire->getMontant(),
                'devise' => $salaire->getDevise(),
            ];
        }

        usort($lignes, static fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return $lignes;
    }

    /**
     * @param Ecole[] $portees
     * @return list<array{cible: string, matricule: string, nom: string, ecole: string, classe: string, option: string}>
     */
    private function chercherEleves(string $terme, array $portees, EleveRepository $eleves, InscriptionEleveRepository $inscriptions): array
    {
        $terme = $this->terme($terme);
        if ($terme === '' || $portees === []) {
            return [];
        }
        $like = '%'.$terme.'%';
        $ids = array_map(static fn (Ecole $ecole) => $ecole->getId(), $portees);
        $trouves = [];

        $elevesTrouves = $eleves->createQueryBuilder('e')
            ->andWhere('e.ecole IN (:ecoles)')
            ->andWhere('e.deleted = false OR e.deleted IS NULL')
            ->andWhere('e.matricule LIKE :terme OR e.nom LIKE :terme OR e.postnom LIKE :terme OR e.prenom LIKE :terme')
            ->setParameter('ecoles', $ids)
            ->setParameter('terme', $like)
            ->setMaxResults(12)
            ->getQuery()
            ->getResult();
        foreach ($elevesTrouves as $eleve) {
            $trouves['eleve-'.$eleve->getId()] = $this->ligneEleve($eleve, null);
        }

        $inscriptionsTrouvees = $inscriptions->createQueryBuilder('i')
            ->andWhere('i.etablissement IN (:ecoles)')
            ->andWhere('i.deleted = false OR i.deleted IS NULL')
            ->andWhere('i.reference LIKE :terme OR i.nom LIKE :terme OR i.postnom LIKE :terme OR i.prenom LIKE :terme')
            ->setParameter('ecoles', $ids)
            ->setParameter('terme', $like)
            ->setMaxResults(12)
            ->getQuery()
            ->getResult();
        foreach ($inscriptionsTrouvees as $inscription) {
            $ligne = $this->ligneEleve(null, $inscription);
            $deja = false;
            foreach ($trouves as $existant) {
                $memeMatricule = $ligne['matricule'] !== '' && $ligne['matricule'] === $existant['matricule'];
                $memePersonne = mb_strtolower($ligne['nom'].'|'.$ligne['ecole']) === mb_strtolower($existant['nom'].'|'.$existant['ecole']);
                if ($memeMatricule || $memePersonne) {
                    $deja = true;
                    break;
                }
            }
            if (!$deja) {
                $trouves['inscription-'.$inscription->getId()] = $ligne;
            }
        }

        return array_values($trouves);
    }

    /**
     * @param Ecole[] $portees
     * @return array<string, mixed>|null
     */
    private function profilEleve(string $cible, array $portees, EleveRepository $eleves, InscriptionEleveRepository $inscriptions, FraisScolaireRepository $fraisRepo, PaiementRepository $paiements): ?array
    {
        $filtre = $this->filtreEcoles($portees);
        $trouve = $this->resoudreEleve($cible, null, $eleves, $inscriptions);
        if ($trouve === null || !in_array($trouve['ecole']->getId(), $filtre, true)) {
            return null;
        }

        $fees = $fraisRepo->findBy(['ecole' => $trouve['ecole'], 'deleted' => false], ['id' => 'DESC']);
        $frais = [];
        foreach ($fees as $fee) {
            $deja = (float) $paiements->totalPourCible($fee, $trouve['inscription'], $trouve['eleve']);
            $frais[] = [
                'id' => $fee->getId(),
                'libelle' => $fee->getLibelle(),
                'montant' => (float) $fee->getMontant(),
                'deja' => $deja,
                'reste' => max(0, (float) $fee->getMontant() - $deja),
                'devise' => $fee->getDevise(),
            ];
        }

        return $this->ligneEleve($trouve['eleve'], $trouve['inscription']) + ['found' => true, 'frais' => $frais];
    }

    /**
     * @return array{eleve: ?Eleve, inscription: ?InscriptionEleve, ecole: Ecole}|null
     */
    private function resoudreEleve(string $cible, ?Ecole $filtre, EleveRepository $eleves, InscriptionEleveRepository $inscriptions): ?array
    {
        $eleve = null;
        $inscription = null;
        if (preg_match('/^eleve-(\d+)$/', $cible, $match) === 1) {
            $eleve = $eleves->find((int) $match[1]);
            if (!$eleve instanceof Eleve || $eleve->isDeleted()) {
                return null;
            }
            $reference = trim((string) $eleve->getMatricule());
            if ($reference !== '') {
                $inscription = $inscriptions->findOneBy(['reference' => $reference, 'etablissement' => $eleve->getEcole()]);
            }
        } elseif (preg_match('/^inscription-(\d+)$/', $cible, $match) === 1) {
            $inscription = $inscriptions->find((int) $match[1]);
            if (!$inscription instanceof InscriptionEleve || $inscription->isDeleted()) {
                return null;
            }
            $reference = trim((string) $inscription->getReference());
            if ($reference !== '') {
                $eleve = $eleves->findOneBy(['matricule' => $reference]);
            }
        } else {
            return null;
        }

        $school = $eleve?->getEcole() ?? $inscription?->getEtablissement();
        if (!$school || !$this->canAccess($school) || ($filtre && $filtre->getId() !== $school->getId())) {
            return null;
        }

        return ['eleve' => $eleve, 'inscription' => $inscription, 'ecole' => $school];
    }

    /**
     * @return array{cible: string, matricule: string, nom: string, ecole: string, classe: string, option: string}
     */
    private function ligneEleve(?Eleve $eleve, ?InscriptionEleve $inscription): array
    {
        $nom = $eleve
            ? trim($eleve->getNom().' '.$eleve->getPostnom().' '.$eleve->getPrenom())
            : trim(($inscription?->getNom() ?? '').' '.($inscription?->getPostnom() ?? '').' '.($inscription?->getPrenom() ?? ''));

        return [
            'cible' => $eleve ? 'eleve-'.$eleve->getId() : 'inscription-'.$inscription?->getId(),
            'matricule' => (string) ($eleve?->getMatricule() ?: $inscription?->getReference()),
            'nom' => $nom,
            'ecole' => (string) ($eleve?->getEcole()?->getNom() ?: $inscription?->getEtablissement()?->getNom()),
            'classe' => (string) ($eleve?->getClasse()?->getNom() ?: $inscription?->getClasse()?->getNom() ?: '—'),
            'option' => (string) ($eleve?->getOption()?->getNom() ?: $inscription?->getOptions()?->getNom() ?: '—'),
        ];
    }

    /**
     * @param Ecole[] $portees
     * @return list<array<string, mixed>>
     */
    private function chercherPersonnel(string $terme, array $portees, ProfesseurRepository $professeurs, UserRepository $users, RemunerationPersonnelRepository $remunerations): array
    {
        $terme = $this->terme($terme);
        if ($terme === '' || $portees === []) {
            return [];
        }
        $like = '%'.$terme.'%';
        $ids = $this->filtreEcoles($portees);
        $resultats = [];

        $profs = $professeurs->createQueryBuilder('p')
            ->andWhere('p.ecole IN (:ecoles)')
            ->andWhere('p.deleted = false OR p.deleted IS NULL')
            ->andWhere('p.matricule LIKE :terme OR p.nom LIKE :terme OR p.postnom LIKE :terme OR p.prenom LIKE :terme')
            ->setParameter('ecoles', $ids)
            ->setParameter('terme', $like)
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();
        foreach ($profs as $professeur) {
            $config = $remunerations->activePour($professeur, null);
            $resultats[] = [
                'key' => 'prof-'.$professeur->getId(),
                'matricule' => (string) $professeur->getMatricule(),
                'nom' => trim($professeur->getNom().' '.$professeur->getPostnom().' '.$professeur->getPrenom()),
                'ecole' => (string) $professeur->getEcole()?->getNom(),
                'role' => 'Professeur',
                'configuration' => $config ? [
                    'libelle' => $config->getLibelle(),
                    'montant' => $config->getMontant(),
                    'devise' => $config->getDevise(),
                ] : null,
            ];
        }

        $comptes = $users->createQueryBuilder('u')
            ->leftJoin('u.professeur', 'professeur')
            ->leftJoin('u.parent', 'parentLie')
            ->andWhere('u.ecole IN (:ecoles)')
            ->andWhere('u.deleted = false OR u.deleted IS NULL')
            ->leftJoin('u.fiche', 'ficheLiee')
            ->andWhere('professeur.id IS NULL')
            ->andWhere('ficheLiee.id IS NULL')
            ->andWhere('u.eleve IS NULL')
            ->andWhere('parentLie.id IS NULL')
            ->andWhere('u.firstname LIKE :terme OR u.lastname LIKE :terme OR u.username LIKE :terme')
            ->setParameter('ecoles', $ids)
            ->setParameter('terme', $like)
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();
        foreach ($comptes as $user) {
            $config = $remunerations->activePour(null, $user);
            $resultats[] = [
                'key' => 'user-'.$user->getId(),
                'matricule' => (string) $user->getUsername(),
                'nom' => $this->nomUser($user),
                'ecole' => (string) $user->getEcole()?->getNom(),
                'role' => 'Administratif',
                'configuration' => $config ? [
                    'libelle' => $config->getLibelle(),
                    'montant' => $config->getMontant(),
                    'devise' => $config->getDevise(),
                ] : null,
            ];
        }

        $fiches = $this->container->get('doctrine')->getRepository(Personnel::class)->createQueryBuilder('f')
            ->innerJoin('f.fonction', 'fonction')
            ->addSelect('fonction')
            ->andWhere('f.ecole IN (:ecoles)')
            ->andWhere('f.deleted = false OR f.deleted IS NULL')
            ->andWhere('f.enabled = true')
            ->andWhere('f.matricule LIKE :terme OR f.nom LIKE :terme OR f.postnom LIKE :terme OR f.prenom LIKE :terme')
            ->setParameter('ecoles', $ids)
            ->setParameter('terme', $like)
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();
        foreach ($fiches as $fiche) {
            $config = $remunerations->activePour(null, null, $fiche);
            $resultats[] = [
                'key' => 'fiche-'.$fiche->getId(),
                'matricule' => $fiche->getMatricule(),
                'nom' => $fiche->getNomComplet(),
                'ecole' => (string) $fiche->getEcole()?->getNom(),
                'role' => $fiche->getFonction()->getNom(),
                'configuration' => $config ? [
                    'libelle' => $config->getLibelle(),
                    'montant' => $config->getMontant(),
                    'devise' => $config->getDevise(),
                ] : null,
            ];
        }

        return $resultats;
    }

    /**
     * @return array{professeur: ?Professeur, personnel: ?User, fiche: ?Personnel}|array{}
     */
    private function resolvePersonnel(?Ecole $filtre, string $key, ProfesseurRepository $professeurs, UserRepository $users): array
    {
        if (preg_match('/^prof-(\d+)$/', $key, $match) === 1) {
            $professeur = $professeurs->find((int) $match[1]);
            $school = $professeur?->getEcole();
            if ($professeur instanceof Professeur && !$professeur->isDeleted() && $school && $this->canAccess($school) && (!$filtre || $filtre->getId() === $school->getId())) {
                return ['professeur' => $professeur, 'personnel' => null, 'fiche' => null];
            }
        }
        if (preg_match('/^fiche-(\d+)$/', $key, $match) === 1) {
            $fiche = $this->container->get('doctrine')->getRepository(Personnel::class)->find((int) $match[1]);
            $school = $fiche?->getEcole();
            if ($fiche instanceof Personnel && !$fiche->isDeleted() && $fiche->isEnabled() && $school && $this->canAccess($school) && (!$filtre || $filtre->getId() === $school->getId())) {
                return ['professeur' => null, 'personnel' => null, 'fiche' => $fiche];
            }
        }
        if (preg_match('/^user-(\d+)$/', $key, $match) === 1) {
            $user = $users->find((int) $match[1]);
            $school = $user?->getEcole();
            if ($user instanceof User && !$user->isDeleted() && !$user->getEleve() && !$user->getParent() && !$user->getFiche() && $school && $this->canAccess($school) && (!$filtre || $filtre->getId() === $school->getId())) {
                return ['professeur' => null, 'personnel' => $user, 'fiche' => null];
            }
        }

        return [];
    }

    /** @param Ecole[] $schools */
    private function ecoleFiltre(Request $request, array $schools, EcoleRepository $ecoles): ?Ecole
    {
        $raw = $request->query->has('ecole')
            ? (string) $request->query->get('ecole')
            : ($request->request->has('filtre_ecole') ? (string) $request->request->get('filtre_ecole') : null);
        if ($this->isGranted('ROLE_ADMIN') && ($raw === null || $raw === '' || $raw === 'toutes')) {
            return null;
        }

        $school = $raw !== null && $raw !== '' ? $ecoles->find((int) $raw) : ($schools[0] ?? null);
        if ($school && !in_array($school, $schools, true)) {
            throw $this->createAccessDeniedException();
        }
        if ($raw !== null && $raw !== '' && !$school) {
            throw $this->createNotFoundException();
        }

        return $school;
    }

    /** @param Ecole[] $schools */
    private function ecoleDemandee(Request $request, array $schools, EcoleRepository $ecoles): ?Ecole
    {
        $raw = $request->query->getString('ecole');
        if ($raw === '' || $raw === 'toutes') {
            return $this->isGranted('ROLE_ADMIN') ? null : ($schools[0] ?? null);
        }
        $school = $ecoles->find((int) $raw);
        if (!$school || !in_array($school, $schools, true)) {
            throw $this->createAccessDeniedException();
        }

        return $school;
    }

    private function filtreRetour(Request $request, ?Ecole $school): string
    {
        $filtre = (string) $request->request->get('filtre_ecole', '');
        if ($filtre !== '') {
            return $filtre;
        }

        return $school ? (string) $school->getId() : 'toutes';
    }

    private function terme(string $valeur): string
    {
        $valeur = trim($valeur);
        if (mb_strlen($valeur) < 2) {
            return '';
        }

        return str_replace(['%', '_'], '', $valeur);
    }

    /**
     * @param Ecole[] $schools
     * @return list<int>
     */
    private function filtreEcoles(array $schools): array
    {
        return array_values(array_filter(array_map(static fn (Ecole $ecole) => $ecole->getId(), $schools)));
    }

    private function nomUser(?User $user): string
    {
        if (!$user) {
            return '—';
        }
        $name = trim(($user->getFirstname() ?? '').' '.($user->getLastname() ?? ''));

        return $name !== '' ? $name : (string) ($user->getUsername() ?: '—');
    }

    /**
     * @template T
     * @param array<int, T> $lignes
     * @param callable(T): float $montant
     * @param callable(T): string $devise
     */
    private function somme(array $lignes, string $devise, callable $montant, callable $deviseLigne): float
    {
        $total = 0.0;
        foreach ($lignes as $ligne) {
            if ($deviseLigne($ligne) === $devise) {
                $total += $montant($ligne);
            }
        }

        return $total;
    }

    private function vue(string $vue): string
    {
        return in_array($vue, self::VUES, true) ? $vue : 'historique';
    }

    /** @return Ecole[] */
    private function schools(EcoleRepository $r): array
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $r->findBy(['deleted' => false], ['nom' => 'ASC']);
        }
        $u = $this->getUser();
        $e = $u instanceof User ? ($u->getEcole() ?? $u->getProfesseur()?->getEcole()) : null;

        return $e ? [$e] : [];
    }

    private function canAccess(Ecole $e): bool
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return true;
        }
        $u = $this->getUser();

        return $u instanceof User && (($u->getEcole()?->getId() === $e->getId()) || ($u->getProfesseur()?->getEcole()?->getId() === $e->getId()));
    }
}
