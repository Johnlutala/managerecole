<?php

namespace App\Service;

use App\Entity\Ecole;
use App\Entity\Parents;

final class ParentSchoolAccess
{
    public static function allows(Parents $parent, ?Ecole $school): bool
    {
        if ($school === null || $school->isDeleted()) {
            return false;
        }
        foreach ($parent->getEleve() as $child) {
            if ($child->getEcole()?->getId() === $school->getId() && $school->getId() !== null) {
                return true;
            }
        }
        return false;
    }
}
