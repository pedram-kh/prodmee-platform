<?php

namespace App\Domain\Slate\Services;

use Illuminate\Support\Carbon;

/**
 * An iCalendar file (RFC 5545) for the subscribe link (CH-010 T6, K4). Safe text only:
 *
 * - Text values (the calendar's name, a summary) escaped: backslash, semicolon, comma, and line breaks
 *   as `\n` (3.3.11); no other control character survives.
 * - Lines folded at 75 octets (3.1), never inside a UTF-8 character; CRLF line ends.
 * - A stable UID per item (`<id>@prodmee`), so a calendar app updates an event instead of adding it again.
 * - Timed events in UTC (`…Z`, no VTIMEZONE needed); all-day events as `VALUE=DATE` with the exclusive
 *   end the standard wants (the day after the last day).
 * - Nothing else: no description, no notes, no comments, no email, no attendee or invitee list.
 */
final class IcsWriter
{
    private const MAX_OCTETS = 75;

    /**
     * @param  list<array{uid: string, stamp: Carbon, summary: string, allDay: bool, startsOn?: string|null, endsOn?: string|null, startsAt?: Carbon|null, endsAt?: Carbon|null}>  $items
     */
    public static function calendar(string $name, array $items): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Prodmee//Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text($name),
            'X-PUBLISHED-TTL:PT1H',
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
        ];
        foreach ($items as $item) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.self::text($item['uid']);
            $lines[] = 'DTSTAMP:'.self::utc($item['stamp']);
            if ($item['allDay']) {
                $first = (string) ($item['startsOn'] ?? '');
                $last = $item['endsOn'] ?? $first;
                $lines[] = 'DTSTART;VALUE=DATE:'.str_replace('-', '', $first);
                $lines[] = 'DTEND;VALUE=DATE:'.Carbon::parse($last)->addDay()->format('Ymd');
                $lines[] = 'TRANSP:TRANSPARENT';
            } else {
                $lines[] = 'DTSTART:'.self::utc($item['startsAt'] ?? $item['stamp']);
                $lines[] = 'DTEND:'.self::utc($item['endsAt'] ?? $item['stamp']);
            }
            $lines[] = 'SUMMARY:'.self::text($item['summary']);
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** RFC 5545 3.3.11: a TEXT value. Line breaks become `\n`; other control characters are dropped. */
    public static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $value);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\\,', '\\n'], $value);
    }

    /** RFC 5545 3.1: at most 75 octets a line, continued with CRLF and one space, whole characters only. */
    public static function fold(string $line): string
    {
        if (strlen($line) <= self::MAX_OCTETS) {
            return $line;
        }
        $out = [];
        $current = '';
        $limit = self::MAX_OCTETS;
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out[] = $current;
                $current = '';
                $limit = self::MAX_OCTETS - 1; // the continuation's leading space counts
            }
            $current .= $char;
        }
        $out[] = $current;

        return implode("\r\n ", $out);
    }

    private static function utc(Carbon $at): string
    {
        return $at->copy()->utc()->format('Ymd\THis\Z');
    }
}
