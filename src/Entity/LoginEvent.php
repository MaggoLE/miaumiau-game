<?php

namespace App\Entity;

use App\Repository\LoginEventRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One login or failed login attempt of a user, for the admin area.
 */
#[ORM\Entity(repositoryClass: LoginEventRepository::class)]
#[ORM\Index(fields: ['user', 'occurredAt'])]
#[ORM\Index(fields: ['occurredAt'])]
class LoginEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column]
        private \DateTimeImmutable $occurredAt,
        #[ORM\Column]
        private bool $success,
        /** Anonymized: the last byte of an IPv4 address and the last 10 bytes of an IPv6 address are 0 */
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ipAddress,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $userAgent,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }
}
