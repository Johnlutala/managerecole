<?php

namespace App\Tests\Controller;

use App\Entity\AnneeScolaire;
use App\Entity\AutorisationPaie;
use App\Entity\Classe;
use App\Entity\Cours;
use App\Entity\Depense;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\FraisScolaire;
use App\Entity\HistoriqueConfigurationFinance;
use App\Entity\InscriptionEleve;
use App\Entity\MessageEcole;
use App\Entity\MessageParent;
use App\Entity\MessageProfesseur;
use App\Entity\MobilePresence;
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

final class MessagingTest extends WebTestCase
{
    public function testSchoolIsolationRepliesAndUnreadCounts(): void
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
                MessageEcole::class, MessageParent::class, MessageProfesseur::class, MobilePresence::class,
            ];
            (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $entities));
            $schoolA = (new Ecole())->setNom('École A')->setAdresse('A');
            $schoolB = (new Ecole())->setNom('École B')->setAdresse('B');
            $teacher = (new User())->setUsername('teacher')->setEmail('teacher@example.test')->setFirstname('Alice')->setRoles(['ROLE_PROFESSEUR'])->setEcole($schoolA);
            $other = (new User())->setUsername('other')->setEmail('other@example.test')->setFirstname('Bob')->setRoles(['ROLE_AGENT'])->setEcole($schoolB);
            $manager = (new User())->setUsername('manager')->setEmail('manager@example.test')->setRoles(['ROLE_PREFET'])->setEcole($schoolA);
            $outsider = (new User())->setUsername('outsider')->setEmail('outsider@example.test')->setRoles(['ROLE_CAISSIER'])->setEcole($schoolB);
            $admin = (new User())->setUsername('admin')->setEmail('admin@example.test')->setRoles(['ROLE_ADMIN']);
            foreach ([$schoolA, $schoolB, $teacher, $other, $manager, $outsider, $admin] as $entity) $em->persist($entity);
            $em->flush();
            $jwt = static::getContainer()->get(JwtTokenService::class);
            $teacherAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($teacher), 'CONTENT_TYPE' => 'application/json'];
            $otherAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($other), 'CONTENT_TYPE' => 'application/json'];
            $path = '/api/rest/v1/mobile/messagerie/ecoles/'.$schoolA->getId();
            $client->request('POST', $path, server: $otherAuth, content: '{"contenu":"interdit"}');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', $path, server: $teacherAuth, content: '{"contenu":"Bonjour direction"}');
            self::assertResponseIsSuccessful();
            $client->request('POST', '/api/rest/v1/mobile/messagerie/ecoles/'.$schoolB->getId(), server: $otherAuth, content: '{"contenu":"Message école B"}');
            self::assertResponseIsSuccessful();

            $client->loginUser($manager);
            $client->request('GET', '/messagerie/notifications');
            self::assertSame(1, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['nonLus']);
            $client->request('GET', '/messagerie');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Bonjour direction', $client->getResponse()->getContent());
            self::assertStringNotContainsString('Message école B', $client->getResponse()->getContent());
            $conversation = '/messagerie?type=user&personne='.$teacher->getId().'&ecole='.$schoolA->getId();
            $crawler = $client->request('GET', $conversation);
            self::assertResponseIsSuccessful();
            $csrf = $crawler->filter('input[name="_token"]')->attr('value');
            $client->request('POST', $conversation, ['_token' => $csrf, 'contenu' => 'Bonjour Alice']);
            self::assertResponseRedirects();
            $client->request('GET', '/messagerie/notifications');
            self::assertSame(0, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['nonLus']);

            $client->request('GET', '/api/rest/v1/mobile/messagerie/non-lus', server: $teacherAuth);
            self::assertSame(1, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['nonLus']);
            $client->request('GET', $path, server: $teacherAuth);
            $history = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'];
            self::assertSame(['Bonjour direction', 'Bonjour Alice'], array_column($history, 'contenu'));
            $client->request('GET', '/api/rest/v1/mobile/messagerie/non-lus', server: $teacherAuth);
            self::assertSame(0, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['nonLus']);

            $client->loginUser($outsider);
            $client->request('GET', $conversation);
            self::assertResponseStatusCodeSame(404);
            $client->loginUser($other);
            $client->request('GET', $conversation);
            self::assertResponseStatusCodeSame(404);
            $client->loginUser($admin);
            $client->request('GET', $conversation);
            self::assertResponseIsSuccessful();

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $schoolA = $em->find(Ecole::class, $schoolA->getId());
            $schoolB = $em->find(Ecole::class, $schoolB->getId());
            $parentUser = (new User())->setUsername('parent')->setEmail('parent@example.test')->setRoles(['ROLE_PARENT']);
            $parent = (new Parents())->setNom('Parent')->setPrenom('Anne')->setTelephone('123456')->setAdresse('A')->setType('Mère')->setUser($parentUser);
            $parentUser->setParent($parent);
            $childA = (new Eleve())->setMatricule('MSG-A')->setNom('Enfant')->setPrenom('A')->setSexe('F')
                ->setDateNaissance(new \DateTime('2015-01-01'))->setLieuNaissance('A')->setAdresse('A')
                ->setDateInscription(new \DateTime())->setStatut(true)->setEcole($schoolA);
            $childB = (new Eleve())->setMatricule('MSG-B')->setNom('Enfant')->setPrenom('B')->setSexe('M')
                ->setDateNaissance(new \DateTime('2016-01-01'))->setLieuNaissance('B')->setAdresse('B')
                ->setDateInscription(new \DateTime())->setStatut(true)->setEcole($schoolB);
            $parent->addEleve($childA)->addEleve($childB);
            foreach ([$parentUser, $parent, $childA, $childB] as $entity) $em->persist($entity);
            $em->flush();
            $parentAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($parentUser), 'CONTENT_TYPE' => 'application/json'];
            $client->request('GET', '/api/rest/v1/mobile/parent/messages', server: $parentAuth);
            self::assertCount(2, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['ecoles']);
            $parentPath = '/api/rest/v1/mobile/parent/messages/'.$schoolA->getId();
            $client->request('POST', $parentPath, server: $parentAuth, content: '{"contenu":"Ancien canal parent"}');
            self::assertResponseIsSuccessful();
            $client->loginUser($manager);
            $client->request('GET', '/messagerie/notifications');
            self::assertSame(1, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['nonLus']);
            $parentConversation = '/messagerie?type=parent&personne='.$parent->getId().'&ecole='.$schoolA->getId();
            $crawler = $client->request('GET', $parentConversation);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Ancien canal parent', $client->getResponse()->getContent());
            $client->request('POST', $parentConversation, ['_token' => $crawler->filter('input[name="_token"]')->attr('value'), 'contenu' => 'Réponse direction']);
            self::assertResponseRedirects();
            $client->request('GET', $parentPath, server: $parentAuth);
            $parentHistory = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'];
            self::assertSame(['Ancien canal parent', 'Réponse direction'], array_column($parentHistory, 'contenu'));
            $client->loginUser($outsider);
            $client->request('GET', $parentConversation);
            self::assertResponseStatusCodeSame(404);
            $managerAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($manager), 'CONTENT_TYPE' => 'application/json'];
            $outsiderAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($outsider), 'CONTENT_TYPE' => 'application/json'];
            $apiConversation = '/api/rest/v1/mobile/messagerie/conversations/parent/'.$parent->getId().'/'.$schoolA->getId();
            $client->request('GET', '/api/rest/v1/mobile/messagerie/conversations', server: $managerAuth);
            self::assertResponseIsSuccessful();
            $inboxItems = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['conversations'];
            self::assertContains('Réponse direction', array_column($inboxItems, 'dernierMessage'));
            self::assertNotContains('Message école B', array_column($inboxItems, 'dernierMessage'));
            $client->request('GET', $apiConversation, server: $outsiderAuth);
            self::assertResponseStatusCodeSame(404);
            $client->request('POST', $apiConversation, server: $managerAuth, content: '{"contenu":"Réponse mobile"}');
            self::assertResponseIsSuccessful();
            $client->request('GET', $parentPath, server: $parentAuth);
            $parentHistory = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'];
            self::assertSame('Réponse mobile', end($parentHistory)['contenu']);

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $schoolA = $em->find(Ecole::class, $schoolA->getId());
            $teacher = $em->find(User::class, $teacher->getId());
            $admin = $em->find(User::class, $admin->getId());
            $year = (new AnneeScolaire())->setLibelle('2026')->setDateDebut(new \DateTime('2026-01-01'))->setDateFin(new \DateTime('2026-12-31'))->setEcole($schoolA);
            $section = (new Section())->setNom('Test')->setEcole($schoolA);
            $professor = (new Professeur())->setNom('Test')->setPrenom('Alice')->setSexe('F')->setAdresse('A')
                ->setDateEmbauche(new \DateTime('2020-01-01'))->setGrade('Professeur')
                ->setEcole($schoolA)->setAnneeScolaire($year)->setSection($section)->setUser($teacher);
            $teacher->setProfesseur($professor);
            $oldMessage = (new MessageProfesseur())->setProfesseur($professor)->setExpediteur($admin)
                ->setExpediteurNom('Administration')->setExpediteurEmail('admin@example.test')
                ->setSujet('Ancien sujet')->setContenu('Ancien message professeur');
            foreach ([$year, $section, $professor, $oldMessage] as $entity) $em->persist($entity);
            $em->flush();
            $client->request('GET', '/api/rest/v1/mobile/messagerie/conversations', server: $teacherAuth);
            $inbox = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
            self::assertSame(1, $inbox['nonLus']);
            $client->loginUser($manager);
            $client->request('GET', $conversation);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Ancien message professeur', $client->getResponse()->getContent());
            $client->request('GET', $path, server: $teacherAuth);
            $history = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'];
            self::assertContains("Ancien sujet\nAncien message professeur", array_column($history, 'contenu'));
            $client->request('GET', '/api/rest/v1/mobile/messagerie/conversations', server: $teacherAuth);
            $inbox = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
            self::assertSame(0, $inbox['nonLus']);

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $oldMessage = $em->find(MessageProfesseur::class, $oldMessage->getId());
            self::assertNotNull($oldMessage->getLuLe());
            $oldMessage->setLuLe(null);
            $em->flush();
            $userConversation = '/api/rest/v1/mobile/messagerie/conversations/user/'.$teacher->getId().'/'.$schoolA->getId();
            $client->request('GET', $userConversation, server: $outsiderAuth);
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', $userConversation, server: $managerAuth);
            self::assertResponseIsSuccessful();
            $history = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'];
            self::assertContains("Ancien sujet\nAncien message professeur", array_column($history, 'contenu'));
            $client->request('GET', '/api/rest/v1/mobile/messagerie/conversations', server: $teacherAuth);
            self::assertSame(1, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['nonLus']);
            $client->request('GET', $userConversation, server: $teacherAuth);
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/rest/v1/mobile/messagerie/conversations', server: $teacherAuth);
            self::assertSame(0, json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['nonLus']);

            $presencePath = '/api/rest/v1/mobile/messagerie/presence';
            $client->request('POST', $presencePath);
            self::assertResponseStatusCodeSame(401);
            $client->request('GET', $presencePath, server: $teacherAuth);
            self::assertResponseStatusCodeSame(405);
            $client->request('GET', $userConversation, server: $managerAuth);
            self::assertNull(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);
            $client->request('POST', $presencePath, server: $teacherAuth);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
            $client->request('POST', $presencePath, server: $teacherAuth);
            self::assertResponseIsSuccessful();
            $client->request('GET', $userConversation, server: $managerAuth);
            self::assertTrue(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);
            $client->request('GET', $userConversation, server: $outsiderAuth);
            self::assertResponseStatusCodeSame(404);
            $client->request('POST', $presencePath, server: $managerAuth);
            self::assertResponseIsSuccessful();
            $client->request('GET', $userConversation, server: $teacherAuth);
            self::assertNull(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);
            $em->getConnection()->update('mobile_presence', ['last_seen_at' => '2000-01-01 00:00:00'], ['user_id' => $teacher->getId()]);
            $client->request('GET', $userConversation, server: $managerAuth);
            self::assertFalse(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);
            $em->getConnection()->update('mobile_presence', ['last_seen_at' => '2999-01-01 00:00:00'], ['user_id' => $teacher->getId()]);
            $client->request('GET', $userConversation, server: $managerAuth);
            self::assertNull(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);
            $client->request('POST', $presencePath, server: $parentAuth);
            self::assertResponseIsSuccessful();
            $client->request('GET', $apiConversation, server: $managerAuth);
            self::assertTrue(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);
            $client->request('GET', $apiConversation, server: $parentAuth);
            self::assertNull(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['destinataireEnLigne']);

            $em = static::getContainer()->get(EntityManagerInterface::class);
            $parent = $em->find(Parents::class, $parent->getId());
            $parentUser = $em->find(User::class, $parentUser->getId());
            $manager = $em->find(User::class, $manager->getId());
            $teacher = $em->find(User::class, $teacher->getId());
            $schoolA = $em->find(Ecole::class, $schoolA->getId());
            $oldMessage = $em->find(MessageProfesseur::class, $oldMessage->getId());
            $oldMessage->setLuLe(null);
            foreach ([
                new MessageParent($parent, $schoolA, $parentUser, 'parent sent', true),
                new MessageParent($parent, $schoolA, $manager, 'school to parent', false),
                new MessageEcole($schoolA, $teacher, $teacher, 'teacher sent', false),
                new MessageEcole($schoolA, $teacher, $manager, 'school to teacher', true),
            ] as $message) $em->persist($message);
            $em->flush();

            $client->request('GET', $apiConversation, server: $parentAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertFalse($messages['parent sent']['luParDestinataire']);
            self::assertNull($messages['school to parent']['luParDestinataire']);
            $client->request('GET', $apiConversation, server: $managerAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertTrue($messages['school to parent']['luParDestinataire']);
            $client->request('GET', $apiConversation, server: $parentAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertTrue($messages['parent sent']['luParDestinataire']);

            $adminAuth = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt->generateAccessToken($admin), 'CONTENT_TYPE' => 'application/json'];
            $client->request('GET', $userConversation, server: $adminAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertFalse($messages["Ancien sujet\nAncien message professeur"]['luParDestinataire']);
            self::assertNull($messages['school to teacher']['luParDestinataire']);
            $client->request('GET', $userConversation, server: $managerAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertFalse($messages['school to teacher']['luParDestinataire']);
            self::assertNull($messages["Ancien sujet\nAncien message professeur"]['luParDestinataire']);
            $client->request('GET', $userConversation, server: $teacherAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertTrue($messages['teacher sent']['luParDestinataire']);
            $client->request('GET', $userConversation, server: $managerAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertTrue($messages['school to teacher']['luParDestinataire']);
            $client->request('GET', $userConversation, server: $adminAuth);
            $messages = array_column(json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']['messages'], null, 'contenu');
            self::assertTrue($messages["Ancien sujet\nAncien message professeur"]['luParDestinataire']);
        } finally {
            static::ensureKernelShutdown();
            $previousUrl === false ? putenv('DATABASE_URL') : putenv('DATABASE_URL='.$previousUrl);
            if ($previousEnv === null) unset($_ENV['DATABASE_URL']); else $_ENV['DATABASE_URL'] = $previousEnv;
            if ($previousServer === null) unset($_SERVER['DATABASE_URL']); else $_SERVER['DATABASE_URL'] = $previousServer;
        }
    }
}
