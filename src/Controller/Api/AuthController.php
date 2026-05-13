<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Entity\Device;
use App\Service\JWTService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Security;

class AuthController extends AbstractController
{
    private int $maxDevices = 5;

    #[Route('/api/login', methods: ['POST'])]
    public function login(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        JWTService $jwtService
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['email']) || !isset($data['password'])) {
            return $this->json(['error' => 'Email and password required'], 400);
        }
        
        $user = $entityManager
            ->getRepository(User::class)
            ->findOneBy(['email' => $data['email']]);
        
        if (!$user || !$passwordHasher->isPasswordValid($user, $data['password'])) {
            return $this->json(['error' => 'Invalid credentials'], 401);
        }
        
        $accessToken = $jwtService->createAccessToken($user);
        $refreshToken = $jwtService->createRefreshToken();
        $device = $this->createDevice($user, $request, $refreshToken, $entityManager);
        
        return $this->json([
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'device_id' => $device->getId()
        ]);
    }
    
    #[Route('/api/token/refresh', methods: ['POST'])]
    public function refresh(
        Request $request,
        EntityManagerInterface $entityManager,
        JWTService $jwtService
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['refresh_token'])) {
            return $this->json(['error' => 'Refresh token required'], 400);
        }
        
        $device = $entityManager
            ->getRepository(Device::class)
            ->findOneBy(['refreshToken' => $data['refresh_token']]);
        
        if (!$device) {
            return $this->json(['error' => 'Invalid refresh token'], 401);
        }
        
        $oldRefreshToken = $device->getRefreshToken();
        
        if ($device->getIsRevoked()) {
            return $this->json(['error' => 'Device revoked'], 401);
        }
        
        if ($device->isExpired()) {
            $device->setIsRevoked(true);
            $entityManager->flush();
            return $this->json(['error' => 'Refresh token expired'], 401);
        }
        
        // Обнаружение кражи токена
        if ($oldRefreshToken !== $data['refresh_token']) {
            $device->setIsCompromised(true);
            $this->revokeAllUserTokens($device->getUser(), $entityManager);
            $entityManager->flush();
            return $this->json(['error' => 'Token compromised - all sessions revoked'], 401);
        }
        
        $newRefreshToken = $jwtService->createRefreshToken();
        $device->setRefreshToken($newRefreshToken);
        $device->setExpiresAt((new \DateTime())->modify('+7 days'));
        $device->setLastUsedAt(new \DateTime());
        $entityManager->flush();
        
        $newAccessToken = $jwtService->createAccessToken($device->getUser());
        
        return $this->json([
            'access_token' => $newAccessToken,
            'refresh_token' => $newRefreshToken,
            'device_id' => $device->getId()
        ]);
    }
    
    #[Route('/api/logout', methods: ['POST'])]
    public function logout(
        Request $request,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['refresh_token'])) {
            return $this->json(['error' => 'Refresh token required'], 400);
        }
        
        $device = $entityManager
            ->getRepository(Device::class)
            ->findOneBy(['refreshToken' => $data['refresh_token']]);
        
        if ($device) {
            $device->setIsRevoked(true);
            $entityManager->flush();
        }
        
        return $this->json(['message' => 'Logged out successfully']);
    }
    
    #[Route('/api/devices', methods: ['GET'])]
    public function getDevices(
        EntityManagerInterface $entityManager,
        Security $security
    ): JsonResponse {
        $user = $security->getUser();
        
        if (!$user) {
            return $this->json(['error' => 'User not found'], 404);
        }
        
        $devices = $entityManager
            ->getRepository(Device::class)
            ->findBy(['user' => $user, 'isRevoked' => false]);
        
        $devicesData = array_map(function(Device $device) {
            return [
                'id' => $device->getId(),
                'ip' => $device->getIp(),
                'userAgent' => $device->getUserAgent(),
                'lastUsedAt' => $device->getLastUsedAt()?->format('Y-m-d H:i:s'),
                'isCompromised' => $device->getIsCompromised()
            ];
        }, $devices);
        
        return $this->json($devicesData);
    }
    
    

    #[Route('/api/change-password', methods: ['POST'])]
public function changePassword(
    Request $request,
    UserPasswordHasherInterface $passwordHasher,
    EntityManagerInterface $entityManager,
    Security $security
): JsonResponse {
    $user = $security->getUser();
    
    // ВОТ ЭТА ПРОВЕРКА - решение всех проблем
    if (!$user instanceof User) {
        return $this->json(['error' => 'User not authenticated'], 401);
    }
    
    $data = json_decode($request->getContent(), true);
    
    if (!isset($data['old_password']) || !isset($data['new_password'])) {
        return $this->json(['error' => 'Old and new password required'], 400);
    }
    
    if (!$passwordHasher->isPasswordValid($user, $data['old_password'])) {
        return $this->json(['error' => 'Invalid old password'], 401);
    }
    
    // Смена пароля
    $hashedPassword = $passwordHasher->hashPassword($user, $data['new_password']);
    $user->setPassword($hashedPassword);
    $this->revokeAllUserTokens($user, $entityManager);
    $entityManager->flush();
    
    return $this->json(['message' => 'Password changed, all devices logged out']);
}

    private function createDevice(User $user, Request $request, string $refreshToken, EntityManagerInterface $entityManager): Device
    {
        $devicesCount = $entityManager
            ->getRepository(Device::class)
            ->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where('d.user = :user')
            ->andWhere('d.isRevoked = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
        
        if ($devicesCount >= $this->maxDevices) {
            $oldestDevice = $entityManager
                ->getRepository(Device::class)
                ->createQueryBuilder('d')
                ->where('d.user = :user')
                ->andWhere('d.isRevoked = false')
                ->setParameter('user', $user)
                ->orderBy('d.lastUsedAt', 'ASC')
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();
            
            if ($oldestDevice) {
                $entityManager->remove($oldestDevice);
                $entityManager->flush();
            }
        }
        
        $device = new Device();
        $device->setId(bin2hex(random_bytes(16)));
        $device->setUser($user);
        $device->setUserAgent($request->headers->get('User-Agent', 'unknown'));
        $device->setIp($request->getClientIp() ?? '0.0.0.0');
        $device->setRefreshToken($refreshToken);
        $device->setExpiresAt((new \DateTime())->modify('+7 days'));
        $device->setLastUsedAt(new \DateTime());
        $device->setIsRevoked(false);
        $device->setIsCompromised(false);
        
        $entityManager->persist($device);
        $entityManager->flush();
        
        return $device;
    }
    
    private function revokeAllUserTokens(User $user, EntityManagerInterface $entityManager): void
    {
        $devices = $entityManager
            ->getRepository(Device::class)
            ->findBy(['user' => $user]);
        
        foreach ($devices as $device) {
            $device->setIsRevoked(true);
        }
        
        $entityManager->flush();
    }
}