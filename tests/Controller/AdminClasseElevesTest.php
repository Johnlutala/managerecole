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
use App\Entity\RemunerationPersonnel;
use App\Entity\Section;
use App\Entity\TauxChange;
use App\Entity\User;
use App\Service\JwtTokenService;
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminClasseElevesTest extends WebTestCase
{
    public function testStudentsFeesAndAuthorization(): void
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
            AutorisationPaie::class, HistoriqueConfigurationFinance::class,
        ];
        (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));

        $school = (new Ecole())->setNom('École A')->setAdresse('Adresse');
        $other = (new Ecole())->setNom('École B')->setAdresse('Adresse');
        $class = (new Classe())->setNom('7e A')->setEcole($school);
        $admin = (new User())->setUsername('admin')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);
        $nonAdmin = (new User())->setUsername('user')->setEmail('user@example.test')->setRoles(['ROLE_USER']);
        $enrolmentFee = (new FraisScolaire())->setEcole($school)->setCategorie('inscription')->setLibelle('Inscription')->setMontant('50.00')->setDevise('USD');
        $tuitionFee = (new FraisScolaire())->setEcole($school)->setCategorie('scolaire')->setLibelle('Scolarité')->setMontant('100.00')->setDevise('USD');
        $disabledFee = (new FraisScolaire())->setEcole($school)->setCategorie('scolaire')->setLibelle('Ancien')->setMontant('20.00')->setEnabled(false);
        $student = (new Eleve())->setMatricule('REF-1')->setNom('Alpha')->setPostnom('Test')->setPrenom('Anne')->setSexe('F')
            ->setDateNaissance(new \DateTime('2015-01-01'))->setLieuNaissance('Test')->setAdresse('Adresse')
            ->setDateInscription(new \DateTime())->setStatut(true)->setEcole($school)->setClasse($class);
        $unlinked = (new Eleve())->setMatricule('REF-2')->setNom('Beta')->setPrenom('Ben')->setSexe('M')
            ->setDateNaissance(new \DateTime('2015-01-01'))->setLieuNaissance('Test')->setAdresse('Adresse')
            ->setDateInscription(new \DateTime())->setStatut(true)->setEcole($school)->setClasse($class);
        $registration = (new InscriptionEleve())->setNom('Alpha')->setPostnom('Test')->setSexe('F')
            ->setDateNaissance(new \DateTime('2015-01-01'))->setLieuNaissance('Test')->setAdresse('Adresse')
            ->setNomParent('Parent')->setLienParental('Père')->setReference('REF-1')->setEtablissement($school)->setClasse($class);
        $enrolmentPayment = (new Paiement())->setEcole($school)->setFrais($enrolmentFee)->setInscription($registration)
            ->setAgent($admin)->setMontant('100000')->setDevise('CDF')->setTauxChange('2000');
        $tuitionPayment = (new Paiement())->setEcole($school)->setFrais($tuitionFee)->setEleve($student)
            ->setInscription($registration)->setAgent($admin)->setMontant('30')->setDevise('USD');
        $cancelled = (new Paiement())->setEcole($school)->setFrais($tuitionFee)->setEleve($student)
            ->setAgent($admin)->setMontant('70')->setStatut('annule');
        foreach ([$school, $other, $class, $admin, $nonAdmin, $enrolmentFee, $tuitionFee, $disabledFee, $student, $unlinked, $registration, $enrolmentPayment, $tuitionPayment, $cancelled] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $path = '/api/rest/v1/admin/ecoles/'.$school->getId().'/classes/'.$class->getId().'/eleves';
        $jwt = static::getContainer()->get(JwtTokenService::class);

        $client->request('GET', $path);
        self::assertResponseStatusCodeSame(401);
        $client->request('GET', $path, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($nonAdmin)]);
        self::assertResponseStatusCodeSame(403);
        $auth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($admin)];
        $client->request('GET', '/api/rest/v1/admin/ecoles/'.$other->getId().'/classes/'.$class->getId().'/eleves', server: $auth);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $path, server: $auth);
        self::assertResponseIsSuccessful();
        $items = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['items'];
        self::assertCount(2, $items);
        self::assertSame('Alpha Test Anne', $items[0]['nomComplet']);
        self::assertSame('F', $items[0]['sexe']);
        self::assertTrue($items[0]['frais']['inscription'][0]['complet']);
        self::assertEquals(50, $items[0]['frais']['inscription'][0]['paye']);
        self::assertEquals(30, $items[0]['frais']['scolaire'][0]['paye']);
        self::assertEquals(70, $items[0]['frais']['scolaire'][0]['reste']);
        self::assertCount(1, $items[0]['frais']['scolaire']);
        self::assertFalse($items[1]['inscriptionLiee']);
        self::assertNull($items[1]['frais']['inscription'][0]['reste']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $enrolmentPayment = $em->find(Paiement::class, $enrolmentPayment->getId());
        $enrolmentPayment->setTauxChange(null);
        $em->flush();
        $client->request('GET', $path, server: $auth);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Conversion impossible', $client->getResponse()->getContent());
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
