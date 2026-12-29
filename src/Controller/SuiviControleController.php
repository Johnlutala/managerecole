<?php

namespace App\Controller;

use App\Entity\Classe;
use App\Entity\ControleCours;
use App\Entity\CreneauHoraire;
use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\InscriptionEleve;
use App\Entity\Jour;
use App\Entity\Paiement;
use App\Entity\PaiementPersonnel;
use App\Entity\Presence;
use App\Entity\PresencePersonnel;
use App\Entity\Professeur;
use App\Entity\RemunerationPersonnel;
use App\Repository\ClasseRepository;
use App\Repository\ControleCoursRepository;
use App\Repository\EcoleRepository;
use App\Repository\EleveRepository;
use App\Repository\FraisScolaireRepository;
use App\Repository\InscriptionEleveRepository;
use App\Repository\PaiementPersonnelRepository;
use App\Repository\PaiementRepository;
use App\Repository\PresencePersonnelRepository;
use App\Repository\PresenceRepository;
use App\Repository\ProfesseurRepository;
use App\Repository\RemunerationPersonnelRepository;
use App\Service\ChangeService;
use App\Service\FraisTrancheRepartition;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/suivi-controle', name: 'app_suivi_controle_')]
final class SuiviControleController extends AbstractController
{
    #[Route('/enseignants', name: 'enseignants', methods: ['GET'])]
    public function enseignants(
        Request $request,
        EcoleRepository $ecoles,
        ProfesseurRepository $professeurs,
        PresencePersonnelRepository $presences,
        ControleCoursRepository $controles,
        PaiementPersonnelRepository $paiements,
        RemunerationPersonnelRepository $remunerations,
        EntityManagerInterface $em
    ): Response {
        $schools = $ecoles->findBy(['deleted' => false], ['nom' => 'ASC']);
        $school = $this->schoolFilter($request, $schools);
        [$month, $monthLabel, $days, $start, $endExclusive] = $this->monthFilter($request);
        $teachers = $school
            ? $professeurs->findBy(['ecole' => $school, 'deleted' => false], ['nom' => 'ASC', 'prenom' => 'ASC'])
            : [];

        $attendance = [];
        $attendanceTotals = [];
        if ($teachers !== []) {
            $records = $presences->createQueryBuilder('presence')
                ->andWhere('presence.professeur IN (:teachers)')
                ->andWhere('presence.date >= :start AND presence.date < :end')
                ->andWhere('(presence.deleted = false OR presence.deleted IS NULL)')
                ->setParameter('teachers', $teachers)
                ->setParameter('start', $start)
                ->setParameter('end', $endExclusive)
                ->getQuery()
                ->getResult();
            foreach ($records as $record) {
                $teacherId = $record->getProfesseur()?->getId();
                $dateKey = $record->getDate()?->format('Y-m-d');
                if ($teacherId === null || $dateKey === null) {
                    continue;
                }
                $attendance[$teacherId][$dateKey] = $record;
                $isPresent = in_array($record->getStatut(), ['present', 'retard', 'depart_anticipe'], true);
                $attendanceTotals[$teacherId][$isPresent ? 'present' : 'absent'] =
                    ($attendanceTotals[$teacherId][$isPresent ? 'present' : 'absent'] ?? 0) + 1;
            }
        }

        $slots = [];
        if ($school !== null && $teachers !== []) {
            $slots = $em->getRepository(CreneauHoraire::class)->createQueryBuilder('slot')
                ->addSelect('schedule', 'day', 'hour', 'course', 'slotTeacher', 'courseTeacher')
                ->join('slot.horaire', 'schedule')
                ->join('slot.jour', 'day')
                ->join('slot.heure', 'hour')
                ->join('slot.cours', 'course')
                ->leftJoin('slot.professeur', 'slotTeacher')
                ->leftJoin('course.professeur', 'courseTeacher')
                ->andWhere('schedule.ecole = :school')
                ->andWhere('(slot.professeur IN (:teachers) OR (slot.professeur IS NULL AND course.professeur IN (:teachers)))')
                ->setParameter('school', $school)
                ->setParameter('teachers', $teachers)
                ->orderBy('hour.ordre', 'ASC')
                ->addOrderBy('slot.id', 'ASC')
                ->getQuery()
                ->getResult();
        }

        $recordsBySlotAndDate = [];
        if ($slots !== []) {
            foreach ($controles->createQueryBuilder('control')
                ->andWhere('control.creneau IN (:slots)')
                ->andWhere('control.date >= :start AND control.date < :end')
                ->setParameter('slots', $slots)
                ->setParameter('start', $start)
                ->setParameter('end', $endExclusive)
                ->getQuery()
                ->getResult() as $control) {
                $recordsBySlotAndDate[$control->getCreneau()?->getId()][$control->getDate()?->format('Y-m-d')] = $control;
            }
        }

        $prestations = [];
        $prestationTotals = [];
        $chargeHoraire = [];
        foreach ($slots as $slot) {
            $teacher = $slot->getProfesseur() ?? $slot->getCours()?->getProfesseur();
            if ($teacher === null) {
                continue;
            }
            $teacherId = $teacher->getId();
            $chargeHoraire[$teacherId][] = $slot;
            foreach ($days as $date) {
                if ((int) $date->format('N') !== $slot->getJour()?->getOrdre()) {
                    continue;
                }
                $dateKey = $date->format('Y-m-d');
                $control = $recordsBySlotAndDate[$slot->getId()][$dateKey] ?? null;
                $prestations[$teacherId][$dateKey][] = [
                    'slot' => $slot,
                    'statut' => $control?->getStatut(),
                    'debut' => $control?->getHeureDebutReelle(),
                    'fin' => $control?->getHeureFinReelle(),
                ];
                $prestationTotals[$teacherId]['programme'] = ($prestationTotals[$teacherId]['programme'] ?? 0) + 1;
                if ($control?->getStatut() === ControleCours::ENSEIGNE) {
                    $prestationTotals[$teacherId]['enseigne'] = ($prestationTotals[$teacherId]['enseigne'] ?? 0) + 1;
                }
            }
        }

        [$salaryByDay, $salaryTotals, $salaryConfigurations, $salaryDayTotals] = $this->salairesMensuels(
            $school,
            $teachers,
            $start,
            $endExclusive,
            $paiements,
            $remunerations,
            $em
        );

        return $this->render('suivi_controle/enseignants.html.twig', [
            'schools' => $schools,
            'school' => $school,
            'month' => $month,
            'monthLabel' => $monthLabel,
            'days' => $days,
            'teachers' => $teachers,
            'attendance' => $attendance,
            'attendanceTotals' => $attendanceTotals,
            'prestations' => $prestations,
            'prestationTotals' => $prestationTotals,
            'chargeHoraire' => $chargeHoraire,
            'salaryByDay' => $salaryByDay,
            'salaryTotals' => $salaryTotals,
            'salaryDayTotals' => $salaryDayTotals,
            'salaryConfigurations' => $salaryConfigurations,
        ]);
    }

