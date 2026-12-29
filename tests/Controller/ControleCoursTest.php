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

final class ControleCoursTest extends WebTestCase
{
    public function testDailyCourseControlAndAgentAttendanceStoreActualTimes(): void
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
            $entityClasses = [
                Ecole::class, User::class, FraisScolaire::class, InscriptionEleve::class,
                Paiement::class, TauxChange::class, Depense::class, PaiementPersonnel::class,
                RemunerationPersonnel::class, Eleve::class, Parents::class, Personnel::class,
                Professeur::class, Classe::class, Option::class, Section::class, AnneeScolaire::class, Fonction::class,
                AutorisationPaie::class, HistoriqueConfigurationFinance::class, Cours::class,
                Horaire::class, CreneauHoraire::class, Jour::class, Heure::class, ControleCours::class, PresencePersonnel::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entityClasses));

            $school = (new Ecole())->setNom('École test')->setAdresse('Adresse');
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $year = (new AnneeScolaire())
                ->setLibelle('2026')
                ->setDateDebut(new \DateTime('2026-01-01'))
                ->setDateFin(new \DateTime('2026-12-31'))
                ->setEcole($school);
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
            $class = (new Classe())->setNom('2e Humanité')->setEcole($school)->setSection($section);
            $course = (new Cours())->setNom('Mathématiques')->setClasse($class)->setProfesseur($teacher);
            $schedule = (new Horaire())->setEcole($school)->setClasse($class);
            $day = (new Jour())->setNom('Lundi')->setOrdre(1);
            $hour = (new Heure())
                ->setNom('Première')
                ->setOrdre(1)
                ->setHeureDebut(new \DateTime('08:00'))
                ->setHeureFin(new \DateTime('08:50'));
            $slot = (new CreneauHoraire())
                ->setHoraire($schedule)
                ->setJour($day)
                ->setHeure($hour)
                ->setCours($course)
                ->setProfesseur($teacher);
            $function = (new Fonction())->setNom('Agent de test')->setRole('ROLE_TEST_AGENT');
            $agent = (new Personnel())->setNom('Agent')->setPrenom('Test')->setFonction($function)->setEcole($school);
            $admin = (new User())->setUsername('admin')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);

            foreach ([$school, $section, $year, $teacher, $class, $course, $schedule, $day, $hour, $slot, $function, $agent, $admin] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $client->loginUser($admin);

            $url = sprintf('/controle/cours?ecole=%d&classe=%d&date=2026-12-28', $school->getId(), $class->getId());
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $token = $crawler->filter('input[name="_token"]')->attr('value');

            $client->request('POST', $url, [
                '_token' => $token,
                'courses' => [$slot->getId() => ['statut' => ControleCours::ENSEIGNE, 'debut' => '08:05', 'fin' => '08:45']],
            ]);
            self::assertResponseRedirects();
            $em->clear();
            $saved = $em->getRepository(ControleCours::class)->findOneBy([
                'creneau' => $slot->getId(),
                'date' => new \DateTimeImmutable('2026-12-28'),
            ]);
            self::assertNotNull($saved);
            self::assertSame(ControleCours::ENSEIGNE, $saved->getStatut());
            self::assertSame('08:05', $saved->getHeureDebutReelle()?->format('H:i'));

            $crawler = $client->request('GET', $url);
            $token = $crawler->filter('input[name="_token"]')->attr('value');
            $client->request('POST', $url, [
                '_token' => $token,
                'courses' => [$slot->getId() => ['statut' => ControleCours::ENSEIGNE, 'debut' => '09:00', 'fin' => '08:45']],
            ]);
            self::assertResponseRedirects();
            $em->clear();
            $unchanged = $em->getRepository(ControleCours::class)->findOneBy([
                'creneau' => $slot->getId(),
                'date' => new \DateTimeImmutable('2026-12-28'),
            ]);
            self::assertSame('08:05', $unchanged?->getHeureDebutReelle()?->format('H:i'));

            $staffUrl = '/presence/personnel?date=2026-12-28';
            $crawler = $client->request('GET', $staffUrl);
            self::assertResponseIsSuccessful();
            $staffToken = $crawler->filter('input[name="_token"]')->attr('value');
            $client->request('POST', $staffUrl, [
                '_token' => $staffToken,
                'attendance' => [
                    'agent-'.$agent->getId() => [
                        'statut' => 'present',
                        'arrivee' => '07:20',
                        'depart' => '15:05',
                    ],
                ],
            ]);
            self::assertResponseRedirects();
            $em->clear();
            $agentPresence = $em->getRepository(PresencePersonnel::class)->findOneBy([
                'agent' => $agent->getId(),
                'date' => new \DateTime('2026-12-28'),
            ]);
            self::assertNotNull($agentPresence);
            self::assertSame('07:20', $agentPresence->getHeureArrivee()?->format('H:i'));
            self::assertSame('15:05', $agentPresence->getHeureDepart()?->format('H:i'));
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
