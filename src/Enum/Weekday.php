<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Enum;

enum Weekday: int
{
    case Sunday = 0;
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;

    public function label(): string
    {
        return $this->name;
    }

    public static function fromAlias(string $alias): ?self
    {
        return match (strtoupper($alias)) {
            'SUN', 'SUNDAY' => self::Sunday,
            'MON', 'MONDAY' => self::Monday,
            'TUE', 'TUESDAY' => self::Tuesday,
            'WED', 'WEDNESDAY' => self::Wednesday,
            'THU', 'THURSDAY' => self::Thursday,
            'FRI', 'FRIDAY' => self::Friday,
            'SAT', 'SATURDAY' => self::Saturday,
            default => null,
        };
    }
}
