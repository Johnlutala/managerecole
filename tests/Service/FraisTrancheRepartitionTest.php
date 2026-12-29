<?php

namespace App\Tests\Service;

use App\Service\FraisTrancheRepartition;
use PHPUnit\Framework\TestCase;

final class FraisTrancheRepartitionTest extends TestCase
{
    public function testPaymentIsAllocatedToTheFirstTranchesBeforeTheNextOne(): void
    {
        $allocations = (new FraisTrancheRepartition())->repartir(['250.00', '100.00', '50.00'], 34000);

        self::assertSame([
            ['libelle' => '1re tranche', 'montant' => 25000, 'paye' => 25000, 'reste' => 0],
            ['libelle' => '2e tranche', 'montant' => 10000, 'paye' => 9000, 'reste' => 1000],
            ['libelle' => '3e tranche', 'montant' => 5000, 'paye' => 0, 'reste' => 5000],
        ], $allocations);
    }
}
