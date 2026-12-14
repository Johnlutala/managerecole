<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class MobilePresenceService
{
    public function __construct(private Connection $connection) {}

    public function signal(User $user): void
    {
        $id = $user->getId();
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $updated = $this->connection->executeStatement(
            'UPDATE mobile_presence SET last_seen_at = CASE WHEN last_seen_at < ? THEN ? ELSE last_seen_at END WHERE user_id = ?',
            [$now, $now, $id]
        );
        if ($updated === 0) {
            try {
                $this->connection->insert('mobile_presence', ['user_id' => $id, 'last_seen_at' => $now]);
            } catch (UniqueConstraintViolationException) {
                $this->connection->executeStatement(
                    'UPDATE mobile_presence SET last_seen_at = CASE WHEN last_seen_at < ? THEN ? ELSE last_seen_at END WHERE user_id = ?',
                    [$now, $now, $id]
                );
            }
        }
    }

    public function isOnline(?User $user): ?bool
    {
        if (!$user || !$user->isEnabled() || $user->isDeleted()) {
            return null;
        }
        $lastSeen = $this->connection->fetchOne('SELECT last_seen_at FROM mobile_presence WHERE user_id = ?', [$user->getId()]);
        if ($lastSeen === false) {
            return null;
        }
        try {
            $seen = new \DateTimeImmutable($lastSeen, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return $seen > $now ? null : $seen > $now->modify('-60 seconds');
    }
}
