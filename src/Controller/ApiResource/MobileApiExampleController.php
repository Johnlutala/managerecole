<?php

namespace App\Controller\ApiResource;

use App\Service\ApiAuthHelper;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Exemple d'endpoint API protégé par authentification JWT
 */
#[Route('/api/v1/mobile')]
class MobileApiExampleController extends AbstractController
{
    /**
     * GET /api/v1/mobile/parent/messages/{parentId}
     * 
     * Endpoint protégé - Nécessite un Access Token valide
     * Exemple d'utilisation du système d'authentification
     */
    #[Route('/parent/messages/{parentId}', name: 'api_mobile_parent_messages', methods: ['GET'])]
    public function getParentMessages(int $parentId, Request $request): JsonResponse
    {
        // Récupérer l'utilisateur authentifié
        $authenticatedUser = ApiAuthHelper::getAuthenticatedUser($request);

        if (!$authenticatedUser) {
            return $this->json([
                'error' => 'Unauthorized',
                'code' => 'UNAUTHORIZED'
            ], Response::HTTP_UNAUTHORIZED);
        }

        try {
            // TODO: Implémenter la logique métier
            $messages = [];

            return $this->json([
                'success' => true,
                'data' => [
                    'userId' => $authenticatedUser->getId(),
                    'messages' => $messages,
                    'count' => count($messages)
                ]
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Failed to fetch messages',
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/v1/mobile/user/profile
     * 
     * Endpoint simple - Retourne le profil de l'utilisateur authentifié
     */
    #[Route('/user/profile', name: 'api_mobile_user_profile', methods: ['GET'])]
    public function getUserProfile(Request $request): JsonResponse
    {
        $user = ApiAuthHelper::getAuthenticatedUser($request);

        if (!$user) {
            return $this->json([
                'error' => 'Unauthorized',
                'code' => 'UNAUTHORIZED'
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'success' => true,
            'data' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'email' => $user->getEmail(),
                'firstname' => $user->getFirstname(),
                'lastname' => $user->getLastname(),
                'roles' => $user->getRoles(),
                'enabled' => $user->isEnabled(),
            ]
        ], Response::HTTP_OK);
    }

    /**
     * GET /api/v1/mobile/user/is-admin
     * 
     * Exemple: Vérifier si l'utilisateur est admin
     */
    #[Route('/user/is-admin', name: 'api_mobile_user_is_admin', methods: ['GET'])]
    public function isUserAdmin(Request $request): JsonResponse
    {
        $user = ApiAuthHelper::getAuthenticatedUser($request);
        $isAdmin = $user && in_array('ROLE_ADMIN', $user->getRoles());

        return $this->json([
            'success' => true,
            'data' => [
                'isAdmin' => $isAdmin,
                'roles' => $user ? $user->getRoles() : []
            ]
        ], Response::HTTP_OK);
    }
}
