<?php
namespace App\Service;

use App\Entity\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class JWTService
{
    private string $secretKey;
    private int $tokenTTL;

    public function __construct(string $secretKey, int $tokenTTL)
    {
        $this->secretKey = $secretKey;
        $this->tokenTTL = $tokenTTL;
    }

    public function createAccessToken(User $user): string
    {
        $payload = [
            'sub' => $user->getId(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
            'iat' => time(),
            'exp' => time() + $this->tokenTTL
        ];

        return JWT::encode($payload, $this->secretKey, 'HS256');
    }

    public function decodeToken(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secretKey, 'HS256'));
            return (array) $decoded;
        } catch (\Exception $e) {
            throw new \Exception('Invalid token');
        }
    }

    public function createRefreshToken(): string
    {
        return password_hash(bin2hex(random_bytes(64)), PASSWORD_BCRYPT);
    }
}