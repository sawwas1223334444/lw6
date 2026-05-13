<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: 'App\Repository\DeviceRepository')]
#[ORM\Table(name: 'devices')]
class Device
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\Column(type: 'text')]
    private ?string $userAgent = null;

    #[ORM\Column(type: 'string', length: 45)]
    private ?string $ip = null;

    #[ORM\Column(type: 'string', length: 255)]
    private ?string $refreshToken = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $expiresAt = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isRevoked = false;

    #[ORM\Column(type: 'boolean')]
    private bool $isCompromised = false;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $lastUsedAt = null;

    public function getId(): ?string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getUser(): ?User { return $this->user; }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function getUserAgent(): ?string { return $this->userAgent; }
    public function setUserAgent(string $userAgent): self { $this->userAgent = $userAgent; return $this; }
    public function getIp(): ?string { return $this->ip; }
    public function setIp(string $ip): self { $this->ip = $ip; return $this; }
    public function getRefreshToken(): ?string { return $this->refreshToken; }
    public function setRefreshToken(string $refreshToken): self { $this->refreshToken = $refreshToken; return $this; }
    public function getExpiresAt(): ?\DateTimeInterface { return $this->expiresAt; }
    public function setExpiresAt(\DateTimeInterface $expiresAt): self { $this->expiresAt = $expiresAt; return $this; }
    public function getIsRevoked(): bool { return $this->isRevoked; }
    public function setIsRevoked(bool $isRevoked): self { $this->isRevoked = $isRevoked; return $this; }
    public function getIsCompromised(): bool { return $this->isCompromised; }
    public function setIsCompromised(bool $isCompromised): self { $this->isCompromised = $isCompromised; return $this; }
    public function getLastUsedAt(): ?\DateTimeInterface { return $this->lastUsedAt; }
    public function setLastUsedAt(\DateTimeInterface $lastUsedAt): self { $this->lastUsedAt = $lastUsedAt; return $this; }
    
    public function isExpired(): bool
    {
        return new \DateTime() > $this->expiresAt;
    }
}