<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Traffic;

/**
 * Who sent a request, from what it declares about itself.
 */
enum TrafficClass: string
{
    case Human = 'human';
    case Bot = 'bot';
    case Ai = 'ai';
}
