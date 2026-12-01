<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Dashboard\Model;

/**
 * Figures per day of the period, under their keys ("human", "login"…): a
 * day without any has 0.
 */
final readonly class DailySeries
{
    /**
     * @param list<\DateTimeImmutable> $days   Each day of the period, at midnight UTC
     * @param array<string, list<int>> $values Per key, one figure a day
     */
    public function __construct(
        public array $days,
        public array $values,
    ) {
    }

    /**
     * @return list<int>
     */
    public function of(string $key): array
    {
        return $this->values[$key] ?? [];
    }

    /**
     * The sum over the period of a key, or of every key.
     */
    public function total(?string $key = null): int
    {
        $series = null === $key ? $this->values : [$this->of($key)];

        return array_sum(array_map(array_sum(...), $series));
    }
}
