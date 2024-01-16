<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Enum;

enum FieldType: string
{
    case Minute = 'minute';
    case Hour = 'hour';
    case DayOfMonth = 'day_of_month';
    case Month = 'month';
    case DayOfWeek = 'day_of_week';

    public function min(): int
    {
        return match ($this) {
            self::Minute, self::Hour, self::DayOfWeek => 0,
            self::DayOfMonth, self::Month => 1,
        };
    }

    public function max(): int
    {
        return match ($this) {
            self::Minute => 59,
            self::Hour => 23,
            self::DayOfMonth => 31,
            self::Month => 12,
            self::DayOfWeek => 6,
        };
    }
}
