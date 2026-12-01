<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\QuoteStrategy;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The app's user table and columns, as the queries name them: read from the
 * Doctrine mapping of issl_analytics.user_class, and quoted as Doctrine does
 * (a table mapped as `user`, a keyword, is).
 */
final readonly class UserTable
{
    /**
     * @param class-string $userClass
     * @param string       $nameField    The field shown in the recent sign-ins
     * @param ?string      $createdField The field of the creation date, for the new accounts
     */
    public function __construct(
        private ManagerRegistry $doctrine,
        private string $userClass,
        private string $nameField,
        private ?string $createdField,
    ) {
    }

    public function table(): string
    {
        [$metadata, $quotes, $platform] = $this->mapping();

        return $quotes->getTableName($metadata, $platform);
    }

    public function id(): string
    {
        return $this->column($this->mapping()[0]->getSingleIdentifierFieldName());
    }

    public function name(): string
    {
        return $this->column($this->nameField);
    }

    /**
     * Null when the users have no creation date: there are no new accounts.
     */
    public function created(): ?string
    {
        return null === $this->createdField ? null : $this->column($this->createdField);
    }

    private function column(string $field): string
    {
        [$metadata, $quotes, $platform] = $this->mapping();

        return $quotes->getColumnName($field, $metadata, $platform);
    }

    /**
     * @return array{ClassMetadata<object>, QuoteStrategy, AbstractPlatform}
     */
    private function mapping(): array
    {
        $manager = $this->doctrine->getManagerForClass($this->userClass);
        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('"%s" is no Doctrine ORM entity: set issl_analytics.user_class to the app\'s user entity.', $this->userClass));
        }

        return [$manager->getClassMetadata($this->userClass), $manager->getConfiguration()->getQuoteStrategy(), $manager->getConnection()->getDatabasePlatform()];
    }
}
