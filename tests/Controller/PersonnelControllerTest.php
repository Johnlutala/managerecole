<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\Fonction;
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
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PersonnelControllerTest extends WebTestCase
{
    #[RunInSeparateProcess]
    public function testIndexRecognizesTeachersAndShowsLinkedPersonnelProfileOnce(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('L’extension pdo_sqlite est nécessaire.');
        }
        putenv('DATABASE_URL=sqlite:///:memory:');
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///:memory:';

        try {
            Deprecation::ignoreDeprecations('https://github.com/doctrine/orm/pull/11357');
            $client = static::createClient();
            $client->disableReboot();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $classes = [
                Ecole::class, User::class, FraisScolaire::class, InscriptionEleve::class,
                Paiement::class, TauxChange::class, Depense::class, PaiementPersonnel::class,
                RemunerationPersonnel::class, Eleve::class, Parents::class, Personnel::class,
                Professeur::class, Classe::class, Option::class, Section::class, AnneeScolaire::class,
                Fonction::class, AutorisationPaie::class, HistoriqueConfigurationFinance::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $classes));

            $school = (new Ecole())->setNom('École personnel')->setAdresse('Adresse');
            $year = (new AnneeScolaire())
                ->setLibelle('2026-2027')
                ->setDateDebut(new \DateTime('2026-09-01'))
                ->setDateFin(new \DateTime('2027-07-01'))
                ->setEcole($school);
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $function = (new Fonction())->setNom('Caissier')->setRole('ROLE_CAISSIER');
            $admin = (new User())->setUsername('admin-personnel')->setEmail('admin-personnel@example.test')->setRoles(['ROLE_ADMIN']);
            $linkedUser = (new User())
                ->setUsername('enseignant-lie')
                ->setEmail('enseignant-lie@example.test')
                ->setEcole($school);
            $staff = (new Personnel())
                ->setMatricule('PERS-LIE')
                ->setNom('Jean')
                ->setPrenom('Enseignant')
                ->setFonction($function)
                ->setEcole($school)
                ->setUser($linkedUser);
            $linkedTeacher = (new Professeur())
                ->setMatricule('PROF-LIE')
                ->setNom('Jean')
                ->setPrenom('Enseignant')
                ->setSexe('M')
                ->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2026-01-01'))
                ->setEcole($school)
                ->setAnneeScolaire($year)
                ->setSection($section)
                ->setGrade('Licencié')
                ->setUser($linkedUser);
            $unlinkedTeacher = (new Professeur())
                ->setMatricule('PROF-SEUL')
                ->setNom('Marie')
                ->setPrenom('Professeure')
                ->setSexe('F')
                ->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2026-01-01'))
                ->setEcole($school)
                ->setAnneeScolaire($year)
                ->setSection($section)
                ->setGrade('Licenciée');
            foreach ([$school, $year, $section, $function, $admin, $linkedUser, $staff, $linkedTeacher, $unlinkedTeacher] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $adminId = $admin->getId();
            $staffId = $staff->getId();
            $em->clear();
            $client->loginUser($em->find(User::class, $adminId));

            $crawler = $client->request('GET', '/personnel');
            self::assertResponseIsSuccessful();
            $rows = $crawler->filter('#personnel-table tbody tr');
            self::assertCount(2, $rows);
            $rowText = implode(' | ', $rows->each(static fn ($row): string => trim($row->text())));
            self::assertStringContainsString('PROF-LIE', $rowText);
            self::assertStringContainsString('PROF-SEUL', $rowText);
            self::assertCount(1, $rows->filter('a.badge-soft-info[href*="/professeur/"]'));

            $crawler = $client->request('GET', '/personnel/'.$staffId);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Profil enseignant lié', $crawler->text());
            self::assertStringContainsString('PROF-LIE', $crawler->text());

            $crawler = $client->request('GET', '/personnel?fonction=enseignant');
            self::assertResponseIsSuccessful();
            $rows = $crawler->filter('#personnel-table tbody tr');
            self::assertCount(2, $rows);
            self::assertStringNotContainsString(
                'PERS-LIE',
                implode(' | ', $rows->each(static fn ($row): string => trim($row->text())))
            );
        } finally {
            static::ensureKernelShutdown();
        }
    }
}
