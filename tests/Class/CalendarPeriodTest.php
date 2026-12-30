<?php

namespace Wexample\PhpDate\Tests\Class;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wexample\PhpDate\Class\CalendarPeriod;
use Wexample\PhpDate\Enum\DatePrecision;

class CalendarPeriodTest extends TestCase
{
    private static function at(
        string $date,
        string $zone = 'Europe/Paris'
    ): DateTimeImmutable {
        return new DateTimeImmutable($date, new DateTimeZone($zone));
    }

    public static function isoProvider(): array
    {
        return [
            'a year' => ['2027', CalendarPeriod::year(2027)],
            'years' => ['1914/1918', CalendarPeriod::years(1914, 1918)],
            'a month' => ['2027-02', CalendarPeriod::month(self::at('2027-02-28'))],
            'a day' => ['2027-04-11', CalendarPeriod::day(self::at('2027-04-11 23:30'))],
            'days' => ['2022-04-10/2022-04-24', CalendarPeriod::days(self::at('2022-04-10'), self::at('2022-04-24'))],
            'going on' => ['2022-05-14/..', CalendarPeriod::days(self::at('2022-05-14'), null)],
            'start unknown' => ['../1969', CalendarPeriod::years(null, 1969)],
            'a moment' => ['2027-04-11T20:00:00+02:00[Europe/Paris]', CalendarPeriod::moment(self::at('2027-04-11 20:00'))],
            'zone of the start' => [
                '2027-01-11T09:00:00+01:00[Europe/Paris]/2027-01-11T10:00:00+01:00[Europe/Paris]',
                CalendarPeriod::times(self::at('2027-01-11 09:00'), self::at('2027-01-11 09:00', 'UTC')),
            ],
            'an offset names no place' => ['2027-04-11T18:00:00+00:00[UTC]', CalendarPeriod::moment(new DateTimeImmutable('2027-04-11T20:00:00+02:00'))],
            'floating' => ['2027-01-01T00:00:00', CalendarPeriod::floating(self::at('2027-01-01'), self::at('2027-01-01'))],
        ];
    }

    #[DataProvider('isoProvider')]
    public function testIso(
        string $expected,
        CalendarPeriod $period
    ): void {
        $this->assertSame($expected, $period->toIso());
        // Kept as the clock reads it, it comes back the same.
        $this->assertSame($expected, CalendarPeriod::fromClock($period->start, $period->end, $period->precision, $period->timeZone)->toIso());
    }

    public function testDayEndsOnTheNext(): void
    {
        $period = CalendarPeriod::day(self::at('2024-02-29'));

        $this->assertSame('2024-03-01', $period->end->format('Y-m-d'));
        $this->assertSame('2024-02-29', $period->getLast()->format('Y-m-d'));
        $this->assertNull($period->getStartInstant());
        $this->assertFalse($period->isTimed());
    }

    public function testClockStaysWhenTheOffsetChanges(): void
    {
        $clock = static fn (string $day): CalendarPeriod => CalendarPeriod::fromClock(self::at($day.' 09:00', 'UTC'), null, DatePrecision::Time, 'Europe/Paris');

        $this->assertSame('08:00', $clock('2027-01-11')->getStartInstant()->format('H:i'));
        $this->assertSame('07:00', $clock('2027-07-11')->getStartInstant()->format('H:i'));
    }

    public function testInAnotherZone(): void
    {
        $call = CalendarPeriod::times(self::at('2027-04-11 20:00', 'Europe/Paris'), self::at('2027-04-11 21:00', 'Europe/Paris'));
        $there = $call->in(new DateTimeZone('America/New_York'));

        $this->assertSame('2027-04-11T14:00:00-04:00[America/New_York]/2027-04-11T15:00:00-04:00[America/New_York]', $there->toIso());
        $this->assertEquals($call->getStartInstant(), $there->getStartInstant());

        $day = CalendarPeriod::day(self::at('2027-04-11', 'UTC'));
        $this->assertSame('2027-04-11', $day->in(new DateTimeZone('America/New_York'))->toIso());
    }

