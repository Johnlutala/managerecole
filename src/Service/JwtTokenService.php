<?php

namespace App\Service;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Symfony\Component\HttpFoundation\Request;
use Doctrine\ORM\EntityManagerInterface;

class JwtTokenService
{
    // Access Token expiration: 15 minutes
    private const ACCESS_TOKEN_LIFETIME = 900; // 15 * 60
    
    public function __construct(
        private string $secretKey,
        private string $algo,
        private RefreshTokenRepository $refreshTokenRepository,
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * Génère une paire Access Token + Refresh Token pour un utilisateur
     * @return array{accessToken: string, refreshToken: string, expiresIn: int}
     */
    public function generateTokenPair(User $user, Request $request): array
    {
        // Générer le Refresh Token
        $refreshToken = $this->generateAndStoreRefreshToken($user, $request);
        $session = $this->refreshTokenRepository->findValidToken($refreshToken);
        if (!$session || !$session->getId()) {
            throw new \LogicException('La session créée est introuvable.');
        }
        $accessToken = $this->generateAccessToken($user, $session->getId());

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'expiresIn' => self::ACCESS_TOKEN_LIFETIME,
            'tokenType' => 'Bearer',
        ];
    }

    /**
     * Génère un Access Token pour un utilisateur
     */
    public function generateAccessToken(User $user, ?int $sessionId = null): string
    {
        $now = time();
        $payload = [
            'iat'  => $now,
            'exp'  => $now + self::ACCESS_TOKEN_LIFETIME,
            'sub'  => $user->getId(),
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ];
        if ($sessionId !== null) {
            $payload['sid'] = $sessionId;
        }

        return JWT::encode($payload, $this->secretKey, $this->algo);
    }

    /**
     * Génère et persiste un Refresh Token pour un utilisateur
     */
    public function generateAndStoreRefreshToken(User $user, Request $request): string
    {
        // Générer un token aléatoire sécurisé
        $token = bin2hex(random_bytes(32));

        $refreshToken = new RefreshToken();
        $refreshToken->setUser($user);
        $refreshToken->setToken($token);
        $refreshToken->setExpiresAt(null);
        $refreshToken->setUserAgent($request->headers->get('User-Agent'));
        $refreshToken->setIpAddress($request->getClientIp());

        $this->entityManager->persist($refreshToken);
        $this->entityManager->flush();

        return $token;
    }

    /**
     * Rafraîchir l'Access Token avec un Refresh Token valide
     * @return array{accessToken: string, refreshToken: string, expiresIn: int}|null
     */
    public function refreshAccessToken(string $refreshToken, Request $request): ?array
    {
        $token = $this->refreshTokenRepository->findValidToken($refreshToken);

        if (!$token || !$token->isValid()) {
            return null;
        }

        $user = $token->getUser();
        if (!$user || !$user->isEnabled() || $user->isDeleted()) {
            return null;
        }

        if ($token->getExpiresAt() !== null) {
            $token->setExpiresAt(null);
            $this->entityManager->flush();
        }

        // Optionnel: Vérifier l'User-Agent et IP pour plus de sécurité
        // $this->validateTokenSecurity($token, $request);

        // Générer un nouvel Access Token
        $newAccessToken = $this->generateAccessToken($user, $token->getId());

        // Optionnel: Générer aussi un nouveau Refresh Token (rotation)
        // Cela augmente la sécurité mais nécessite plus de gestion
        // Pour l'instant, on garde le même refresh token

        return [
            'accessToken' => $newAccessToken,
            'refreshToken' => $refreshToken,
            'expiresIn' => self::ACCESS_TOKEN_LIFETIME,
            'tokenType' => 'Bearer',
        ];
    }

    /**
     * Révoquer tous les tokens d'un utilisateur (logout)
     */
    public function revokeAllUserTokens(User $user): void
    {
        $this->refreshTokenRepository->revokeAllUserTokens($user);
    }

    /**
     * Révoquer un token spécifique
     */
    public function revokeRefreshToken(string $token): void
    {
        $refreshToken = $this->refreshTokenRepository->findValidToken($token);
        
        if ($refreshToken) {
            $refreshToken->setRevoked(true);
            $this->entityManager->flush();
        }
    }

    /**
     * Extrait le token du header Authorization (Bearer <token>)
     */
    public function extractTokenFromRequest(Request $request): ?string
    {
        $authHeader = trim((string) $request->headers->get('Authorization', ''));

        if ($authHeader === '') {
            $authHeader = trim((string) $request->headers->get('x-api-token', ''));
        }

        if ($authHeader === '') {
            return null;
        }

        // Supprimer le préfixe Bearer si présent.
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            $authHeader = trim($matches[1]);
        }

        return $authHeader !== '' ? $authHeader : null;
    }

    /**
     * Vérifie si le token est valide et retourne les données décodées
     * @return array<string, mixed>
     */
    public function validateAndDecode(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, $this->algo));

        } catch (ExpiredException $e) {
            return [
                "error" => "Token expiré",
                "code" => 1
            ];
        } catch (SignatureInvalidException $e) {
            return [
                "error" => "Token invalide",
                "code" => 2
            ];
        } catch (\Exception $e) {
            return [
                "error" => "Token invalide",
                "code" => 3
            ];
        }

        $payload = (array) $decoded;
        if (array_key_exists('sid', $payload)) {
            $sessionId = $payload['sid'];
            $userId = $payload['sub'] ?? null;
            if (!is_int($sessionId) || $sessionId <= 0 || !is_int($userId) || $userId <= 0
                || !$this->refreshTokenRepository->isSessionValid($sessionId, $userId)) {
                return ['error' => 'Session révoquée', 'code' => 'SESSION_REVOKED'];
            }
        }

        return $payload;
    }

    /**
     * Optionnel: Valider la sécurité du token (User-Agent, IP)
     */
    public function validateTokenSecurity(RefreshToken $token, Request $request): bool
    {
        // Optionnel: Implémenter une vérification stricte si nécessaire
        // Pour l'instant, on accepte tous les tokens valides
        return true;
    }

    /**
     * Nettoyer les tokens expirés (à appeler périodiquement)
     */
    public function cleanupExpiredTokens(): int
    {
        return $this->refreshTokenRepository->deleteExpiredTokens();
    }
}
