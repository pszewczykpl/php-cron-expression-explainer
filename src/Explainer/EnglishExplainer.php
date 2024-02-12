<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Explainer;

use Pszewczyk\CronExplainer\Enum\Month;
use Pszewczyk\CronExplainer\Enum\Weekday;
use Pszewczyk\CronExplainer\Model\CronExpression;
use Pszewczyk\CronExplainer\Model\CronField;

final class EnglishExplainer implements ExplainerInterface
{
    #[\Override]
    public function explain(CronExpression $expression): string
    {
        $parts = [];
        $parts[] = $this->describeTime($expression->minute, $expression->hour);

        $dom = $this->describeDayOfMonth($expression->dayOfMonth);
        $dow = $this->describeDayOfWeek($expression->dayOfWeek);
        $month = $this->describeMonth($expression->month);

        if ($dom !== null && $dow !== null) {
            $parts[] = $dom . ' and ' . $dow;
        } elseif ($dom !== null) {
            $parts[] = $dom;
        } elseif ($dow !== null) {
            $parts[] = $dow;
        } elseif ($expression->hour->isWildcard === false || $expression->minute->isWildcard === false) {
            if ($expression->minute->step === null && $expression->hour->step === null && count($expression->hour->values) === 1 && count($expression->minute->values) === 1) {
                $parts[] = 'every day';
            }
        }

        if ($month !== null) {
            $parts[] = $month;
        }

        return ucfirst(implode(', ', $parts));
    }

    private function describeTime(CronField $minute, CronField $hour): string
    {
        if ($minute->isWildcard && $hour->isWildcard) {
            return 'every minute';
        }

        if ($minute->step !== null && str_starts_with($minute->raw, '*/') && $hour->isWildcard) {
            return sprintf('every %d minutes', $minute->step);
        }

        if (count($minute->values) === 1 && $hour->isWildcard) {
            $m = $minute->values[0];
            return $m === 0
                ? 'every hour on the hour'
                : sprintf('at minute %d past every hour', $m);
        }

        if (count($minute->values) === 1 && count($hour->values) === 1) {
            return sprintf('at %02d:%02d', $hour->values[0], $minute->values[0]);
        }

        $minuteDesc = $this->describeNumericField($minute, 'minute');
        $hourDesc = $this->describeHourField($hour);

        return trim("{$minuteDesc} {$hourDesc}");
    }

    private function describeNumericField(CronField $field, string $unit): string
    {
        if ($field->isWildcard) {
            return "every {$unit}";
        }
        if ($field->step !== null && str_starts_with($field->raw, '*/')) {
            return "every {$field->step} {$unit}s";
        }
        if (count($field->values) === 1) {
            return "at {$unit} {$field->values[0]}";
        }
        if ($this->isContiguous($field->values)) {
            return sprintf(
                'every %s from %d through %d',
                $unit,
                $field->values[0],
                $field->values[count($field->values) - 1]
            );
        }

        return "at {$unit}s " . $this->joinList(array_map(static fn (int $v): string => (string) $v, $field->values));
    }

    private function describeHourField(CronField $hour): string
    {
        if ($hour->isWildcard) {
            return 'of every hour';
        }
        if ($hour->step !== null && str_starts_with($hour->raw, '*/')) {
            return "every {$hour->step} hours";
        }
        if (count($hour->values) === 1) {
            return sprintf('past hour %02d', $hour->values[0]);
        }
        if ($this->isContiguous($hour->values)) {
            return sprintf(
                'between %02d:00 and %02d:59',
                $hour->values[0],
                $hour->values[count($hour->values) - 1]
            );
        }

        $formatted = array_map(static fn (int $h): string => sprintf('%02d:00', $h), $hour->values);
        return 'past hours ' . $this->joinList($formatted);
    }

    private function describeDayOfMonth(CronField $dom): ?string
    {
        if ($dom->isWildcard) {
            return null;
        }
        if ($dom->isLastDayOfMonth) {
            return $dom->lastDayOffset !== null
                ? sprintf('%d days before the last day of the month', $dom->lastDayOffset)
                : 'on the last day of the month';
        }
        if ($dom->nearestWeekday !== null) {
            return sprintf('on the nearest weekday to day %d of the month', $dom->nearestWeekday);
        }
        if ($dom->step !== null && str_starts_with($dom->raw, '*/')) {
            return "every {$dom->step} days";
        }
        if (count($dom->values) === 1) {
            return 'on day ' . $dom->values[0] . ' of the month';
        }
        if ($this->isContiguous($dom->values)) {
            return sprintf(
                'on days %d through %d of the month',
                $dom->values[0],
                $dom->values[count($dom->values) - 1]
            );
        }

        return 'on days ' . $this->joinList(array_map(static fn (int $v): string => (string) $v, $dom->values)) . ' of the month';
    }

    private function describeDayOfWeek(CronField $dow): ?string
    {
        if ($dow->isWildcard) {
            return null;
        }
        if ($dow->lastWeekday !== null) {
            $name = Weekday::from($dow->lastWeekday)->label();
            return "on the last {$name} of the month";
        }
        if ($dow->nthWeekday !== null && $dow->nthOccurrence !== null) {
            $name = Weekday::from($dow->nthWeekday)->label();
            return sprintf('on the %s %s of the month', $this->ordinal($dow->nthOccurrence), $name);
        }
        if (count($dow->values) === 1) {
            return 'on ' . Weekday::from($dow->values[0])->label();
        }
        if ($this->isContiguous($dow->values)) {
            return sprintf(
                '%s through %s',
                Weekday::from($dow->values[0])->label(),
                Weekday::from($dow->values[count($dow->values) - 1])->label()
            );
        }

        $names = array_map(static fn (int $v): string => Weekday::from($v)->label(), $dow->values);
        return 'on ' . $this->joinList($names);
    }

    private function describeMonth(CronField $month): ?string
    {
        if ($month->isWildcard) {
            return null;
        }
        if (count($month->values) === 1) {
            return 'in ' . Month::from($month->values[0])->label();
        }
        if ($this->isContiguous($month->values)) {
            return sprintf(
                '%s through %s',
                Month::from($month->values[0])->label(),
                Month::from($month->values[count($month->values) - 1])->label()
            );
        }

        $names = array_map(static fn (int $v): string => Month::from($v)->label(), $month->values);
        return 'in ' . $this->joinList($names);
    }

    /**
     * @param list<int> $values
     */
    private function isContiguous(array $values): bool
    {
        $count = count($values);
        if ($count < 3) {
            return false;
        }
        for ($i = 1; $i < $count; $i++) {
            if ($values[$i] !== $values[$i - 1] + 1) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param list<string> $items
     */
    private function joinList(array $items): string
    {
        $count = count($items);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $items[0];
        }
        if ($count === 2) {
            return $items[0] . ' and ' . $items[1];
        }
        $last = array_pop($items);
        return implode(', ', $items) . ', and ' . $last;
    }

    private function ordinal(int $n): string
    {
        return match ($n) {
            1 => '1st',
            2 => '2nd',
            3 => '3rd',
            default => "{$n}th",
        };
    }
}
