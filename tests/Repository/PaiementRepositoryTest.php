<?php

namespace App\Tests\Repository;

use App\Entity\FraisScolaire;
use App\Entity\InscriptionEleve;
use App\Repository\PaiementRepository;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

final class PaiementRepositoryTest extends TestCase
{
    public function testTotalInscriptionConvertsEachPaymentAtItsOwnRateAndExcludesOtherFees(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('L’extension pdo_sqlite est nécessaire.');
        }

        $config = ORMSetup::createAttributeMetadataConfiguration([dirname(__DIR__, 2).'/src/Entity'], true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(CASE_LOWER, true));
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $em = new EntityManager($connection, $config);
        $connection->executeStatement('CREATE TABLE frais_scolaire (id INTEGER PRIMARY KEY, categorie VARCHAR(30))');
        $connection->executeStatement('CREATE TABLE paiement (id INTEGER PRIMARY KEY, inscription_id INTEGER, frais_id INTEGER, statut VARCHAR(30), devise VARCHAR(3), montant NUMERIC, taux_change NUMERIC)');
        $connection->executeStatement("INSERT INTO frais_scolaire VALUES (1, 'inscription'), (2, 'scolaire'), (3, 'inscription')");
        $connection->executeStatement("INSERT INTO paiement VALUES
            (1, 1, 1, 'valide', 'USD', 25, 2000),
            (2, 1, 3, 'valide', 'USD', 15, 2500),
            (3, 1, 2, 'valide', 'USD', 100, 2000),
            (4, 1, 1, 'annule', 'USD', 100, 2000),
            (5, 1, 1, 'valide', 'CDF', 20000, 2000),
            (6, 2, 1, 'valide', 'USD', 100, 2000),
            (7, 1, 1, 'valide', 'CDF', 24999, 2500)");

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);
        $repository = new PaiementRepository($registry);
        $inscription = new InscriptionEleve();
        (new \ReflectionProperty(InscriptionEleve::class, 'id'))->setValue($inscription, 1);
        $frais = (new FraisScolaire())->setDevise('USD');

        self::assertEqualsWithDelta(59.9996, (float) $repository->totalInscription($inscription, $frais), 0.00000001);
        $frais->setDevise('CDF');
        self::assertEquals(132499, (float) $repository->totalInscription($inscription, $frais));

        $connection->executeStatement('UPDATE paiement SET taux_change = NULL WHERE id = 5');
        $frais->setDevise('USD');
        $this->expectException(\DomainException::class);
        $repository->totalInscription($inscription, $frais);
    }
}
