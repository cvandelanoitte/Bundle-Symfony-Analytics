<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Issl\AnalyticsBundle\Tests\Support\Entity\TestUser;

/**
 * The test kernel's database: its schema made anew, the users added, the
 * rows read.
 */
trait Database
{
    private static function resetDatabase(): void
    {
        $manager = self::entityManager();
        $tool = new SchemaTool($manager);
        $metadata = $manager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    /**
     * @param list<string> $roles
     */
    private static function user(string $username, string $createdAt = '2026-01-01 10:00:00', array $roles = ['ROLE_USER']): TestUser
    {
        $user = new TestUser($username, new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC')), $roles);
        self::entityManager()->persist($user);
        self::entityManager()->flush();

        return $user;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(string $table): array
    {
        return self::connection()->fetchAllAssociative("SELECT * FROM {$table} ORDER BY id");
    }

    private static function entityManager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
