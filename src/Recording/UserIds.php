<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Recording;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The id of a signed-in user, read from the Doctrine mapping of the app's
 * user class (issl_analytics.user_class): the bundle knows nothing else of it.
 */
final readonly class UserIds
{
    /**
     * @param class-string $userClass
     */
    public function __construct(
        private ManagerRegistry $doctrine,
        private string $userClass,
    ) {
    }

    /**
     * Null for nobody, or a user who is not one of the app's entities (a
     * token's own user, say).
     */
    public function idOf(?UserInterface $user): int|string|null
    {
        if (!$user instanceof $this->userClass) {
            return null;
        }
        $ids = $this->doctrine->getManagerForClass($this->userClass)?->getClassMetadata($this->userClass)->getIdentifierValues($user) ?? [];
        $id = array_values($ids)[0] ?? null;

        return \is_int($id) || \is_string($id) ? $id : null;
    }
}
