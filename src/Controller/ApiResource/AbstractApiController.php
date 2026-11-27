<?php

namespace App\Controller\ApiResource;


use App\Service\JwtTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\Attribute\Required;
use App\Entity\User;

abstract class AbstractApiController extends AbstractController
{
    protected SerializerInterface $serializer;
    protected HttpClientInterface $http;
    protected TransportInterface $mailer;
    protected LoggerInterface $logger;
    protected ValidatorInterface $validator;
    protected JwtTokenService $jwt;
    protected EntityManagerInterface $em;

    #[Required]
    public function setUpDependencies(
        EntityManagerInterface $em_,
        LoggerInterface $logger_,
        ValidatorInterface $validator_,
        JwtTokenService $jwt_,
        HttpClientInterface $http_,
        TransportInterface $mailer_,
        SerializerInterface $serializer_
    ): void
    {
        $this->em = $em_;
        $this->logger = $logger_;
        $this->http = $http_;
        $this->validator = $validator_;
        $this->jwt = $jwt_;
        $this->mailer = $mailer_;
        $this->serializer = $serializer_;
    }

    public function checkAuthentication(
        Request $request,
        bool $requireAuth = true
    ) : array {
        
        $token = $this->jwt->extractTokenFromRequest($request);
        $userRepo = $this->em->getRepository(User::class);

        if (!$token && $requireAuth === false) {
            // AUTHENTIFICATION OPTIONNELLE
            return [
                "status" => true,
                "code" => Response::HTTP_OK,
                "user" => null,
                "message" => "Utilisateur non trouvé"
            ];

        } else {
            
            //  AUTHENTIFICATION OBLIGATOIRE

            if (!$token) {
                
                return [
                    "status" => false,
                    "code" => Response::HTTP_UNAUTHORIZED,
                    "message" => "Token manquant ou invalide"
                ];
            }
    
            $payload = $this->jwt->validateAndDecode($token);
    
            if (isset($payload['error'])) {
                return [
                    "status" => false,
                    "code" => Response::HTTP_UNAUTHORIZED,
                    "message" => $payload['error'] ?? "Token invalide"
                ];
            }

            // Support ancien format (shortcode + username) et nouveau format (sub + username)
            $userId = $payload['sub'] ?? null;
            $username = $payload['username'] ?? null;

            if (!$userId || !is_string($username) || $username === '') {
                return [
                    "status" => false,
                    "code" => Response::HTTP_UNAUTHORIZED,
                    "message" => "Token invalide"
                ];
            }

            // Check user existence
            $user = $userRepo->findOneBy([
                'username' => $username,
                'enabled' => true,
                'deleted' => false
            ]);
            if (!$user) {
                return [
                    "status" => false,
                    "code" => Response::HTTP_UNAUTHORIZED,
                    "message" => "Utilisateur non autorisé"
                ];
            }
    
            return [
                "status" => true,
                "code" => Response::HTTP_OK,
                "user" => $user,
                "shortcode" => $payload['shortcode'] ?? (string)$userId
            ];


        }

    }


    /**
     * Validate DTO / Entity
     */
    public function validateObject(object $object): array
    {
        $errors = $this->validator->validate($object);

        $messages = [];
        foreach ($errors as $error) {
            $messages[] = $error->getMessage();
        }

        return $messages;
    }


    public function success(mixed $data, string $operation, int $status=200): JsonResponse
    {

        $this->logger->info(
            "API : " . $operation,
            ['status' => $status]
        );

        return $this->json([
            'code' => "0",
            'message' => "Succès",
            'data' => $data
        ], $status);
    }


    public function error(string $message, mixed $data, string $operation, int $status): JsonResponse
    {
        $this->logger->error(
            "tag : " . $operation,
            ['status' => $status, 'message' => $message]
        );
        
        return $this->json([
            'code' => "1",
            'message' => $message,
            'errors' => $data
        ], $status);
    }

    public function getJsonData(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return is_array($data) ? $data : [];
    }

    protected function userHasAnyRole(User $user, array $roles): bool
    {
        return array_intersect($roles, $user->getRoles()) !== [];
    }

}