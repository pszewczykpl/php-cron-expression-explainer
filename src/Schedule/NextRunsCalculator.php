<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Schedule;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Pszewczyk\CronExplainer\Model\CronExpression;
use Pszewczyk\CronExplainer\Model\CronField;

final class NextRunsCalculator
{
    public const int MAX_SEARCH_YEARS = 8;

    /**
     * @return list<DateTimeImmutable>
     */
    public function calculate(
        CronExpression $expression,
        int $count = 5,
        ?DateTimeImmutable $from = null,
        ?DateTimeZone $timezone = null,
    ): array {
        if ($count < 1) {
            throw new InvalidArgumentException('Count must be at least 1.');
        }

        $tz = $timezone ?? ($from?->getTimezone() ?? new DateTimeZone('UTC'));
        $start = ($from ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);

        $cursor = $start->setTime((int) $start->format('H'), (int) $start->format('i'), 0)
            ->add(new DateInterval('PT1M'));

        $limit = $start->add(new DateInterval(sprintf('P%dY', self::MAX_SEARCH_YEARS)));
        $runs = [];

        while (count($runs) < $count && $cursor <= $limit) {
            if (!in_array((int) $cursor->format('n'), $expression->month->values, true)) {
                $cursor = $cursor->modify('first day of next month')->setTime(0, 0, 0);
                continue;
            }

            if (!$this->matchesDate($cursor, $expression)) {
                $cursor = $cursor->modify('+1 day')->setTime(0, 0, 0);
                continue;
            }

            if (!in_array((int) $cursor->format('G'), $expression->hour->values, true)) {
                $cursor = $cursor->add(new DateInterval('PT1H'))->setTime((int) $cursor->format('G'), 0, 0);
                continue;
            }

            if (!in_array((int) $cursor->format('i'), $expression->minute->values, true)) {
                $cursor = $cursor->add(new DateInterval('PT1M'));
                continue;
            }

            $runs[] = $cursor;
            $cursor = $cursor->add(new DateInterval('PT1M'));
        }

        return $runs;
    }

    public function matchesDate(DateTimeImmutable $dt, CronExpression $expression): bool
    {
        $domWild = $expression->dayOfMonth->isWildcard;
        $dowWild = $expression->dayOfWeek->isWildcard;

        if ($domWild && $dowWild) {
            return true;
        }

        $domMatch = $this->matchesDayOfMonth($dt, $expression->dayOfMonth);
        $dowMatch = $this->matchesDayOfWeek($dt, $expression->dayOfWeek);

        if (!$domWild && !$dowWild) {
            return $domMatch || $dowMatch;
        }

        return $domWild ? $dowMatch : $domMatch;
    }

    private function matchesDayOfMonth(DateTimeImmutable $dt, CronField $field): bool
    {
        if ($field->isWildcard) {
            return true;
        }

        $day = (int) $dt->format('j');
        $daysInMonth = (int) $dt->format('t');

        if ($field->isLastDayOfMonth) {
            $target = $daysInMonth - ($field->lastDayOffset ?? 0);
            return $day === max(1, $target);
        }

        if ($field->nearestWeekday !== null) {
            $targetDay = min($field->nearestWeekday, $daysInMonth);
            $candidate = $dt->setDate((int) $dt->format('Y'), (int) $dt->format('n'), $targetDay);
            $dow = (int) $candidate->format('w');

            if ($dow === 6) {
                $resolved = $targetDay === 1 ? 3 : $targetDay - 1;
            } elseif ($dow === 0) {
                $resolved = $targetDay === $daysInMonth ? $targetDay - 2 : $targetDay + 1;
            } else {
                $resolved = $targetDay;
            }

            return $day === $resolved;
        }

        return in_array($day, $field->values, true);
    }

    private function matchesDayOfWeek(DateTimeImmutable $dt, CronField $field): bool
    {
        if ($field->isWildcard) {
            return true;
        }

        $dow = (int) $dt->format('w');
        $day = (int) $dt->format('j');
        $daysInMonth = (int) $dt->format('t');

        if ($field->lastWeekday !== null) {
            return $dow === $field->lastWeekday && ($day + 7) > $daysInMonth;
        }

        if ($field->nthWeekday !== null && $field->nthOccurrence !== null) {
            $occurrence = intdiv($day - 1, 7) + 1;
            return $dow === $field->nthWeekday && $occurrence === $field->nthOccurrence;
        }

        return in_array($dow, $field->values, true);
    }
}
