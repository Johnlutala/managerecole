<?php

namespace App\Security;

use App\Entity\Personnel;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur l'espace personnel.
 * - ROLE_ADMIN (promoteur inclus via la hiérarchie) : tout, toutes écoles.
 * - Préfet / directeur : uniquement le personnel non global de leur propre école.
 * - Tout autre rôle : aucun accès.
 */
final class PersonnelVoter extends Voter
{
    public const LISTE = 'PERSONNEL_LISTE';
    public const VOIR = 'PERSONNEL_VOIR';
    public const CREER = 'PERSONNEL_CREER';
    public const MODIFIER = 'PERSONNEL_MODIFIER';
    public const SUPPRIMER = 'PERSONNEL_SUPPRIMER';

    /** Rôles autorisés à gérer le personnel de leur école (à restreindre plus tard). */
    private const ROLES_GESTION = ['ROLE_PREFET', 'ROLE_DIRECTEUR'];

    protected function supports(string $attribute, mixed $subject): bool
    {
        if ($attribute === self::LISTE) {
            return true;
        }

        return in_array($attribute, [self::VOIR, self::CREER, self::MODIFIER, self::SUPPRIMER], true) && $subject instanceof Personnel;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || $user->isEnabled() === false || $user->isDeleted()) {
            return false;
        }

        $roles = $user->getRoles();
        if (in_array('ROLE_ADMIN', $roles, true)) {
            return true;
        }
        if (array_intersect(self::ROLES_GESTION, $roles) === []) {
            return false;
        }
        if ($attribute === self::LISTE) {
            return $user->getEcole() !== null;
        }

        /** @var Personnel $subject */
        $ecole = $user->getEcole();
        if (!$ecole || !$subject->getEcole() || $subject->getEcole()->getId() !== $ecole->getId() || $subject->getFonction()?->isGlobal()) {
            return false;
        }

        return match ($attribute) {
            // Personne ne modifie ni ne supprime sa propre fiche (évite l'auto-promotion).
            self::MODIFIER, self::SUPPRIMER => $subject->getUser()?->getId() !== $user->getId(),
            default => true,
        };
    }
}
