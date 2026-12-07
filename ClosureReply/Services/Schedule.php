<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Services;

/**
 * When a mailbox is open or closed.
 *
 * Everything is computed from local calendar days in one time zone, then
 * turned into absolute instants (Unix timestamps). A day's open interval is
 * built from its own local wall-clock times, so DST changes shift the UTC
 * offset of that day only and never move office hours by an hour.
 *
 * - Closures are whole local days, end date inclusive. Overlapping or
 *   touching closures are merged.
 * - Weekly hours (optional): per ISO weekday either null (closed all day) or
 *   [open, close] as "HH:MM", open before close (no crossing midnight).
 * - With no weekly hours, every day that is not in a closure is open all day.
 */
class Schedule
{
    /** How far ahead to look for the next open or close moment. */
    const HORIZON_DAYS = 1100;

    /** @var \DateTimeZone */
    private $tz;

    /** @var array list of ['start' => Y-m-d, 'end' => Y-m-d, 'label' => string], sorted */
    private $closures = [];

    /** @var array list of [start Y-m-d, end Y-m-d], merged and sorted */
    private $merged = [];

    /** @var array|null ISO weekday => null|[open minutes, close minutes] */
    private $hours = null;

    /**
     * @param string     $timezone a PHP time zone name
     * @param array      $closures list of ['start' => Y-m-d, 'end' => Y-m-d, 'label' => ?string]
     * @param array|null $hours    null for no weekly hours, else weekday (1-7) => null|[HH:MM, HH:MM]
     *
     * @throws \InvalidArgumentException on an invalid time zone, date or time
     */
    public function __construct($timezone, array $closures = [], $hours = null)
    {
        $this->tz = self::timezone($timezone);

        foreach ($closures as $c) {
            $start = self::parseDate($c['start'] ?? null);
            $end = self::parseDate($c['end'] ?? null);
            if (!$start || !$end) {
                throw new \InvalidArgumentException('Invalid closure date');
            }
            if ($end < $start) {
                throw new \InvalidArgumentException('Closure ends before it starts');
            }
            $this->closures[] = ['start' => $start, 'end' => $end, 'label' => (string) ($c['label'] ?? '')];
        }
        usort($this->closures, function ($a, $b) {
            return strcmp($a['start'], $b['start']) ?: strcmp($a['end'], $b['end']);
        });
        $this->merged = self::merge($this->closures);

        if ($hours !== null) {
            $this->hours = [];
            for ($d = 1; $d <= 7; $d++) {
                $h = $hours[$d] ?? ($hours[(string) $d] ?? null);
                if ($h === null) {
                    $this->hours[$d] = null;
                    continue;
                }
                $open = self::parseTime($h[0] ?? null);
                $close = self::parseTime($h[1] ?? null);
                if ($open === null || $close === null || $open >= $close) {
                    throw new \InvalidArgumentException('Invalid office hours');
                }
                $this->hours[$d] = [$open, $close];
            }
        }
    }

    /** @throws \InvalidArgumentException */
    public static function timezone($name)
    {
        // DateTimeZone also accepts offsets and abbreviations; only real zone
        // names follow DST rules, so nothing else is accepted.
        if (!is_string($name) || !in_array($name, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            throw new \InvalidArgumentException('Invalid time zone');
        }
        return new \DateTimeZone($name);
    }

    /** Strict Y-m-d, returns the normalised string or null. */
    public static function parseDate($value)
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if (!$d || $d->format('Y-m-d') !== $value) {
            return null;
        }
        return $value;
    }

