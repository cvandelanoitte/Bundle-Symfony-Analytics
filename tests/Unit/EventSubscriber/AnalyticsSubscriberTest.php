<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Tests\Unit\EventSubscriber;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Issl\AnalyticsBundle\EventSubscriber\AnalyticsSubscriber;
use Issl\AnalyticsBundle\Recording\AnalyticsRecorder;
use Issl\AnalyticsBundle\Recording\UserIds;
use Issl\AnalyticsBundle\Traffic\TrafficClassifier;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class AnalyticsSubscriberTest extends TestCase
{
    public function testKeepsTheVisitAsAnonymousWhenTheUserCannotBeRead(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('insert')->with('analytics_visit', self::callback(static fn (array $row): bool => null === $row['user_id'] && '/' === $row['path']));
        $recorder = new AnalyticsRecorder($connection, new TrafficClassifier(), new UserIds($this->createStub(ManagerRegistry::class), \stdClass::class), new MockClock(), null, 'secret');
        // The token read once the response is sent, through a session that is gone.
        $security = new Security(new ServiceLocator(['security.token_storage' => static fn (): never => throw new \LogicException('The session is gone.')]));

        (new AnalyticsSubscriber($recorder, $security, null, []))->onTerminate(new TerminateEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), new Response()));
    }
}
