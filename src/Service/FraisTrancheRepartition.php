<?php

namespace App\Service;

final class FraisTrancheRepartition
{
    /**
     * @param list<string> $montants
     * @return list<array{libelle: string, montant: int, paye: int, reste: int}>
     */
    public function repartir(array $montants, int $montantPaye): array
    {
        $resteAPartir = max(0, $montantPaye);
        $tranches = [];

        foreach ($montants as $index => $montant) {
            $montantTranche = (int) round((float) $montant * 100);
            $paye = min($montantTranche, $resteAPartir);
            $resteAPartir -= $paye;

            $tranches[] = [
                'libelle' => ($index === 0 ? '1re' : ($index + 1).'e').' tranche',
                'montant' => $montantTranche,
                'paye' => $paye,
                'reste' => $montantTranche - $paye,
            ];
        }

        return $tranches;
    }
}
