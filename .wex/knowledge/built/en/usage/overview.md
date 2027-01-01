# Dates

`wexample/php-date` holds what any application does with dates, whatever its framework.

## A period of a calendar

`CalendarPeriod` says when something takes place, the way calendars write it (iCalendar, RFC 5545; JSCalendar, RFC 8984). Build it from what is known, first and last included:

```php
CalendarPeriod::year(2027);
CalendarPeriod::month($april);
CalendarPeriod::day($day);
CalendarPeriod::days($firstDay, $lastDay);
CalendarPeriod::days($firstDay, null);        // not over, or nobody knows
CalendarPeriod::times($start, $end);          // in the time zone of the start
CalendarPeriod::moment($start);               // does not last
CalendarPeriod::floating($start, $end);       // at that time wherever one stands
```

Three rules hold everywhere:

- **the end is not included**: `$period->end` of a single day is the next one, so that what ends when another begins does not overlap it. `getLast()` is the last day, to be shown;
- **the clock and its zone are the truth**, the instant is worked out from them: a meeting at 9:00 in Paris stays at 9:00 whatever becomes of its offset. `getStartInstant()` and `getEndInstant()` give it in UTC;
- **a date says how far it is known**, `DatePrecision`: `Year`, `Month`, `Day` or `Time`. Only a time has a zone; the 14th of July is that day everywhere.

```php
$period->contains($date);
$period->overlaps($from, $to);                // $to not included
$period->in(new DateTimeZone('Asia/Tokyo'));  // as the clocks read it there
$period->toIso();                             // 2027, 2027-04-11/2027-04-25, 2027-04-11T20:00:00+02:00[Europe/Paris]
```

To store one, keep `start`, `end`, `precision` and `timeZone`, and read it back with `CalendarPeriod::fromClock()`. A zone given as an offset alone (`+02:00`) names no place: such a time is kept in UTC.
