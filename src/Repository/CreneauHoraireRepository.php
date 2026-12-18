<?php

namespace App\Repository;

use App\Entity\CreneauHoraire;
use App\Entity\Classe;
use App\Entity\Ecole;
use App\Entity\Horaire;
use App\Entity\Option;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CreneauHoraire>
 */
class CreneauHoraireRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CreneauHoraire::class);
    }

    /**
     * @return CreneauHoraire[]
     */
    public function findForHoraire(Horaire $horaire): array
    {
        return $this->createQueryBuilder('creneau')
            ->addSelect('jour', 'heure', 'cours', 'professeur')
            ->join('creneau.jour', 'jour')
            ->join('creneau.heure', 'heure')
            ->leftJoin('creneau.cours', 'cours')
            ->leftJoin('creneau.professeur', 'professeur')
            ->andWhere('creneau.horaire = :horaire')
            ->setParameter('horaire', $horaire)
            ->orderBy('heure.ordre', 'ASC')
            ->addOrderBy('jour.ordre', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return CreneauHoraire[]
     */
    public function findForStudent(Classe $classe, Ecole $ecole, ?Option $option): array
    {
        $qb = $this->createQueryBuilder('slot')
            ->addSelect('horaire', 'jour', 'heure', 'cours', 'professeur')
            ->join('slot.horaire', 'horaire')
            ->join('slot.jour', 'jour')
            ->join('slot.heure', 'heure')
            ->leftJoin('slot.cours', 'cours')
            ->leftJoin('slot.professeur', 'professeur')
            ->andWhere('horaire.classe = :classe')
            ->andWhere('horaire.ecole = :ecole')
            ->setParameter('classe', $classe)
            ->setParameter('ecole', $ecole);

        if ($option === null) {
            $qb->andWhere('horaire.option IS NULL');
        } else {
            $qb->andWhere('(horaire.option = :option OR (horaire.option IS NULL AND slot.cours IS NOT NULL))')
                ->setParameter('option', $option);
        }

        $items = $qb->orderBy('jour.ordre', 'ASC')
            ->addOrderBy('heure.ordre', 'ASC')
            ->addOrderBy('slot.id', 'ASC')
            ->getQuery()->getResult();

        if ($option === null) {
            return $items;
        }

        $common = array_filter($items, static fn(CreneauHoraire $slot): bool => $slot->getHoraire()->getOption() === null);

        return array_values(array_filter($items, static function (CreneauHoraire $slot) use ($common): bool {
            if ($slot->getCours() !== null || $slot->getProfesseur() !== null || $slot->getHoraire()->getOption() === null) {
                return true;
            }
            foreach ($common as $shared) {
                if ($slot->getJour()->getId() === $shared->getJour()->getId()
                    && $slot->getHeure()->getHeureDebut() < $shared->getHeure()->getHeureFin()
                    && $shared->getHeure()->getHeureDebut() < $slot->getHeure()->getHeureFin()) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param CreneauHoraire[] $proposed
     * @return CreneauHoraire[]
     */
    public function findPotentialConflicts(array $proposed): array
    {
        if ($proposed === []) {
            return [];
        }

        $days = [];
        $classes = [];
        $teachers = [];
        foreach ($proposed as $slot) {
            $days[] = $slot->getJour();
            $classes[] = $slot->getHoraire()->getClasse();
            $teacher = $slot->getProfesseur() ?? $slot->getCours()?->getProfesseur();
            if ($teacher !== null) {
                $teachers[] = $teacher;
            }
        }

        $qb = $this->createQueryBuilder('slot')
            ->join('slot.horaire', 'schedule')->addSelect('schedule')
            ->join('slot.jour', 'day')->addSelect('day')
            ->join('slot.heure', 'hour')->addSelect('hour')
            ->leftJoin('slot.cours', 'course')->addSelect('course')
            ->leftJoin('slot.professeur', 'teacher')->addSelect('teacher')
            ->leftJoin('course.professeur', 'courseTeacher')->addSelect('courseTeacher')
            ->andWhere('slot.jour IN (:days)')
            ->andWhere('(slot.cours IS NOT NULL OR slot.professeur IS NOT NULL)')
            ->setParameter('days', $days)
            ->setParameter('classes', $classes);

        if ($teachers === []) {
            $qb->andWhere('schedule.classe IN (:classes)');
        } else {
            $qb->andWhere('(schedule.classe IN (:classes) OR slot.professeur IN (:teachers) OR (slot.professeur IS NULL AND course.professeur IN (:teachers)))')
                ->setParameter('teachers', $teachers);
        }

        return $qb->getQuery()->getResult();
    }
}
