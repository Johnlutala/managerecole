<?php

namespace App\Controller;

use App\Entity\Classe;
use App\Entity\ControleCours;
use App\Entity\CreneauHoraire;
use App\Entity\Ecole;
use App\Entity\Jour;
use App\Entity\Option;
use App\Entity\User;
use App\Repository\ClasseRepository;
use App\Repository\ControleCoursRepository;
use App\Repository\CreneauHoraireRepository;
use App\Repository\EcoleRepository;
use App\Repository\OptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class ControleCoursController extends AbstractController
{
    #[Route('/controle/cours', name: 'app_controle_cours', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EcoleRepository $ecoles,
        ClasseRepository $classes,
        OptionRepository $options,
        CreneauHoraireRepository $creneaux,
        ControleCoursRepository $controles,
        EntityManagerInterface $em
    ): Response {
        $date = $this->dateFiltre($request->query->getString('date'));
        $schools = $ecoles->findBy(['deleted' => false], ['nom' => 'ASC']);
        $schoolId = $request->query->getInt('ecole');
        $school = $schoolId > 0 ? $ecoles->find($schoolId) : ($schools[0] ?? null);
        if ($school !== null && ($school->isDeleted() ?? false)) {
            $school = null;
        }

        $classList = $school
            ? $classes->findBy(['ecole' => $school, 'deleted' => false], ['nom' => 'ASC'])
            : [];
        $classId = $request->query->getInt('classe');
        $selectedClass = $classId > 0 ? $classes->find($classId) : null;
        if ($selectedClass !== null && !in_array($selectedClass, $classList, true)) {
            $selectedClass = null;
        }

        $optionList = $selectedClass
            ? $options->findBy(['classe' => $selectedClass, 'deleted' => false], ['nom' => 'ASC'])
            : [];
        $optionId = $request->query->getInt('option');
        $selectedOption = $optionId > 0 ? $options->find($optionId) : null;
        if ($selectedOption !== null && !in_array($selectedOption, $optionList, true)) {
            $selectedOption = null;
        }

        $day = $em->getRepository(Jour::class)->findOneBy(['ordre' => (int) $date->format('N')]);
        $slots = [];
        if ($school !== null && $day !== null) {
            if ($selectedClass !== null && $selectedOption !== null) {
                $slots = array_values(array_filter(
                    $creneaux->findForStudent($selectedClass, $school, $selectedOption),
                    static fn (CreneauHoraire $slot): bool => $slot->getJour()?->getId() === $day->getId()
                        && $slot->getCours() !== null
                ));
            } else {
                $query = $creneaux->createQueryBuilder('slot')
                    ->addSelect('schedule', 'day', 'hour', 'course', 'teacher')
                    ->join('slot.horaire', 'schedule')
                    ->join('slot.jour', 'day')
                    ->join('slot.heure', 'hour')
                    ->leftJoin('slot.cours', 'course')
                    ->leftJoin('slot.professeur', 'teacher')
                    ->andWhere('schedule.ecole = :school')
                    ->andWhere('slot.jour = :day')
                    ->andWhere('slot.cours IS NOT NULL')
                    ->setParameter('school', $school)
                    ->setParameter('day', $day)
                    ->orderBy('hour.ordre', 'ASC')
                    ->addOrderBy('slot.id', 'ASC');

                if ($selectedClass !== null) {
                    $query->andWhere('schedule.classe = :class')->setParameter('class', $selectedClass);
                }
                $slots = $query->getQuery()->getResult();
            }
        }

        $slotsById = [];
        foreach ($slots as $slot) {
            $slotsById[$slot->getId()] = $slot;
        }
        $existing = [];
        if ($slotsById !== []) {
            foreach ($controles->findBy(['date' => $date, 'creneau' => array_values($slotsById)]) as $control) {
                $existing[$control->getCreneau()?->getId()] = $control;
            }
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('daily_course_control', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $submitted = (array) $request->request->all('courses');
            $validated = [];
            foreach ($submitted as $slotId => $row) {
                $slot = $slotsById[(int) $slotId] ?? null;
                $row = (array) $row;
                $status = (string) ($row['statut'] ?? '');
                if (!$slot instanceof CreneauHoraire || !in_array($status, ['', ControleCours::ENSEIGNE, ControleCours::NON_TENU], true)) {
                    throw $this->createAccessDeniedException();
                }

                $start = $this->heure((string) ($row['debut'] ?? ''));
                $end = $this->heure((string) ($row['fin'] ?? ''));
                if ($start === false || $end === false || ($status === ControleCours::ENSEIGNE && ($start === null || $end === null || $end <= $start))) {
                    $this->addFlash('danger', 'Pour un cours enseigné, renseignez des heures réelles valides et une fin postérieure au début.');

                    return $this->redirectToRoute('app_controle_cours', $this->filtres($school, $selectedClass, $selectedOption, $date));
                }
                $validated[$slotId] = [$slot, $status, $start, $end, trim((string) ($row['observation'] ?? ''))];
            }

            foreach ($validated as [$slot, $status, $start, $end, $observation]) {
                $control = $existing[$slot->getId()] ?? null;
                if ($status === '') {
                    if ($control !== null) {
                        $em->remove($control);
                    }
                    continue;
                }

                $control ??= (new ControleCours())->setCreneau($slot)->setDate($date);
                $control->setStatut($status)
                    ->setHeureDebutReelle($status === ControleCours::ENSEIGNE ? $start : null)
                    ->setHeureFinReelle($status === ControleCours::ENSEIGNE ? $end : null)
                    ->setObservation($observation !== '' ? $observation : null);
                if ($this->getUser() instanceof User && $control->getCreatedBy() === null) {
                    $control->setCreatedBy($this->getUser());
                }
                $em->persist($control);
            }

            $em->flush();
            $this->addFlash('success', 'Le suivi journalier des cours a été enregistré.');

            return $this->redirectToRoute('app_controle_cours', $this->filtres($school, $selectedClass, $selectedOption, $date));
        }

        $taught = count(array_filter($existing, static fn (ControleCours $item): bool => $item->getStatut() === ControleCours::ENSEIGNE));
        $notHeld = count(array_filter($existing, static fn (ControleCours $item): bool => $item->getStatut() === ControleCours::NON_TENU));

        return $this->render('controle/cours.html.twig', [
            'date' => $date,
            'schools' => $schools,
            'school' => $school,
            'classes' => $classList,
            'selectedClass' => $selectedClass,
            'options' => $optionList,
            'selectedOption' => $selectedOption,
            'slots' => $slots,
            'existing' => $existing,
            'taught' => $taught,
            'notHeld' => $notHeld,
            'pending' => count($slots) - $taught - $notHeld,
        ]);
    }

    private function dateFiltre(string $value): \DateTimeImmutable
    {
        if ($value === '') {
            return new \DateTimeImmutable('today');
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new BadRequestHttpException('La date fournie est invalide.');
        }

        return $date;
    }

    private function heure(string $value): \DateTime|false|null
    {
        if ($value === '') {
            return null;
        }

        $heure = \DateTime::createFromFormat('!H:i', $value);
        if ($heure === false || $heure->format('H:i') !== $value) {
            return false;
        }

        return $heure;
    }

    /** @return array<string, int|string|null> */
    private function filtres(?Ecole $school, ?Classe $class, ?Option $option, \DateTimeImmutable $date): array
    {
        return [
            'ecole' => $school?->getId(),
            'classe' => $class?->getId(),
            'option' => $option?->getId(),
            'date' => $date->format('Y-m-d'),
        ];
    }
}
