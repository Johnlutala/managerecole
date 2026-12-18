<?php

namespace App\Service;

use App\Entity\Cours;
use App\Entity\CreneauHoraire;
use App\Entity\Horaire;
use App\Entity\Professeur;
use App\Repository\CreneauHoraireRepository;

final class ScheduleConflictChecker
{
    public function __construct(private CreneauHoraireRepository $slots)
    {
    }

    /**
     * @param CreneauHoraire[] $proposed
     */
    public function scheduleConflict(Horaire $schedule, array $proposed): ?string
    {
        $existing = $this->slots->findPotentialConflicts($proposed);
        $existing = array_filter($existing, static fn(CreneauHoraire $slot): bool =>
            $schedule->getId() === null || $slot->getHoraire()?->getId() !== $schedule->getId()
        );

        foreach ($proposed as $index => $slot) {
            foreach ([...$existing, ...array_slice($proposed, 0, $index)] as $other) {
                if (!$this->overlaps($slot, $other)) {
                    continue;
                }

                $teacher = $this->teacher($slot);
                if ($teacher !== null && $teacher->getId() === $this->teacher($other)?->getId()) {
                    return $this->teacherMessage($teacher, $other);
                }

                $otherSchedule = $other->getHoraire();
                if (
                    $schedule->getEcole()?->getId() === $otherSchedule?->getEcole()?->getId()
                    && $schedule->getClasse()?->getId() === $otherSchedule?->getClasse()?->getId()
                    && ($schedule->getOption() === null || $otherSchedule?->getOption() === null
                        || $schedule->getOption()?->getId() === $otherSchedule?->getOption()?->getId())
                ) {
                    return sprintf(
                        'La classe %s%s est déjà occupée le %s de %s à %s.',
                        $otherSchedule->getClasse()?->getNom(),
                        $otherSchedule->getOption() ? ' / '.$otherSchedule->getOption()->getNom() : '',
                        $other->getJour()?->getNom(),
                        $other->getHeure()?->getHeureDebut()?->format('H:i'),
                        $other->getHeure()?->getHeureFin()?->format('H:i')
                    );
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, array{0: Cours, 1: ?Professeur}> $assignments
     */
    public function assignmentConflict(array $assignments): ?string
    {
        $changes = [];
        foreach ($assignments as [$course, $teacher]) {
            if ($course->getProfesseur()?->getId() !== $teacher?->getId()) {
                $changes[$course->getId()] = $teacher;
            }
        }
        if ($changes === []) {
            return null;
        }

        $changedSlots = $this->slots->findBy(['cours' => array_keys($changes)]);
        $proposed = [];
        foreach ($changedSlots as $slot) {
            $teacher = $changes[$slot->getCours()->getId()];
            if ($teacher === null) {
                continue;
            }
            $proposed[] = (new CreneauHoraire())
                ->setHoraire($slot->getHoraire())
                ->setJour($slot->getJour())
                ->setHeure($slot->getHeure())
                ->setProfesseur($teacher);
        }

        $existing = array_filter(
            $this->slots->findPotentialConflicts($proposed),
            static fn(CreneauHoraire $slot): bool => !array_key_exists($slot->getCours()?->getId() ?? 0, $changes)
        );

        foreach ($proposed as $index => $slot) {
            foreach ([...$existing, ...array_slice($proposed, 0, $index)] as $other) {
                if (
                    $this->overlaps($slot, $other)
                    && $slot->getProfesseur()?->getId() === $this->teacher($other)?->getId()
                ) {
                    return $this->teacherMessage($slot->getProfesseur(), $other);
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, array{0: Cours, 1: ?Professeur}> $assignments
     */
    public function applyAssignments(array $assignments): void
    {
        foreach ($assignments as [$course, $teacher]) {
            if ($course->getProfesseur()?->getId() === $teacher?->getId()) {
                continue;
            }
            foreach ($this->slots->findBy(['cours' => $course]) as $slot) {
                $slot->setProfesseur($teacher);
            }
            $course->setProfesseur($teacher);
        }
    }

    private function teacher(CreneauHoraire $slot): ?Professeur
    {
        return $slot->getProfesseur() ?? $slot->getCours()?->getProfesseur();
    }

    private function overlaps(CreneauHoraire $first, CreneauHoraire $second): bool
    {
        return $first->getJour()?->getId() === $second->getJour()?->getId()
            && $first->getHeure()->getHeureDebut() < $second->getHeure()->getHeureFin()
            && $second->getHeure()->getHeureDebut() < $first->getHeure()->getHeureFin();
    }

    private function teacherMessage(Professeur $teacher, CreneauHoraire $other): string
    {
        $schedule = $other->getHoraire();

        return sprintf(
            'Le professeur %s a déjà cours en %s%s le %s de %s à %s.',
            trim($teacher->getNom().' '.$teacher->getPostnom().' '.$teacher->getPrenom()),
            $schedule?->getClasse()?->getNom(),
            $schedule?->getOption() ? ' / '.$schedule->getOption()->getNom() : '',
            $other->getJour()?->getNom(),
            $other->getHeure()?->getHeureDebut()?->format('H:i'),
            $other->getHeure()?->getHeureFin()?->format('H:i')
        );
    }
}
