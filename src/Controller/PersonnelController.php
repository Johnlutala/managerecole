<?php

namespace App\Controller;

use App\Entity\Fonction;
use App\Entity\Personnel;
use App\Entity\User;
use App\Form\FonctionType;
use App\Form\PersonnelType;
use App\Repository\EcoleRepository;
use App\Repository\FonctionRepository;
use App\Repository\PersonnelRepository;
use App\Repository\ProfesseurRepository;
use App\Security\PersonnelVoter;
use App\Service\PasswordGenerator;
use App\Service\UsernameGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/personnel', name: 'app_personnel_')]
final class PersonnelController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        PersonnelRepository $personnels,
        ProfesseurRepository $professeurs,
        FonctionRepository $fonctions,
        EcoleRepository $ecoles,
    ): Response
    {
        $this->denyAccessUnlessGranted(PersonnelVoter::LISTE);
        $admin = $this->isGranted('ROLE_ADMIN');
        $moi = $this->utilisateur();
        $portee = $admin ? null : ($moi->getEcole() ? [$moi->getEcole()] : []);

        $ecole = null;
        if ($admin && ctype_digit($request->query->getString('ecole'))) {
            $ecole = $ecoles->find((int) $request->query->getString('ecole'));
        }
        $fonctionFiltre = $request->query->getString('fonction');
        $fonctionId = ctype_digit($fonctionFiltre) ? (int) $fonctionFiltre : null;
        $enseignantsSeulement = $fonctionFiltre === 'enseignant';

        $terme = trim($request->query->getString('q'));
        $statut = $request->query->getString('statut');
        $liste = $enseignantsSeulement ? [] : $personnels->rechercher(
            $portee,
            $ecole,
            $fonctionId,
            $statut,
            $terme,
        );
        $professeursLies = [];
        foreach ($liste as $personnel) {
            $professeurLie = $personnel->getUser()?->getProfesseur();
            if ($professeurLie !== null && $professeurLie->getEcole()?->getId() === $personnel->getEcole()?->getId()) {
                $professeursLies[$professeurLie->getId()] = true;
            }
        }

        $lignesEnseignants = [];
        if ($fonctionId === null && ($portee === null || $portee !== [])) {
            $requeteProfesseurs = $professeurs->createQueryBuilder('professeur')
                ->leftJoin('professeur.user', 'compte')
                ->addSelect('compte')
                ->andWhere('(professeur.deleted = false OR professeur.deleted IS NULL)')
                ->orderBy('professeur.nom', 'ASC')
                ->addOrderBy('professeur.prenom', 'ASC');
            if ($portee !== null) {
                $requeteProfesseurs->andWhere('professeur.ecole IN (:portee)')->setParameter('portee', $portee);
            }
            if ($ecole !== null) {
                $requeteProfesseurs->andWhere('professeur.ecole = :ecole')->setParameter('ecole', $ecole);
            }
            if ($statut === '1' || $statut === '0') {
                $requeteProfesseurs->andWhere('professeur.enabled = :actif')->setParameter('actif', $statut === '1');
            }
            if ($terme !== '') {
                $requeteProfesseurs
                    ->andWhere('(professeur.matricule LIKE :terme OR professeur.nom LIKE :terme OR professeur.postnom LIKE :terme OR professeur.prenom LIKE :terme OR professeur.email LIKE :terme OR professeur.phone LIKE :terme)')
                    ->setParameter('terme', '%'.addcslashes($terme, '%_\\').'%');
            }
            foreach ($requeteProfesseurs->getQuery()->getResult() as $professeur) {
                if (!isset($professeursLies[$professeur->getId()])) {
                    $lignesEnseignants[] = $professeur;
                }
            }
        }

        $membres = [];
        foreach ($liste as $personnel) {
            $membres[] = ['personnel' => $personnel, 'professeur' => null, 'nom' => $personnel->getNomComplet()];
        }
        foreach ($lignesEnseignants as $professeur) {
            $membres[] = [
                'personnel' => null,
                'professeur' => $professeur,
                'nom' => trim($professeur->getNom().' '.$professeur->getPostnom().' '.$professeur->getPrenom()),
            ];
        }
        usort($membres, static fn (array $a, array $b): int => strcasecmp($a['nom'], $b['nom']));

        return $this->render('personnel/index.html.twig', [
            'personnels' => $membres,
            'fonctions' => $admin ? $fonctions->toutes() : $fonctions->queryAssignables(false)->getQuery()->getResult(),
            'ecoles' => $admin ? $ecoles->findBy(['deleted' => false], ['nom' => 'ASC']) : [],
            'filtres' => [
                'ecole' => $ecole?->getId(),
                'fonction' => $fonctionFiltre,
                'statut' => $statut,
                'q' => $terme,
            ],
            'admin' => $admin,
        ]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Personnel $personnel): Response
    {
        $this->controlerFiche($personnel, PersonnelVoter::VOIR);
        $professeur = $personnel->getUser()?->getProfesseur();
        if ($professeur?->getEcole()?->getId() !== $personnel->getEcole()?->getId()) {
            $professeur = null;
        }

        return $this->render('personnel/show.html.twig', [
            'personnel' => $personnel,
            'professeur' => $professeur,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em, PersonnelRepository $personnels): Response
    {
        $this->denyAccessUnlessGranted(PersonnelVoter::LISTE);
        $admin = $this->isGranted('ROLE_ADMIN');
        $moi = $this->utilisateur();

        $personnel = new Personnel();
        if (!$admin) {
            $personnel->setEcole($moi->getEcole());
        }
        $form = $this->createForm(PersonnelType::class, $personnel, ['admin' => $admin]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Contrôle serveur final, indépendant du formulaire.
            $this->denyAccessUnlessGranted(PersonnelVoter::CREER, $personnel);
            $personnel->setMatricule($personnels->genererMatricule());
            $personnel->setCreatedBy($moi);
            $em->persist($personnel);
            $em->flush();
            $this->addFlash('success', 'Membre du personnel enregistré. Matricule : '.$personnel->getMatricule());

            return $this->redirectToRoute('app_personnel_index');
        }

        return $this->render('personnel/form.html.twig', ['form' => $form, 'personnel' => $personnel, 'titre' => 'Nouveau membre du personnel']);
    }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Personnel $personnel, EntityManagerInterface $em): Response
    {
        $this->controlerFiche($personnel, PersonnelVoter::MODIFIER);
        $admin = $this->isGranted('ROLE_ADMIN');
        $ancienRole = $personnel->getFonction()?->getRole();
        $ancienneEcole = $personnel->getEcole();

        $form = $this->createForm(PersonnelType::class, $personnel, [
            'admin' => $admin,
            // Changer la fonction d'un compte existant change ses droits : réservé à l'admin.
            'fonction_modifiable' => $admin || $personnel->getUser() === null,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$admin && $personnel->getEcole()?->getId() !== $ancienneEcole?->getId()) {
                throw $this->createAccessDeniedException();
            }
            $this->denyAccessUnlessGranted(PersonnelVoter::MODIFIER, $personnel);
            $this->synchroniserCompte($personnel, $ancienRole);
            $em->flush();
            $this->addFlash('success', 'Fiche du personnel mise à jour.');

            return $this->redirectToRoute('app_personnel_index');
        }

        return $this->render('personnel/form.html.twig', ['form' => $form, 'personnel' => $personnel, 'titre' => 'Modifier '.$personnel->getNomComplet()]);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Personnel $personnel, EntityManagerInterface $em): Response
    {
        $this->controlerFiche($personnel, PersonnelVoter::SUPPRIMER);
        if (!$this->isCsrfTokenValid('personnel_delete_'.$personnel->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $personnel->setDeleted(true)->setEnabled(false);
        $personnel->getUser()?->setEnabled(false);
        $em->flush();
        $this->addFlash('success', 'Membre du personnel supprimé. Son compte éventuel a été fermé.');

        return $this->redirectToRoute('app_personnel_index');
    }

    #[Route('/{id}/create-account', name: 'create_account', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createAccount(
        Request $request,
        Personnel $personnel,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        PasswordGenerator $passwords,
        UsernameGenerator $usernames,
        MailerInterface $mailer,
        LoggerInterface $logger,
    ): Response {
        $this->controlerFiche($personnel, PersonnelVoter::MODIFIER);
        if (!$this->isCsrfTokenValid('personnel_account_'.$personnel->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        if ($personnel->getUser()) {
            $this->addFlash('warning', 'Un compte existe déjà pour ce membre.');

            return $this->redirectToRoute('app_personnel_index');
        }
        if (!$personnel->getEmail()) {
            $this->addFlash('danger', 'Ajoutez une adresse e-mail avant de créer le compte.');

            return $this->redirectToRoute('app_personnel_edit', ['id' => $personnel->getId()]);
        }

        $motDePasse = $passwords->generate();
        $user = (new User())
            ->setUsername($usernames->generate($personnel->getPrenom(), $personnel->getNom()))
            ->setEmail((string) $personnel->getEmail())
            ->setFirstname($personnel->getPrenom())
            ->setLastname($personnel->getNom())
            ->setRoles(['ROLE_USER', $personnel->getFonction()->getRole()])
            ->setEcole($personnel->getEcole());
        $user->setPassword($hasher->hashPassword($user, $motDePasse));
        $user->setCreatedBy($this->utilisateur());
        $personnel->setUser($user);
        $em->persist($user);
        $em->flush();

        try {
            $mailer->send(
                (new TemplatedEmail())
                    ->from(new Address($_ENV['SENDER_EMAIL'], $_ENV['SENDER_NAME']))
                    ->to($user->getEmail())
                    ->subject('Vos identifiants de connexion')
                    ->htmlTemplate('email/user_create.html.twig')
                    ->context(['user' => $user, 'username' => $user->getUsername(), 'password' => $motDePasse, 'operation' => 'Création du compte '.$personnel->getFonction()->getNom()])
            );
            $this->addFlash('success', 'Compte créé et identifiants envoyés par e-mail.');
        } catch (\Throwable $e) {
            $logger->error('Échec de l’envoi des identifiants du personnel.', ['user_id' => $user->getId(), 'error' => $e->getMessage()]);
            $this->addFlash('warning', 'Compte créé, mais l’e-mail n’a pas pu être envoyé. Réinitialisez le mot de passe depuis la page Utilisateurs.');
        }

        return $this->redirectToRoute('app_personnel_index');
    }

    #[Route('/{id}/toggle-account', name: 'toggle_account', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggleAccount(Request $request, Personnel $personnel, EntityManagerInterface $em): Response
    {
        $this->controlerFiche($personnel, PersonnelVoter::MODIFIER);
        if (!$this->isCsrfTokenValid('personnel_toggle_'.$personnel->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $user = $personnel->getUser();
        if (!$user) {
            $this->addFlash('warning', 'Aucun compte n’existe pour ce membre.');
        } elseif ($user->getId() === $this->utilisateur()->getId()) {
            $this->addFlash('danger', 'Vous ne pouvez pas fermer votre propre compte.');
        } else {
            $user->setEnabled(!$user->isEnabled());
            $em->flush();
            $this->addFlash('success', $user->isEnabled() ? 'Compte rouvert.' : 'Compte fermé.');
        }

        return $this->redirectToRoute('app_personnel_index');
    }

    #[Route('/fonctions', name: 'fonctions', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function fonctions(Request $request, FonctionRepository $repo, EntityManagerInterface $em, SluggerInterface $slugger): Response
    {
        $fonction = new Fonction();
        $form = $this->createForm(FonctionType::class, $fonction);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $role = 'ROLE_'.strtoupper((string) $slugger->slug($fonction->getNom(), '_'));
            if (in_array($role, Fonction::ROLES_RESERVES, true) || $repo->findOneBy(['role' => $role])) {
                $this->addFlash('danger', 'Ce nom correspond à un rôle déjà utilisé par l’application. Choisissez un autre nom.');
            } else {
                $fonction->setRole($role)->setCreatedBy($this->utilisateur());
                $em->persist($fonction);
                $em->flush();
                $this->addFlash('success', 'Fonction ajoutée. Rôle de connexion : '.$role);

                return $this->redirectToRoute('app_personnel_fonctions');
            }
        }

        return $this->render('personnel/fonctions.html.twig', ['fonctions' => $repo->toutes(), 'form' => $form, 'edition' => null]);
    }

    #[Route('/fonctions/{id}/edit', name: 'fonction_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function editFonction(Request $request, Fonction $fonction, FonctionRepository $repo, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(FonctionType::class, $fonction);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Fonction mise à jour.');

            return $this->redirectToRoute('app_personnel_fonctions');
        }

        return $this->render('personnel/fonctions.html.twig', ['fonctions' => $repo->toutes(), 'form' => $form, 'edition' => $fonction]);
    }

    #[Route('/fonctions/{id}/delete', name: 'fonction_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteFonction(Request $request, Fonction $fonction, EntityManagerInterface $em, PersonnelRepository $personnels): Response
    {
        if (!$this->isCsrfTokenValid('fonction_delete_'.$fonction->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        if ($personnels->count(['fonction' => $fonction]) > 0) {
            $this->addFlash('danger', 'Cette fonction est utilisée par du personnel : elle ne peut pas être supprimée.');
        } else {
            $em->remove($fonction);
            $em->flush();
            $this->addFlash('success', 'Fonction supprimée.');
        }

        return $this->redirectToRoute('app_personnel_fonctions');
    }

    /** Une fiche supprimée ou hors de portée répond 404/403 sans révéler son existence. */
    private function controlerFiche(Personnel $personnel, string $droit): void
    {
        if ($personnel->isDeleted()) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted($droit, $personnel);
    }

    /** Garde le compte de connexion aligné sur la fiche : rôle = fonction, mêmes e-mail, nom et école. */
    private function synchroniserCompte(Personnel $personnel, ?string $ancienRole): void
    {
        $user = $personnel->getUser();
        if (!$user) {
            return;
        }
        $roles = array_values(array_filter($user->getRoles(), static fn (string $r) => $r !== $ancienRole));
        $roles[] = $personnel->getFonction()->getRole();
        $user->setRoles(array_values(array_unique($roles)))
            ->setEcole($personnel->getEcole())
            ->setFirstname($personnel->getPrenom())
            ->setLastname($personnel->getNom());
        if ($personnel->getEmail()) {
            $user->setEmail($personnel->getEmail());
        }
    }

    private function utilisateur(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
