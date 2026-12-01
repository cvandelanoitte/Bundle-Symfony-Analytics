<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Entity;

/**
 * The app's user, as the visits and sign-ins refer to it: Doctrine resolves
 * it to the class of issl_analytics.user_class (resolve_target_entities).
 * That class need not implement it.
 */
interface TrackedUser
{
}
