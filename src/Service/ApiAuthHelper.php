<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\HttpFoundation\Request;

/**
 * Service d'aide pour l'authentification API
 * Utilisable dans les contrôleurs pour accéder aux infos de l'utilisateur authentifié
 */
class ApiAuthHelper
{
    /**
     * Obtenir l'utilisateur authentifié depuis la requête
     */
    public static function getAuthenticatedUser(Request $request): ?User
    {
        return $request->attributes->get('authenticated_user');
    }

    /**
     * Obtenir les données du token depuis la requête
     */
    public static function getTokenData(Request $request): ?array
    {
        return $request->attributes->get('token_data');
    }

    /**
     * Vérifier si la requête est authentifiée
     */
    public static function isAuthenticated(Request $request): bool
    {
        return $request->attributes->get('authenticated_user') !== null;
    }

    /**
     * Obtenir l'ID de l'utilisateur authentifié
     */
    public static function getAuthenticatedUserId(Request $request): ?int
    {
        $user = self::getAuthenticatedUser($request);
        return $user ? $user->getId() : null;
    }

    /**
     * Vérifier si l'utilisateur a un rôle spécifique
     */
    public static function hasRole(Request $request, string $role): bool
    {
        $user = self::getAuthenticatedUser($request);
        return $user ? in_array($role, $user->getRoles()) : false;
    }
}