    #[Route('/eleves', name: 'eleves', methods: ['GET'])]
    public function eleves(
        Request $request,
        EcoleRepository $ecoles,
        ClasseRepository $classes,
        EleveRepository $eleves,
        PresenceRepository $presences,
        FraisScolaireRepository $frais,
        InscriptionEleveRepository $inscriptions,
        PaiementRepository $paiements,
        FraisTrancheRepartition $repartition,
        EntityManagerInterface $em
    ): Response {
        $schools = $ecoles->findBy(['deleted' => false], ['nom' => 'ASC']);
        $school = $this->schoolFilter($request, $schools);
        [$month, $monthLabel, $days, $start, $endExclusive] = $this->monthFilter($request);
        $classId = $request->query->getInt('classe');
        $selectedClass = $classId > 0 ? $classes->find($classId) : null;
        if ($selectedClass !== null && $selectedClass->getEcole()?->getId() !== $school?->getId()) {
            $selectedClass = null;
        }

        $students = [];
        if ($school !== null) {
            $criteria = ['ecole' => $school, 'statut' => true, 'deleted' => false];
            if ($selectedClass !== null) {
                $criteria['classe'] = $selectedClass;
            }
            $students = $eleves->findBy($criteria, ['nom' => 'ASC', 'postnom' => 'ASC', 'prenom' => 'ASC']);
        }
        $classesList = $school
            ? $classes->findBy(['ecole' => $school, 'deleted' => false], ['nom' => 'ASC'])
            : [];

        $studentAttendance = [];
        if ($students !== []) {
            foreach ($presences->createQueryBuilder('presence')
                ->andWhere('presence.eleve IN (:students)')
                ->andWhere('presence.date >= :start AND presence.date < :end')
                ->andWhere('(presence.deleted = false OR presence.deleted IS NULL)')
                ->setParameter('students', $students)
                ->setParameter('start', $start)
                ->setParameter('end', $endExclusive)
                ->getQuery()
                ->getResult() as $presence) {
                $studentAttendance[$presence->getEleve()?->getId()][$presence->getDate()?->format('Y-m-d')] = $presence;
            }
        }

        $studentId = $request->query->getInt('eleve');
        $selectedStudent = null;
        if ($studentId > 0) {
            foreach ($students as $student) {
                if ($student->getId() === $studentId) {
                    $selectedStudent = $student;
                    break;
                }
            }
        }

        $fraisEleve = [];
        if ($selectedStudent !== null && $school !== null) {
            $fees = $frais->findBy(
                ['ecole' => $school, 'deleted' => false, 'enabled' => true],
                ['categorie' => 'ASC', 'id' => 'ASC']
            );
            $reference = trim((string) $selectedStudent->getMatricule());
            $inscription = $reference !== ''
                ? $inscriptions->findOneBy(['reference' => $reference, 'etablissement' => $school])
                : null;
            $studentPayments = $paiements->validesPourEleves(
                $school,
                [$selectedStudent],
                $inscription instanceof InscriptionEleve ? [$inscription] : []
            );
            $paidByFee = [];
            foreach ($studentPayments as $payment) {
                $paymentFee = $payment->getFrais();
                if ($paymentFee === null) {
                    continue;
                }
                $converted = ChangeService::convertir(
                    (float) $payment->getMontant(),
                    $payment->getDevise(),
                    $paymentFee->getDevise(),
                    $payment->getTauxChange(),
                    false
                );
                $paidByFee[$paymentFee->getId()] = ($paidByFee[$paymentFee->getId()] ?? 0)
                    + (int) round($converted * 100);
            }

            foreach ($fees as $fee) {
                $paid = $paidByFee[$fee->getId()] ?? 0;
                $feeAmount = (int) round((float) $fee->getMontant() * 100);
                $tranches = $fee->getTranches();
                if ($tranches !== null && $tranches !== []) {
                    $allocations = $repartition->repartir($tranches, $paid);
                } else {
                    $allocations = [[
                        'libelle' => $fee->getLibelle(),
                        'montant' => $feeAmount,
                        'paye' => min($paid, $feeAmount),
                        'reste' => max(0, $feeAmount - $paid),
                    ]];
                }
                $fraisEleve[] = [
                    'fee' => $fee,
                    'paye' => $paid,
                    'allocations' => $allocations,
                ];
            }
        }

        return $this->render('suivi_controle/eleves.html.twig', [
            'schools' => $schools,
            'school' => $school,
            'month' => $month,
            'monthLabel' => $monthLabel,
            'days' => $days,
            'classes' => $classesList,
            'selectedClass' => $selectedClass,
            'students' => $students,
            'studentAttendance' => $studentAttendance,
            'selectedStudent' => $selectedStudent,
            'fraisEleve' => $fraisEleve,
        ]);
    }

