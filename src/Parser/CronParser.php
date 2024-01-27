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
