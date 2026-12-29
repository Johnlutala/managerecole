<?php

namespace App\Tests\Controller;

use App\Entity\Ecole;
use App\Entity\FraisScolaire;
use App\Entity\Fonction;
use App\Entity\HistoriqueConfigurationFinance;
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
use App\Entity\PresencePersonnel;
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
    public function testEditingConfigurationsKeepsSchoolScopeAndSalaryHistory(): void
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
            $school = (new Ecole())->setNom('École A')->setAdresse('Adresse');
            $otherSchool = (new Ecole())->setNom('École B')->setAdresse('Adresse');
            $section = (new Section())->setNom('Secondaire')->setEcole($school);
            $schoolYear = (new AnneeScolaire())
                ->setLibelle('2026-2027')
                ->setDateDebut(new \DateTime('2026-09-01'))
                ->setDateFin(new \DateTime('2027-07-01'))
                ->setEcole($school);
            $admin = (new User())->setUsername('admin-config')->setEmail('admin-config@example.test')->setRoles(['ROLE_ADMIN']);
            $employee = (new User())->setUsername('agent-config')->setEmail('agent-config@example.test')->setEcole($school);
            $teacher = (new Professeur())
                ->setMatricule('PROF-LOOKUP')
                ->setNom('Jean')
                ->setPrenom('Enseignant')
                ->setSexe('M')
                ->setAdresse('Adresse')
                ->setDateEmbauche(new \DateTime('2026-01-01'))
                ->setEcole($school)
                ->setAnneeScolaire($schoolYear)
                ->setSection($section)
                ->setGrade('Licencié');
            $fee = (new FraisScolaire())->setEcole($school)->setCategorie('scolaire')->setLibelle('Scolarité')->setMontant('30.00')->setDevise('USD');
            $otherFee = (new FraisScolaire())->setEcole($otherSchool)->setCategorie('autre')->setLibelle('Autre école')->setMontant('20.00');
            $salary = (new RemunerationPersonnel())->setEcole($school)->setPersonnel($employee)->setLibelle('Salaire')->setMontant('10.00')->setDevise('USD');
            foreach ([$school, $otherSchool, $section, $schoolYear, $admin, $employee, $teacher, $fee, $otherFee, $salary] as $entity) {
                $em->persist($entity);
            }
            $em->flush();
            $client->loginUser($admin);
            $url = '/finance?vue=configuration&ecole='.$school->getId();
            $client->request('GET', '/finance/recherche/personnel?q=agent&ecole=toutes');
            self::assertResponseIsSuccessful();
            $agentsTrouves = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertContains('user-'.$employee->getId(), array_column($agentsTrouves, 'key'));
            $client->request('GET', '/finance/recherche/personnel?q=Jean&ecole=toutes');
            self::assertResponseIsSuccessful();
            $enseignantsTrouves = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertContains('prof-'.$teacher->getId(), array_column($enseignantsTrouves, 'key'));

            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Scolarité', $crawler->text());
            self::assertStringContainsString('Index des frais', $crawler->text());
            self::assertStringNotContainsString('Index des rémunérations', $crawler->text());
            $crawler = $client->request('GET', $url.'&modifier='.$fee->getId());
            $form = $crawler->filter('form')->reduce(static fn ($node) => $node->filter('input[name="action"][value="frais"]')->count() > 0)->form();
            $client->submit($form, ['frais' => ['scolaire' => ['libelle' => 'Frais modifié', 'montant' => '45.00']]]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $fee = $em->find(FraisScolaire::class, $fee->getId());
            $school = $em->find(Ecole::class, $school->getId());
            $admin = $em->find(User::class, $admin->getId());
            self::assertSame('Frais modifié', $fee->getLibelle());
            self::assertSame('45.00', $fee->getMontant());
            $crawler = $client->request('GET', $url.'&liste=historique');
            self::assertStringContainsString('Scolarité', $crawler->text());
            self::assertStringContainsString('Frais modifié', $crawler->text());
            self::assertStringContainsString('30.00 USD', $crawler->text());
            self::assertStringContainsString('45.00 USD', $crawler->text());
            self::assertStringContainsString('admin-config', $crawler->text());
            self::assertMatchesRegularExpression('/\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2}/', $crawler->text());

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $school = $em->find(Ecole::class, $school->getId());
            $fee = $em->find(FraisScolaire::class, $fee->getId());
            $admin = $em->find(User::class, $admin->getId());
            $financeCrawler = $client->request('GET', $url);
            $csrf = $financeCrawler->filter('#form-frais-groupe input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                '_token' => $csrf,
                'action' => 'frais',
                'ecole' => (string) $school->getId(),
                'filtre_ecole' => (string) $school->getId(),
                'vue' => 'configuration',
                'types' => ['inscription', 'scolaire', 'autre'],
                'frais' => [
                    'inscription' => ['id' => '', 'libelle' => 'Frais d’inscription', 'montant' => '50.00', 'devise' => 'USD'],
                    'scolaire' => ['id' => (string) $fee->getId(), 'libelle' => 'Frais modifié', 'montant' => '45.00', 'devise' => 'USD', 'tranches' => ''],
                    'autre' => [
                        0 => ['id' => '', 'nouveau' => '0', 'libelle' => 'Frais de tenue', 'montant' => '25.00', 'devise' => 'USD'],
                        1 => ['id' => '', 'nouveau' => '1', 'libelle' => 'Frais de transport', 'montant' => '15.00', 'devise' => 'USD'],
                    ],
                ],
            ]);
            self::assertResponseRedirects();
            $feesForSchool = $em->getRepository(FraisScolaire::class)->findBy(['ecole' => $school, 'deleted' => false]);
            self::assertCount(4, $feesForSchool);
            self::assertCount(1, array_filter($feesForSchool, static fn (FraisScolaire $item): bool => $item->getCategorie() === 'inscription'));
            self::assertCount(1, array_filter($feesForSchool, static fn (FraisScolaire $item): bool => $item->getCategorie() === 'scolaire'));
            self::assertCount(2, array_filter($feesForSchool, static fn (FraisScolaire $item): bool => $item->getCategorie() === 'autre'));
            $fraisASupprimer = current(array_filter($feesForSchool, static fn (FraisScolaire $item): bool => $item->getLibelle() === 'Frais de transport'));
            $deleteCrawler = $client->request('GET', $url);
            $deleteForm = $deleteCrawler->filter('form')->reduce(
                static fn ($node) => $node->filter('input[name="configuration_id"][value="'.$fraisASupprimer->getId().'"]')->count() > 0
            );
            $client->request('POST', '/finance', [
                '_token' => $deleteForm->filter('input[name="_token"]')->attr('value'),
                'action' => 'supprimer_frais',
                'configuration_id' => (string) $fraisASupprimer->getId(),
                'ecole' => (string) $school->getId(),
                'filtre_ecole' => (string) $school->getId(),
                'vue' => 'configuration',
            ]);
            self::assertResponseRedirects();
            self::assertTrue($em->find(FraisScolaire::class, $fraisASupprimer->getId())->isDeleted());

            $school = $em->find(Ecole::class, $school->getId());
            $fee = $em->find(FraisScolaire::class, $fee->getId());
            $admin = $em->find(User::class, $admin->getId());
            $payment = (new Paiement())->setEcole($school)->setFrais($fee)->setAgent($admin)->setMontant('10.00');
            $em->persist($payment);
            $em->flush();
            $crawler = $client->request('GET', $url.'&modifier='.$fee->getId());
            $form = $crawler->filter('form')->reduce(static fn ($node) => $node->filter('input[name="action"][value="frais"]')->count() > 0)->form();
            $client->submit($form, ['frais' => ['scolaire' => ['devise' => 'CDF']]]);
            $crawler = $client->followRedirect();
            self::assertStringContainsString('La catégorie et la devise ne peuvent pas être modifiées', $crawler->text());
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $fee = $em->find(FraisScolaire::class, $fee->getId());
            self::assertSame('USD', $fee->getDevise());
            self::assertCount(1, $em->getRepository(HistoriqueConfigurationFinance::class)->findBy(['type' => 'frais']));

            $crawler = $client->request('GET', $url.'&section=personnel&modifier='.$salary->getId());
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Index des rémunérations', $crawler->text());
            self::assertStringNotContainsString('Index des frais', $crawler->text());
            $form = $crawler->filter('form')->reduce(static fn ($node) => $node->filter('input[name="action"][value="remuneration"]')->count() > 0)->form();
            $client->submit($form, ['libelle' => 'Salaire révisé', 'montant' => '15.00']);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $employee = $em->find(User::class, $employee->getId());
            $versions = $em->getRepository(RemunerationPersonnel::class)->findBy(['personnel' => $employee], ['id' => 'ASC']);
            self::assertCount(2, $versions);
            self::assertFalse($versions[0]->isEnabled());
            self::assertTrue($versions[1]->isEnabled());
            self::assertEquals(10, (float) $versions[0]->getMontant());
            self::assertEquals(15, (float) $versions[1]->getMontant());
            $crawler = $client->request('GET', $url.'&section=personnel&liste=historique');
            self::assertStringContainsString('Salaire révisé', $crawler->text());
            self::assertStringContainsString('10.00 USD', $crawler->text());
            self::assertStringContainsString('15.00 USD', $crawler->text());
            self::assertStringNotContainsString('Frais modifié', $crawler->text());
            $crawler = $client->request('GET', $url.'&section=personnel');
            self::assertCount(1, $crawler->filter('a[aria-label^="Modifier"]'));
            $client->request('GET', $url.'&section=personnel&modifier='.$salary->getId());
            self::assertResponseStatusCodeSame(404);

            $crawler = $client->request('GET', '/finance?vue=configuration&ecole='.$otherSchool->getId().'&modifier='.$otherFee->getId());
            $form = $crawler->filter('form')->reduce(static fn ($node) => $node->filter('input[name="action"][value="frais"]')->count() > 0)->form();
            $client->submit($form, ['frais' => ['autre' => [0 => ['libelle' => 'Modification école B']]]]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $employee = $em->find(User::class, $employee->getId());
            $client->loginUser($employee);
            $crawler = $client->request('GET', '/finance?vue=configuration&liste=historique');
            self::assertStringContainsString('Frais modifié', $crawler->text());
            self::assertStringNotContainsString('Modification école B', $crawler->text());
            $client->request('GET', '/finance?vue=configuration&modifier='.$otherFee->getId());
            self::assertResponseStatusCodeSame(404);
        } finally {
            static::ensureKernelShutdown();
        }
    }

    #[RunInSeparateProcess]
    public function testFunctionSalaryPolicyUsesActualAttendanceForTheSelectedMonth(): void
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
                Fonction::class, PresencePersonnel::class, AutorisationPaie::class, HistoriqueConfigurationFinance::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $classes));
            $school = (new Ecole())->setNom('École paie')->setAdresse('Adresse');
            $admin = (new User())->setUsername('admin-paie')->setEmail('admin-paie@example.test')->setRoles(['ROLE_ADMIN']);
            $function = (new Fonction())->setNom('Directeur paie')->setRole('ROLE_DIRECTEUR_PAIE');
            $secondFunction = (new Fonction())->setNom('Caissier paie')->setRole('ROLE_CAISSIER_PAIE');
            $staff = (new Personnel())
                ->setMatricule('STAFF-PAIE')
                ->setNom('Agent')
                ->setPrenom('Test')
                ->setFonction($function)
                ->setEcole($school);
            $em->persist($school);
            $em->persist($admin);
            $em->persist($function);
            $em->persist($secondFunction);
            $em->persist($staff);

            $month = new \DateTimeImmutable('2025-01-01');
            $presentDays = 3;
            for ($day = 1; $day <= $presentDays; ++$day) {
                $em->persist(
                    (new PresencePersonnel())
                        ->setAgent($staff)
                        ->setDate((new \DateTime())->setDate((int) $month->format('Y'), (int) $month->format('m'), $day))
                        ->setStatut('present')
                );
            }
            $em->flush();
            $client->loginUser($admin);

            $url = '/finance?ecole='.$school->getId().'&vue=configuration&section=personnel';
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(2, $crawler->filter('input[name="politique"][type="radio"]'));
            self::assertSame('Salaire mensuel', $crawler->filter('#politique-libelle')->attr('value'));
            self::assertNotNull($crawler->filter('#politique-libelle')->attr('readonly'));
            $form = $crawler->filter('form')->reduce(static fn ($node) => $node->filter('input[name="action"][value="remuneration"]')->count() > 0)->form();
            $client->submit($form, [
                'cible_type' => 'fonction',
                'fonction' => (string) $function->getId(),
                'politique' => 'jour',
                'libelle' => 'Salaire mensuel',
                'montant' => '520.00',
                'devise' => 'USD',
                'unites_mensuelles' => '26',
            ]);
            self::assertResponseRedirects();

            $client->request('POST', '/finance?ecole='.$school->getId().'&vue=configuration&section=personnel', [
                '_token' => $form['_token']->getValue(),
                'action' => 'remuneration',
                'filtre_ecole' => (string) $school->getId(),
                'section' => 'personnel',
                'ecole' => (string) $school->getId(),
                'cible_type' => 'fonction',
                'fonction' => (string) $secondFunction->getId(),
                'politique' => 'heure',
                'libelle' => 'Salaire mensuel',
                'montant' => '300.00',
                'devise' => 'USD',
            ]);
            self::assertResponseRedirects();
            $groupedCrawler = $client->request('GET', $url);
            $tableRemunerations = $groupedCrawler->filter('table')->reduce(
                static fn ($table) => str_contains($table->filter('thead')->text(), 'Fonction / agent')
            );
            self::assertCount(1, $tableRemunerations);
            $rowsRemunerations = $tableRemunerations->filter('tbody tr');
            self::assertCount(2, $rowsRemunerations);
            self::assertSame('2', $rowsRemunerations->first()->filter('td')->first()->attr('rowspan'));
            self::assertCount(5, $rowsRemunerations->eq(1)->filter('td'));

            $monthValue = $month->format('Y-m');
            $client->request('GET', '/finance/recherche/personnel?q=STAFF&ecole='.$school->getId().'&mois='.$monthValue);
            self::assertResponseIsSuccessful();
            $results = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertCount(1, $results);
            self::assertStringContainsString($presentDays.' j × 20,00 USD', $results[0]['resume']['libelle']);
            self::assertEquals($presentDays * 20, $results[0]['montantAPayer']);
        } finally {
            static::ensureKernelShutdown();
        }
    }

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
                Fonction::class, AutorisationPaie::class, HistoriqueConfigurationFinance::class,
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

            $client->loginUser($em->find(User::class, $employeeId));
            $crawler = $client->request('GET', '/finance?vue=agent&ecole='.$schoolId);
            $token = $crawler->filter('#form-paiement-agent input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'paiement_agent', '_token' => $token, 'filtre_ecole' => $schoolId,
                'personnel' => ['user-'.$employeeId], 'mois_paie' => date('Y-m'), 'devise' => 'CDF', 'mode' => 'especes',
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $autorisationSalaire = $em->getRepository(AutorisationPaie::class)->findOneBy([
                'type' => AutorisationPaie::TYPE_SALAIRE,
                'mois' => date('Y-m'),
                'statut' => AutorisationPaie::STATUT_ATTENTE,
            ]);
            self::assertNotNull($autorisationSalaire);
            self::assertNull($em->getRepository(PaiementPersonnel::class)->findOneBy([]));

            $client->loginUser($em->find(User::class, $admin->getId()));
            $crawler = $client->request('GET', '/finance?vue=agent&ecole='.$schoolId);
            $token = $crawler->filter('#form-paiement-agent input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'paiement_agent', '_token' => $token, 'filtre_ecole' => $schoolId,
                'personnel' => ['user-'.$employeeId], 'mois_paie' => date('Y-m'), 'devise' => 'CDF', 'mode' => 'especes',
            ]);
            self::assertResponseRedirects();
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->getRepository(PaiementPersonnel::class)->findOneBy([]));
            self::assertSame(AutorisationPaie::STATUT_ATTENTE, $em->find(AutorisationPaie::class, $autorisationSalaire->getId())->getStatut());

            $crawler = $client->request('GET', '/finance/autorisations');
            $token = $crawler->filter('form[action$="/'.$autorisationSalaire->getId().'/decider"] input[name="_token"]')->attr('value');
            $client->request('POST', '/finance/autorisations/'.$autorisationSalaire->getId().'/decider', [
                '_token' => $token,
                'decision' => 'valider',
            ]);
            self::assertResponseRedirects();

            $client->loginUser($em->find(User::class, $employeeId));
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
            self::assertSame(date('Y-m'), $payment->getMoisPaie());
            self::assertSame('CDF', $payment->getDevise());
            self::assertEquals(225000.0, (float) $payment->getMontant());
            self::assertEquals(25000.0, (float) $payment->getTauxChange());
            self::assertTrue($em->getRepository(Depense::class)->find($advance->getId())->isRetenue());

            $crawler = $client->request('GET', '/finance?vue=agent&ecole='.$schoolId);
            $token = $crawler->filter('#form-paiement-agent input[name="_token"]')->attr('value');
            $client->request('POST', '/finance', [
                'action' => 'paiement_agent', '_token' => $token, 'filtre_ecole' => $schoolId,
                'personnel' => ['user-'.$employeeId], 'mois_paie' => date('Y-m'), 'devise' => 'CDF', 'mode' => 'especes',
            ]);
            self::assertResponseRedirects();
            self::assertCount(1, static::getContainer()->get(EntityManagerInterface::class)->getRepository(PaiementPersonnel::class)->findBy([]));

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
