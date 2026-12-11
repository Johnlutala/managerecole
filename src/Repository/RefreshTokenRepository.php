<?php

namespace App\Repository;

use App\Entity\RefreshToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RefreshToken>
 */
class RefreshTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RefreshToken::class);
    }

    /**
     * Find a valid refresh token by its value
     */
    public function findValidToken(string $token): ?RefreshToken
    {
        return $this->createQueryBuilder('rt')
            ->where('rt.token = :token')
            ->andWhere('rt.revoked = false')
            ->andWhere('rt.deleted = false')
            ->andWhere('rt.enabled = true')
            ->andWhere('rt.expiresAt IS NULL OR rt.expiresAt > CURRENT_TIMESTAMP()')
            ->setParameter('token', $token)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function isSessionValid(int $sessionId, int $userId): bool
    {
        return (int) $this->createQueryBuilder('rt')
            ->select('COUNT(rt.id)')
            ->where('rt.id = :id')
            ->andWhere('rt.user = :user')
            ->andWhere('rt.revoked = false')
            ->andWhere('rt.deleted = false')
            ->andWhere('rt.enabled = true')
            ->andWhere('rt.expiresAt IS NULL OR rt.expiresAt > CURRENT_TIMESTAMP()')
            ->setParameter('id', $sessionId)
            ->setParameter('user', $userId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Find all valid refresh tokens for a user
     */
    public function findValidTokensByUser(User $user): array
    {
        return $this->createQueryBuilder('rt')
            ->where('rt.user = :user')
            ->andWhere('rt.revoked = false')
            ->andWhere('rt.deleted = false')
            ->andWhere('rt.enabled = true')
            ->andWhere('rt.expiresAt IS NULL OR rt.expiresAt > CURRENT_TIMESTAMP()')
            ->setParameter('user', $user)
            ->orderBy('rt.issuedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Revoke all tokens for a user (logout)
     */
    public function revokeAllUserTokens(User $user): void
    {
        $this->createQueryBuilder('rt')
            ->update()
            ->set('rt.revoked', true)
            ->set('rt.updatedAt', ':now')
            ->where('rt.user = :user')
            ->setParameter('user', $user)
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->execute();
    }

    /**
     * Delete expired tokens (cleanup)
     */
    public function deleteExpiredTokens(): int
    {
        return $this->createQueryBuilder('rt')
            ->delete()
            ->where('rt.expiresAt < CURRENT_TIMESTAMP()')
            ->getQuery()
            ->execute();
    }
}
