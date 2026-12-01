<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Support\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An app's user: in the table "user", a keyword, and under Doctrine's default
 * naming strategy (its creation date in "createdAt", folded by PostgreSQL),
 * so that the queries must take the names from the mapping.
 */
#[ORM\Entity]
#[ORM\Table(name: '`user`')]
class TestUser implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        private string $username,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(type: Types::JSON)]
        private array $roles = ['ROLE_USER'],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUserIdentifier(): string
    {
        return '' === $this->username ? 'nobody' : $this->username;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function eraseCredentials(): void
    {
    }
}
