<?php
namespace App\Security;

use App\Service\JWTService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class JWTAuthenticator extends AbstractAuthenticator
{
    private JWTService $jwtService;
    private EntityManagerInterface $entityManager;

    public function __construct(JWTService $jwtService, EntityManagerInterface $entityManager)
    {
        $this->jwtService = $jwtService;
        $this->entityManager = $entityManager;
    }

    public function supports(Request $request): ?bool
    {
        return $request->headers->has('Authorization');
    }

    public function authenticate(Request $request): Passport
    {
        $authorizationHeader = $request->headers->get('Authorization');
        
        if (!$authorizationHeader || !preg_match('/^Bearer\s+(.*)$/i', $authorizationHeader, $matches)) {
            throw new AuthenticationException('No JWT token found');
        }
        
        $token = $matches[1];
        
        try {
            $payload = $this->jwtService->decodeToken($token);
            $email = $payload['email'] ?? null;
            
            if (!$email) {
                throw new AuthenticationException('Invalid JWT token');
            }
            
            return new SelfValidatingPassport(new UserBadge($email));
        } catch (\Exception $e) {
            throw new AuthenticationException('Invalid JWT token: ' . $e->getMessage());
        }
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNAUTHORIZED);
    }
}