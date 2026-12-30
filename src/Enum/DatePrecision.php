<?php

namespace Wexample\PhpDate\Enum;

use DateTimeImmutable;

/**
 * How far a date is known: to the time, to the day — a whole day, of no time
 * zone —, or only to its month or its year.
 */
enum DatePrecision: string
{
    case Year = 'year';
    case Month = 'month';
    case Day = 'day';
    case Time = 'time';

    /** ISO 8601, cut where the knowledge stops: `2027`, `2027-04`, `2027-04-11`. */
    public function getFormat(): string
    {
        return match ($this) {
            self::Year => 'Y',
            self::Month => 'Y-m',
            self::Day => 'Y-m-d',
            self::Time => 'Y-m-d\TH:i:s',
        };
    }

    /** The beginning of the year, month or day $date is in; a time is its own. */
    public function floor(DateTimeImmutable $date): DateTimeImmutable
    {
        return match ($this) {
            self::Year => $date->modify('first day of january')->setTime(0, 0),
            self::Month => $date->modify('first day of this month')->setTime(0, 0),
            self::Day => $date->setTime(0, 0),
            self::Time => $date,
        };
    }

    /** The beginning of the $steps-th year, month or day after $date's; a time has none. */
    public function step(
        DateTimeImmutable $date,
        int $steps
    ): DateTimeImmutable {
        return self::Time === $this
            ? $date
            : $this->floor($date)->modify(sprintf('%+d %s', $steps, $this->value));
    }
}
