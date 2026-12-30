<?php

namespace Wexample\PhpDate\Class;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Wexample\PhpDate\Enum\DatePrecision;

/**
 * When something takes place, as calendars write it (iCalendar, RFC 5545;
 * JSCalendar, RFC 8984): from a start to an end it does not include, so that
 * what ends when another begins does not overlap it, and a single day ends on
 * the next.
 *
 * Both are what a clock on the spot reads, with the time zone of the spot: a
 * meeting set for 9:00 in Paris stays at 9:00 whatever becomes of its offset.
 * Its instant is worked out from them. Without a zone it is at that time
 * wherever one stands. A date known to the day, the month or the year
 * (ISO 8601-2) is of no zone.
 *
 * A null start or end is not known, or not come yet; one of the two is.
 */
final readonly class CalendarPeriod
{
    /** Carries what the clock reads when no zone is told: not a zone of the period. */
    private const string CARRIER = 'UTC';

    private function __construct(
        /** What the clock reads at the start. */
        public ?DateTimeImmutable $start,
        /** What the clock reads at the end, which is no longer of the period. */
        public ?DateTimeImmutable $end,
        public DatePrecision $precision,
        /** An IANA identifier, `Europe/Paris`. */
        public ?string $timeZone = null,
    ) {
        if (null === $start && null === $end) {
            throw new InvalidArgumentException('A period has a start or an end.');
        }

        if (null !== $start && null !== $end && $end < $start) {
            throw new InvalidArgumentException(sprintf('A period cannot end on %s before it starts on %s.', $end->format(DATE_ATOM), $start->format(DATE_ATOM)));
        }
    }

    public static function year(int $year): self
    {
        return self::years($year, $year);
    }

    /** From a year to another, both included. */
    public static function years(
        ?int $first,
        ?int $last
    ): self {
        $toDate = static fn (?int $year): ?DateTimeImmutable => null === $year ? null : new DateTimeImmutable(sprintf('%04d-01-01', $year));

        return self::dated($toDate($first), $toDate($last), DatePrecision::Year);
    }

    public static function month(DateTimeInterface $month): self
    {
        return self::months($month, $month);
    }

    /** From a month to another, both included. */
    public static function months(
        ?DateTimeInterface $first,
        ?DateTimeInterface $last
    ): self {
        return self::dated($first, $last, DatePrecision::Month);
    }

    public static function day(DateTimeInterface $day): self
    {
        return self::days($day, $day);
    }

    /** From a day to another, both included. */
    public static function days(
        ?DateTimeInterface $first,
        ?DateTimeInterface $last
    ): self {
        return self::dated($first, $last, DatePrecision::Day);
    }

    /** A moment that does not last. */
    public static function moment(DateTimeInterface $moment): self
    {
        return self::times($moment, $moment);
    }

    /**
     * From a time to another, in the zone of the start. An offset alone (`+02:00`)
     * names no place, and does not say what its clocks will read next season: such
     * a time is kept in UTC.
     */
    public static function times(
        ?DateTimeInterface $start,
        ?DateTimeInterface $end
    ): self {
        $zone = ($start ?? $end)?->getTimezone();
        $name = $zone && in_array($zone->getName(), DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $zone->getName()
            : 'UTC';
        $toZone = static fn (?DateTimeInterface $date): ?DateTimeImmutable => null === $date
            ? null
            : DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone($name));

        return new self($toZone($start), $toZone($end), DatePrecision::Time, $name);
    }

    /** At that time wherever one stands: what the clocks of both read, their zone left out. */
    public static function floating(
        ?DateTimeInterface $start,
        ?DateTimeInterface $end
    ): self {
        return self::fromClock($start, $end, DatePrecision::Time);
    }

    /**
     * From what the clock reads, the end not included: how a period is kept, and
     * read back. A time the clocks read twice, the night they go back, is the
     * first of the two.
     */
    public static function fromClock(
        ?DateTimeInterface $start,
        ?DateTimeInterface $end,
        DatePrecision $precision,
        ?string $timeZone = null
    ): self {
        if (DatePrecision::Time !== $precision && null !== $timeZone) {
            throw new InvalidArgumentException('A date known to the '.$precision->value.' is of no time zone.');
        }

        $zone = new DateTimeZone($timeZone ?? self::CARRIER);
        $read = static fn (?DateTimeInterface $date): ?DateTimeImmutable => null === $date
            ? null
            : $precision->floor(self::readClock($date->format('Y-m-d H:i:s'), $zone));

        return new self($read($start), $read($end), $precision, $timeZone);
    }

    /** Whether it is known to the time, and not only to the day or less. */
    public function isTimed(): bool
    {
        return DatePrecision::Time === $this->precision;
    }

    /** The last year, month or day of it, which it includes; its end when it is timed. */
    public function getLast(): ?DateTimeImmutable
    {
        return null === $this->end ? null : $this->precision->step($this->end, -1);
    }

    /** The same one as the clocks of $timeZone read it: how it is shown elsewhere. One of no zone reads the same everywhere. */
    public function in(DateTimeZone $timeZone): self
    {
        return null === $this->timeZone
            ? $this
            : self::times($this->start?->setTimezone($timeZone), $this->end?->setTimezone($timeZone));
    }

    /** The start as an instant, in UTC; null when unknown, or of no zone. */
    public function getStartInstant(): ?DateTimeImmutable
    {
        return $this->toInstant($this->start);
    }

    /** The end as an instant, in UTC; null when unknown, or of no zone. */
    public function getEndInstant(): ?DateTimeImmutable
    {
        return $this->toInstant($this->end);
    }

    /**
     * Whether some of it falls from $from to $to, $to not included. One of no zone
     * is compared to what the clocks of $from and $to read. An unknown start or
     * end does not exclude it.
     */
    public function overlaps(
        DateTimeInterface $from,
        DateTimeInterface $to
    ): bool {
        [$from, $to] = [$this->toComparable($from), $this->toComparable($to)];

        return (null === $this->start || $this->start < $to)
            // What does not last ends where it starts: it is there all the same.
            && (null === $this->end || $this->end > $from || (null !== $this->start && $this->start >= $from));
    }

    /** Whether it is under way at $date. An unknown start or end does not exclude it. */
    public function contains(DateTimeInterface $date): bool
    {
        $date = $this->toComparable($date);

        return (null === $this->start || $this->start <= $date)
            && (null === $this->end || $this->end > $date || $this->start == $date);
    }

    /**
     * As ISO 8601 writes it: `2027`, `2027-04-11/2027-04-25` — both days
     * included —, `2027-04-11T20:00:00+02:00[Europe/Paris]`; `..` for a bound
     * nobody knows.
     */
    public function toIso(): string
    {
        $start = $this->formatBound($this->start);
        $last = $this->formatBound($this->getLast());

        return $start === $last ? $start : $start.'/'.$last;
    }

    /** The first moment the clocks of a zone read $clock: PHP gives the second when they read it twice. */
    private static function readClock(
        string $clock,
        DateTimeZone $zone
    ): DateTimeImmutable {
        $date = new DateTimeImmutable($clock, $zone);
        $before = $zone->getOffset($date->modify('-1 day'));
        $first = $date->setTimestamp($date->getTimestamp() + $date->getOffset() - $before);

        return $first < $date && $first->format('Y-m-d H:i:s') === $clock ? $first : $date;
    }

    private static function dated(
        ?DateTimeInterface $first,
        ?DateTimeInterface $last,
        DatePrecision $precision
    ): self {
        $end = null === $last ? null : $precision->step(new DateTimeImmutable($last->format('Y-m-d')), 1);

        return self::fromClock($first, $end, $precision);
    }

    private function toInstant(?DateTimeImmutable $date): ?DateTimeImmutable
    {
        return null === $this->timeZone ? null : $date?->setTimezone(new DateTimeZone('UTC'));
    }

    private function toComparable(DateTimeInterface $date): DateTimeImmutable
    {
        return null === $this->timeZone
            ? new DateTimeImmutable($date->format('Y-m-d H:i:s'), new DateTimeZone(self::CARRIER))
            : DateTimeImmutable::createFromInterface($date);
    }

    private function formatBound(?DateTimeImmutable $date): string
    {
        if (null === $date) {
            return '..';
        }

        return $date->format($this->precision->getFormat())
            .(null === $this->timeZone ? '' : $date->format('P').'['.$this->timeZone.']');
    }
}
