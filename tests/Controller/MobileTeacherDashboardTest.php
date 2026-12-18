<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationCotation;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\ConfigurationBulletin;
use App\Entity\ConfigurationFicheCotation;
use App\Entity\Cours;
use App\Entity\CreneauHoraire;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\Evaluation;
use App\Entity\FraisScolaire;
use App\Entity\Heure;
use App\Entity\HistoriqueConfigurationFinance;
use App\Entity\Horaire;
use App\Entity\InscriptionEleve;
use App\Entity\Jour;
use App\Entity\Note;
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

final class MobileTeacherDashboardTest extends WebTestCase
{
    public function testAssignedCoursesAndScheduledSlotsAreSeparate(): void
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
                AutorisationPaie::class, AutorisationCotation::class,
                ConfigurationBulletin::class, ConfigurationFicheCotation::class,
                HistoriqueConfigurationFinance::class, Cours::class,
                Horaire::class, CreneauHoraire::class, Jour::class, Heure::class,
                Evaluation::class, Note::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));

            $school = (new Ecole())->setNom('École')->setAdresse('Adresse');
            $year = (new AnneeScolaire())->setLibelle('2026')->setDateDebut(new \DateTime('2026-01-01'))->setDateFin(new \DateTime('2026-12-31'))->setEcole($school);
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $user = (new User())->setUsername('teacher')->setEmail('teacher@example.test')->setRoles(['ROLE_PROFESSEUR']);
            $teacher = (new Professeur())->setNom('Professeur')->setPrenom('A')->setSexe('M')->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2020-01-01'))->setGrade('Professeur')
                ->setEcole($school)->setAnneeScolaire($year)->setSection($section)->setUser($user);
            $user->setProfesseur($teacher);
            $other = (new Professeur())->setNom('Autre')->setPrenom('B')->setSexe('F')->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2020-01-01'))->setGrade('Professeur')
                ->setEcole($school)->setAnneeScolaire($year)->setSection($section);
            $firstClass = (new Classe())->setNom('4e')->setEcole($school);
            $secondClass = (new Classe())->setNom('7e')->setEcole($school);
            $firstCourse = (new Cours())->setNom('Physique')->setClasse($firstClass)->setProfesseur($teacher);
            $secondCourse = (new Cours())->setNom('Mathématiques')->setClasse($secondClass)->setProfesseur($teacher);
            $unscheduled = (new Cours())->setNom('Biologie')->setClasse($secondClass)->setProfesseur($teacher);
            $deleted = (new Cours())->setNom('Supprimé')->setClasse($secondClass)->setProfesseur($teacher)->setDeleted(true);
            $otherCourse = (new Cours())->setNom('Autre')->setClasse($secondClass)->setProfesseur($other);
            $ficheConfiguration = (new ConfigurationFicheCotation())
                ->setEcole($school)
                ->setStructure('semestre');
            $bulletinConfiguration = (new ConfigurationBulletin())
                ->setNom('Semestre I')
                ->setEcole($school)
                ->setAnneeScolaire($year)
                ->setClasse($firstClass);
            $evaluation = (new Evaluation())
                ->setNom('2ème P')
                ->setType('Période')
                ->setBareme(25)
                ->setCoefficient(1)
                ->setCours($firstCourse)
                ->setConfigurationBulletin($bulletinConfiguration);
            $student = (new Eleve())
                ->setNom('Élève')
                ->setPrenom('A')
                ->setSexe('F')
                ->setDateNaissance(new \DateTime('2010-01-01'))
                ->setLieuNaissance('Ville')
                ->setAdresse('Adresse')
                ->setDateInscription(new \DateTime('2026-01-01'))
                ->setStatut(true)
                ->setEcole($school)
                ->setClasse($firstClass);
            $grade = (new Note())
                ->setCote('20')
                ->setEvaluation($evaluation)
                ->setEleve($student);
            $periodAuthorization = (new AutorisationCotation('semestre', '2ème P'))
                ->setAutorisee(true);
            $firstSchedule = (new Horaire())->setClasse($firstClass)->setEcole($school);
            $secondSchedule = (new Horaire())->setClasse($secondClass)->setEcole($school);
            $day = (new Jour())->setNom('Lundi')->setOrdre(1);
            $hours = [];
            for ($i = 1; $i <= 5; ++$i) {
                $hours[] = (new Heure())->setNom('Heure '.$i)->setOrdre($i)
                    ->setHeureDebut(new \DateTime('08:00'))->setHeureFin(new \DateTime('08:50'));
            }
            $explicit = (new CreneauHoraire())->setHoraire($firstSchedule)->setJour($day)->setHeure($hours[0])->setCours($firstCourse)->setProfesseur($teacher);
            $inferred = (new CreneauHoraire())->setHoraire($secondSchedule)->setJour($day)->setHeure($hours[0])->setCours($secondCourse);
            $replacement = (new CreneauHoraire())->setHoraire($secondSchedule)->setJour($day)->setHeure($hours[1])->setCours($secondCourse)->setProfesseur($other);
            $empty = (new CreneauHoraire())->setHoraire($secondSchedule)->setJour($day)->setHeure($hours[2]);
            $deletedSlot = (new CreneauHoraire())->setHoraire($secondSchedule)->setJour($day)->setHeure($hours[3])->setCours($deleted);
            $otherSlot = (new CreneauHoraire())->setHoraire($secondSchedule)->setJour($day)->setHeure($hours[4])->setCours($otherCourse);
            foreach ([$school, $year, $section, $user, $teacher, $other, $firstClass, $secondClass,
                $firstCourse, $secondCourse, $unscheduled, $deleted, $otherCourse, $firstSchedule,
                $ficheConfiguration, $bulletinConfiguration, $evaluation, $student, $grade, $periodAuthorization,
                $secondSchedule, $day, ...$hours, $explicit, $inferred, $replacement, $empty, $deletedSlot, $otherSlot] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $em->clear();

            $user = $em->getRepository(User::class)->findOneBy(['username' => 'teacher']);
            $jwt = static::getContainer()->get(JwtTokenService::class);
            $client->request('GET', '/api/rest/v1/mobile/professeur/tableau-de-bord', server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($user),
            ]);
            self::assertResponseIsSuccessful();
            $data = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
            self::assertSame(['Physique', 'Biologie', 'Mathématiques'], array_column($data['coursAttribues'], 'nom'));
            self::assertSame(['4e', '7e', '7e'], array_column(array_column($data['coursAttribues'], 'classe'), 'nom'));
            self::assertSame(['Physique', 'Mathématiques'], array_column($data['chargeHoraire'], 'cours'));
            self::assertSame(['4e', '7e'], array_column($data['chargeHoraire'], 'classe'));
            self::assertSame($teacher->getId(), $data['chargeHoraire'][1]['professeur']['id']);
            self::assertNull($em->find(CreneauHoraire::class, $inferred->getId())->getProfesseur());

            $client->request('GET', '/api/rest/v1/mobile/professeur/cotations', server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($user),
            ]);
            self::assertResponseIsSuccessful();
            $grades = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
            self::assertSame(['Physique', 'Biologie', 'Mathématiques'], array_column($grades['cours'], 'nom'));
            self::assertSame(true, $grades['cotations'][0]['evaluation']['autorisee']);
            self::assertSame(25, $grades['cotations'][0]['evaluation']['bareme']);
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
