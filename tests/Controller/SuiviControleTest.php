<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\ControleCours;
use App\Entity\Cours;
use App\Entity\CreneauHoraire;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\FraisScolaire;
use App\Entity\Fonction;
use App\Entity\Heure;
use App\Entity\HistoriqueConfigurationFinance;
use App\Entity\Horaire;
use App\Entity\InscriptionEleve;
use App\Entity\Jour;
use App\Entity\Option;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Parents;
use App\Entity\Personnel;
use App\Entity\Presence;
use App\Entity\PresencePersonnel;
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Entity\Section;
use App\Entity\TauxChange;
use App\Entity\User;
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SuiviControleTest extends WebTestCase
{
    public function testMonthlyTeacherAndStudentReportsUseSavedAttendanceAndPayments(): void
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
                Fonction::class, AutorisationPaie::class, HistoriqueConfigurationFinance::class, Cours::class,
                Horaire::class, CreneauHoraire::class, Jour::class, Heure::class,
                ControleCours::class, Presence::class, PresencePersonnel::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));

            $today = new \DateTimeImmutable('today');
            $school = (new Ecole())->setNom('École de suivi')->setAdresse('Adresse');
            $year = (new AnneeScolaire())
                ->setLibelle('2026')
                ->setDateDebut(new \DateTime('2026-01-01'))
                ->setDateFin(new \DateTime('2026-12-31'))
                ->setEcole($school);
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $class = (new Classe())->setNom('3e Humanité')->setEcole($school)->setSection($section);
            $teacher = (new Professeur())
                ->setNom('Enseignant')
                ->setPrenom('Test')
                ->setSexe('M')
                ->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2020-01-01'))
                ->setGrade('Professeur')
                ->setEcole($school)
                ->setSection($section)
                ->setAnneeScolaire($year);
            $student = (new Eleve())
                ->setNom('Élève')
                ->setPostnom('Test')
                ->setPrenom('A')
                ->setSexe('F')
                ->setDateNaissance(new \DateTime('2010-01-01'))
                ->setLieuNaissance('Lieu')
                ->setAdresse('Adresse')
                ->setDateInscription(new \DateTime('2026-01-01'))
                ->setStatut(true)
                ->setEcole($school)
                ->setClasse($class);
            $course = (new Cours())->setNom('Mathématiques')->setClasse($class)->setProfesseur($teacher);
            $schedule = (new Horaire())->setEcole($school)->setClasse($class);
            $day = (new Jour())->setNom('Jour du test')->setOrdre((int) $today->format('N'));
            $hour = (new Heure())->setNom('Première')->setOrdre(1)
                ->setHeureDebut(new \DateTime('08:00'))->setHeureFin(new \DateTime('08:50'));
            $slot = (new CreneauHoraire())
                ->setHoraire($schedule)->setJour($day)->setHeure($hour)
                ->setCours($course)->setProfesseur($teacher);
            $fee = (new FraisScolaire())
                ->setEcole($school)->setCategorie('scolaire')->setLibelle('Frais scolaire')
                ->setMontant('400.00')->setDevise('USD')->setTranches(['250.00', '100.00', '50.00']);
            $admin = (new User())->setUsername('admin')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);
            $salaryConfig = (new RemunerationPersonnel())
                ->setEcole($school)->setProfesseur($teacher)->setLibelle('Salaire mensuel')
                ->setMontant('500.00')->setDevise('USD')->setPolitique('heure');

            foreach ([$school, $year, $section, $class, $teacher, $student, $course, $schedule, $day, $hour, $slot, $fee, $admin, $salaryConfig] as $entity) {
                $em->persist($entity);
            }
            $em->flush();

            $studentPresence = (new Presence())
                ->setEleve($student)->setClasse($class)->setDate(new \DateTime($today->format('Y-m-d')))
                ->setStatut('present');
            $teacherPresence = (new PresencePersonnel())
                ->setProfesseur($teacher)->setDate(new \DateTime($today->format('Y-m-d')))
                ->setStatut('present');
            $courseControl = (new ControleCours())
                ->setCreneau($slot)->setDate($today)->setStatut(ControleCours::ENSEIGNE)
                ->setHeureDebutReelle(new \DateTime('08:05'))->setHeureFinReelle(new \DateTime('08:45'));
            $payment = (new Paiement())
                ->setEcole($school)->setFrais($fee)->setEleve($student)->setAgent($admin)
                ->setMontant('340.00')->setDevise('USD');
            $salaryPayment = (new PaiementPersonnel())
                ->setEcole($school)->setProfesseur($teacher)->setAgent($admin)
                ->setLibelle('Salaire mensuel')->setMontant('25.00')->setDevise('USD')
                ->setMoisPaie($today->format('Y-m'))->setPayeLe($today);
            foreach ([$studentPresence, $teacherPresence, $courseControl, $payment, $salaryPayment] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $client->loginUser($admin);

            $month = $today->format('Y-m');
            $client->request('GET', '/finance/recherche/personnel?q=Enseignant&ecole='.$school->getId().'&mois='.$month);
            self::assertResponseIsSuccessful();
            $payrollRows = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertCount(1, $payrollRows);
            self::assertEquals(0.67, $payrollRows[0]['resume']['volume']);
            self::assertEquals(500.00, $payrollRows[0]['montantAPayer']);

            $teacherCrawler = $client->request('GET', '/suivi-controle/enseignants?ecole='.$school->getId().'&mois='.$month);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Charge horaire configurée', $client->getResponse()->getContent());
            self::assertStringContainsString('Enseigné / programmé', $client->getResponse()->getContent());
            self::assertStringContainsString('500 USD configuré', $client->getResponse()->getContent());
            self::assertStringContainsString('25.00 USD', $client->getResponse()->getContent());
            self::assertSame(1, $teacherCrawler->filter('table')->eq(0)->filter('tbody tr')->count());

            $client->request('GET', '/suivi-controle/eleves?ecole='.$school->getId().'&classe='.$class->getId().'&mois='.$month.'&eleve='.$student->getId());
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Frais scolaire', $client->getResponse()->getContent());
            self::assertStringContainsString('1re tranche', $client->getResponse()->getContent());
            self::assertStringContainsString('90.00 USD', $client->getResponse()->getContent());
            self::assertStringContainsString('10.00 USD', $client->getResponse()->getContent());
            self::assertStringContainsString('3e tranche', $client->getResponse()->getContent());

            $client->request('GET', '/finance/recherche/eleves?cible=eleve-'.$student->getId().'&ecole='.$school->getId());
            self::assertResponseIsSuccessful();
            $profilEleve = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([
                ['libelle' => '1re tranche', 'montant' => 250, 'paye' => 250, 'reste' => 0],
                ['libelle' => '2e tranche', 'montant' => 100, 'paye' => 90, 'reste' => 10],
                ['libelle' => '3e tranche', 'montant' => 50, 'paye' => 0, 'reste' => 50],
            ], $profilEleve['frais'][0]['tranches']);

            $financeUrl = '/finance?ecole='.$school->getId().'&vue=configuration';
            $financeCrawler = $client->request('GET', $financeUrl);
            self::assertResponseIsSuccessful();
            $token = $financeCrawler
                ->filterXPath('//form[.//input[@name="action" and @value="frais"]]//input[@name="_token"]')
                ->attr('value');
            $client->request('POST', $financeUrl, [
                '_token' => $token,
                'action' => 'frais',
                'filtre_ecole' => (string) $school->getId(),
                'vue' => 'configuration',
                'ecole' => (string) $school->getId(),
                'libelle' => 'Frais à 3 tranches',
                'categorie' => 'scolaire',
                'montant' => '400.00',
                'devise' => 'USD',
                'tranches' => '250, 100, 50',
            ]);
            self::assertResponseRedirects();
            $em->clear();
            $configuredFee = $em->getRepository(FraisScolaire::class)->findOneBy(['libelle' => 'Frais à 3 tranches']);
            self::assertNotNull($configuredFee);
            self::assertSame(['250.00', '100.00', '50.00'], $configuredFee->getTranches());

            $editUrl = $financeUrl.'&modifier='.$fee->getId();
            $editCrawler = $client->request('GET', $editUrl);
            self::assertResponseIsSuccessful();
            $editToken = $editCrawler
                ->filterXPath('//form[.//input[@name="action" and @value="frais"]]//input[@name="_token"]')
                ->attr('value');
            $client->request('POST', $editUrl, [
                '_token' => $editToken,
                'action' => 'frais',
                'filtre_ecole' => (string) $school->getId(),
                'vue' => 'configuration',
                'configuration_id' => (string) $fee->getId(),
                'ecole' => (string) $school->getId(),
                'libelle' => 'Frais scolaire',
                'categorie' => 'scolaire',
                'montant' => '400.00',
                'devise' => 'USD',
                'tranches' => '240, 110, 50',
            ]);
            self::assertResponseRedirects();
            $em->clear();
            $unchangedFee = $em->find(FraisScolaire::class, $fee->getId());
            self::assertSame(['250.00', '100.00', '50.00'], $unchangedFee?->getTranches());
        } finally {
            if ($previousUrl === false) {
                putenv('DATABASE_URL');
            } else {
                putenv('DATABASE_URL='.$previousUrl);
            }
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
