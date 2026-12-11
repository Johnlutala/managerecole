<?php

namespace App\Controller\ApiResource;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class AuthApiController extends AbstractApiController
{
    #[Route('/login', name: 'api_login', methods: ['POST'])]
    public function login(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher
    ): JsonResponse {
        $data = $this->getJsonData($request);
        $identifier = trim((string)(
            $data['matricule'] ?? $data['username'] ?? $data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');

        if ($identifier === '' || $password === '') return $this->error(
            'Le matricule (ou identifiant) et le mot de passe sont obligatoires.',
            [],
            'Connexion mobile',
            Response::HTTP_BAD_REQUEST
        );

        $user = $userRepository->createQueryBuilder('u')
            ->leftJoin('u.eleve', 'e')
            ->leftJoin('u.professeur', 'p')
            ->andWhere('u.enabled = :enabled')
            ->andWhere('u.deleted = :deleted')
            ->andWhere('u.username = :identifier OR u.email = :identifier OR e.matricule = :identifier OR p.matricule = :identifier')->setParameter('enabled', true)->setParameter('deleted', false)->setParameter('identifier', $identifier)->getQuery()->getOneOrNullResult();

        if (!$user || !$passwordHasher->isPasswordValid($user, $password))
            return $this->error(
                'Identifiants invalides.',
                [],
                'Connexion mobile',
                Response::HTTP_UNAUTHORIZED
            );

        $tokens = $this->jwt->generateTokenPair($user, $request);

        return $this->success([
            'tokens' => $tokens,
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUserIdentifier(),
                'firstname' => $user->getFirstname(),
                'lastname' => $user->getLastname(),
                'roles' => $user->getRoles(),
                'espace' => $this->space($user),
            ],
        ], 'Connexion mobile');
    }

    #[Route('/v1/auth/login', name: 'api_v1_auth_login', methods: ['POST'])]
    public function v1AuthLogin(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher
    ): JsonResponse {
        $data = $this->getJsonData($request);
        $identifier = trim((string)(
            $data['matricule'] ?? $data['username'] ?? $data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');

        if ($identifier === '' || $password === '') {
            return $this->error(
                'Le matricule (ou identifiant) et le mot de passe sont obligatoires.',
                [],
                'Connexion mobile v1',
                Response::HTTP_BAD_REQUEST
            );
        }

        $user = $userRepository->createQueryBuilder('u')
            ->leftJoin('u.eleve', 'e')
            ->leftJoin('u.professeur', 'p')
            ->andWhere('u.enabled = :enabled')
            ->andWhere('u.deleted = :deleted')
            ->andWhere(
                'u.username = :identifier OR u.email = :identifier OR e.matricule = :identifier OR p.matricule = :identifier'
            )
            ->setParameter('enabled', true)
            ->setParameter('deleted', false)
            ->setParameter('identifier', $identifier)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$user || !$passwordHasher->isPasswordValid($user, $password)) {
            return $this->error(
                'Identifiants invalides.',
                [],
                'Connexion mobile v1',
                Response::HTTP_UNAUTHORIZED
            );
        }

        $tokens = $this->jwt->generateTokenPair($user, $request);

        return $this->success([
            'tokens' => $tokens,
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUserIdentifier(),
                'firstname' => $user->getFirstname(),
                'lastname' => $user->getLastname(),
                'roles' => $user->getRoles(),
                'espace' => $this->space($user),
            ],
        ], 'Connexion mobile v1');
    }

    #[Route('/v1/auth/refresh', name: 'api_v1_auth_refresh', methods: ['POST'])]
    public function v1AuthRefresh(
        Request $request,
        UserRepository $userRepository
    ): JsonResponse {
        $data = $this->getJsonData($request);
        $refreshToken = trim((string)($data['refreshToken'] ?? $data['refresh_token'] ?? ''));

        if ($refreshToken === '') {
            return $this->error(
                'Le refresh token est obligatoire.',
                [],
                'Renouvellement token',
                Response::HTTP_BAD_REQUEST
            );
        }

        $tokens = $this->jwt->refreshAccessToken($refreshToken, $request);

        if ($tokens === null) {
            return $this->error(
                'Refresh token invalide ou expiré.',
                [],
                'Renouvellement token',
                Response::HTTP_UNAUTHORIZED
            );
        }

        // Récupérer l'utilisateur via accessToken
        $accessTokenPayload = $this->jwt->validateAndDecode($tokens['accessToken']);
        if (isset($accessTokenPayload['error'])) {
            return $this->error(
                'Erreur lors du renouvellement du token.',
                [],
                'Renouvellement token',
                Response::HTTP_UNAUTHORIZED
            );
        }

        $username = $accessTokenPayload['username'] ?? null;
        $user = $username ? $userRepository->findOneBy([
            'username' => $username,
            'enabled' => true,
            'deleted' => false
        ]) : null;

        if (!$user) {
            return $this->error(
                'Utilisateur non trouvé.',
                [],
                'Renouvellement token',
                Response::HTTP_UNAUTHORIZED
            );
        }

        return $this->success([
            'tokens' => $tokens,
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUserIdentifier(),
                'firstname' => $user->getFirstname(),
                'lastname' => $user->getLastname(),
                'roles' => $user->getRoles(),
                'espace' => $this->space($user),
            ],
        ], 'Renouvellement token');
    }

    #[Route('/v1/auth/logout', name: 'api_v1_auth_logout', methods: ['POST'])]
    public function v1AuthLogout(Request $request): JsonResponse {
        $data = $this->getJsonData($request);
        $refreshToken = trim((string)($data['refreshToken'] ?? $data['refresh_token'] ?? ''));

        if ($refreshToken !== '') {
            $this->jwt->revokeRefreshToken($refreshToken);
        }

        return $this->success(
            [],
            'Déconnexion réussie'
        );
    }
    
    private function space(User $user): string
    {
        if ($user->getEleve()) return 'eleve';
        if ($user->getParent()) return 'parent';
        if ($user->getProfesseur()) return 'professeur';
        if (array_intersect(['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_PROMOTEUR'], $user->getRoles())) return 'admin';
        return 'personnel';
    }
}