    /**
     * @return array{array<int, array<string, array<string, float>>>, array<string, float>, array<int, RemunerationPersonnel>, array<string, array<string, float>>}
     */
    private function salairesMensuels(
        ?Ecole $school,
        array $teachers,
        \DateTimeImmutable $start,
        \DateTimeImmutable $endExclusive,
        PaiementPersonnelRepository $paiements,
        RemunerationPersonnelRepository $remunerations,
        EntityManagerInterface $em
    ): array {
        $salaryByDay = [];
        $salaryTotals = [];
        $salaryConfigurations = [];
        $salaryDayTotals = [];
        if ($school === null || $teachers === []) {
            return [$salaryByDay, $salaryTotals, $salaryConfigurations, $salaryDayTotals];
        }

        $ficheToTeacher = [];
        $fiches = [];
        foreach ($teachers as $teacher) {
            $fiche = $teacher->getUser()?->getFiche();
            if ($fiche !== null) {
                $fiches[] = $fiche;
                $ficheToTeacher[$fiche->getId()] = $teacher->getId();
            }
        }

        foreach ($remunerations->findBy(['ecole' => $school, 'deleted' => false], ['id' => 'DESC']) as $remuneration) {
            if ($remuneration->isEnabled() === false) {
                continue;
            }
            $teacherId = $remuneration->getProfesseur()?->getId()
                ?? $ficheToTeacher[$remuneration->getFiche()?->getId()] ?? null;
            if ($teacherId !== null && !isset($salaryConfigurations[$teacherId])) {
                $salaryConfigurations[$teacherId] = $remuneration;
            }
        }

        $queryBuilder = $em->getRepository(PaiementPersonnel::class)->createQueryBuilder('payment')
            ->andWhere('payment.ecole = :school')
            ->andWhere('payment.payeLe >= :start AND payment.payeLe < :end')
            ->andWhere('(payment.deleted = false OR payment.deleted IS NULL)')
            ->setParameter('school', $school)
            ->setParameter('start', $start)
            ->setParameter('end', $endExclusive);
        $targets = ['payment.professeur IN (:teachers)'];
        $queryBuilder->setParameter('teachers', $teachers);
        if ($fiches !== []) {
            $targets[] = 'payment.fiche IN (:fiches)';
            $queryBuilder->setParameter('fiches', $fiches);
        }
        $queryBuilder->andWhere('('.implode(' OR ', $targets).')');

        foreach ($queryBuilder->getQuery()->getResult() as $payment) {
            $teacherId = $payment->getProfesseur()?->getId()
                ?? $ficheToTeacher[$payment->getFiche()?->getId()] ?? null;
            $dateKey = $payment->getPayeLe()?->format('Y-m-d');
            if ($teacherId === null || $dateKey === null) {
                continue;
            }
            $currency = $payment->getDevise();
            $amount = (float) $payment->getMontant();
            $salaryByDay[$teacherId][$dateKey][$currency] = ($salaryByDay[$teacherId][$dateKey][$currency] ?? 0) + $amount;
            $salaryTotals[$currency] = ($salaryTotals[$currency] ?? 0) + $amount;
            $salaryDayTotals[$dateKey][$currency] = ($salaryDayTotals[$dateKey][$currency] ?? 0) + $amount;
        }

        return [$salaryByDay, $salaryTotals, $salaryConfigurations, $salaryDayTotals];
    }

