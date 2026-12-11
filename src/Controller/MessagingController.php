<?php

namespace App\Controller;

use App\Entity\Ecole;
use App\Entity\MessageEcole;
use App\Entity\MessageParent;
use App\Entity\Parents;
use App\Entity\User;
use App\Service\LegacyProfessorMessages;
use App\Service\MessagingAccess;
use App\Service\MessagingInbox;
use App\Service\ParentSchoolAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/messagerie', name: 'app_messaging_')]
final class MessagingController extends AbstractController
{
    #[Route('/notifications', name: 'notifications', methods: ['GET'])]
    public function notifications(MessagingInbox $inbox): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $count = array_sum(array_column($inbox->conversations($user), 'unread'));
        return $this->json(['nonLus' => $count], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('', name: 'index', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em, MessagingAccess $access, MessagingInbox $inbox, LegacyProfessorMessages $legacy): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $type = $request->query->get('type');
        $schoolId = $request->query->getInt('ecole');
        $personId = $request->query->getInt('personne');
        $school = null;
        $person = null;
        $messages = [];
        $own = false;
        if ($type !== null || $schoolId || $personId) {
            if (!in_array($type, ['parent', 'user'], true) || !$schoolId || !$personId) {
                throw $this->createNotFoundException();
            }
            $school = $em->getRepository(Ecole::class)->find($schoolId);
            $person = $em->getRepository($type === 'parent' ? Parents::class : User::class)->find($personId);
            if (!$school || !$person) {
                throw $this->createNotFoundException();
            }
            $own = $type === 'parent'
                ? $user->getParent()?->getId() === $person->getId()
                : $user->getId() === $person->getId();
            $belongs = $type === 'parent'
                ? ParentSchoolAccess::allows($person, $school)
                : !$person->getParent() && $access->belongsToSchool($person, $school);
            if (!$belongs || (!$own && !$access->managesSchool($user, $school))) {
                throw $this->createNotFoundException();
            }

            if ($request->isMethod('POST')) {
                if (!$this->isCsrfTokenValid('messagerie_'.$type.'_'.$personId.'_'.$schoolId, (string) $request->request->get('_token'))) {
                    throw $this->createAccessDeniedException('Jeton CSRF invalide.');
                }
                $content = trim((string) $request->request->get('contenu'));
                if ($content === '' || mb_strlen($content) > 10000) {
                    $this->addFlash('warning', 'Le message doit contenir entre 1 et 10 000 caractères.');
                } else {
                    $em->persist($type === 'parent'
                        ? new MessageParent($person, $school, $user, $content, $own)
                        : new MessageEcole($school, $person, $user, $content, !$own));
                    $em->flush();
                    return $this->redirectToRoute('app_messaging_index', ['type' => $type, 'personne' => $personId, 'ecole' => $schoolId]);
                }
            }

            $messages = $type === 'parent'
                ? $em->getRepository(MessageParent::class)->findBy(['parent' => $person, 'ecole' => $school], ['id' => 'ASC'])
                : $em->getRepository(MessageEcole::class)->findBy(['interlocuteur' => $person, 'ecole' => $school], ['id' => 'ASC']);
            if ($type === 'user') {
                $messages = array_merge($messages, $legacy->forConversation($person, $school));
                usort($messages, static fn ($a, $b): int => $a->getEnvoyeLe() <=> $b->getEnvoyeLe());
            }
            if ($request->isMethod('GET')) {
                foreach ($messages as $message) {
                    if ($message instanceof MessageParent) {
                        if ($own && !$message->isDeParent()) $message->setLuParParent(true);
                        if (!$own && $message->isDeParent()) $message->setLuParEcole(true);
                    } elseif ($message instanceof MessageEcole && $own === $message->isDeDirection()) {
                        $message->setLu(true);
                    } elseif ($message instanceof \App\Entity\MessageProfesseur && $own && $message->getLuLe() === null) {
                        $message->setLuLe(new \DateTimeImmutable());
                    }
                }
                $em->flush();
            }
        } elseif ($request->isMethod('POST')) {
            throw $this->createNotFoundException();
        }
        $displayMessages = array_map(static function ($message) use ($own): array {
            $fromContact = $message instanceof MessageParent ? $message->isDeParent()
                : ($message instanceof MessageEcole ? !$message->isDeDirection() : false);
            return [
                'contenu' => $message instanceof \App\Entity\MessageProfesseur
                    ? $message->getSujet()."\n".$message->getContenu() : $message->getContenu(),
                'envoyeLe' => $message->getEnvoyeLe(),
                'deMoi' => $fromContact === $own,
            ];
        }, $messages);
        return $this->render('messagerie/index.html.twig', [
            'conversations' => $inbox->conversations($user),
            'schools' => $access->schoolsFor($user),
            'user' => $user,
            'type' => $type,
            'school' => $school,
            'person' => $person,
            'messages' => $displayMessages,
            'own' => $own,
        ]);
    }
}
