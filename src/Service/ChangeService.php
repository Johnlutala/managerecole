<?php

namespace App\Service;

use App\Entity\TauxChange;
use Doctrine\ORM\EntityManagerInterface;

class ChangeService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function courant(): ?TauxChange
    {
        return $this->em->getRepository(TauxChange::class)->findOneBy([], ['id' => 'DESC']);
    }

    public static function convertir(float $montant, string $origine, string $destination, ?string $taux, bool $arrondir = true): float
    {
        if (!in_array($origine, ['USD', 'CDF'], true) || !in_array($destination, ['USD', 'CDF'], true)) {
            throw new \DomainException('Devise invalide : choisissez USD ou CDF.');
        }
        if ($origine === $destination) {
            return $arrondir ? round($montant, 2) : $montant;
        }
        if ($taux === null || (float) $taux <= 0) {
            throw new \DomainException('Conversion impossible : aucun taux de change n’est disponible pour ce paiement.');
        }

        $resultat = $origine === 'USD' ? $montant * (float) $taux : $montant / (float) $taux;

        return $arrondir ? round($resultat, 2) : $resultat;
    }
}
