<?php

namespace App\Tests\Controller;

use App\Entity\Ecole;
use App\Entity\FraisScolaire;
use App\Entity\InscriptionEleve;
use App\Entity\Paiement;
use App\Entity\User;
use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\Depense;
use App\Entity\Eleve;
use App\Entity\Option;
use App\Entity\PaiementPersonnel;
use App\Entity\Parents;
use App\Entity\Personnel;
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Entity\Section;
use App\Entity\TauxChange;
use App\Service\DecaissementService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Deprecations\Deprecation;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FinanceChangeTest extends WebTestCase
{
    #[RunInSeparateProcess]
    public function testMixedCurrencyPaymentsAndValidationThreshold(): void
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
            // Presence has an unrelated legacy mapping deprecation when Doctrine loads associations.
            Deprecation::ignoreDeprecations('https://github.com/doctrine/orm/pull/11357');
            $client = static::createClient();
            $client->disableReboot();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertTrue($em->getConnection()->getParams()['memory'] ?? false);
            $classes = [
                Ecole::class, User::class, FraisScolaire::class, InscriptionEleve::class,
                Paiement::class, TauxChange::class, Depense::class, PaiementPersonnel::class,
                RemunerationPersonnel::class, Eleve::class, Parents::class, Personnel::class,
                Professeur::class, Classe::class, Option::class, Section::class, AnneeScolaire::class,
                AutorisationPaie::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $classes));

            $school = (new Ecole())->setNom('École test')->setAdresse('Adresse');
            $admin = (new User())->setUsername('admin-test')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);
            $employee = (new User())->setUsername('agent-test')->setEmail('agent@example.test')->setEcole($school);
            $salary = (new RemunerationPersonnel())->setEcole($school)->setPersonnel($employee)->setLibelle('Salaire')->setMontant('10.00')->setDevise('USD');
            $fee = (new FraisScolaire())->setEcole($school)->setCategorie('inscription')->setLibelle('Inscription')->setMontant('50.00')->setDevise('USD');
            $schoolFee = (new FraisScolaire())->setEcole($school)->setCategorie('scolaire')->setLibelle('Scolarité')->setMontant('30.00')->setDevise('USD');
            $inscription = (new InscriptionEleve())
                ->setNom('Test')->setPostnom('Élève')->setSexe('M')
                ->setDateNaissance(new \DateTime('2015-01-01'))->setLieuNaissance('Test')
                ->setAdresse('Adresse')->setNomParent('Parent')->setLienParental('Père')
                ->setEtablissement($school)->setStatut('en_attente');
            foreach ([$school, $admin, $employee, $salary, $fee, $schoolFee, $inscription] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $id = $inscription->getId();
            $schoolId = $school->getId();
            $employeeId = $employee->getId();
            $schoolFeeId = $schoolFee->getId();
            $client->loginUser($admin);

            $crawler = $client->request('GET', '/finance?vue=taux');
            self::assertResponseIsSuccessful();
            $token = $crawler->filter('input[name="_token"][value]')->reduce(
                static fn ($node) => $node->attr('value') !== ''
            )->first()->attr('value');
            $client->request('POST', '/finance', ['action' => 'taux', '_token' => $token, 'taux' => '20230', 'filtre_ecole' => 'toutes']);
            self::assertResponseRedirects();

            $crawler = $client->request('GET', '/inscription/eleve');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('1 USD = 20230', $crawler->text());
            $form = $crawler->filter('#paiementModal'.$id.' form')->form();
            $client->submit($form, ['montant' => '20.00', 'devise' => 'USD']);
            self::assertResponseRedirects();

            $crawler = $client->request('GET', '/inscription/eleve');
            $form = $crawler->filter('#paiementModal'.$id.' form')->form();
            $client->submit($form, ['montant' => '606899.99', 'devise' => 'CDF']);
            self::assertResponseRedirects();

            $crawler = $client->request('GET', '/inscription/eleve');
            $client->submit($crawler->filter('.form-validation-inscription')->form());
            $crawler = $client->followRedirect();
            self::assertStringContainsString('ne sont pas entièrement payés', $crawler->text());

            $client->submit($crawler->filter('#paiementModal'.$id.' form')->form(), ['montant' => '0.01', 'devise' => 'CDF']);
            $crawler = $client->request('GET', '/inscription/eleve');
            $client->submit($crawler->filter('.form-validation-inscription')->form());
            $crawler = $client->followRedirect();
            self::assertStringContainsString('aucune classe', $crawler->text());

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $payments = $em->getRepository(Paiement::class)->findBy([], ['id' => 'ASC']);
            self::assertCount(3, $payments);
            self::assertSame(['USD', 'CDF', 'CDF'], array_map(static fn (Paiement $p) => $p->getDevise(), $payments));
            self::assertEquals(20230.0, (float) $payments[1]->getTauxChange());

            $crawler = $client->request('GET', '/finance?vue=decaissement&ecole='.$schoolId);
            $token = $crawler->filter('#form-avance input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'avance', '_token' => $token, 'ecole' => $schoolId, 'filtre_ecole' => $schoolId,
                'personnel' => 'user-'.$employeeId, 'mois' => date('Y-m'), 'montant' => '20230', 'devise' => 'CDF',
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $advance = $em->getRepository(Depense::class)->findOneBy(['type' => Depense::TYPE_AVANCE]);
            self::assertNotNull($advance);
            self::assertSame('CDF', $advance->getDevise());
            self::assertEquals(20230.0, (float) $advance->getTauxChange());

            $crawler = $client->request('GET', '/finance?vue=taux');
            $token = $crawler->filter('input[name="_token"][value]')->first()->attr('value');
            $client->request('POST', '/finance', ['action' => 'taux', '_token' => $token, 'taux' => '25000', 'filtre_ecole' => 'toutes']);
            $crawler = $client->request('GET', '/inscription/eleve');
            self::assertStringContainsString('50,00 / 50,00 USD', $crawler->text());
            $crawler = $client->request('GET', '/finance?vue=taux');
            self::assertStringContainsString('20 230,0000', $crawler->text());
            self::assertStringContainsString('25 000,0000', $crawler->text());

            $crawler = $client->request('GET', '/finance?vue=agent&ecole='.$schoolId);
            $token = $crawler->filter('#form-paiement-agent input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'paiement_agent', '_token' => $token, 'filtre_ecole' => $schoolId,
                'personnel' => ['user-'.$employeeId], 'mois_paie' => date('Y-m'), 'devise' => 'CDF', 'mode' => 'especes',
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $payment = $em->getRepository(PaiementPersonnel::class)->findOneBy([]);
            self::assertNotNull($payment);
            self::assertSame('CDF', $payment->getDevise());
            self::assertEquals(225000.0, (float) $payment->getMontant());
            self::assertEquals(25000.0, (float) $payment->getTauxChange());
            self::assertTrue($em->getRepository(Depense::class)->find($advance->getId())->isRetenue());

            $crawler = $client->request('GET', '/finance?ecole='.$schoolId);
            $token = $crawler->filter('#form-paiement-eleve input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'paiement_eleve', '_token' => $token, 'filtre_ecole' => $schoolId,
                'cible' => 'inscription-'.$id, 'frais' => $schoolFeeId, 'montant' => '250000',
                'devise' => 'CDF', 'mode' => 'especes',
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $schoolPayment = $em->getRepository(Paiement::class)->findOneBy(['frais' => $em->find(FraisScolaire::class, $schoolFeeId)]);
            self::assertNotNull($schoolPayment);
            self::assertSame('CDF', $schoolPayment->getDevise());
            self::assertEquals(25000.0, (float) $schoolPayment->getTauxChange());
            $decaissement = static::getContainer()->get(DecaissementService::class);
            $school = $em->find(Ecole::class, $schoolId);
            self::assertEquals(20, $decaissement->totaux($school, 'USD')['solde']);
            self::assertEquals(611670, $decaissement->totaux($school, 'CDF')['solde']);

            $client->loginUser($em->find(User::class, $employeeId));
            $crawler = $client->request('GET', '/finance?vue=decaissement&ecole='.$schoolId);
            $token = $crawler->filter('#form-avance input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'avance', '_token' => $token, 'ecole' => $schoolId, 'filtre_ecole' => $schoolId,
                'personnel' => 'user-'.$employeeId, 'mois' => date('Y-m'), 'montant' => '25000', 'devise' => 'CDF',
            ]);
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $pending = $em->getRepository(AutorisationPaie::class)->findOneBy(['type' => AutorisationPaie::TYPE_AVANCE, 'statut' => AutorisationPaie::STATUT_ATTENTE]);
            self::assertNotNull($pending);
            self::assertSame('CDF', $pending->getDevise());
            $pendingId = $pending->getId();

            $client->loginUser($em->find(User::class, $admin->getId()));
            $crawler = $client->request('GET', '/finance?vue=taux');
            $token = $crawler->filter('input[name="_token"][value]')->first()->attr('value');
            $client->request('POST', '/finance', ['action' => 'taux', '_token' => $token, 'taux' => '30000', 'filtre_ecole' => 'toutes']);
            $crawler = $client->request('GET', '/finance/autorisations');
            $token = $crawler->filter('form[action$="/'.$pendingId.'/decider"] input[name="_token"]')->attr('value');
            $client->request('POST', '/finance/autorisations/'.$pendingId.'/decider', ['_token' => $token, 'decision' => 'valider']);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $executed = $em->find(AutorisationPaie::class, $pendingId);
            self::assertSame(AutorisationPaie::STATUT_EXECUTEE, $executed->getStatut());
            self::assertSame('CDF', $executed->getDepense()->getDevise());
            self::assertEquals(30000.0, (float) $executed->getDepense()->getTauxChange());
        } finally {
            static::ensureKernelShutdown();
            $previousUrl === false ? putenv('DATABASE_URL') : putenv('DATABASE_URL='.$previousUrl);
            if ($previousEnv === null) { unset($_ENV['DATABASE_URL']); } else { $_ENV['DATABASE_URL'] = $previousEnv; }
            if ($previousServer === null) { unset($_SERVER['DATABASE_URL']); } else { $_SERVER['DATABASE_URL'] = $previousServer; }
        }
    }
}
