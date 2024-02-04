<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Parser;

use Pszewczyk\CronExplainer\Enum\FieldType;
use Pszewczyk\CronExplainer\Enum\Month;
use Pszewczyk\CronExplainer\Enum\Weekday;
use Pszewczyk\CronExplainer\Exception\InvalidCronExpressionException;
use Pszewczyk\CronExplainer\Model\CronExpression;
use Pszewczyk\CronExplainer\Model\CronField;

final class CronParser
{
    /** @var array<string, string> */
    public const array MACROS = [
        '@yearly' => '0 0 1 1 *',
        '@annually' => '0 0 1 1 *',
        '@monthly' => '0 0 1 * *',
        '@weekly' => '0 0 * * 0',
        '@daily' => '0 0 * * *',
        '@midnight' => '0 0 * * *',
        '@hourly' => '0 * * * *',
    ];

    public function parse(string $expression): CronExpression
    {
        $trimmed = trim(preg_replace('/\s+/', ' ', $expression) ?? '');
        if ($trimmed === '') {
            throw InvalidCronExpressionException::forExpression($expression, 'expression is empty');
        }

        $macro = null;
        $expanded = $trimmed;
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, '@')) {
            if (!isset(self::MACROS[$lower])) {
                throw InvalidCronExpressionException::forExpression($expression, "unknown macro '{$trimmed}'");
            }
            $macro = $lower;
            $expanded = self::MACROS[$lower];
        }

        $parts = explode(' ', $expanded);
        if (count($parts) !== CronExpression::STANDARD_FIELD_COUNT) {
            throw InvalidCronExpressionException::forExpression(
                $expression,
                sprintf('expected 5 fields, got %d', count($parts))
            );
        }

        return new CronExpression(
            raw: $trimmed,
            minute: $this->parseField($parts[0], FieldType::Minute, $trimmed),
            hour: $this->parseField($parts[1], FieldType::Hour, $trimmed),
            dayOfMonth: $this->parseField($parts[2], FieldType::DayOfMonth, $trimmed),
            month: $this->parseField($parts[3], FieldType::Month, $trimmed),
            dayOfWeek: $this->parseField($parts[4], FieldType::DayOfWeek, $trimmed),
            macro: $macro,
        );
    }

    private function parseField(string $raw, FieldType $type, string $fullExpression): CronField
    {
        if ($raw === CronField::WILDCARD) {
            return new CronField(
                type: $type,
                raw: $raw,
                values: range($type->min(), $type->max()),
                isWildcard: true,
            );
        }

        if ($type === FieldType::DayOfMonth) {
            $extended = $this->tryParseExtendedDayOfMonth($raw, $fullExpression);
            if ($extended !== null) {
                return $extended;
            }
        }

        if ($type === FieldType::DayOfWeek) {
            $extended = $this->tryParseExtendedDayOfWeek($raw, $fullExpression);
            if ($extended !== null) {
                return $extended;
            }
        }

        $tokens = explode(',', $raw);
        $values = [];
        $singleStep = null;

        foreach ($tokens as $token) {
            if ($token === '') {
                throw InvalidCronExpressionException::forExpression($fullExpression, "empty list item in {$type->value}");
            }
            $parsed = $this->parseStandardToken($token, $type, $fullExpression);
            foreach ($parsed['values'] as $v) {
                $values[$v] = $v;
            }
            if (count($tokens) === 1 && $parsed['step'] !== null) {
                $singleStep = $parsed['step'];
            }
        }

        ksort($values);

        return new CronField(
            type: $type,
            raw: $raw,
            values: array_values($values),
            isWildcard: false,
            step: $singleStep,
        );
    }

    private function tryParseExtendedDayOfMonth(string $raw, string $fullExpression): ?CronField
    {
        $upper = strtoupper($raw);

        if ($upper === 'L') {
            return new CronField(
                type: FieldType::DayOfMonth,
                raw: $upper,
                values: [],
                isLastDayOfMonth: true,
            );
        }

        if (preg_match('/^L-(\d+)$/', $upper, $matches) === 1) {
            $offset = (int) $matches[1];
            if ($offset < 1 || $offset > 30) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "invalid L-offset '{$raw}'");
            }
            return new CronField(
                type: FieldType::DayOfMonth,
                raw: $upper,
                values: [],
                isLastDayOfMonth: true,
                lastDayOffset: $offset,
            );
        }

        if (preg_match('/^(\d+)W$/', $upper, $matches) === 1) {
            $day = (int) $matches[1];
            if ($day < 1 || $day > 31) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "nearest weekday '{$raw}' out of range [1..31]");
            }
            return new CronField(
                type: FieldType::DayOfMonth,
                raw: $upper,
                values: [$day],
                nearestWeekday: $day,
            );
        }

        return null;
    }

    private function tryParseExtendedDayOfWeek(string $raw, string $fullExpression): ?CronField
    {
        $upper = strtoupper($raw);

        if (preg_match('/^([A-Z0-9]+)L$/', $upper, $matches) === 1) {
            $weekday = $this->parseValue($matches[1], FieldType::DayOfWeek, $fullExpression);
            return new CronField(
                type: FieldType::DayOfWeek,
                raw: $upper,
                values: [$weekday],
                lastWeekday: $weekday,
            );
        }

        if (str_contains($upper, '#')) {
            $parts = explode('#', $upper);
            if (count($parts) !== 2 || !ctype_digit($parts[1])) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "invalid nth-weekday syntax '{$raw}'");
            }
            $weekday = $this->parseValue($parts[0], FieldType::DayOfWeek, $fullExpression);
            $nth = (int) $parts[1];
            if ($nth < 1 || $nth > 5) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "nth-weekday occurrence must be between 1 and 5 in '{$raw}'");
            }
            return new CronField(
                type: FieldType::DayOfWeek,
                raw: $upper,
                values: [$weekday],
                nthWeekday: $weekday,
                nthOccurrence: $nth,
            );
        }

        return null;
    }

    /**
     * @return array{values: list<int>, step: ?int}
     */
    private function parseStandardToken(string $token, FieldType $type, string $fullExpression): array
    {
        $step = null;
        $base = $token;

        if (str_contains($token, '/')) {
            $pieces = explode('/', $token);
            if (count($pieces) !== 2 || $pieces[1] === '' || !ctype_digit($pieces[1])) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "invalid step syntax '{$token}'");
            }
            $step = (int) $pieces[1];
            if ($step <= 0) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "step must be positive in '{$token}'");
            }
            $base = $pieces[0];
        }

        $min = $type->min();
        $max = $type->max();

        if ($base === '*') {
            $start = $min;
            $end = $max;
        } elseif (str_contains($base, '-')) {
            $rangeParts = explode('-', $base);
            if (count($rangeParts) !== 2) {
                throw InvalidCronExpressionException::forExpression($fullExpression, "invalid range '{$token}'");
            }
            $start = $this->parseValue($rangeParts[0], $type, $fullExpression);
            $end = $this->parseValue($rangeParts[1], $type, $fullExpression);
            if ($start > $end) {
                throw InvalidCronExpressionException::forExpression(
                    $fullExpression,
                    "reversed range '{$token}' in {$type->value}"
                );
            }
        } else {
            $start = $this->parseValue($base, $type, $fullExpression);
            $end = $step !== null ? $max : $start;
        }

        $result = [];
        $increment = $step ?? 1;
        for ($i = $start; $i <= $end; $i += $increment) {
            $result[] = $i;
        }

        return ['values' => $result, 'step' => $step];
    }

    private function parseValue(string $value, FieldType $type, string $fullExpression): int
    {
        if ($type === FieldType::Month) {
            $month = Month::fromAlias($value);
            if ($month !== null) {
                return $month->value;
            }
        }

        if ($type === FieldType::DayOfWeek) {
            $weekday = Weekday::fromAlias($value);
            if ($weekday !== null) {
                return $weekday->value;
            }
            if ($value === '7') {
                return Weekday::Sunday->value;
            }
        }

        if ($value === '' || !ctype_digit($value)) {
            throw InvalidCronExpressionException::forExpression($fullExpression, "invalid value '{$value}' for {$type->value}");
        }

        $num = (int) $value;
        if ($num < $type->min() || $num > $type->max()) {
            throw InvalidCronExpressionException::forExpression(
                $fullExpression,
                sprintf("value %d out of range [%d..%d] for %s", $num, $type->min(), $type->max(), $type->value)
            );
        }

        return $num;
    }
}