    /** Strict HH:MM (00:00 to 23:59), returns minutes after midnight or null. */
    public static function parseTime($value)
    {
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $m)) {
            return null;
        }
        return (int) $m[1] * 60 + (int) $m[2];
    }

    /**
     * Merge overlapping and touching ranges (Dec 1-3 and Dec 4-5 become Dec 1-5).
     *
     * @param array $closures list of ['start' => Y-m-d, 'end' => Y-m-d], any order
     *
     * @return array list of [start, end], sorted
     */
    public static function merge(array $closures)
    {
        usort($closures, function ($a, $b) {
            return strcmp($a['start'], $b['start']);
        });
        $out = [];
        foreach ($closures as $c) {
            $n = count($out);
            if ($n && $c['start'] <= self::nextDay($out[$n - 1][1])) {
                if ($c['end'] > $out[$n - 1][1]) {
                    $out[$n - 1][1] = $c['end'];
                }
            } else {
                $out[] = [$c['start'], $c['end']];
            }
        }
        return $out;
    }

    public static function nextDay($ymd)
    {
        return (new \DateTimeImmutable($ymd, new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
    }

    public function getTimezone()
    {
        return $this->tz;
    }

    public function hasHours()
    {
        return $this->hours !== null;
    }

    /** True when there is nothing that could ever close the mailbox. */
    public function isEmpty()
    {
        return !$this->closures && $this->hours === null;
    }

    public function mergedClosures()
    {
        return $this->merged;
    }

    public function inClosure($ymd)
    {
        foreach ($this->merged as $r) {
            if ($ymd < $r[0]) {
                return false;
            }
            if ($ymd <= $r[1]) {
                return true;
            }
        }
        return false;
    }

    /** Local Y-m-d of an instant. */
    public function localDate($ts)
    {
        return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->tz)->format('Y-m-d');
    }

    /** The instant of a local wall-clock time on a local date. */
    public function instant($ymd, $minutes)
    {
        return (new \DateTimeImmutable(sprintf('%s %02d:%02d:00', $ymd, intdiv($minutes, 60), $minutes % 60), $this->tz))->getTimestamp();
    }

    /**
     * Open intervals of one local day as [start, end) instants.
     */
    public function openIntervals($ymd)
    {
        if ($this->inClosure($ymd)) {
            return [];
        }
        if ($this->hours === null) {
            return [[$this->instant($ymd, 0), $this->instant(self::nextDay($ymd), 0)]];
        }
        $dow = (int) (new \DateTimeImmutable($ymd, $this->tz))->format('N');
        $h = $this->hours[$dow];
        if (!$h) {
            return [];
        }
        $start = $this->instant($ymd, $h[0]);
        $end = $this->instant($ymd, $h[1]);
        // Hours that fall entirely inside a skipped DST hour.
        if ($end <= $start) {
            return [];
        }
        return [[$start, $end]];
    }

    public function isOpenAt($ts)
    {
        foreach ($this->openIntervals($this->localDate($ts)) as $i) {
            if ($i[0] <= $ts && $ts < $i[1]) {
                return true;
            }
        }
        return false;
    }

    /** The first open instant at or after $ts, or null within the horizon. */
    public function nextOpen($ts)
    {
        $d = $this->localDate($ts);
        for ($n = 0; $n <= self::HORIZON_DAYS; $n++) {
            foreach ($this->openIntervals($d) as $i) {
                if ($i[1] > $ts) {
                    return max($i[0], $ts);
                }
            }
            $d = self::nextDay($d);
        }
        return null;
    }

    /** When the open run containing $ts ends, or null if it is not open or never closes. */
    public function nextClose($ts)
    {
        $d = $this->localDate($ts);
        $end = null;
        foreach ($this->openIntervals($d) as $i) {
            if ($i[0] <= $ts && $ts < $i[1]) {
                $end = $i[1];
            }
        }
        if ($end === null) {
            return null;
        }
        for ($n = 0; $n <= self::HORIZON_DAYS; $n++) {
            $d = self::nextDay($d);
            $next = $this->openIntervals($d);
            if ($next && $next[0][0] === $end) {
                $end = $next[0][1];
                continue;
            }
            return $end;
        }
        return null;
    }

    /**
     * The closed period at $ts, or null when open.
     *
     * @return array|null ['reopen_at' => ?int, 'label' => string, 'reason' => 'closure'|'hours']
     */
    public function closedPeriodAt($ts)
    {
        if ($this->isEmpty() || $this->isOpenAt($ts)) {
            return null;
        }
        $reopen = $this->nextOpen($ts);
        $reason = 'hours';
        $label = '';
        foreach ($this->closures as $c) {
            $cs = $this->instant($c['start'], 0);
            $ce = $this->instant(self::nextDay($c['end']), 0);
            if ($ce > $ts && ($reopen === null || $cs < $reopen)) {
                $reason = 'closure';
                if ($c['label'] !== '') {
                    $label = $c['label'];
                    break;
                }
            }
        }
        return ['reopen_at' => $reopen, 'label' => $label, 'reason' => $reason];
    }

    /**
     * The next $count open/close changes after $from.
     *
     * @return array list of ['at' => int, 'open' => bool]
     */
    public function transitions($from, $count = 10)
    {
        $out = [];
        if ($this->isEmpty()) {
            return $out;
        }
        $t = $from;
        $open = $this->isOpenAt($t);
        while (count($out) < $count) {
            $next = $open ? $this->nextClose($t) : $this->nextOpen($t);
            if ($next === null) {
                break;
            }
            $open = !$open;
            $out[] = ['at' => $next, 'open' => $open];
            $t = $next;
        }
        return $out;
    }

    /** "Tuesday, January 6, 2026 at 10:00 AM", or the date alone at midnight. */
    public function formatHuman($ts)
    {
        $d = (new \DateTimeImmutable('@' . $ts))->setTimezone($this->tz);
        if ($d->format('H:i') === '00:00') {
            return $d->format('l, F j, Y');
        }
        return $d->format('l, F j, Y \a\t g:i A');
    }

    /** "2026-12-24 00:00 MST (Thursday)" for the admin's schedule list. */
    public function formatAdmin($ts)
    {
        return (new \DateTimeImmutable('@' . $ts))->setTimezone($this->tz)->format('Y-m-d H:i T (l)');
    }
}