    public static function clockChangeProvider(): array
    {
        return [
            'read twice, the first' => ['2026-10-25 02:30', 'Europe/Paris', '2026-10-25 00:30'],
            'before it' => ['2026-10-25 01:59', 'Europe/Paris', '2026-10-24 23:59'],
            'after it' => ['2026-10-25 03:00', 'Europe/Paris', '2026-10-25 02:00'],
            'the day after' => ['2026-10-26 00:30', 'Europe/Paris', '2026-10-25 23:30'],
            'never read, an hour later' => ['2026-03-29 02:30', 'Europe/Paris', '2026-03-29 01:30'],
            'half an hour only' => ['2026-04-05 01:45', 'Australia/Lord_Howe', '2026-04-04 14:45'],
            'across the Atlantic' => ['2026-11-01 01:30', 'America/New_York', '2026-11-01 05:30'],
        ];
    }

    #[DataProvider('clockChangeProvider')]
    public function testClockChange(
        string $clock,
        string $zone,
        string $utc
    ): void {
        $period = CalendarPeriod::fromClock(self::at($clock, 'UTC'), null, DatePrecision::Time, $zone);

        $this->assertSame($utc, $period->getStartInstant()->format('Y-m-d H:i'));
    }

    public function testOverlaps(): void
    {
        $morning = CalendarPeriod::times(self::at('2027-01-11 09:00'), self::at('2027-01-11 10:00'));

        $this->assertTrue($morning->overlaps(self::at('2027-01-11 09:30'), self::at('2027-01-11 12:00')));
        $this->assertFalse($morning->overlaps(self::at('2027-01-11 10:00'), self::at('2027-01-11 12:00')));
        $this->assertFalse($morning->overlaps(self::at('2027-01-11 08:00'), self::at('2027-01-11 09:00')));
        // The same instants, told from elsewhere.
        $this->assertTrue($morning->overlaps(self::at('2027-01-11 03:30', 'America/New_York'), self::at('2027-01-11 04:00', 'America/New_York')));

        $moment = CalendarPeriod::moment(self::at('2027-01-11 09:00'));
        $this->assertTrue($moment->overlaps(self::at('2027-01-11 09:00'), self::at('2027-01-11 10:00')));
        $this->assertFalse($moment->overlaps(self::at('2027-01-11 08:00'), self::at('2027-01-11 09:00')));

        // A day is that day for whoever asks, wherever they stand.
        $day = CalendarPeriod::day(self::at('2027-01-11'));
        foreach (['Pacific/Auckland', 'America/Los_Angeles'] as $zone) {
            $this->assertTrue($day->overlaps(self::at('2027-01-11 00:00', $zone), self::at('2027-01-12 00:00', $zone)));
            $this->assertFalse($day->overlaps(self::at('2027-01-12 00:00', $zone), self::at('2027-01-13 00:00', $zone)));
        }

        $this->assertTrue(CalendarPeriod::days(self::at('2022-05-14'), null)->overlaps(self::at('2030-01-01'), self::at('2030-01-02')));
    }

    public function testContains(): void
    {
        $days = CalendarPeriod::days(self::at('2022-04-10'), self::at('2022-04-24'));

        $this->assertTrue($days->contains(self::at('2022-04-24 23:59')));
        $this->assertFalse($days->contains(self::at('2022-04-25 00:00')));
        $this->assertTrue(CalendarPeriod::moment(self::at('2027-01-11 09:00'))->contains(self::at('2027-01-11 08:00', 'UTC')));
    }

    public static function invalidProvider(): array
    {
        return [
            'nothing known' => [static fn () => CalendarPeriod::days(null, null)],
            'ends before it starts' => [static fn () => CalendarPeriod::years(1918, 1914)],
            'a day in a zone' => [static fn () => CalendarPeriod::fromClock(self::at('2027-01-01'), null, DatePrecision::Day, 'Europe/Paris')],
        ];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalid(callable $build): void
    {
        $this->expectException(InvalidArgumentException::class);
        $build();
    }
}
