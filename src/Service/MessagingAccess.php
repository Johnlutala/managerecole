<?php

namespace App\Service;

use App\Entity\Ecole;
use App\Entity\User;

final class MessagingAccess
{
    public function isGlobal(User $user): bool
    {
        return array_intersect(['ROLE_ADMIN', 'ROLE_PROMOTEUR', 'ROLE_SUPER_ADMIN'], $user->getRoles()) !== [];
    }

    public function managesSchool(User $user, Ecole $school): bool
    {
        if ($school->isDeleted() || !$user->isEnabled() || $user->isDeleted()) {
            return false;
        }
        if ($this->isGlobal($user)) {
            return true;
        }
        $assignedSchool = $user->getEcole() ?? $user->getFiche()?->getEcole();
        return array_intersect(['ROLE_PREFET', 'ROLE_DIRECTEUR', 'ROLE_CAISSIER'], $user->getRoles()) !== []
            && $assignedSchool?->getId() !== null
            && $assignedSchool->getId() === $school->getId();
    }

    /** @return Ecole[] */
    public function schoolsFor(User $user): array
    {
        $schools = [];
        $candidates = [];
        if ($user->getParent()) {
            foreach ($user->getParent()->getEleve() as $child) {
                $candidates[] = $child->getEcole();
            }
        } else {
            $candidates = [$user->getEcole(), $user->getFiche()?->getEcole(), $user->getProfesseur()?->getEcole(), $user->getEleve()?->getEcole()];
        }
        foreach ($candidates as $school) {
            if ($school && !$school->isDeleted() && $school->getId() !== null) {
                $schools[$school->getId()] = $school;
            }
        }
        return array_values($schools);
    }

    public function belongsToSchool(User $user, Ecole $school): bool
    {
        if (!$user->isEnabled() || $user->isDeleted() || $school->isDeleted()) {
            return false;
        }
        foreach ($this->schoolsFor($user) as $candidate) {
            if ($candidate->getId() === $school->getId()) {
                return true;
            }
        }
        return false;
    }
}
