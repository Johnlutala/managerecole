<?php

namespace App\Controller;

use App\Entity\Ecole;
use App\Entity\MessageParent;
use App\Entity\Parents;
use App\Entity\User;
use App\Service\ParentSchoolAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/administration/messages-parents', name: 'app_parent_messages_')]
#[IsGranted('ROLE_ADMIN')]
final class ParentMessagesController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $parents = $em->getRepository(Parents::class)->createQueryBuilder('p')
            ->leftJoin('p.eleve', 'e')->addSelect('e')
            ->leftJoin('e.ecole', 'school')->addSelect('school')
            ->orderBy('p.nom', 'ASC')->getQuery()->getResult();
        $conversations = [];
        foreach ($parents as $parent) {
            foreach ($parent->getEleve() as $child) {
                $school = $child->getEcole();
                if ($school && !$school->isDeleted()) {
                    $conversations[$parent->getId() . ':' . $school->getId()] = [
                        'parent' => $parent,
                        'ecole' => $school,
                    ];
                }
            }
        }
        return $this->render('parent_messages/index.html.twig', ['conversations' => $conversations]);
    }

    #[Route('/{parentId}/{schoolId}', name: 'conversation', methods: ['GET', 'POST'], requirements: ['parentId' => '\d+', 'schoolId' => '\d+'])]
    public function conversation(
        int $parentId,
        int $schoolId,
        Request $request,
        EntityManagerInterface $em
    ): Response {
        $parent = $em->getRepository(Parents::class)->find($parentId);
        $school = $em->getRepository(Ecole::class)->find($schoolId);

        if (!$parent || !ParentSchoolAccess::allows($parent, $school)) {
            throw $this->createNotFoundException();
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(
                'parent_message_' . $parentId . '_' . $schoolId,
                (string) $request->request->get('_token')
            )) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $content = trim((string) $request->request->get('contenu'));

            if ($content === '' || mb_strlen($content) > 10000) {
                $this->addFlash(
                    'warning',
                    'Le message doit contenir entre 1 et 10 000 caractères.'
                );
            } else {
                $sender = $this->getUser();

                if (!$sender instanceof User) {
                    throw $this->createAccessDeniedException();
                }

                $em->persist(
                    new MessageParent($parent, $school, $sender, $content, false)
                );

                $em->flush();

                return $this->redirectToRoute(
                    'app_parent_messages_conversation',
                    [
                        'parentId' => $parentId,
                        'schoolId' => $schoolId,
                    ]
                );
            }
        }

        // Récupérer tous les messages de cette conversation.
        $messages = $em->getRepository(MessageParent::class)->findBy(
            [
                'parent' => $parent,
                'ecole' => $school,
            ],
            ['id' => 'ASC']
        );

        // Quand l'administration ouvre la conversation,
        // marquer comme lus les messages envoyés par le parent.
        if ($request->isMethod('GET')) {
            $hasChanges = false;

            foreach ($messages as $message) {
                if ($message->isDeParent() && !$message->isLuParEcole()) {
                    $message->setLuParEcole(true);
                    $hasChanges = true;
                }
            }

            if ($hasChanges) {
                $em->flush();
            }
        }

        return $this->render(
            'parent_messages/conversation.html.twig',
            compact('parent', 'school', 'messages')
        );
    }
}