    /**
     * @param Ecole[] $schools
     */
    private function schoolFilter(Request $request, array $schools): ?Ecole
    {
        $schoolId = $request->query->getInt('ecole');
        if ($schoolId > 0) {
            foreach ($schools as $school) {
                if ($school->getId() === $schoolId) {
                    return $school;
                }
            }
            throw $this->createNotFoundException('École introuvable.');
        }

        return $schools[0] ?? null;
    }

    /**
     * @return array{string, string, list<\DateTimeImmutable>, \DateTimeImmutable, \DateTimeImmutable}
     */
    private function monthFilter(Request $request): array
    {
        $month = $request->query->getString('mois', (new \DateTimeImmutable('today'))->format('Y-m'));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1) {
            throw new BadRequestHttpException('Le mois doit être au format AAAA-MM.');
        }

        $start = new \DateTimeImmutable($month.'-01');
        $end = $start->modify('last day of this month');
        $today = new \DateTimeImmutable('today');
        if ($start->format('Y-m') === $today->format('Y-m')) {
            $end = $today;
        }

        $days = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $days[] = $date;
        }

        $monthNames = [
            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
        ];
        $monthLabel = $monthNames[(int) $start->format('n')].' '.$start->format('Y');

        return [$month, $monthLabel, $days, $start, $end->modify('+1 day')];
    }
}
