<?php

namespace App\Controller\ApiResource;

use App\Entity\Ecole;
use App\Entity\MessageEcole;
use App\Entity\MessageParent;
use App\Entity\MessageProfesseur;
use App\Entity\Parents;
use App\Entity\User;
use App\Repository\ProfesseurMessageRepository;
use App\Service\MessagingAccess;
use App\Service\MessagingInbox;
use App\Service\LegacyProfessorMessages;
use App\Service\ParentSchoolAccess;
use App\Service\MobilePresenceService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/rest/v1/mobile/messagerie')]
final class SchoolMessagesApiController extends AbstractApiController
{
    #[Route('/presence', name: 'api_mobile_messagerie_presence', methods: ['POST'])]
    public function presence(Request $request, MobilePresenceService $presence): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messagerie', $auth['code']);
        }
        $presence->signal($auth['user']);
        $response = $this->success([], 'Presence mobile');
        $response->headers->addCacheControlDirective('no-store');
        return $response;
    }

    #[Route('/conversations', name: 'api_mobile_messagerie_liste', methods: ['GET'])]
    public function inbox(Request $request, MessagingInbox $inbox, ProfesseurMessageRepository $professorMessages): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messagerie', $auth['code']);
        }
        /** @var User $user */
        $user = $auth['user'];
        $items = [];
        foreach ($inbox->conversations($user) as $conversation) {
            $person = $conversation['person'];
            $own = $conversation['type'] === 'parent'
                ? $user->getParent()?->getId() === $person->getId()
                : $user->getId() === $person->getId();
            $name = $own ? 'Direction' : ($person instanceof Parents
                ? trim(($person->getPrenom() ?? '').' '.($person->getNom() ?? ''))
                : trim(($person->getFirstname() ?? '').' '.($person->getLastname() ?? '')));
            $items[] = [
                'type' => $conversation['type'],
                'personneId' => $person->getId(),
                'ecoleId' => $conversation['school']->getId(),
                'ecole' => $conversation['school']->getNom(),
                'nom' => $name !== '' ? $name : 'Utilisateur',
                'dernierMessage' => $conversation['last']->getContenu(),
                'nonLus' => $conversation['unread'],
            ];
        }
        $legacy = $user->getProfesseur() ? $professorMessages->countUnreadFor($user->getProfesseur()) : 0;
        return $this->success([
            'conversations' => $items,
            'anciensMessagesNonLus' => $legacy,
            'nonLus' => array_sum(array_column($items, 'nonLus')),
        ], 'Conversations');
    }

    #[Route('/conversations/{type}/{personId}/{schoolId}', name: 'api_mobile_messagerie_detail', requirements: ['type' => 'parent|user', 'personId' => '\d+', 'schoolId' => '\d+'], methods: ['GET', 'POST'])]
    public function inboxConversation(Request $request, string $type, int $personId, int $schoolId, MessagingAccess $access, LegacyProfessorMessages $legacy, MobilePresenceService $presence): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messagerie', $auth['code']);
        }
        /** @var User $user */
        $user = $auth['user'];
        $school = $this->em->getRepository(Ecole::class)->find($schoolId);
        $person = $this->em->getRepository($type === 'parent' ? Parents::class : User::class)->find($personId);
        if (!$school || !$person) {
            return $this->error('Conversation inaccessible.', [], 'Messagerie', Response::HTTP_NOT_FOUND);
        }
        $own = $type === 'parent'
            ? $user->getParent()?->getId() === $person->getId()
            : $user->getId() === $person->getId();
        $belongs = $type === 'parent'
            ? ParentSchoolAccess::allows($person, $school)
            : !$person->getParent() && $access->belongsToSchool($person, $school);
        if (!$belongs || (!$own && !$access->managesSchool($user, $school))) {
            return $this->error('Conversation inaccessible.', [], 'Messagerie', Response::HTTP_NOT_FOUND);
        }
        if ($request->isMethod('POST')) {
            $data = $this->getJsonData($request);
            $content = is_string($data['contenu'] ?? null) ? trim($data['contenu']) : '';
            if ($content === '' || mb_strlen($content) > 10000) {
                return $this->error('Le message doit contenir entre 1 et 10 000 caractères.', [], 'Messagerie', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $this->em->persist($type === 'parent'
                ? new MessageParent($person, $school, $user, $content, $own)
                : new MessageEcole($school, $person, $user, $content, !$own));
            $this->em->flush();
        }
        $messages = $type === 'parent'
            ? $this->em->getRepository(MessageParent::class)->findBy(['parent' => $person, 'ecole' => $school], ['id' => 'ASC'])
            : $this->em->getRepository(MessageEcole::class)->findBy(['interlocuteur' => $person, 'ecole' => $school], ['id' => 'ASC']);
        if ($type === 'user') {
            $messages = array_merge($messages, $legacy->forConversation($person, $school));
            usort($messages, static fn ($a, $b): int => $a->getEnvoyeLe() <=> $b->getEnvoyeLe());
        }
        $items = [];
        foreach ($messages as $message) {
            $fromContact = $message instanceof MessageParent ? $message->isDeParent()
                : ($message instanceof MessageEcole ? !$message->isDeDirection() : false);
            if ($request->isMethod('GET') && $fromContact !== $own) {
                if ($message instanceof MessageParent) {
                    if ($own) $message->setLuParParent(true); else $message->setLuParEcole(true);
                } elseif ($message instanceof MessageEcole) {
                    $message->setLu(true);
                } elseif ($message->getLuLe() === null) {
                    $message->setLuLe(new \DateTimeImmutable());
                }
            }
            $items[] = [
                'id' => $message->getId(),
                'contenu' => $message instanceof MessageProfesseur
                    ? $message->getSujet()."\n".$message->getContenu() : $message->getContenu(),
                'deMoi' => $fromContact === $own,
                'luParDestinataire' => $message->getExpediteur()?->getId() === $user->getId()
                    ? ($message instanceof MessageParent
                        ? ($message->isDeParent() ? $message->isLuParEcole() : $message->isLuParParent())
                        : ($message instanceof MessageEcole ? $message->isLu() : $message->getLuLe() !== null))
                    : null,
                'envoyeLe' => $message->getEnvoyeLe()->format(DATE_ATOM),
            ];
        }
        if ($request->isMethod('GET')) {
            $this->em->flush();
        }
        $recipient = $own ? null : ($person instanceof Parents ? $person->getUser() : $person);
        $response = $this->success([
            'messages' => $items,
            'destinataireEnLigne' => $presence->isOnline($recipient),
        ], 'Conversation');
        $response->headers->addCacheControlDirective('no-store');
        return $response;
    }

    #[Route('/ecoles', name: 'api_mobile_messagerie_ecoles', methods: ['GET'])]
    public function schools(Request $request, MessagingAccess $access): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messagerie', $auth['code']);
        }
        return $this->success(['ecoles' => array_map(
            static fn (Ecole $school): array => ['id' => $school->getId(), 'nom' => $school->getNom()],
            $access->schoolsFor($auth['user'])
        )], 'Écoles de messagerie');
    }

    #[Route('/non-lus', name: 'api_mobile_messagerie_non_lus', methods: ['GET'])]
    public function unread(Request $request, MessagingAccess $access): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messagerie', $auth['code']);
        }
        $schools = $access->schoolsFor($auth['user']);
        if ($schools === []) {
            return $this->success(['nonLus' => 0], 'Messages non lus');
        }
        $count = $this->em->getRepository(MessageEcole::class)->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.interlocuteur = :user')
            ->andWhere('m.deDirection = true')
            ->andWhere('m.lu = false')
            ->andWhere('m.ecole IN (:schools)')
            ->setParameter('user', $auth['user'])
            ->setParameter('schools', $schools)
            ->getQuery()->getSingleScalarResult();
        return $this->success(['nonLus' => (int) $count], 'Messages non lus');
    }

    #[Route('/ecoles/{id}', name: 'api_mobile_messagerie_conversation', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function conversation(Request $request, int $id, MessagingAccess $access, LegacyProfessorMessages $legacy): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messagerie', $auth['code']);
        }
        /** @var User $user */
        $user = $auth['user'];
        $school = $this->em->getRepository(Ecole::class)->find($id);
        if (!$school || !$access->belongsToSchool($user, $school) || $user->getParent()) {
            return $this->error('Conversation inaccessible.', [], 'Messagerie', Response::HTTP_FORBIDDEN);
        }
        if ($request->isMethod('POST')) {
            $data = $this->getJsonData($request);
            $content = is_string($data['contenu'] ?? null) ? trim($data['contenu']) : '';
            if ($content === '' || mb_strlen($content) > 10000) {
                return $this->error('Le message doit contenir entre 1 et 10 000 caractères.', [], 'Messagerie', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $this->em->persist(new MessageEcole($school, $user, $user, $content, false));
            $this->em->flush();
        }
        $messages = $this->em->getRepository(MessageEcole::class)->findBy(
            ['ecole' => $school, 'interlocuteur' => $user], ['id' => 'ASC']
        );
        $messages = array_merge($messages, $legacy->forConversation($user, $school));
        usort($messages, static fn ($a, $b): int => $a->getEnvoyeLe() <=> $b->getEnvoyeLe());
        if ($request->isMethod('GET')) {
            foreach ($messages as $message) {
                if ($message instanceof MessageEcole && $message->isDeDirection() && !$message->isLu()) {
                    $message->setLu(true);
                } elseif ($message instanceof MessageProfesseur && $message->getLuLe() === null) {
                    $message->setLuLe(new \DateTimeImmutable());
                }
            }
            $this->em->flush();
        }
        return $this->success(['messages' => array_map(static fn (MessageEcole|MessageProfesseur $message): array => [
            'id' => $message->getId(),
            'contenu' => $message instanceof MessageProfesseur ? $message->getSujet()."\n".$message->getContenu() : $message->getContenu(),
            'deParent' => $message instanceof MessageEcole && !$message->isDeDirection(),
            'luParEcole' => $message instanceof MessageEcole && !$message->isDeDirection() && $message->isLu(),
            'envoyeLe' => $message->getEnvoyeLe()->format(DATE_ATOM),
        ], $messages)], 'Conversation école');
    }
}
