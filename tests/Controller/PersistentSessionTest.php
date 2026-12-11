<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\FraisScolaire;
use App\Entity\HistoriqueConfigurationFinance;
use App\Entity\InscriptionEleve;
use App\Entity\Option;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Parents;
use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\RefreshToken;
use App\Entity\RemunerationPersonnel;
use App\Entity\Section;
use App\Entity\TauxChange;
use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use App\Service\JwtTokenService;
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Firebase\JWT\JWT;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

final class PersistentSessionTest extends WebTestCase
{
    public function testSessionRemainsRefreshableUntilRevoked(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('L’extension pdo_sqlite est nécessaire.');
        }
        $previousUrl = getenv('DATABASE_URL');
        $previousEnv = $_ENV['DATABASE_URL'] ?? null;
        $previousServer = $_SERVER['DATABASE_URL'] ?? null;
        putenv('DATABASE_URL=sqlite:///:memory:');
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///:memory:';
        try {
            Deprecation::ignoreDeprecations('https://github.com/doctrine/orm/pull/11357');
            $client = static::createClient();
            $client->disableReboot();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $entities = [
                Ecole::class, User::class, FraisScolaire::class, InscriptionEleve::class,
                Paiement::class, TauxChange::class, Depense::class, PaiementPersonnel::class,
                RemunerationPersonnel::class, Eleve::class, Parents::class, Personnel::class,
                Professeur::class, Classe::class, Option::class, Section::class, AnneeScolaire::class,
                AutorisationPaie::class, HistoriqueConfigurationFinance::class, RefreshToken::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));
            $user = (new User())->setUsername('session-test')->setEmail('session@example.test');
            $em->persist($user);
            $em->flush();
            $service = static::getContainer()->get(JwtTokenService::class);
            $value = $service->generateAndStoreRefreshToken($user, Request::create('/'));
            $repository = static::getContainer()->get(RefreshTokenRepository::class);
            self::assertNull($repository->findValidToken($value)->getExpiresAt());
            $repository->findValidToken($value)->setIssuedAt(new \DateTimeImmutable('-1 year'));
            $em->flush();
            self::assertSame(0, $service->cleanupExpiredTokens());

            $requestRefresh = static function (string $token) use ($client): void {
                $client->request('POST', '/api/v1/auth/refresh', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['refreshToken' => $token], JSON_THROW_ON_ERROR));
            };
            $requestRefresh($value);
            self::assertResponseIsSuccessful();
            $body = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertNotEmpty($body['data']['tokens']['accessToken']);
            $accessToken = $body['data']['tokens']['accessToken'];
            $otherSession = $service->generateTokenPair($user, Request::create('/'));
            $payload = $service->validateAndDecode($accessToken);
            self::assertArrayNotHasKey('error', $payload);
            self::assertSame(900, $payload['exp'] - $payload['iat']);
            try {
                JWT::$timestamp = $payload['exp'] + 1;
                self::assertSame(1, $service->validateAndDecode($accessToken)['code']);
            } finally {
                JWT::$timestamp = null;
            }
            $requestRefresh($value);
            self::assertResponseIsSuccessful();
            $accessToken = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['tokens']['accessToken'];

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $user = $em->find(User::class, $user->getId());
            $legacy = (new RefreshToken())->setUser($user)->setToken('old-valid')->setExpiresAt(new \DateTimeImmutable('+1 day'));
            $expired = (new RefreshToken())->setUser($user)->setToken('old-expired')->setExpiresAt(new \DateTimeImmutable('-1 day'));
            $em->persist($legacy);
            $em->persist($expired);
            $em->flush();
            $requestRefresh('old-valid');
            self::assertResponseIsSuccessful();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            self::assertNull($em->getRepository(RefreshToken::class)->findOneBy(['token' => 'old-valid'])->getExpiresAt());
            $requestRefresh('old-expired');
            self::assertResponseStatusCodeSame(401);

            $client->request('POST', '/api/v1/auth/logout-device', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['refreshToken' => $value], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            self::assertSame('SESSION_REVOKED', $service->validateAndDecode($accessToken)['code']);
            self::assertArrayNotHasKey('error', $service->validateAndDecode($otherSession['accessToken']));
            $client->request('GET', '/api/v1/auth/verify', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$accessToken]);
            self::assertResponseStatusCodeSame(401);
            $client->request('GET', '/api/rest/v1/mobile/me', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$accessToken]);
            self::assertResponseStatusCodeSame(401);
            $requestRefresh($value);
            self::assertResponseStatusCodeSame(401);

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $user = $em->find(User::class, $user->getId());
            $user->setEnabled(false);
            $em->flush();
            $requestRefresh('old-valid');
            self::assertResponseStatusCodeSame(401);
        } finally {
            static::ensureKernelShutdown();
            $previousUrl === false ? putenv('DATABASE_URL') : putenv('DATABASE_URL='.$previousUrl);
            if ($previousEnv === null) {
                unset($_ENV['DATABASE_URL']);
            } else {
                $_ENV['DATABASE_URL'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['DATABASE_URL']);
            } else {
                $_SERVER['DATABASE_URL'] = $previousServer;
            }
        }
    }
}
