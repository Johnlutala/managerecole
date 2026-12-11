<?php

namespace App\Service;

use App\Entity\MessageEcole;
use App\Entity\MessageParent;
use App\Entity\MessageProfesseur;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class MessagingInbox
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MessagingAccess $access,
    ) {
    }

    /**
     * @return array<string, array{type: string, school: \App\Entity\Ecole, person: User|\App\Entity\Parents, last: MessageEcole|MessageParent|MessageProfesseur, unread: int}>
     */
    public function conversations(User $user): array
    {
        $result = [];
        $global = $this->access->isGlobal($user);
        $school = $user->getEcole() ?? $user->getFiche()?->getEcole();
        $manager = $global || ($school !== null && $this->access->managesSchool($user, $school));

        $general = $this->em->getRepository(MessageEcole::class)->createQueryBuilder('m')
            ->join('m.ecole', 'school')->addSelect('school')
            ->join('m.interlocuteur', 'person')->addSelect('person')
            ->andWhere('m.lu = false OR m.id IN (SELECT MAX(lastGeneral.id) FROM App\Entity\MessageEcole lastGeneral GROUP BY lastGeneral.ecole, lastGeneral.interlocuteur)')
            ->orderBy('m.envoyeLe', 'DESC')->addOrderBy('m.id', 'DESC');
        if (!$global) {
            if ($manager) {
                $general->andWhere('m.ecole = :school OR m.interlocuteur = :user')->setParameter('school', $school);
            } else {
                $general->andWhere('m.interlocuteur = :user');
            }
            $general->setParameter('user', $user);
        }
        foreach ($general->getQuery()->getResult() as $message) {
            $owner = $message->getInterlocuteur();
            $messageSchool = $message->getEcole();
            $own = $owner->getId() === $user->getId();
            if (!$this->access->belongsToSchool($owner, $messageSchool)
                || (!$own && !$this->access->managesSchool($user, $messageSchool))) {
                continue;
            }
            $key = 'user:'.$owner->getId().':'.$messageSchool->getId();
            if (!isset($result[$key])) {
                $result[$key] = ['type' => 'user', 'school' => $messageSchool, 'person' => $owner, 'last' => $message, 'unread' => 0];
            }
            if (!$message->isLu() && ($own ? $message->isDeDirection() : !$message->isDeDirection())) {
                ++$result[$key]['unread'];
            }
        }

        $parents = $this->em->getRepository(MessageParent::class)->createQueryBuilder('m')
            ->join('m.ecole', 'school')->addSelect('school')
            ->join('m.parent', 'parent')->addSelect('parent')
            ->andWhere('(m.deParent = true AND m.luParEcole = false) OR (m.deParent = false AND m.luParParent = false) OR m.id IN (SELECT MAX(lastParent.id) FROM App\Entity\MessageParent lastParent GROUP BY lastParent.ecole, lastParent.parent)')
            ->orderBy('m.envoyeLe', 'DESC')->addOrderBy('m.id', 'DESC');
        if (!$global) {
            $conditions = [];
            if ($manager) {
                $conditions[] = 'm.ecole = :school';
                $parents->setParameter('school', $school);
            }
            if ($user->getParent()) {
                $conditions[] = 'm.parent = :parent';
                $parents->setParameter('parent', $user->getParent());
            }
            if ($conditions === []) {
                $parents->andWhere('1 = 0');
            } else {
                $parents->andWhere(implode(' OR ', $conditions));
            }
        }
        foreach ($parents->getQuery()->getResult() as $message) {
            $parent = $message->getParent();
            $messageSchool = $message->getEcole();
            $own = $user->getParent()?->getId() === $parent->getId();
            if (!ParentSchoolAccess::allows($parent, $messageSchool)
                || (!$own && !$this->access->managesSchool($user, $messageSchool))) {
                continue;
            }
            $key = 'parent:'.$parent->getId().':'.$messageSchool->getId();
            if (!isset($result[$key])) {
                $result[$key] = ['type' => 'parent', 'school' => $messageSchool, 'person' => $parent, 'last' => $message, 'unread' => 0];
            }
            if ($own ? (!$message->isDeParent() && !$message->isLuParParent()) : ($message->isDeParent() && !$message->isLuParEcole())) {
                ++$result[$key]['unread'];
            }
        }
        $legacy = $this->em->getRepository(MessageProfesseur::class)->createQueryBuilder('m')
            ->join('m.professeur', 'prof')->addSelect('prof')
            ->join('prof.user', 'person')->addSelect('person')
            ->join('prof.ecole', 'school')->addSelect('school')
            ->andWhere('m.luLe IS NULL OR m.id IN (SELECT MAX(lastProfessor.id) FROM App\Entity\MessageProfesseur lastProfessor GROUP BY lastProfessor.professeur)')
            ->orderBy('m.envoyeLe', 'DESC')->addOrderBy('m.id', 'DESC');
        if (!$global) {
            if ($manager) {
                $legacy->andWhere('prof.ecole = :school OR person = :user')->setParameter('school', $school);
            } else {
                $legacy->andWhere('person = :user');
            }
            $legacy->setParameter('user', $user);
        }
        foreach ($legacy->getQuery()->getResult() as $message) {
            $professor = $message->getProfesseur();
            $owner = $professor?->getUser();
            $messageSchool = $professor?->getEcole();
            if (!$owner || !$messageSchool || !$this->access->belongsToSchool($owner, $messageSchool)) {
                continue;
            }
            $own = $owner->getId() === $user->getId();
            if (!$own && !$this->access->managesSchool($user, $messageSchool)) {
                continue;
            }
            $courseSchool = $message->getCours()?->getClasse()?->getEcole();
            if ($courseSchool && $courseSchool->getId() !== $messageSchool->getId()) {
                continue;
            }
            $key = 'user:'.$owner->getId().':'.$messageSchool->getId();
            if (!isset($result[$key])) {
                $result[$key] = ['type' => 'user', 'school' => $messageSchool, 'person' => $owner, 'last' => $message, 'unread' => 0];
            } elseif ($message->getEnvoyeLe() > $result[$key]['last']->getEnvoyeLe()) {
                $result[$key]['last'] = $message;
            }
            if ($own && $message->getLuLe() === null) {
                ++$result[$key]['unread'];
            }
        }
        uasort($result, static fn (array $a, array $b): int => $b['last']->getEnvoyeLe() <=> $a['last']->getEnvoyeLe());
        return $result;
    }
}
