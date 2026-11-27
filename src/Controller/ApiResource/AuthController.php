<?php

namespace App\Controller\ApiResource;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\JwtTokenService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/auth')]
class AuthController extends AbstractController
{
    public function __construct(
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private JwtTokenService $jwtTokenService,
    ) {}

    /**
     * Login endpoint - Retourne Access Token + Refresh Token
     * 
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/login', name: 'api_auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Validation des paramètres
        if (empty($data['username']) || empty($data['password'])) {
            return $this->json([
                'error' => 'Username and password are required',
                'code' => 'MISSING_CREDENTIALS'
            ], Response::HTTP_BAD_REQUEST);
        }

        $username = $data['username'];
        $password = $data['password'];

        // Chercher l'utilisateur
        $user = $this->userRepository->findOneBy(['username' => $username]);

        if (!$user || !$this->passwordHasher->isPasswordValid($user, $password)) {
            return $this->json([
                'error' => 'Invalid credentials',
                'code' => 'INVALID_CREDENTIALS'
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Vérifier que l'utilisateur est activé
        if (!$user->isEnabled()) {
            return $this->json([
                'error' => 'User account is disabled',
                'code' => 'ACCOUNT_DISABLED'
            ], Response::HTTP_FORBIDDEN);
        }

        // Générer la paire de tokens
        $tokens = $this->jwtTokenService->generateTokenPair($user, $request);

        return $this->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->getId(),
                    'username' => $user->getUsername(),
                    'email' => $user->getEmail(),
                    'firstname' => $user->getFirstname(),
                    'lastname' => $user->getLastname(),
                    'roles' => $user->getRoles(),
                ],
                'tokens' => $tokens,
            ]
        ], Response::HTTP_OK);
    }

    /**
     * Refresh endpoint - Retourne un nouvel Access Token
     * 
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/refresh', name: 'api_auth_refresh', methods: ['POST'])]
    public function refresh(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (empty($data['refreshToken'])) {
            return $this->json([
                'error' => 'Refresh token is required',
                'code' => 'MISSING_REFRESH_TOKEN'
            ], Response::HTTP_BAD_REQUEST);
        }

        $refreshToken = $data['refreshToken'];

        // Rafraîchir le token
        $newTokens = $this->jwtTokenService->refreshAccessToken($refreshToken, $request);

        if (!$newTokens) {
            return $this->json([
                'error' => 'Invalid or expired refresh token',
                'code' => 'INVALID_REFRESH_TOKEN'
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'success' => true,
            'data' => $newTokens
        ], Response::HTTP_OK);
    }

    /**
     * Logout endpoint - Révoquer tous les tokens de l'utilisateur
     * 
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/logout', name: 'api_auth_logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        // Extraire le token d'accès du header
        $token = $this->jwtTokenService->extractTokenFromRequest($request);

        if (!$token) {
            return $this->json([
                'error' => 'Access token is required',
                'code' => 'MISSING_ACCESS_TOKEN'
            ], Response::HTTP_BAD_REQUEST);
        }

        // Valider le token d'accès
        $decoded = $this->jwtTokenService->validateAndDecode($token);

        if (isset($decoded['error'])) {
            return $this->json([
                'error' => $decoded['error'],
                'code' => 'INVALID_ACCESS_TOKEN'
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Récupérer l'utilisateur
        $user = $this->userRepository->find($decoded['sub']);

        if (!$user) {
            return $this->json([
                'error' => 'User not found',
                'code' => 'USER_NOT_FOUND'
            ], Response::HTTP_NOT_FOUND);
        }

        // Révoquer tous les tokens de l'utilisateur
        $this->jwtTokenService->revokeAllUserTokens($user);

        return $this->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ], Response::HTTP_OK);
    }

    /**
     * Logout from specific device - Révoquer un refresh token spécifique
     * 
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/logout-device', name: 'api_auth_logout_device', methods: ['POST'])]
    public function logoutDevice(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (empty($data['refreshToken'])) {
            return $this->json([
                'error' => 'Refresh token is required',
                'code' => 'MISSING_REFRESH_TOKEN'
            ], Response::HTTP_BAD_REQUEST);
        }

        $refreshToken = $data['refreshToken'];

        // Révoquer le refresh token spécifique
        $this->jwtTokenService->revokeRefreshToken($refreshToken);

        return $this->json([
            'success' => true,
            'message' => 'Device logged out successfully'
        ], Response::HTTP_OK);
    }

    /**
     * Verify endpoint - Vérifier si un Access Token est valide
     * 
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/verify', name: 'api_auth_verify', methods: ['POST', 'GET'])]
    public function verify(Request $request): JsonResponse
    {
        $token = $this->jwtTokenService->extractTokenFromRequest($request);

        if (!$token) {
            return $this->json([
                'valid' => false,
                'error' => 'No access token provided',
                'code' => 'MISSING_ACCESS_TOKEN'
            ], Response::HTTP_BAD_REQUEST);
        }

        $decoded = $this->jwtTokenService->validateAndDecode($token);

        if (isset($decoded['error'])) {
            return $this->json([
                'valid' => false,
                'error' => $decoded['error'],
                'code' => $decoded['code'] ?? 'INVALID_TOKEN'
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = $this->userRepository->find($decoded['sub']);

        if (!$user || !$user->isEnabled()) {
            return $this->json([
                'valid' => false,
                'error' => 'User not found or disabled',
                'code' => 'USER_NOT_FOUND'
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'valid' => true,
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'email' => $user->getEmail(),
                'roles' => $user->getRoles(),
            ],
            'expiresAt' => $decoded['exp'] ?? null
        ], Response::HTTP_OK);
    }
}
