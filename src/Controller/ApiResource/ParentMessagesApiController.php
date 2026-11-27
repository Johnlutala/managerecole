<?php

namespace App\Controller\ApiResource;

use App\Entity\Ecole;
use App\Entity\MessageParent;
use App\Entity\Parents;
use App\Service\ParentSchoolAccess;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/rest/v1/mobile/parent/messages')]
final class ParentMessagesApiController extends AbstractApiController
{
    #[Route('', name: 'api_mobile_parent_messages', methods: ['GET'])]
    public function schools(Request $request): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Messages parent', $auth['code']);
        }
        $parent = $auth['user']->getParent();
        if (!$this->userHasAnyRole($auth['user'], ['ROLE_PARENT']) || !$parent instanceof Parents) {
            return $this->error('Cet espace est réservé aux comptes parents.', [], 'Messages parent', Response::HTTP_FORBIDDEN);
        }

        $schools = [];
        foreach ($parent->getEleve() as $child) {
            $school = $child->getEcole();
            if ($school && !$school->isDeleted()) {
                $schools[$school->getId()] = ['id' => $school->getId(), 'nom' => $school->getNom()];
            }
        }
        return $this->success(['ecoles' => array_values($schools)], 'Messages parent');
    }

    #[Route('/non-lus', name: 'api_mobile_parent_messages_non_lus', methods: ['GET'])]
    public function unreadCount(Request $request): JsonResponse
    {
        $auth = $this->checkAuthentication($request);

        if (!$auth['status']) {
            return $this->error(
                $auth['message'],
                [],
                'Messages non lus',
                $auth['code']
            );
        }

        $parent = $auth['user']->getParent();

        if (
            !$this->userHasAnyRole($auth['user'], ['ROLE_PARENT'])
            || !$parent instanceof Parents
        ) {
            return $this->error(
                'Cet espace est réservé aux comptes parents.',
                [],
                'Messages non lus',
                Response::HTTP_FORBIDDEN
            );
        }

        $count = $this->em->getRepository(MessageParent::class)
            ->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.parent = :parent')
            ->andWhere('m.deParent = :deParent')
            ->andWhere('m.luParParent = :lu')
            ->setParameter('parent', $parent)
            ->setParameter('deParent', false)
            ->setParameter('lu', false)
            ->getQuery()
            ->getSingleScalarResult();

        return $this->success([
            'nonLus' => (int) $count,
        ], 'Messages non lus');
    }


    #[Route('/{id}', name: 'api_mobile_parent_conversation', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function conversation(Request $request, int $id): JsonResponse
    {
        $auth = $this->checkAuthentication($request);
        if (!$auth['status']) {
            return $this->error($auth['message'], [], 'Conversation parent', $auth['code']);
        }
        $parent = $auth['user']->getParent();
        if (!$this->userHasAnyRole($auth['user'], ['ROLE_PARENT']) || !$parent instanceof Parents) {
            return $this->error('Cet espace est réservé aux comptes parents.', [], 'Conversation parent', Response::HTTP_FORBIDDEN);
        }
        $school = $this->em->getRepository(Ecole::class)->find($id);
        if (!ParentSchoolAccess::allows($parent, $school)) {
            return $this->error('École inaccessible.', [], 'Conversation parent', Response::HTTP_FORBIDDEN);
        }

        if ($request->isMethod('POST')) {
            $data = $this->getJsonData($request);
            $content = is_string($data['contenu'] ?? null) ? trim($data['contenu']) : '';
            if ($content === '' || mb_strlen($content) > 10000) {
                return $this->error('Le message doit contenir entre 1 et 10 000 caractères.', [], 'Conversation parent', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $this->em->persist(new MessageParent($parent, $school, $auth['user'], $content, true));
            $this->em->flush();
        }
        $messages = $this->em->getRepository(MessageParent::class)->findBy(
            ['parent' => $parent, 'ecole' => $school],
            ['id' => 'ASC']
        );

        // Quand le parent ouvre la conversation,
        // marquer les messages envoyés par l'école comme lus.
        if ($request->isMethod('GET')) {
            $hasChanges = false;

            foreach ($messages as $message) {
                if (!$message->isDeParent() && !$message->isLuParParent()) {
                    $message->setLuParParent(true);
                    $hasChanges = true;
                }
            }

            if ($hasChanges) {
                $this->em->flush();
            }
        }
        return $this->success([
            'messages' => array_map(static fn(MessageParent $message): array => [
                'id' => $message->getId(),
                'contenu' => $message->getContenu(),
                'deParent' => $message->isDeParent(),

                // Accusés de lecture
                'luParParent' => $message->isLuParParent(),
                'luParEcole' => $message->isLuParEcole(),

                'envoyeLe' => $message->getEnvoyeLe()->format(DATE_ATOM),
            ], $messages),
        ], 'Conversation parent');
    }
}
