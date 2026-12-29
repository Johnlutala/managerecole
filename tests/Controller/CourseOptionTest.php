<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\ConfigurationBulletin;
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
use App\Entity\ModeleBulletin;
use App\Entity\Note;
use App\Entity\Option;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Parents;
use App\Entity\Personnel;
use App\Entity\Presence;
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Entity\Section;
use App\Entity\TauxChange;
use App\Entity\User;
use App\Service\JwtTokenService;
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CourseOptionTest extends WebTestCase
{
    public function testOptionsCanBeChangedSafelyAndCommonLessonsReachAllOptions(): void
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
                AutorisationPaie::class, HistoriqueConfigurationFinance::class, Cours::class,
                Horaire::class, CreneauHoraire::class, Jour::class, Heure::class,
                ModeleBulletin::class, ConfigurationBulletin::class, Evaluation::class, Note::class, Presence::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));
            $school = (new Ecole())->setNom('École')->setAdresse('Adresse');
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $year = (new AnneeScolaire())->setLibelle('2026')->setDateDebut(new \DateTime('2026-01-01'))->setDateFin(new \DateTime('2026-12-31'))->setEcole($school);
            $teacher = (new Professeur())->setNom('Professeur')->setPrenom('A')->setSexe('F')->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2020-01-01'))->setGrade('Professeur')->setEcole($school)->setSection($section)->setAnneeScolaire($year);
            $class = (new Classe())->setNom('3e Humanité')->setEcole($school)->setSection($section);
            $otherClass = (new Classe())->setNom('4e Humanité')->setEcole($school)->setSection($section);
            $science = (new Option())->setNom('Sciences')->setClasse($class);
            $letters = (new Option())->setNom('Lettres')->setClasse($class);
            $foreign = (new Option())->setNom('Autre classe')->setClasse($otherClass);
            $common = (new Cours())->setNom('Français')->setClasse($class);
            $specific = (new Cours())->setNom('Physique')->setClasse($class)->setOption($science);
            $lettersCourse = (new Cours())->setNom('Latin')->setClasse($class)->setOption($letters);
            $editable = (new Cours())->setNom('Biologie')->setClasse($class);
            $evaluated = (new Cours())->setNom('Histoire')->setClasse($class);
            $config = (new ConfigurationBulletin())->setNom('Bulletin')->setEcole($school)->setClasse($class);
            $evaluation = (new Evaluation())->setNom('P1')->setType('Devoir')->setBareme(20)->setCoefficient(1)->setCours($evaluated)->setConfigurationBulletin($config);
            $generalSchedule = (new Horaire())->setEcole($school)->setClasse($class);
            $scienceSchedule = (new Horaire())->setEcole($school)->setClasse($class)->setOption($science);
            $lettersSchedule = (new Horaire())->setEcole($school)->setClasse($class)->setOption($letters);
            $day = (new Jour())->setNom('Lundi')->setOrdre(1);
            $first = (new Heure())->setNom('1')->setOrdre(1)->setHeureDebut(new \DateTime('08:00'))->setHeureFin(new \DateTime('08:50'));
            $second = (new Heure())->setNom('2')->setOrdre(2)->setHeureDebut(new \DateTime('08:50'))->setHeureFin(new \DateTime('09:40'));
            $commonSlot = (new CreneauHoraire())->setHoraire($generalSchedule)->setJour($day)->setHeure($first)->setCours($common);
            $blankSlot = (new CreneauHoraire())->setHoraire($scienceSchedule)->setJour($day)->setHeure($first);
            $scienceSlot = (new CreneauHoraire())->setHoraire($scienceSchedule)->setJour($day)->setHeure($second)->setCours($specific);
            $lettersSlot = (new CreneauHoraire())->setHoraire($lettersSchedule)->setJour($day)->setHeure($second)->setCours($lettersCourse);
            $admin = (new User())->setUsername('admin')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);
            $studentUser = (new User())->setUsername('student')->setEmail('student@example.test')->setRoles(['ROLE_ELEVE']);
            $student = (new Eleve())->setNom('Élève')->setPrenom('A')->setSexe('F')->setAdresse('Adresse')
                ->setLieuNaissance('Lieu')->setDateNaissance(new \DateTime('2010-01-01'))->setDateInscription(new \DateTime('2026-01-01'))
                ->setStatut(true)->setEcole($school)->setClasse($class)->setOption($science);
            $studentUser->setEleve($student);
            foreach ([$school, $section, $year, $teacher, $class, $otherClass, $science, $letters, $foreign, $common, $specific,
                $lettersCourse, $editable, $evaluated, $config, $evaluation, $generalSchedule, $scienceSchedule,
                $lettersSchedule, $day, $first, $second, $commonSlot, $blankSlot, $scienceSlot, $lettersSlot,
                $admin, $student, $studentUser] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $client->loginUser($admin);

            $crawler = $client->request('GET', '/cours/classe/'.$class->getId());
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Commun à toutes les options', $client->getResponse()->getContent());
            $token = $crawler->filter('form[data-assignment-mode="individual"] input[name="_token"]')->first()->attr('value');
            $path = '/cours/classe/'.$class->getId().'/attributions';
            $client->request('POST', $path, ['_token' => $token, 'cours' => $editable->getId(), 'option' => $science->getId(), 'professeur' => '']);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame($science->getId(), $em->find(Cours::class, $editable->getId())->getOption()->getId());
            $client->request('POST', $path, ['_token' => $token, 'cours' => $editable->getId(), 'option' => '', 'professeur' => '']);
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->find(Cours::class, $editable->getId())->getOption());

            foreach ([[$common, $science], [$evaluated, $science], [$editable, $foreign]] as [$course, $option]) {
                $client->request('POST', $path, ['_token' => $token, 'cours' => $course->getId(), 'option' => $option->getId(), 'professeur' => '']);
                self::assertResponseRedirects();
                $em = static::getContainer()->get(EntityManagerInterface::class);
                self::assertNull($em->find(Cours::class, $course->getId())->getOption());
            }

            $assignments = [];
            $options = [];
            foreach ([$common, $specific, $lettersCourse, $editable, $evaluated] as $course) {
                $assignments[$course->getId()] = '';
                $options[$course->getId()] = (string) ($course->getOption()?->getId() ?? '');
            }
            $options[$editable->getId()] = (string) $letters->getId();
            $client->request('POST', $path, ['_token' => $token, 'assignments' => $assignments, 'options' => $options]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame($letters->getId(), $em->find(Cours::class, $editable->getId())->getOption()->getId());
            $options[$editable->getId()] = '';
            $options[$common->getId()] = (string) $science->getId();
            $client->request('POST', $path, ['_token' => $token, 'assignments' => $assignments, 'options' => $options]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame($letters->getId(), $em->find(Cours::class, $editable->getId())->getOption()->getId());
            self::assertNull($em->find(Cours::class, $common->getId())->getOption());

            $crawler = $client->request('GET', '/cours/new');
            self::assertResponseIsSuccessful();
            $formToken = $crawler->filter('input[name="cours[_token]"]')->attr('value');
            $newCourse = [
                'ecole' => $school->getId(), 'section' => $section->getId(), 'classe' => $class->getId(),
                'option' => '', 'nom' => 'Musique', 'domaine' => '', '_token' => $formToken,
            ];
            $client->request('POST', '/cours/new', ['cours' => $newCourse]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->getRepository(Cours::class)->findOneBy(['nom' => 'Musique'])->getOption());
            $newCourse['nom'] = 'Chimie';
            $newCourse['option'] = $science->getId();
            $client->request('POST', '/cours/new', ['cours' => $newCourse]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame($science->getId(), $em->getRepository(Cours::class)->findOneBy(['nom' => 'Chimie'])->getOption()->getId());
            $newCourse['option'] = $foreign->getId();
            $newCourse['nom'] = 'Cours invalide';
            $client->request('POST', '/cours/new', ['cours' => $newCourse]);
            self::assertResponseStatusCodeSame(422);
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->getRepository(Cours::class)->findOneBy(['nom' => 'Cours invalide']));

            $crawler = $client->request('GET', '/cours?ecole='.$school->getId().'&section='.$section->getId().'&classe='.$class->getId().'&add=1');
            self::assertResponseIsSuccessful();
            $courseRows = $crawler->filter('.cours-table-row');
            self::assertGreaterThan(0, $courseRows->count());
            $displayedCourses = [];
            foreach ($courseRows as $row) {
                $cells = (new Crawler($row))->filter('td');
                $displayedCourses[trim($cells->eq(0)->text())] = trim($cells->eq(1)->text());
            }
            self::assertSame('-', $displayedCourses['Français']);
            self::assertSame('Sciences', $displayedCourses['Physique']);
            $assignmentToken = $crawler->filter('#course-assignment-form input[name="_token"]')->attr('value');
            $newCourse['nom'] = 'Dessin';
            $newCourse['option'] = '';
            $newCourse['_token'] = $crawler->filter('input[name="cours[_token]"]')->attr('value');
            $client->request('POST', '/cours', ['cours' => $newCourse]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->getRepository(Cours::class)->findOneBy(['nom' => 'Dessin'])->getOption());

            $client->request('POST', '/cours/assigner', [
                '_token' => $assignmentToken, 'ecole' => $school->getId(), 'section' => $section->getId(),
                'classe' => $class->getId(), 'option' => $science->getId(),
                'cours' => $common->getId(), 'professeur' => $teacher->getId(),
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame($teacher->getId(), $em->find(Cours::class, $common->getId())->getProfesseur()->getId());
            self::assertSame($teacher->getId(), $em->find(CreneauHoraire::class, $commonSlot->getId())->getProfesseur()->getId());

            $studentUser = $em->find(User::class, $studentUser->getId());
            $jwt = static::getContainer()->get(JwtTokenService::class);
            $auth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($studentUser)];
            $client->request('GET', '/api/rest/v1/mobile/eleve/emploi-du-temps', server: $auth);
            self::assertResponseIsSuccessful();
            $slots = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['creneaux'];
            self::assertSame(['Français', 'Physique'], array_column($slots, 'cours'));
            $client->request('GET', '/api/rest/v1/mobile/eleve/profil', server: $auth);
            self::assertResponseIsSuccessful();
            $slots = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['emploiDuTemps'];
            self::assertSame(['Français', 'Physique'], array_column($slots, 'cours'));

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $student = $em->find(Eleve::class, $student->getId());
            $student->setOption($em->find(Option::class, $letters->getId()));
            $em->flush();
            $client->request('GET', '/api/rest/v1/mobile/eleve/emploi-du-temps', server: $auth);
            self::assertResponseIsSuccessful();
            self::assertSame(['Français', 'Latin'], array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['creneaux'], 'cours'));

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $student = $em->find(Eleve::class, $student->getId());
            $student->setOption(null);
            $em->flush();
            $client->request('GET', '/api/rest/v1/mobile/eleve/emploi-du-temps', server: $auth);
            self::assertResponseIsSuccessful();
            self::assertSame(['Français'], array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['creneaux'], 'cours'));
        } finally {
            static::ensureKernelShutdown();
            $previousUrl === false ? putenv('DATABASE_URL') : putenv('DATABASE_URL='.$previousUrl);
            if ($previousEnv === null) unset($_ENV['DATABASE_URL']); else $_ENV['DATABASE_URL'] = $previousEnv;
            if ($previousServer === null) unset($_SERVER['DATABASE_URL']); else $_SERVER['DATABASE_URL'] = $previousServer;
        }
    }
}
