<?php

namespace App\EventListener;

use App\Repository\UserRepository;
use App\Service\JwtTokenService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class ApiAuthenticationListener implements EventSubscriberInterface
{
    public function __construct(
        private JwtTokenService $jwtTokenService,
        private UserRepository $userRepository,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 25],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // Ne traiter que les requêtes API
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        // Les endpoints d'authentification ne nécessitent pas de token
        $publicEndpoints = [
            '/api/v1/auth/login',
            '/api/v1/auth/verify',
            '/api/v1/auth/refresh',
            '/api/v1/auth/logout-device',
        ];

        if (in_array($request->getPathInfo(), $publicEndpoints)) {
            return;
        }

        // Extraire le token
        $token = $this->jwtTokenService->extractTokenFromRequest($request);

        if (!$token) {
            $event->setResponse(new JsonResponse([
                'error' => 'Access token is required',
                'code' => 'MISSING_ACCESS_TOKEN'
            ], Response::HTTP_UNAUTHORIZED));
            return;
        }

        // Valider le token
        $decoded = $this->jwtTokenService->validateAndDecode($token);

        if (isset($decoded['error'])) {
            $event->setResponse(new JsonResponse([
                'error' => $decoded['error'],
                'code' => $decoded['code'] ?? 'INVALID_TOKEN'
            ], Response::HTTP_UNAUTHORIZED));
            return;
        }

        // Vérifier que l'utilisateur existe et est activé
        $user = $this->userRepository->find($decoded['sub']);

        if (!$user || !$user->isEnabled()) {
            $event->setResponse(new JsonResponse([
                'error' => 'User not found or disabled',
                'code' => 'USER_NOT_FOUND'
            ], Response::HTTP_UNAUTHORIZED));
            return;
        }

        // Stocker l'utilisateur dans la requête pour l'utiliser dans les contrôleurs
        $request->attributes->set('authenticated_user', $user);
        $request->attributes->set('token_data', $decoded);
    }
}
