<?php

namespace App\Tests\Service;

use App\Entity\Ecole;
use App\Entity\Eleve;
use App\Entity\Parents;
use App\Service\ParentSchoolAccess;
use PHPUnit\Framework\TestCase;

final class ParentSchoolAccessTest extends TestCase
{
    public function testOnlySchoolsOfLinkedChildrenAreAccessible(): void
    {
        $school = new Ecole();
        $otherSchool = new Ecole();
        $id = new \ReflectionProperty(Ecole::class, 'id');
        $id->setValue($school, 1);
        $id->setValue($otherSchool, 2);
        $child = (new Eleve())->setEcole($school);
        $parent = (new Parents())->addEleve($child);
        $otherParent = new Parents();

        self::assertTrue(ParentSchoolAccess::allows($parent, $school));
        self::assertFalse(ParentSchoolAccess::allows($parent, $otherSchool));
        self::assertFalse(ParentSchoolAccess::allows($otherParent, $school));
        self::assertFalse(ParentSchoolAccess::allows($parent, null));
        $school->setDeleted(true);
        self::assertFalse(ParentSchoolAccess::allows($parent, $school));
    }
}
