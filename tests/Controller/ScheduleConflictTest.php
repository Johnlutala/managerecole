<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\Cours;
use App\Entity\CreneauHoraire;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\FraisScolaire;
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
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Entity\Section;
use App\Entity\TauxChange;
use App\Entity\User;
use App\Service\ScheduleConflictChecker;
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ScheduleConflictTest extends WebTestCase
{
    public function testScheduleRejectsConflictsButAssignmentWarnsAndUpdatesSlots(): void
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
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));
            $school = (new Ecole())->setNom('École')->setAdresse('Adresse');
            $year = (new AnneeScolaire())->setLibelle('2026')->setDateDebut(new \DateTime('2026-01-01'))->setDateFin(new \DateTime('2026-12-31'))->setEcole($school);
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $user = (new User())->setUsername('admin')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);
            $john = (new Professeur())->setNom('John')->setPrenom('K')->setSexe('M')->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2020-01-01'))->setGrade('Professeur')->setEcole($school)->setSection($section)->setAnneeScolaire($year);
            $other = (new Professeur())->setNom('Autre')->setPrenom('B')->setSexe('F')->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2020-01-01'))->setGrade('Professeur')->setEcole($school)->setSection($section)->setAnneeScolaire($year);
            $classA = (new Classe())->setNom('2e Humanité')->setEcole($school)->setSection($section);
            $classB = (new Classe())->setNom('3e Humanité')->setEcole($school)->setSection($section);
            $optionA = (new Option())->setNom('Scientifique')->setClasse($classB);
            $optionB = (new Option())->setNom('Littéraire')->setClasse($classB);
            $courseA = (new Cours())->setNom('Physique')->setClasse($classA)->setProfesseur($john);
            $courseB = (new Cours())->setNom('Maths')->setClasse($classB)->setOption($optionA)->setProfesseur($john);
            $courseOther = (new Cours())->setNom('Français')->setClasse($classB)->setOption($optionB)->setProfesseur($other);
            $courseGeneral = (new Cours())->setNom('Sport')->setClasse($classB)->setProfesseur($other);
            $scheduleA = (new Horaire())->setClasse($classA)->setEcole($school);
            $scheduleB = (new Horaire())->setClasse($classB)->setEcole($school)->setOption($optionB);
            $day = (new Jour())->setNom('Lundi')->setOrdre(1);
            $first = (new Heure())->setNom('Première')->setOrdre(1)->setHeureDebut(new \DateTime('08:00'))->setHeureFin(new \DateTime('08:50'));
            $overlap = (new Heure())->setNom('Chevauchement')->setOrdre(2)->setHeureDebut(new \DateTime('08:30'))->setHeureFin(new \DateTime('09:00'));
            $next = (new Heure())->setNom('Suivante')->setOrdre(3)->setHeureDebut(new \DateTime('08:50'))->setHeureFin(new \DateTime('09:30'));
            $slotA = (new CreneauHoraire())->setHoraire($scheduleA)->setJour($day)->setHeure($first)->setCours($courseA)->setProfesseur($john);
            $slotB = (new CreneauHoraire())->setHoraire($scheduleB)->setJour($day)->setHeure($first)->setCours($courseOther)->setProfesseur($other);
            foreach ([$school, $year, $section, $user, $john, $other, $classA, $classB, $optionA, $optionB,
                $courseA, $courseB, $courseOther, $courseGeneral, $scheduleA, $scheduleB,
                $day, $first, $overlap, $next, $slotA, $slotB] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $client->loginUser($user);

            $checker = static::getContainer()->get(ScheduleConflictChecker::class);
            $target = (new Horaire())->setClasse($classB)->setEcole($school)->setOption($optionA);
            $candidate = (new CreneauHoraire())->setHoraire($target)->setJour($day)->setHeure($overlap)->setCours($courseB)->setProfesseur($john);
            self::assertStringContainsString('2e Humanité', $checker->scheduleConflict($target, [$candidate]));

            $candidate->setProfesseur(null)->setCours(null);
            self::assertNull($checker->scheduleConflict($target, [$candidate]));
            $general = (new Horaire())->setClasse($classB)->setEcole($school);
            $candidate->setHoraire($general);
            self::assertStringContainsString('Littéraire', $checker->scheduleConflict($general, [$candidate]));
            $candidate->setHoraire($target)->setCours($courseB)->setProfesseur($john)->setHeure($next);
            self::assertNull($checker->scheduleConflict($target, [$candidate]));

            $payload = [
                'horaire_ecole' => (string) $school->getId(),
                'horaire_section' => (string) $section->getId(),
                'horaire_classe' => (string) $classB->getId(),
                'horaire_option' => (string) $optionA->getId(),
                'planning' => [$overlap->getId() => [$day->getId() => (string) $courseB->getId()]],
            ];
            $client->request('POST', '/horaire/verifier', $payload);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('2e Humanité', json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['message']);
            $client->request('POST', '/horaire', $payload);
            self::assertResponseRedirects();
            self::assertNull($em->getRepository(Horaire::class)->findForSelection($classB, $school, $optionA));

            $payload['planning'] = [$next->getId() => [$day->getId() => (string) $courseB->getId()]];
            $client->request('POST', '/horaire', $payload);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $saved = $em->getRepository(Horaire::class)->findForSelection(
                $em->find(Classe::class, $classB->getId()),
                $em->find(Ecole::class, $school->getId()),
                $em->find(Option::class, $optionA->getId())
            );
            self::assertNotNull($saved);
            self::assertCount(1, array_filter($em->getRepository(CreneauHoraire::class)->findForHoraire($saved), static fn(CreneauHoraire $slot): bool => $slot->getCours() !== null));

            $client->request('POST', '/cours/verifier-attributions', ['assignments' => [$courseOther->getId() => (string) $john->getId()]]);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('2e Humanité', json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['message']);
            $crawler = $client->request('GET', '/cours/classe/'.$classB->getId());
            self::assertResponseIsSuccessful();
            $token = $crawler->filter('form[data-assignment-mode="individual"] input[name="_token"]')->first()->attr('value');
            $client->request('POST', '/cours/classe/'.$classB->getId().'/attributions', [
                '_token' => $token, 'cours' => $courseOther->getId(), 'professeur' => $john->getId(),
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $courseOther = $em->find(Cours::class, $courseOther->getId());
            $slotB = $em->find(CreneauHoraire::class, $slotB->getId());
            self::assertSame($john->getId(), $courseOther->getProfesseur()->getId());
            self::assertSame($john->getId(), $slotB->getProfesseur()->getId());

            $client->request('POST', '/cours/classe/'.$classB->getId().'/attributions', [
                '_token' => $token,
                'assignments' => [
                    $courseB->getId() => $other->getId(),
                    $courseOther->getId() => $john->getId(),
                    $courseGeneral->getId() => $other->getId(),
                ],
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $courseB = $em->find(Cours::class, $courseB->getId());
            $scheduledCourseB = $em->getRepository(CreneauHoraire::class)->findOneBy(['cours' => $courseB]);
            self::assertSame($other->getId(), $courseB->getProfesseur()->getId());
            self::assertSame($other->getId(), $scheduledCourseB->getProfesseur()->getId());

            $client->request('POST', '/cours/classe/'.$classB->getId().'/attributions', [
                '_token' => $token, 'cours' => $courseB->getId(), 'action' => 'remove',
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->find(Cours::class, $courseB->getId())->getProfesseur());
            self::assertNull($em->find(CreneauHoraire::class, $scheduledCourseB->getId())->getProfesseur());
        } finally {
            static::ensureKernelShutdown();
            $previousUrl === false ? putenv('DATABASE_URL') : putenv('DATABASE_URL='.$previousUrl);
            if ($previousEnv === null) unset($_ENV['DATABASE_URL']); else $_ENV['DATABASE_URL'] = $previousEnv;
            if ($previousServer === null) unset($_SERVER['DATABASE_URL']); else $_SERVER['DATABASE_URL'] = $previousServer;
        }
    }
}
