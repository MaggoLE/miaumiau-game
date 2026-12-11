<?php

namespace App\Entity;

use App\Account\Avatar;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity('email', message: 'Diese E-Mail-Adresse ist schon registriert.')]
#[UniqueEntity('playerNameCanonical', message: 'Dieser Spielername ist schon vergeben.', errorPath: 'playerName')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const string ROLE_PLAYER = 'ROLE_USER';
    public const string PLAYER_NAME_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N} _.-]*$/u';
    /** The seat name of a deleted account. Nobody can take it as a player name. */
    public const string DELETED_PLAYER_NAME = 'Gelöschter Spieler';
    public const string PLAYER_NAME_MESSAGE = 'Der Spielername darf Buchstaben, Ziffern, Leerzeichen und _ . - enthalten und muss mit einem Buchstaben oder einer Ziffer beginnen.';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 20)]
    #[Assert\Regex(self::PLAYER_NAME_PATTERN, message: self::PLAYER_NAME_MESSAGE)]
    private string $playerName = '';

    /** The player name in lower case, so that "Anna" and "anna" count as the same name */
    #[ORM\Column(length: 20, unique: true)]
    private string $playerNameCanonical = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column]
    private bool $verified = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    /** A new address that waits for its confirmation. Until then the old address stays valid. */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pendingEmail = null;

    /** @var array<string, string> the options of the avatar builder */
    #[ORM\Column(type: Types::JSON)]
    private array $avatar;

    /** File name of an uploaded avatar image, in the avatar directory */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $avatarImage = null;

    /** An admin allows the upload of an avatar image. */
    #[ORM\Column]
    private bool $avatarUploadAllowed = false;

    /** An admin has blocked the account: no login, and open sessions end. */
    #[ORM\Column]
    private bool $disabled = false;

    /** The last sign of life of an open page of the player, see Presence */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    /** The running game on the page that sent the last sign of life */
    #[ORM\Column(length: 36, nullable: true)]
    private ?string $presenceGameId = null;

    /** The lobby lists the player with the online status. The player can turn it off in the profile. */
    #[ORM\Column(options: ['default' => true])]
    private bool $showPresence = true;

    public function __construct(\DateTimeImmutable $createdAt, ?Avatar $avatar = null)
    {
        $this->id = Uuid::v7();
        $this->createdAt = $createdAt;
        $this->avatar = ($avatar ?? Avatar::random())->toArray();
    }

    public static function canonicalName(string $playerName): string
    {
        return mb_strtolower(trim($playerName));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = mb_strtolower(trim((string) $email));
    }

    public function getPlayerName(): string
    {
        return $this->playerName;
    }

    public function setPlayerName(?string $playerName): void
    {
        $this->playerName = trim((string) $playerName);
        $this->playerNameCanonical = self::canonicalName($this->playerName);
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, self::ROLE_PLAYER]));
    }

    public function isAdmin(): bool
    {
        return \in_array(self::ROLE_ADMIN, $this->roles, true);
    }

    public function setAdmin(bool $admin): void
    {
        $this->roles = $admin ? [self::ROLE_ADMIN] : [];
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function markVerified(): void
    {
        $this->verified = true;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(\DateTimeImmutable $lastLoginAt): void
    {
        $this->lastLoginAt = $lastLoginAt;
    }

    #[Assert\Callback]
    public function validateReservedName(ExecutionContextInterface $context): void
    {
        if (self::canonicalName($this->playerName) === self::canonicalName(self::DELETED_PLAYER_NAME)) {
            $context->buildViolation('Dieser Spielername ist schon vergeben.')->atPath('playerName')->addViolation();
        }
    }

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function setPendingEmail(?string $email): void
    {
        $this->pendingEmail = null === $email ? null : mb_strtolower(trim($email));
    }

    /**
     * Makes the pending address the email address. The link came to that address, so it works.
     */
    public function confirmPendingEmail(): void
    {
        if (null !== $this->pendingEmail) {
            $this->email = $this->pendingEmail;
            $this->pendingEmail = null;
            $this->verified = true;
        }
    }

    public function getAvatar(): Avatar
    {
        return Avatar::fromArray($this->avatar);
    }

    public function setAvatar(Avatar $avatar): void
    {
        $this->avatar = $avatar->toArray();
    }

    public function getAvatarImage(): ?string
    {
        return $this->avatarImage;
    }

    public function setAvatarImage(?string $avatarImage): void
    {
        $this->avatarImage = $avatarImage;
    }

    /**
     * The uploaded image counts only while the upload is allowed.
     */
    public function shownAvatarImage(): ?string
    {
        return $this->avatarUploadAllowed ? $this->avatarImage : null;
    }

    public function isDisabled(): bool
    {
        return $this->disabled;
    }

    public function setDisabled(bool $disabled): void
    {
        $this->disabled = $disabled;
    }

    public function isAvatarUploadAllowed(): bool
    {
        return $this->avatarUploadAllowed;
    }

    public function setAvatarUploadAllowed(bool $allowed): void
    {
        $this->avatarUploadAllowed = $allowed;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function getPresenceGameId(): ?string
    {
        return $this->presenceGameId;
    }

    public function setPresence(?\DateTimeImmutable $lastSeenAt, ?string $gameId): void
    {
        $this->lastSeenAt = $lastSeenAt;
        $this->presenceGameId = $gameId;
    }

    public function isShowPresence(): bool
    {
        return $this->showPresence;
    }

    public function setShowPresence(bool $showPresence): void
    {
        $this->showPresence = $showPresence;
    }

    /**
     * The session stores the user without the password hash.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}
